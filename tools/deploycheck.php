<?php
declare(strict_types=1);

// Provera sajta posle postavljanja, preko HTTP-a. Dva režima:
//   --quick (podrazumevano; CI posle objave): ~12 zahteva sa razmakom 1 s – naslovna (200, canonical),
//           jedan članak, strana sa formom (bez slanja), robots.txt, sitemap.xml, http → https, www → apex,
//           jedno 301 i jedno 410 pravilo, /private/ i /config.local.php nedostupni.
//   --full  (ručno, posle većih promena): sve provere – i nacrti, 404, feed, sve zabranjene putanje
//           (private/, config.local.php, MANIFEST.txt, *.md, .git*, …), folder sa listanjem (--listdir), slanje zamke za botove
//           kroz formu (poruka ne odlazi) – sa razmakom 0,8 s, a „sumnjive” putanje su pomešane sa običnim.
//
//   php tools/deploycheck.php https://example.com [--quick|--full] [--delay=S] [--www=www.example.com]
//       [--form=/contact/] [--listdir=/folder/] [--resolve=IP] [-k] [--http-port=N --https-port=N]
// --resolve=IP: svi zahtevi (i za www) idu na tu IP adresu; Host i SNI ostaju pravi.
// -k: bez provere sertifikata. --http-port/--https-port: uz --resolve, samo za lokalnu probu (Docker).
//
// Anti-bot zaštita hostinga (Imunify360/WebShield) može posle više zahteva da vraća stranu „One moment,
// please… request is being verified” (kod 200). To se prijavljuje kao BLOKIRANO i provera se odmah prekida.
// Izlazni kod: 0 sve prošlo, 1 greške sajta, 2 BLOKIRANO (provera nepotpuna, nije greška sajta).

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

final class Blocked extends \RuntimeException
{
}

/** Strana anti-bot provere (Imunify360 / WebShield i slične) umesto odgovora sajta. */
function challenge(array $headers, string $body): bool
{
    if (preg_match('/imunify|webshield/i', ($headers['server'] ?? '') . ' ' . ($headers['x-imunify360-captcha'] ?? ''))) {
        return true;
    }
    $head = substr($body, 0, 20000);
    return (bool) preg_match('/<title>\s*One moment, please|request is being verified|imunify360|webshield|captcha-container|cf-challenge/i', $head);
}

$args = array_slice($argv, 1);
$base = '';
$mode = 'quick';
$opt = ['www' => null, 'form' => null, 'listdir' => null, 'resolve' => null, 'http-port' => null, 'https-port' => null, 'delay' => null];
foreach ($args as $a) {
    if (preg_match('/^--(www|form|listdir|dzone|resolve|http-port|https-port|delay)=(.+)$/', $a, $m)) {
        $opt[$m[1] === 'dzone' ? 'listdir' : $m[1]] = $m[2]; // --dzone: staro ime
    } elseif ($a === '--quick' || $a === '--full') {
        $mode = substr($a, 2);
    } elseif ($a === '-k' || $a === '--insecure') {
        $GLOBALS['insecure'] = true;
    } elseif ($a[0] !== '-') {
        $base = rtrim($a, '/');
    }
}
if (!preg_match('#^(https?)://([a-z0-9.-]+(?::\d+)?)$#i', $base, $m)) {
    fwrite(STDERR, "upotreba: php tools/deploycheck.php https://host [--quick|--full] [--delay=S] [--www=www.host] [--form=/putanja/] [--listdir=/folder/] [--resolve=IP] [-k]\n");
    exit(1);
}
if (str_starts_with($base, 'https:') && !extension_loaded('openssl')) {
    fwrite(STDERR, "za https je potreban PHP openssl\n");
    exit(1);
}
$local = strtolower($m[1]) === 'http'; // http://… samo za lokalnu probu: bez provere kanonskog hosta
$host = strtolower($m[2]);
$www = $opt['www'] ?? (str_starts_with($host, 'www.') ? null : "www.$host");
if ($opt['resolve'] !== null && filter_var($opt['resolve'], FILTER_VALIDATE_IP) === false) {
    fwrite(STDERR, "--resolve traži IP adresu\n");
    exit(1);
}
$GLOBALS['resolve'] = $opt['resolve'];
$GLOBALS['ports'] = ['http' => $opt['http-port'], 'https' => $opt['https-port']];
$GLOBALS['delay'] = $opt['delay'] !== null ? max(0.0, (float) $opt['delay']) : ($mode === 'quick' ? 1.0 : 0.8);
$GLOBALS['requests'] = 0;

$failed = 0;
$passed = 0;
$ok = function (string $name, bool $pass, string $detail = '') use (&$failed, &$passed): void {
    echo ($pass ? 'OK      ' : 'GREŠKA  ') . $name . ($detail !== '' && !$pass ? "  [$detail]" : '') . "\n";
    $pass ? $passed++ : $failed++;
};

/**
 * HTTP zahtev bez praćenja preusmerenja, preko PHP stream-a (bez curl-a; za https je potreban openssl).
 * Baca Blocked ako umesto sajta odgovori anti-bot provera.
 * @return array{status: int, headers: array<string, string>, body: string, error: string}
 */
function req(string $url, string $method = 'GET', ?array $post = null): array
{
    static $last = 0.0;
    $wait = (float) $GLOBALS['delay'] - (microtime(true) - $last);
    $GLOBALS['requests']++;
    if ($wait > 0) {
        usleep((int) ($wait * 1e6));
    }
    $last = microtime(true);
    $http = ['method' => $method, 'follow_location' => 0, 'max_redirects' => 0, 'ignore_errors' => true,
        'timeout' => 20, 'user_agent' => 'deploycheck', 'protocol_version' => 1.1, 'header' => "Connection: close\r\n"];
    if ($post !== null) {
        $http['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $http['content'] = http_build_query($post);
    }
    $error = '';
    set_error_handler(function (int $no, string $msg) use (&$error): bool {
        $error = (string) preg_replace('/^.*?: /', '', $msg);
        return true;
    });
    $ssl = ['verify_peer' => empty($GLOBALS['insecure']), 'verify_peer_name' => empty($GLOBALS['insecure'])];
    if (!empty($GLOBALS['resolve']) && preg_match('#^(https?)://([^/:]+)(:\d+)?(.*)$#i', $url, $u)) {
        // Na zadatu IP adresu, sa pravim Host zaglavljem i SNI imenom.
        $ip = str_contains($GLOBALS['resolve'], ':') ? '[' . $GLOBALS['resolve'] . ']' : $GLOBALS['resolve'];
        $http['header'] .= 'Host: ' . $u[2] . ($u[3] ?? '') . "\r\n";
        $ssl['peer_name'] = $u[2];
        $port = ($u[3] ?? '') !== '' ? $u[3] : (!empty($GLOBALS['ports'][strtolower($u[1])]) ? ':' . (int) $GLOBALS['ports'][strtolower($u[1])] : '');
        $url = $u[1] . '://' . $ip . $port . $u[4];
    }
    $stream = fopen($url, 'r', false, stream_context_create(['http' => $http, 'ssl' => $ssl]));
    restore_error_handler();
    if ($stream === false) {
        return ['status' => 0, 'headers' => [], 'body' => '', 'error' => $error !== '' ? $error : 'veza nije uspela'];
    }
    $meta = stream_get_meta_data($stream);
    $body = $method === 'HEAD' ? '' : (string) stream_get_contents($stream);
    fclose($stream);
    $raw = $meta['wrapper_data'] ?? [];
    $raw = is_array($raw) ? $raw : [];
    $status = 0;
    $headers = [];
    foreach ($raw as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
            $status = (int) $m[1];
            $headers = [];
        } elseif (str_contains((string) $line, ':')) {
            [$k, $v] = explode(':', (string) $line, 2);
            $headers[strtolower(trim($k))] = trim($v);
        }
    }
    if (challenge($headers, $body)) {
        throw new Blocked($url);
    }
    return ['status' => $status, 'headers' => $headers, 'body' => $body, 'error' => ''];
}

$loc = function (array $r) use ($base): string {
    $l = $r['headers']['location'] ?? '';
    return str_starts_with($l, '/') ? $base . $l : $l;
};
$desc = fn(array $r) => $r['error'] !== '' ? $r['error'] : "{$r['status']} " . ($loc($r) !== '' ? '→ ' . $loc($r) : '');
$leaks = fn(array $r) => str_contains($r['body'], '<?php') || str_contains($r['body'], 'Index of') || preg_match('/^(title|status):\s/m', $r['body'])
    || str_contains($r['body'], 'return [') || str_contains($r['body'], 'smtp_') || (bool) preg_match('/^[0-9a-f]{64}  /m', $r['body']);
$hidden = function (string $path) use ($base, $ok, $desc, $leaks): void {
    $r = req($base . $path);
    $leak = $leaks($r);
    $ok("$path nije dostupan", in_array($r['status'], [403, 404, 410], true) && !$leak, $desc($r) . ($leak ? ' – telo sadrži podatke' : ''));
};

$root = core_site_root();
$config = Core\Config::load($root)->with(['show_drafts' => '0']);
$content = new Core\Content($config);
$rules = (new Core\Redirects("$root/site/redirects.txt"))->rules();
$simple = fn(array $x) => !str_contains($x['from'], '*') && !str_contains($x['from'], '?');
$rule301 = null;
$rule410 = null;
foreach ($rules as $rule) {
    if (!$rule301 && $simple($rule) && $rule['code'] === 301 && str_starts_with($rule['to'], '/')) {
        $rule301 = $rule;
    }
    if (!$rule410 && $simple($rule) && $rule['code'] === 410) {
        $rule410 = $rule;
    }
}
$posts = $content->posts((string) $config->get('default_lang'));
$article = $posts[0]->url ?? null;
$public = [];
foreach ($content->all() as $page) {
    if ($content->isListed($page)) {
        $public[] = $page->url;
    }
}

// --- Provere (svaka je jedan zahtev; „normal” i „suspicious” se u --full režimu mešaju) ---
$normal = [];
$suspicious = [];
if (!$local) {
    $normal[] = function () use ($host, $base, $ok, $loc, $desc) {
        $r = req("http://$host/deploycheck/?a=1&b=2");
        $ok('http → https (301, jedan skok, putanja i upit)', $r['status'] === 301 && $loc($r) === "$base/deploycheck/?a=1&b=2", $desc($r));
    };
    if ($www !== null) {
        $normal[] = function () use ($www, $base, $ok, $loc, $desc) {
            $r = req("https://$www/deploycheck/?a=1");
            $r['status'] === 0 ? $ok("https://$www (sertifikat i DNS)", false, $r['error'])
                : $ok('www → apex preko https (301)', $r['status'] === 301 && $loc($r) === "$base/deploycheck/?a=1", $desc($r));
        };
    }
}
$normal[] = function () use ($base, $ok, $desc) {
    $r = req("$base/");
    $ok('naslovna 200', $r['status'] === 200, $desc($r));
    $ok('naslovna: canonical na kanonski host', str_contains($r['body'], '<link rel="canonical" href="' . $base . '/">'));
    $ok('bez X-Powered-By (verzija PHP-a)', !isset($r['headers']['x-powered-by']), $r['headers']['x-powered-by'] ?? '');
    $ok('bez PHP grešaka u strani', !preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:|on line <b>\d+/', $r['body']));
};
if ($article !== null) {
    $normal[] = function () use ($base, $article, $ok, $desc) {
        $r = req($base . $article);
        $ok("članak $article 200", $r['status'] === 200 && str_contains($r['body'], '<link rel="canonical" href="' . $base . $article . '">'), $desc($r));
    };
}
$formPath = $opt['form'] ?? '/contact/';
$normal[] = function () use ($base, $formPath, $ok, $desc) {
    $r = req($base . $formPath);
    $ok("$formPath: forma postoji, Cache-Control no-store", $r['status'] === 200 && str_contains($r['body'], 'name="_ts"')
        && str_contains($r['headers']['cache-control'] ?? '', 'no-store'), $desc($r));
};
foreach (['/robots.txt' => 'text/plain', '/sitemap.xml' => 'xml'] as $path => $type) {
    $normal[] = function () use ($base, $path, $type, $ok, $desc) {
        $r = req("$base$path");
        $ok("$path 200", $r['status'] === 200 && str_contains($r['headers']['content-type'] ?? '', $type), $desc($r));
    };
}
if ($rule301) {
    $normal[] = function () use ($base, $rule301, $ok, $loc, $desc) {
        $r = req($base . $rule301['from']);
        $ok("preusmerenje {$rule301['from']} → {$rule301['to']} (301)", $r['status'] === 301 && $loc($r) === $base . $rule301['to'], $desc($r));
    };
}
if ($rule410) {
    $normal[] = function () use ($base, $rule410, $ok, $desc) {
        $r = req($base . $rule410['from']);
        $ok("{$rule410['from']} → 410", $r['status'] === 410, $desc($r));
    };
}
$suspicious[] = fn() => $hidden('/private/');
$suspicious[] = fn() => $hidden('/config.local.php');

if ($mode === 'full') {
    if (!$local && $www !== null) {
        $normal[] = function () use ($www, $base, $ok, $loc, $desc) {
            $r = req("http://$www/");
            $ok('http + www → jedan skok na https apex', $r['status'] === 301 && $loc($r) === "$base/", $desc($r));
        };
    }
    // Feed samo uz blog (Content::hasBlog); bez bloga /feed.xml mora biti 404.
    $feedExpected = $content->hasBlog((string) $config->get('default_lang'));
    $normal[] = function () use ($base, $ok, $desc, $feedExpected) {
        $r = req("$base/feed.xml");
        $feedExpected
            ? $ok('/feed.xml 200', $r['status'] === 200 && str_contains($r['headers']['content-type'] ?? '', 'xml'), $desc($r))
            : $ok('/feed.xml 404 (sajt nema blog)', $r['status'] === 404, $desc($r));
    };
    // Više jezika: početna svakog drugog jezika (200, <html lang>, hreflang ka podrazumevanom jeziku, prekidač jezika).
    if (count($config->languages()) > 1) {
        $defLocale = (string) ($config->languages()[(string) $config->get('default_lang')]['locale'] ?? $config->get('default_lang'));
        foreach ($config->languages() as $l => $info) {
            if ((string) $l === (string) $config->get('default_lang')) {
                continue;
            }
            $home = $config->prefix((string) $l) . '/';
            $locale = (string) ($info['locale'] ?? $l);
            $normal[] = function () use ($base, $ok, $desc, $home, $locale, $defLocale) {
                $r = req($base . $home);
                $ok("$home 200, lang=$locale, hreflang i prekidač jezika", $r['status'] === 200 && str_contains($r['body'], "<html lang=\"$locale\"")
                    && str_contains($r['body'], "hreflang=\"$defLocale\"") && str_contains($r['body'], 'class="lang-switch"'), $desc($r));
            };
        }
    }
    $normal[] = function () use ($base, $ok, $desc) {
        $r = req("$base/deploycheck-ne-postoji/");
        $ok('nepostojeća strana 404', $r['status'] === 404, $desc($r));
    };
    $drafts = 0;
    foreach ($content->all() as $page) {
        if ($page->status() === 'draft' && $drafts++ < 3) {
            $normal[] = function () use ($base, $page, $ok, $desc) {
                $r = req($base . $page->url);
                $ok("nacrt {$page->url} → 404", $r['status'] === 404, $desc($r));
            };
        }
    }
    foreach ($public as $url) {
        $normal[] = function () use ($base, $url, $ok, $desc) {
            $r = req($base . $url);
            $ok("$url 200", $r['status'] === 200, $desc($r));
        };
    }
    $sample = '';
    foreach ($content->all() as $page) {
        $sample = '/' . $page->file;
        break;
    }
    $paths = ['/private/app/', '/private/app/bootstrap.php', '/private/app/lib/App.php', '/private/app/templates/layout.php',
        '/private/site/config.php', '/private/site/redirects.txt', '/private/var/', '/private/var/log/error.log', '/private/.htaccess',
        '/MANIFEST.txt', '/UPUTSTVO.txt', '/README.md', '/x.bak', '/x.log', '/index.php~', '/app/bootstrap.php', '/app/', '/content/',
        '/site/config.php', '/var/', '/.htaccess', '/tools/', '/.git/config', '/.gitignore', '/.git/HEAD', '/.git', '/.env',
        '/.hidden/x', '/private/app', '/private', '/private/site/config', '/assets/', '/assets/css/'];
    if ($sample !== '/') {
        $paths[] = '/private' . $sample;
        $paths[] = $sample;
    }
    foreach ($paths as $p) {
        $suspicious[] = fn() => $hidden($p);
    }
    if ($opt['listdir'] !== null) {
        $normal[] = function () use ($base, $opt, $ok, $desc) {
            $r = req($base . $opt['listdir']);
            $ok("{$opt['listdir']}: listanje", $r['status'] === 200 && str_contains($r['body'], 'Index of'), $desc($r));
            $ok("{$opt['listdir']}: X-Robots-Tag noindex", str_contains($r['headers']['x-robots-tag'] ?? '', 'noindex'), $r['headers']['x-robots-tag'] ?? 'nema');
        };
    }
    if ($opt['form'] !== null) {
        // Zamka za botove: dva zahteva (GET pa POST); poruka ne odlazi.
        $normal[] = function () use ($base, $formPath, $ok, $loc, $desc) {
            $r = req($base . $formPath);
            $post = ['website' => 'deploycheck'];
            if (preg_match_all('/<input[^>]+type="hidden"[^>]*>/', $r['body'], $mm)) {
                foreach ($mm[0] as $input) {
                    if (preg_match('/name="([^"]+)"/', $input, $n) && preg_match('/value="([^"]*)"/', $input, $v)) {
                        $post[$n[1]] = html_entity_decode($v[1]);
                    }
                }
            }
            $r = req($base . $formPath, 'POST', $post);
            $ok("$formPath: POST sa popunjenom zamkom → 303 ?sent=1 (ništa se ne šalje)", $r['status'] === 303 && str_contains($loc($r), '?sent=1'), $desc($r));
        };
    }
}

// Redosled: u --full režimu posle svake „sumnjive” putanje ide obična (ako ih ponestane, ponovo javne strane).
$plan = [];
if ($mode === 'full') {
    $filler = $public ?: ['/'];
    $fi = 0;
    while ($normal || $suspicious) {
        if ($normal) {
            $plan[] = array_shift($normal);
        } elseif ($suspicious) {
            $url = $filler[$fi++ % count($filler)];
            $plan[] = function () use ($base, $url) { req($base . $url); };
        }
        if ($suspicious) {
            $plan[] = array_shift($suspicious);
        }
    }
} else {
    $plan = $normal;
    array_splice($plan, 3, 0, [$suspicious[0]]);
    array_splice($plan, 8, 0, [$suspicious[1]]);
}

echo "Provera $base – " . ($mode === 'full' ? 'puna' : 'brza') . sprintf(', razmak %.1f s', $GLOBALS['delay'])
    . ($opt['resolve'] ? " preko {$opt['resolve']}" : '') . (!empty($GLOBALS['insecure']) ? ' (-k: sertifikat se ne proverava)' : '') . "\n";
try {
    foreach ($plan as $step) {
        $step();
    }
} catch (Blocked $e) {
    echo "BLOKIRANO (Imunify360 anti-bot) – provera prekinuta posle {$GLOBALS['requests']} zahteva; dobijena je strana provere umesto sajta ("
        . parse_url($e->getMessage(), PHP_URL_PATH) . ").\n";
    echo "Ovo nije greška sajta: sačekati (blokada je privremena) ili zamoliti hosting da ovu IP adresu stavi na whitelist.\n";
    echo "Do prekida: $passed prošlo, $failed nije prošlo.\n";
    exit($failed > 0 ? 1 : 2);
}
echo sprintf("deploycheck: %s (%d provera, %d zahteva)\n", $failed === 0 ? 'sve prošlo' : "$failed nije prošlo", $passed + $failed, $GLOBALS['requests']);
exit($failed === 0 ? 0 : 1);
