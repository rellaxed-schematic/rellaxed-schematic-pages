<?php
declare(strict_types=1);

// Provera sajta pre objave. Koristi isti kod kao sajt (app/), bez HTTP servera.
//   php tools/sitecheck.php [-q]
// Greške ruše proveru (izlazni kod 1), upozorenja ne.
//
// Greške: neispravno zaglavlje ili blok, dupla adresa, interni link ka 404/410, preusmerenje bez
//   postojećeg cilja, slika koja ne postoji, slika bez alt-a, broj H1 različit od 1, pravila izdanja
//   proizvoda (vidi ARCHITECTURE.md → Proizvodi i izdanja), „{{TODO” u sadržaju koji nije nacrt.
// Upozorenja: description nedostaje ili je van 50–160 znakova, <title> duži od 60, preskočen nivo
//   naslova, interni link ka preusmerenju ili nacrtu, slika veća od 300 KB, strana (HTML+CSS+JS)
//   veća od 100 KB.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use Core\App;
use Core\Config;
use Core\ContentError;
use Core\Page;
use Core\Redirects;

$quiet = in_array('-q', $argv, true) || in_array('--quiet', $argv, true);
$root = core_site_root();
$base = 'http://site.test';
$errors = [];
$warnings = [];
$err = function (string $where, string $msg) use (&$errors) { $errors[] = "$where: $msg"; };
$warn = function (string $where, string $msg) use (&$warnings) { $warnings[] = "$where: $msg"; };

try {
    $loaded = Config::load($root);
} catch (\Throwable $e) {
    fwrite(STDERR, "GREŠKA: podešavanja: {$e->getMessage()}\n");
    exit(1);
}
// Bez base_url i canonical_host apsolutne adrese (canonical, og:url, RSS, sitemap) dolaze iz zaglavlja Host zahteva.
if ((string) $loaded->get('base_url') === '' && (string) $loaded->get('canonical_host') === '') {
    $warn('site/config.php', 'nije podešen ni base_url ni canonical_host: apsolutne adrese zavise od zaglavlja Host zahteva');
}
// Folderi van koda (external_dirs, npr. fajlovi za preuzimanje): linkovi ka njima se ne proveravaju.
$externalDirs = array_filter(array_map(fn($d) => trim((string) $d, '/'), (array) $loaded->get('external_dirs', [])), fn($d) => $d !== '');
$isExternal = function (string $path) use ($externalDirs): bool {
    foreach ($externalDirs as $d) {
        if (str_starts_with($path, "/$d/")) {
            return true;
        }
    }
    return false;
};
// Server (bez nacrta) i pregled (sa nacrtima), oba sa istim BASE_URL-om.
$prod = new App($root, $loaded->with(['show_drafts' => '0', 'base_url' => $base, 'env' => 'dev']));
$draft = new App($root, $loaded->with(['show_drafts' => '1', 'base_url' => $base, 'env' => 'dev']));

$prod->respond('GET', '/');
try {
    $pages = $prod->content()->all();
} catch (ContentError $e) {
    $err('sadržaj', $e->getMessage());
    report($errors, $warnings, $quiet);
}

/** Putanja iz href/src ako je interna; inače null. */
$internal = function (string $url) use ($base): ?string {
    if ($url === '' || $url[0] === '#' || preg_match('#^(mailto|tel|data|javascript):#i', $url)) {
        return null;
    }
    if (str_starts_with($url, $base)) {
        $url = substr($url, strlen($base)) ?: '/';
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $url)) {
        return null;
    }
    return $url;
};

$statusCache = [];
/** Konačni status interne adrese na serveru (prati do 5 preusmerenja). */
$resolve = function (string $url, ?App $with = null) use ($prod, &$statusCache): array {
    $with ??= $prod;
    $key = spl_object_id($with) . $url;
    if (isset($statusCache[$key])) {
        return $statusCache[$key];
    }
    $chain = [];
    $current = $url;
    for ($i = 0; $i < 6; $i++) {
        $r = $with->respond('GET', $current);
        $chain[] = $r->status;
        if (in_array($r->status, [301, 302, 307, 308], true)) {
            $loc = (string) $r->header('Location');
            $current = (string) (parse_url($loc, PHP_URL_PATH) ?? '/') . ((string) parse_url($loc, PHP_URL_QUERY) !== '' ? '?' . parse_url($loc, PHP_URL_QUERY) : '');
            continue;
        }
        return $statusCache[$key] = ['status' => $r->status, 'redirected' => count($chain) > 1, 'final' => $current, 'size' => $r->file !== null ? (int) filesize($r->file) : strlen($r->body)];
    }
    return $statusCache[$key] = ['status' => 0, 'redirected' => true, 'final' => $current, 'size' => 0];
};

/** Da li je putanja nacrt (postoji u sadržaju, ali se na serveru ne vidi). */
$isDraftTarget = function (string $path) use ($pages, $prod): bool {
    $path = (string) parse_url($path, PHP_URL_PATH);
    $p = $pages[$path] ?? null;
    return $p !== null && !$prod->content()->isVisible($p);
};

// --- Strane i spiskovi ---
$targets = [];
foreach ($pages as $url => $page) {
    $targets[$url] = $page;
}
$targets['/blog/'] = null;
foreach ($prod->content()->tags((string) $loaded->get('default_lang')) as $slug => $_) {
    $targets["/tags/$slug/"] = null;
}

foreach ($targets as $url => $page) {
    $where = $page instanceof Page ? $page->file : $url;
    $app = ($page instanceof Page && !$prod->content()->isVisible($page)) ? $draft : $prod;
    $r = $app->respond('GET', $url);
    if ($r->status !== 200) {
        if ($r->status === 500) {
            $err($where, 'strana se ne prikazuje: ' . trim(strip_tags(html_entity_decode($r->body))));
        } elseif ($page instanceof Page) {
            $err($where, "strana vraća {$r->status}");
        }
        continue;
    }
    $html = $r->body;
    $scan = html_scan($html);

    // Naslovi
    $h1 = count(html_tags($scan['all'], 'h1'));
    if ($h1 !== 1) {
        $err($where, "broj H1 je $h1 (mora tačno 1)");
    }
    $prev = 1;
    preg_match_all('#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is', $scan['main'], $hm, PREG_SET_ORDER);
    foreach ($hm as $h) {
        $lvl = (int) $h[1];
        if ($lvl > $prev + 1) {
            $warn($where, "preskočen nivo naslova: h$prev → h$lvl („" . html_text($h[2]) . '”)');
        }
        $prev = $lvl;
    }

    // Naslov i opis (samo za strane koje se indeksiraju)
    $indexable = $page instanceof Page ? $prod->content()->isIndexable($page) : true;
    $title = preg_match('#<title\b[^>]*>(.*?)</title\s*>#is', $scan['all'], $tm) ? html_text($tm[1]) : '';
    if ($indexable && Core\Utf8::length($title) > 60) {
        $warn($where, '<title> ima ' . Core\Utf8::length($title) . ' znakova (preporuka ≤ 60)');
    }
    // Više jezika: translation_key bez para (nema prevoda ni na jednom drugom jeziku) – prekidač vodi na početnu, hreflang ga nema.
    if ($page instanceof Page && $indexable && count($prod->config()->languages()) > 1 && isset($page->meta['translation_key'])
        && $prod->content()->translations($page) === []) {
        $warn($where, 'translation_key `' . $page->meta['translation_key'] . '` nema par na drugom jeziku');
    }
    if ($page instanceof Page && $indexable) {
        $desc = (string) ($page->meta['description'] ?? '');
        if ($desc === '') {
            $warn($where, 'nema description');
        } elseif (Core\Utf8::length($desc) < 50 || Core\Utf8::length($desc) > 160) {
            $warn($where, 'description ima ' . Core\Utf8::length($desc) . ' znakova (preporuka 50–160)');
        }
    }

    // Slike u sadržaju
    foreach (html_tags($scan['main'], 'img') as $img) {
        $src = $img['src'] ?? '';
        $hidden = ($img['aria-hidden'] ?? '') === 'true' || ($img['role'] ?? '') === 'presentation';
        if (!$hidden && trim($img['alt'] ?? '') === '') {
            $err($where, "slika bez alt-a: $src");
        }
        $path = $internal($src);
        if ($path === null) {
            continue;
        }
        $res = $app === $prod ? $resolve($path) : ['status' => $draft->respond('GET', $path)->status, 'size' => 0];
        if ($res['status'] !== 200) {
            $err($where, "slika ne postoji: $src");
        } elseif (($res['size'] ?? 0) > 300 * 1024) {
            $warn($where, "slika veća od 300 KB: $src (" . round($res['size'] / 1024) . ' KB)');
        }
    }
    // Pozadinske slike blokova (style="background-image:url(…)")
    if (preg_match_all("#url\\('([^']+)'\\)#", $html, $m)) {
        foreach (array_unique($m[1]) as $src) {
            $path = $internal(html_entity_decode($src));
            if ($path !== null && $resolve($path)['status'] !== 200) {
                $err($where, "pozadinska slika ne postoji: $src");
            }
        }
    }

    // Linkovi
    foreach (html_tags($scan['all'], 'a') as $a) {
        if (!isset($a['href'])) {
            continue;
        }
        $path = $internal($a['href']);
        // Link strane na samu sebe (npr. trenutni jezik u prekidaču na nacrtu ili zakazanom članku) se ne proverava.
        if ($path === null || $isExternal($path) || $path === $url) {
            continue;
        }
        $res = $resolve($path);
        if ($res['status'] === 200) {
            if ($res['redirected']) {
                $warn($where, "link ka preusmerenju: $path → {$res['final']}");
            }
        } elseif ($isDraftTarget($res['final'])) {
            $warn($where, "link ka nacrtu (na serveru 404): $path");
        } elseif ($app === $draft && $resolve($path, $draft)['status'] === 200) {
            $warn($where, "link postoji samo dok su nacrti vidljivi: $path");
        } else {
            $err($where, "interni link ka {$res['status']}: $path");
        }
    }

    // Težina strane: HTML + CSS + JS (bez slika)
    $weight = strlen($html);
    $assetUrls = [];
    foreach (html_tags($scan['all'], 'link') as $l) {
        if (($l['rel'] ?? '') === 'stylesheet' && isset($l['href'])) {
            $assetUrls[] = $l['href'];
        }
    }
    foreach (html_tags($scan['all'], 'script') as $sc) {
        if (isset($sc['src'])) {
            $assetUrls[] = $sc['src'];
        }
    }
    foreach ($assetUrls as $assetUrl) {
        $path = $internal($assetUrl);
        if ($path !== null) {
            $weight += $resolve($path)['size'];
        }
    }
    if ($weight > 100 * 1024) {
        $warn($where, 'strana (HTML+CSS+JS) ima ' . round($weight / 1024) . ' KB (preporuka ≤ 100 KB)');
    }
}

// --- Nedovršen tekst: {{TODO bilo gde u fajlu koji nije nacrt (published, unlisted, zakazan) ---
foreach ($pages as $page) {
    if ($page->status() === 'draft') {
        continue;
    }
    $raw = (string) @file_get_contents($root . '/' . $page->file);
    if (str_contains($raw, '{{TODO')) {
        $line = substr_count(substr($raw, 0, (int) strpos($raw, '{{TODO')), "\n") + 1;
        $err($page->file . ':' . $line, 'sadrži {{TODO (dozvoljeno samo u nacrtu)');
    }
}

// --- Preusmerenja ---
try {
    $rules = (new Redirects($root . '/site/redirects.txt'))->rules();
} catch (ContentError $e) {
    $err('site/redirects.txt', $e->getMessage());
    $rules = [];
}
foreach ($rules as $rule) {
    if ($rule['code'] === 410 || preg_match('#^https?://#', $rule['to'])) {
        continue;
    }
    $res = $resolve($rule['to']);
    $where = 'site/redirects.txt:' . $rule['line'];
    if ($res['status'] === 200) {
        continue;
    }
    if ($isDraftTarget($res['final'])) {
        $warn($where, "{$rule['from']} → {$rule['to']}: cilj je nacrt (na serveru 404)");
    } else {
        $err($where, "{$rule['from']} → {$rule['to']}: cilj ne postoji ({$res['status']})");
    }
}

// --- Proizvodi i dokumentacija (izdanja) ---
$docsRoot = $root . '/content/docs';
$products = array_filter($pages, fn(Page $p) => $p->type === 'product');
$bySlug = [];
foreach ($products as $p) {
    $bySlug[basename($p->file, '.md')] = $p;
}
foreach ($bySlug as $slug => $p) {
    $releaseFile = "$docsRoot/$slug/.release";
    $tag = is_file($releaseFile) ? trim((string) file_get_contents($releaseFile)) : null;
    if ($p->status() === 'published') {
        if (empty($p->meta['release'])) {
            $err($p->file, 'objavljen proizvod nema `release`');
        } elseif ($tag === null) {
            $err($p->file, "objavljen proizvod nema dokumentaciju za release {$p->meta['release']} (content/docs/$slug/.release)");
        } elseif ($tag !== 'v' . $p->meta['release']) {
            $err($p->file, "release {$p->meta['release']} se ne poklapa sa tagom dokumentacije $tag");
        }
    }
    if ($p->status() === 'unlisted' && $tag !== null) {
        $err($p->file, "proizvod je unlisted, a ima objavljenu dokumentaciju ($tag)");
    }
}
foreach (glob("$docsRoot/*/.release") ?: [] as $releaseFile) {
    $slug = basename(dirname($releaseFile));
    if (!isset($bySlug[$slug]) || $bySlug[$slug]->status() !== 'published') {
        $err("content/docs/$slug", 'objavljena dokumentacija bez objavljene strane proizvoda');
    }
}

report($errors, $warnings, $quiet);

/**
 * HTML koji generiše sajt, bez DOM ekstenzije: komentari, <script>/<style> sadržaj i <pre> blokovi se
 * uklanjaju pre traženja oznaka (atributi <script src> ostaju). Vraća ceo dokument i deo <main>.
 * @return array{all: string, main: string}
 */
function html_scan(string $html): array
{
    $html = (string) preg_replace('#<!--.*?-->#s', '', $html);
    $html = (string) preg_replace('#(<(script|style)\b[^>]*>).*?(</\2\s*>)#is', '$1$3', $html);
    $html = (string) preg_replace('#(<pre\b[^>]*>).*?(</pre\s*>)#is', '$1$2', $html);
    $main = preg_match('#<main\b[^>]*>(.*)</main\s*>#is', $html, $m) ? $m[1] : '';
    return ['all' => $html, 'main' => $main];
}

/** Sve oznake datog imena sa atributima (imena malim slovima, vrednosti dekodirane). @return list<array<string, string>> */
function html_tags(string $html, string $name): array
{
    $out = [];
    preg_match_all('#<' . $name . '(?=[\s/>])((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#i', $html, $m);
    foreach ($m[1] as $attrs) {
        $a = [];
        preg_match_all('#([^\s=/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+)))?#', $attrs, $am, PREG_SET_ORDER);
        foreach ($am as $x) {
            $key = strtolower($x[1]);
            if (!isset($a[$key])) {
                $a[$key] = html_entity_decode(($x[2] ?? '') . ($x[3] ?? '') . ($x[4] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        $out[] = $a;
    }
    return $out;
}

/** Tekst bez oznaka, sa dekodiranim entitetima i sabijenim razmacima. */
function html_text(string $html): string
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

function report(array $errors, array $warnings, bool $quiet): never
{
    $errors = array_values(array_unique($errors));
    $warnings = array_values(array_unique($warnings));
    foreach ($errors as $e) {
        fwrite(STDERR, "GREŠKA      $e\n");
    }
    if (!$quiet) {
        foreach ($warnings as $w) {
            echo "upozorenje  $w\n";
        }
    }
    echo sprintf("sitecheck: %d grešaka, %d upozorenja\n", count($errors), count($warnings));
    exit($errors ? 1 : 0);
}
