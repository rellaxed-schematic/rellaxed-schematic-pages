<?php
declare(strict_types=1);

const CORE_PROJECT_NAME = 'Rellaxed Schematic Pages';

// Testovi jezgra, bez spoljnih biblioteka. Rade nad privremenim sajtom (fikstura u sys temp folderu).
// Kad je jezgro u repou sajta (engine/), deo testova radi i nad pravim sadržajem sajta, a na kraju se
// učitavaju testovi samog sajta iz <sajt>/tests/site.php (ako postoji; koriste check()).
//   php tools/test.php            (u repou sajta: php engine/tools/test.php)

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use Core\App;
use Core\ClientIp;
use Core\Config;
use Core\ContentError;
use Core\FrontMatter;

$passed = 0;
$failed = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
    } else {
        $failed[] = $name . ($detail !== '' ? " ($detail)" : '');
    }
}
function throws(callable $fn, string $contains = ''): bool
{
    try {
        $fn();
    } catch (ContentError $e) {
        return $contains === '' || str_contains($e->getMessage(), $contains);
    }
    return false;
}
/** RFC 2047 dekodiranje zaglavlja (=?utf-8?Q?…?= / =?utf-8?B?…?=) bez mbstring-a/iconv-a; samo UTF-8. */
function decode_header(string $value): string
{
    $value = (string) preg_replace('/\?=\s+=\?/', '?==?', preg_replace('/\r?\n[ \t]+/', ' ', $value));
    // Završno = može da nedostaje: test čita poruku posle QP dekodiranja celog fajla (=\r\n = soft break).
    return trim((string) preg_replace_callback('/=\?utf-8\?([QB])\?([^?]*)\?=?/i', fn($m) => strtoupper($m[1]) === 'B'
        ? (string) base64_decode($m[2]) : quoted_printable_decode(str_replace('_', ' ', $m[2])), $value));
}

// ---------------------------------------------------------------- UTF-8 bez mbstring-a
$utf = 'Ćao, đače! Привет мир 👋🏽 naïve';
check('utf8: dužina (latinica sa kvačicama, ćirilica, emoji)', Core\Utf8::length($utf) === 30, (string) Core\Utf8::length($utf));
check('utf8: isecanje ne seče znak na pola', Core\Utf8::substr($utf, 0, 6) === 'Ćao, đ' && Core\Utf8::substr($utf, 11, 6) === 'Привет');
check('utf8: isecanje kroz emoji', Core\Utf8::substr($utf, 22, 2) === '👋🏽' && preg_match('//u', Core\Utf8::substr($utf, 0, 23)) === 1);
check('utf8: od sredine do kraja', Core\Utf8::substr($utf, 25) === 'naïve');
check('utf8: kraće od granice ostaje isto', Core\Utf8::substr('ž', 0, 5) === 'ž' && Core\Utf8::length('') === 0);
check('utf8: neispravan UTF-8 se popravlja (U+FFFD)', Core\Utf8::substr("ab\xC3", 0, 10) === "ab\u{FFFD}" && Core\Utf8::length("a\xFF") === 2);
if (function_exists('mb_substr')) {
    foreach ([[0, 6], [11, 6], [20, 4], [3, null], [30, 5]] as [$st, $ln]) {
        check("utf8: isto kao mb_substr($st, " . var_export($ln, true) . ')', Core\Utf8::substr($utf, $st, $ln) === mb_substr($utf, $st, $ln));  // ext-optional: mbstring
    }
    check('utf8: isto kao mb_strlen', Core\Utf8::length($utf) === mb_strlen($utf));  // ext-optional: mbstring
}
check('forma: oneLine skraćuje po znakovima', Core\Forms::oneLine("Đorđe\nПетровић 👋", 9) === 'Đorđe Пет');
check('log: UTF-8 se ne seče na pola', preg_match('//u', App::logSafe(str_repeat('ж', 400))) === 1 && Core\Utf8::length(App::logSafe(str_repeat('ж', 400))) === 300);

// ---------------------------------------------------------------- čitač zaglavlja
[$meta, $body] = FrontMatter::parse("---\ntitle: \"A: B\"\ndate: 2026-01-02\ntags: [one, \"two\"]\nstatus: published\n---\nBody\n", 't.md');
check('zaglavlje: tekst sa navodnicima', $meta['title'] === 'A: B');
check('zaglavlje: datum', $meta['date'] === '2026-01-02');
check('zaglavlje: lista', $meta['tags'] === ['one', 'two']);
check('zaglavlje: telo', $body === "Body\n");
check('zaglavlje: nepoznato polje = greška', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: draft\nauthor: me\n---\n", 't.md'), 'unknown field'));
check('zaglavlje: dupli ključ', throws(fn() => FrontMatter::parse("---\ntitle: X\ntitle: Y\nstatus: draft\n---\n", 't.md'), 'duplicate'));
check('zaglavlje: loš datum', throws(fn() => FrontMatter::parse("---\ntitle: X\ndate: 2.1.2026\nstatus: draft\n---\n", 't.md'), 'date'));
check('zaglavlje: status je obavezan', throws(fn() => FrontMatter::parse("---\ntitle: X\n---\n", 't.md'), 'status'));
check('zaglavlje: status soon ne postoji', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: soon\n---\n", 't.md'), 'unknown status'));
check('zaglavlje: lista gde ne treba', throws(fn() => FrontMatter::parse("---\ntitle: [X]\nstatus: draft\n---\n", 't.md'), 'must not be a list'));
check('zaglavlje: template', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: draft\ntemplate: wide\n---\n", 't.md'), 'template'));
check('zaglavlje: noindex true/false', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: draft\nnoindex: yes\n---\n", 't.md'), 'noindex'));
check('zaglavlje: release samo za proizvode', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: draft\nrelease: 1.0.0\n---\n", 't.md'), 'unknown field'));
check('zaglavlje: release X.Y.Z', throws(fn() => FrontMatter::parse("---\ntitle: X\nstatus: draft\nrelease: 1.0\n---\n", 't.md', true), 'release'));

// ---------------------------------------------------------------- fikstura sajta
require_once __DIR__ . '/lib/TempDir.php';
$root = SiteTools\TempDir::create('test');
// Fikstura se briše na kraju samo preko ove konstante i samo preko TempDir::remove (realpath pod sys temp-om).
define('TEST_FIXTURE_ROOT', $root);
$files = [
    'site/config.php' => "<?php return ['name' => 'Test Site', 'base_url' => 'https://example.test', 'timezone' => 'UTC',\n"
        . "'languages' => ['en' => ['prefix' => '', 'locale' => 'en', 'label' => 'English'], 'sr' => ['prefix' => '/sr', 'locale' => 'sr-Latn', 'label' => 'Srpski',\n"
        . "  'menus' => ['main' => [['label' => 'Početna', 'url' => '/sr/'], ['label' => 'O nama', 'url' => '/sr/about/']]], 'header_cta' => ['label' => 'Ponuda', 'url' => '/sr/kontakt/'],\n"
        . "  'footer' => ['company' => ['title' => 'Firma', 'lines' => []]], 'privacy_url' => '/sr/privatnost/',\n"
        . "  'strings' => ['form_required' => 'Obavezno polje.', 'form_subject' => 'Upit: {name}', 'form_sent' => 'Hvala, poruka je poslata.', 'not_found_title' => 'Strana ne postoji', 'date_format' => 'j. n. Y.', 'lang_switch' => 'Jezik']]],\n"
        . "'menus' => ['main' => [['label' => 'Home', 'url' => '/'], ['label' => 'About', 'url' => '/about/'], ['label' => 'Blog', 'url' => '/blog/']]], 'header_cta' => ['label' => 'Quote', 'url' => '/kontakt/'], 'footer' => ['company' => ['title' => 'Company', 'lines' => []]],\n"
        . "'organization' => ['name' => 'Test Org', 'legal_name' => 'Test Org DOO', 'founding_date' => '2006-07-12', 'knows_about' => ['Embedded systems', ' ', 'Networking']], 'blog' => ['per_page' => 2, 'tag_min_index' => 3]];",
    'site/redirects.txt' => "/old/ /about/\n/gone/ - 410\n/wp-admin* - 410\n*/feed/ - 410\n/?p=5 /about/\n/?p=* - 410\n/temp/ /about/ 302\n",
    'theme/assets/css/site.css' => 'body{}',
    'content/pages/en/home.md' => "---\ntitle: Home\nstatus: published\n---\n# Home\n",
    'content/pages/en/about.md' => "---\ntitle: About\ndescription: About page\ntranslation_key: about\naliases: [/about-us/]\nstatus: published\n---\n# About\n",
    'content/pages/sr/home.md' => "---\ntitle: Početna\nstatus: published\n---\n# Početna\n",
    'content/pages/sr/about.md' => "---\ntitle: O nama\ntranslation_key: about\nstatus: published\n---\n# O nama\n",
    'content/pages/en/secret.md' => "---\ntitle: Secret\nstatus: draft\n---\n# Secret\n",
    'content/pages/en/hidden.md' => "---\ntitle: Hidden\nstatus: unlisted\n---\n# Hidden\n",
    'content/pages/en/quiet.md' => "---\ntitle: Quiet\nnoindex: true\nstatus: published\n---\n# Quiet\n",
    'content/pages/en/vesti.md' => "---\ntitle: Vesti\nstatus: published\n---\n# Vesti\n\n::: posts count=2 eyebrow=Blog\n## Latest articles\n:::\n",
    'content/blog/first/index.md' => "---\ntitle: First\ndate: 2026-01-01\ndescription: First post summary.\nimage: chip.png\ntags: [C, Linux]\nstatus: published\n---\nText ![chip](chip.png) and [about](/about/) and [anchor](#part).\n\n<script>alert(1)</script><a href=\"/x/\" onclick=\"steal()\">x</a>\n",
    'content/blog/first/linkedin.md' => "<!-- beleška -->\n\n## Firma\n\nCompany text.\n\n## Lični komentar\n\nMy comment (@Test Org).\n",
    'content/pages/sr/kontakt.md' => "---\ntitle: Kontakt\ntranslation_key: kontakt-sr\nstatus: published\n---\n# Kontakt\n\n::: form submit=Pošalji\n## Pišite nam\n\n- Ime* | text | first_name | half\n- E-pošta* | email | email | half\n- Poruka* | textarea | message\n:::\n",
    'content/pages/sr/clanci.md' => "---\ntitle: Članci\nstatus: published\n---\n# Članci\n\n::: posts count=2 lang=en\n## Najnoviji članci (na engleskom)\n:::\n",
    'content/blog/second/index.md' => "---\ntitle: Second\ndate: 2026-02-01\ntags: [Linux]\nstatus: published\n---\nText\n",
    'content/blog/third/index.md' => "---\ntitle: Third\ndate: 2026-03-01\nstatus: published\n---\nText\n",
    'content/blog/future/index.md' => "---\ntitle: Future\ndate: 2026-12-31\nstatus: published\n---\nText\n",
    'content/blog/_wip/index.md' => "---\ntitle: Work in progress\ndate: 2026-01-15\nstatus: draft\n---\nText\n",
    'content/pages/en/kontakt.md' => "---\ntitle: Kontakt\nstatus: published\n---\n# Kontakt\n\n::: form submit=Send\n## Write to us\n\n- First Name* | text | first_name | half\n- Last Name* | text | last_name | half\n- Email* | email | email | half\n- Phone | tel | phone | half\n- Topic | select | topic | half | RF Design / IoT / Other\n- Message* | textarea | message\n:::\n",
    'content/pages/en/landing.md' => "---\ntitle: Landing\ntemplate: landing\nstatus: published\n---\n# Landing\n\n::: form source=landing-x\n- Email* | email | email\n:::\n",
];
foreach ($files as $rel => $data) {
    $path = "$root/$rel";
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    file_put_contents($path, $data);
}
// 1x1 PNG uz članak
file_put_contents("$root/content/blog/first/chip.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

$cfg = Config::load($root)->with(['today' => '2026-06-01']);
$app = new App($root, $cfg);
$drafts = new App($root, $cfg->with(['show_drafts' => '1']));
$get = fn(App $a, string $uri) => $a->respond('GET', $uri);

// ---------------------------------------------------------------- ruter
check('ruter: naslovna 200', $get($app, '/')->status === 200);
$r = $get($app, '/about');
check('ruter: bez kose crte → 301', $r->status === 301 && $r->header('Location') === '/about/');
$r = $get($app, '/About/');
check('ruter: velika slova → 301', $r->status === 301 && $r->header('Location') === '/about/');
$r = $get($app, '//about//');
check('ruter: duple kose crte → 301', $r->status === 301 && $r->header('Location') === '/about/');
$r = $get($app, '/about-us/');
check('ruter: alias → 301', $r->status === 301 && $r->header('Location') === '/about/');
check('ruter: nepostojeća → 404', $get($app, '/nope/')->status === 404);
check('ruter: POST → 405', $app->respond('POST', '/')->status === 405);
check('ruter: fajl uz članak', $get($app, '/blog/first/chip.png')->status === 200);
check('ruter: index.md uz članak se ne služi', $get($app, '/blog/first/index.md')->status !== 200);
foreach (['/assets/', '/assets/css/', '/assets/img/', '/assets/fonts/'] as $dir) {
    $r = $get($app, $dir);
    check("ruter: folder $dir se ne lista", in_array($r->status, [403, 404], true) && !str_contains($r->body, 'Index of'));
}

// Segment koji počinje tačkom: 404 odmah, bez dodavanja kose crte i bez ikakvog preusmerenja.
foreach (['/.git/config', '/.git/config/', '/.git', '/.env', '/.htaccess', '/blog/.hidden/', '/a/.b/c', '//.git/config', '/.GIT/Config', '/%2egit/config'] as $dot) {
    $r = $get($app, $dot);
    check("ruter: $dot → 404 bez preusmerenja", $r->status === 404 && $r->header('Location') === null, $r->status . ' ' . $r->header('Location'));
}
// Apache ErrorDocument (cPanel): posle 404/403 iz .htaccess index.php dobija originalnu adresu.
$r = $app->respond('GET', '/private/app', ['REDIRECT_STATUS' => '404']);
check('ruter: ErrorDocument 404 → 404 bez preusmerenja (i za adresu bez kose crte)', $r->status === 404 && $r->header('Location') === null);
$r = $app->respond('GET', '/About', ['REDIRECT_STATUS' => '403']);
check('ruter: ErrorDocument 403 → 403 bez preusmerenja', $r->status === 403 && $r->header('Location') === null);
check('ruter: REDIRECT_STATUS=200 (običan rewrite) radi normalno', $app->respond('GET', '/about', ['REDIRECT_STATUS' => '200'])->status === 301);

// ---------------------------------------------------------------- preusmerenja
$r = $get($app, '/old/');
check('preusmerenje: tačno', $r->status === 301 && $r->header('Location') === '/about/');
check('preusmerenje: 410', $get($app, '/gone/')->status === 410);
check('preusmerenje: džoker na kraju', $get($app, '/wp-admin/options.php')->status === 410);
check('preusmerenje: džoker na početku', $get($app, '/some/post/feed/')->status === 410);
$r = $get($app, '/?p=5');
check('preusmerenje: upit sa vrednošću', $r->status === 301 && $r->header('Location') === '/about/');
check('preusmerenje: upit sa džokerom', $get($app, '/?p=77')->status === 410);
check('preusmerenje: naslovna bez upita nije pogođena', $get($app, '/')->status === 200);
check('preusmerenje: 302', $get($app, '/temp/')->status === 302);

// ---------------------------------------------------------------- statusi
check('status: nacrt → 404 na serveru', $get($app, '/secret/')->status === 404);
check('status: nacrt vidljiv sa SHOW_DRAFTS', $get($drafts, '/secret/')->status === 200);
check('status: nacrt ima traku DRAFT', str_contains($get($drafts, '/secret/')->body, 'draft-banner'));
$r = $get($app, '/hidden/');
check('status: unlisted se otvara', $r->status === 200);
check('status: unlisted ima noindex', str_contains($r->body, 'name="robots" content="noindex"') && $r->header('X-Robots-Tag') === 'noindex');
check('status: noindex: true', str_contains($get($app, '/quiet/')->body, 'content="noindex"'));
check('status: nacrt članka → 404', $get($app, '/blog/wip/')->status === 404);

// ---------------------------------------------------------------- blog, zakazana objava, feed, sitemap
$blog = $get($app, '/blog/')->body;
check('blog: lista ima članke (po 2 na strani)', str_contains($blog, 'Third') && str_contains($blog, 'Second') && !str_contains($blog, '>First<'));
check('blog: strana 2', str_contains($get($app, '/blog/page/2/')->body, 'First'));
check('blog: strana 2 je noindex,follow', str_contains($get($app, '/blog/page/2/')->body, 'noindex,follow'));
$r = $get($app, '/blog/page/1/');
check('blog: /page/1/ → 301 /blog/', $r->status === 301 && $r->header('Location') === '/blog/');
check('blog: preko poslednje strane → 404', $get($app, '/blog/page/9/')->status === 404);
check('zakazano: budući članak → 404', $get($app, '/blog/future/')->status === 404);
check('zakazano: nije u listi', !str_contains($blog . $get($app, '/blog/page/2/')->body, 'Future'));
$feed = $get($app, '/feed.xml')->body;
$sitemap = $get($app, '/sitemap.xml')->body;
check('zakazano: nije u RSS-u', !str_contains($feed, 'Future') && str_contains($feed, 'Third'));
check('zakazano: nije u sitemap-u', !str_contains($sitemap, '/blog/future/') && str_contains($sitemap, '/blog/third/'));
check('nacrt: nije u RSS-u ni sitemap-u', !str_contains($feed . $sitemap, 'wip') && !str_contains($feed . $sitemap, 'Work in progress'));
check('sitemap: bez nacrta, unlisted i noindex', !str_contains($sitemap, '/secret/') && !str_contains($sitemap, '/hidden/') && !str_contains($sitemap, '/quiet/'));
check('sitemap: lastmod', str_contains($sitemap, '<lastmod>2026-03-01</lastmod>'));
$later = new App($root, $cfg->with(['today' => '2027-01-01']));
check('zakazano: posle datuma je vidljivo', $get($later, '/blog/future/')->status === 200 && str_contains($get($later, '/feed.xml')->body, 'Future'));
check('oznake: strana oznake', $get($app, '/tags/linux/')->status === 200);
check('oznake: manje od 3 članka → noindex', str_contains($get($app, '/tags/linux/')->body, 'noindex,follow'));
check('oznake: nepostojeća → 404', $get($app, '/tags/nope/')->status === 404);
// ---------------------------------------------------------------- RSS: puni sadržaj, apsolutni URL-ovi, kanal
$rssApp = new App($root, $cfg->with(['author' => ['name' => 'Ana Autor', 'url' => '/about/'], 'logo' => ['src' => 'img/logo.png', 'alt' => 'L']]));
$rss = $get($rssApp, '/feed.xml')->body;
check('rss: imenski prostori content, dc, atom', str_contains($rss, 'xmlns:content="http://purl.org/rss/1.0/modules/content/"') && str_contains($rss, 'xmlns:dc="http://purl.org/dc/elements/1.1/"') && str_contains($rss, 'xmlns:atom="http://www.w3.org/2005/Atom"'));
check('rss: kanal – lastBuildDate, image (logo), atom:link self', (bool) preg_match('#<lastBuildDate>[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} [+-]\d{4}</lastBuildDate>#', $rss)
    && str_contains($rss, '<image><url>https://example.test/assets/img/logo.png</url>') && str_contains($rss, '<atom:link href="https://example.test/feed.xml" rel="self"'));
preg_match('#<item><title>First</title>.*?</item>#s', $rss, $fi);
$fi = $fi[0] ?? '';
check('rss: stavka – link, guid, pubDate RFC 822, dc:creator, kategorije, opis', str_contains($fi, '<link>https://example.test/blog/first/</link>') && str_contains($fi, '<guid isPermaLink="true">https://example.test/blog/first/</guid>')
    && str_contains($fi, '<pubDate>Thu, 01 Jan 2026 00:00:00 +0000</pubDate>') && str_contains($fi, '<dc:creator>Ana Autor</dc:creator>')
    && str_contains($fi, '<category>C</category><category>Linux</category>') && str_contains($fi, '<description>First post summary.</description>'));
check('rss: content:encoded – ceo HTML u CDATA, apsolutni URL-ovi (slika, link, sidro)', str_contains($fi, '<content:encoded><![CDATA[') && str_contains($fi, 'src="https://example.test/blog/first/chip.png"')
    && str_contains($fi, 'href="https://example.test/about/"') && str_contains($fi, 'href="https://example.test/blog/first/#part"') && !preg_match('#(src|href)="/#', $fi));
check('rss: content:encoded bez skripti i on*-atributa', !str_contains($fi, '<script') && !str_contains($fi, 'alert(1)') && !str_contains($fi, 'onclick') && str_contains($fi, 'href="https://example.test/x/"'));
check('rss: enclosure za sliku članka (URL, veličina, tip)', str_contains($fi, '<enclosure url="https://example.test/blog/first/chip.png" length="' . filesize("$root/content/blog/first/chip.png") . '" type="image/png"/>'));
check('rss: zakazani i nacrt nisu u feed-u (i sa punim sadržajem)', !str_contains($rss, 'Future') && !str_contains($rss, 'Work in progress') && substr_count($rss, '<item>') === 3);
if (function_exists('simplexml_load_string')) { // ext-optional: SimpleXML
    libxml_use_internal_errors(true); // ext-optional: libxml
    check('rss: ispravan XML', simplexml_load_string($rss) !== false); // ext-optional: SimpleXML
}
// Blog (feed, autodiscovery, RSS ikonica, link na /blog/) samo kad sajt ima blog.
$aboutHtml = $get($rssApp, '/about/')->body;
check('blog: autodiscovery i RSS ikonica u podnožju kad ima članaka', str_contains($aboutHtml, '<link rel="alternate" type="application/rss+xml"')
    && (bool) preg_match('#<a class="social__rss" href="/feed.xml" aria-label="RSS feed" title="Subscribe via RSS">#', $aboutHtml));
check('blog: /blog/ ima link „Subscribe via RSS”', (bool) preg_match('#class="post-list__rss"><a href="/feed.xml">.*Subscribe via RSS</a>#', $get($rssApp, '/blog/')->body));
$noBlog = SiteTools\TempDir::create('noblog');
@mkdir("$noBlog/site", 0700, true);
@mkdir("$noBlog/content/pages/en", 0700, true);
file_put_contents("$noBlog/site/config.php", "<?php return ['name' => 'No Blog', 'base_url' => 'https://nb.test', 'footer' => ['social' => [['icon' => 'linkedin', 'label' => 'LinkedIn', 'url' => 'https://example.org/x']]]];");
file_put_contents("$noBlog/content/pages/en/home.md", "---\ntitle: Home\nstatus: published\n---\nHello\n");
$nb = new App($noBlog, Config::load($noBlog));
$nbHome = $nb->respond('GET', '/')->body;
check('bez bloga: /feed.xml → 404, bez autodiscovery i bez RSS ikonice (LinkedIn ostaje)', $nb->respond('GET', '/feed.xml')->status === 404
    && !str_contains($nbHome, 'application/rss+xml') && !str_contains($nbHome, 'social__rss') && str_contains($nbHome, 'aria-label="LinkedIn"'));
$nbOn = new App($noBlog, Config::load($noBlog)->with(['blog' => ['enabled' => true]]));
check('blog.enabled bez članaka: /feed.xml 200 (prazan kanal), autodiscovery i ikonica', $nbOn->respond('GET', '/feed.xml')->status === 200
    && str_contains($nbOn->respond('GET', '/')->body, 'social__rss') && str_contains($nbOn->respond('GET', '/')->body, 'application/rss+xml'));
check('bez bloga: /blog/ → 404; uz blog.enabled prazan spisak 200', $nb->respond('GET', '/blog/')->status === 404 && $nbOn->respond('GET', '/blog/')->status === 200);
// bez base_url i canonical_host: sitecheck upozorava (apsolutne adrese iz zaglavlja Host)
$noBase = SiteTools\TempDir::create('nobase');
foreach (['site/config.php' => "<?php return ['name' => 'No Base'];", 'theme/assets/css/site.css' => 'body{}', 'content/pages/en/home.md' => "---\ntitle: Home\ndescription: A home page with enough text for the description length check.\nstatus: published\n---\n# Home\n"] as $rel => $data) {
    @mkdir(dirname("$noBase/$rel"), 0777, true);
    file_put_contents("$noBase/$rel", $data);
}
$scNb = []; exec('SITE_ROOT=' . escapeshellarg($noBase) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/sitecheck.php') . ' 2>&1', $scNb);
check('sitecheck: upozorenje kad nema ni base_url ni canonical_host', (bool) preg_grep('/nije podešen ni base_url ni canonical_host/', $scNb), implode(' | ', array_slice($scNb, -2)));
SiteTools\TempDir::remove($noBase);
SiteTools\TempDir::remove($noBlog);
check('feed: /sr/feed.xml bez srpskih članaka → 404', $get($app, '/sr/feed.xml')->status === 404);
check('robots.txt: link ka sitemap-u', str_contains($get($app, '/robots.txt')->body, 'Sitemap: https://example.test/sitemap.xml'));

// ---------------------------------------------------------------- slike (width/height, @2x, lazy)
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$imgFiles = ['/i/map.png' => $png, '/i/map@2x.png' => $png, '/i/solo.png' => $png, '/i/art.svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 90"/>', '/i/art@2x.svg' => '<svg/>'];
@mkdir("$root/imgtest", 0777, true);
foreach ($imgFiles as $p => $data) { file_put_contents("$root/imgtest" . str_replace('/', '_', $p), $data); }
$imgs = new Core\Images(fn(string $p) => is_file("$root/imgtest" . str_replace('/', '_', $p)) ? "$root/imgtest" . str_replace('/', '_', $p) : null);
$out = $imgs->process('<section>hero <img src="/i/solo.png" alt="a"></section><section><img src="/i/map.png" alt="b"><img src="/i/art.svg" alt="c"></section>');
check('slike: @2x varijanta → srcset 1x/2x', str_contains($out, 'srcset="/i/map.png 1x, /i/map@2x.png 2x"'));
check('slike: bez @2x nema srcset (i SVG ga nikad ne dobija)', substr_count($out, 'srcset=') === 1);
check('slike: width/height iz fajla i iz SVG viewBox-a', str_contains($out, 'width="1" height="1" src="/i/map.png"') && str_contains($out, 'width="160" height="90"'));
check('slike: prva slika u prvom bloku se učitava odmah, ostale lenjo', !str_contains(explode('</section>', $out)[0], 'loading=') && substr_count($out, 'loading="lazy"') === 2);
$out = $imgs->process('<section>hero bez slike</section><section><img src="/i/map.png" alt="mapa"></section>');
check('slike: prva slika ispod prvog bloka je lenja (npr. mapa na kontaktu)', str_contains($out, 'loading="lazy"'));

// ---------------------------------------------------------------- SEO
$about = $get($app, '/about/?utm_source=x&ref=y')->body;
check('canonical: bez upita', str_contains($about, '<link rel="canonical" href="https://example.test/about/">'));
check('title: šablon', str_contains($about, '<title>About – Test Site</title>'));
check('hreflang: en i sr', str_contains($about, 'hreflang="en"') && str_contains($about, 'hreflang="sr-Latn"') && str_contains($about, 'hreflang="x-default"'));
check('json-ld: Organization', str_contains($about, '"@type":"Organization"'));
check('json-ld: Organization knowsAbout (prazne stavke izostavljene)', str_contains($about, '"knowsAbout":["Embedded systems","Networking"]'));
check('json-ld: Organization legalName i foundingDate', str_contains($about, '"legalName":"Test Org DOO"') && str_contains($about, '"foundingDate":"2006-07-12"'));
check('json-ld: BreadcrumbList', str_contains($about, '"@type":"BreadcrumbList"'));
$post = $get($app, '/blog/first/')->body;
check('json-ld: BlogPosting', str_contains($post, '"@type":"BlogPosting"') && str_contains($post, '"datePublished":"2026-01-01"'));
check('og: article', str_contains($post, 'property="og:type" content="article"'));
check('slike: width/height iz fajla', (bool) preg_match('#<img width="1" height="1"[^>]*src="/blog/first/chip.png"#', $post));
check('slike: alt je sačuvan', str_contains($post, 'alt="chip"'));
check('članak: naslovna slika iz image na vrhu teksta (width/height, alt="" + aria-hidden, bez lazy)', (bool) preg_match('#<div class="container prose post__body[^"]*">\s*<img width="1" height="1" class="post__cover" src="/blog/first/chip.png" alt="" aria-hidden="true">#', $post));
check('članak: bez image nema naslovne slike', !str_contains($get($app, '/blog/second/')->body, 'post__cover'));

// ---------------------------------------------------------------- stare WordPress adrese sa datumom
$dated = $get($app, '/2024/01/09/first/');
check('stara adresa /YYYY/MM/DD/<slug>/ → 301 jednim skokom na sadašnju adresu članka', $dated->status === 301 && str_ends_with((string) $dated->header('Location'), '/blog/first/'), (string) $dated->header('Location'));
check('stara adresa sa datumom: nepostojeći, zakazan ili nacrt članak → 404', $get($app, '/2024/01/09/nema-ga/')->status === 404
    && $get($app, '/2024/01/09/future/')->status === 404 && $get($app, '/2024/01/09/wip/')->status === 404 && $get($app, '/2024/1/9/first/')->status === 404);
// ---------------------------------------------------------------- najava članka (tools/announce.php, lib/Announce.php)
require_once dirname(__DIR__) . '/app/lib/Announce.php';
check('linkedin.md: ruter ga ne služi (404)', $get($app, '/blog/first/linkedin.md')->status === 404);
check('linkedin.md: nema ga u sitemap-u ni feed-u', !str_contains($get($app, '/sitemap.xml')->body, 'linkedin') && !str_contains($get($app, '/feed.xml')->body, 'linkedin'));
check('linkedin.md: nije strana (nema ga u sadržaju)', !array_filter((new Core\Content($cfg))->all(), fn($p) => str_contains($p->file, 'linkedin')));
$ac = new Core\Content($cfg);
check('najava: članci objavljeni tog dana (published, ne nacrt)', array_map(fn($p) => $p->title(), Core\Announce::posts($ac, '2026-01-01')) === ['First']
    && Core\Announce::posts($ac, '2026-01-15') === [] && count(Core\Announce::posts($ac, '2026-12-31')) === 1);
$first = Core\Announce::posts($ac, '2026-01-01')[0];
$notes = Core\Announce::notes($first);
check('najava: tekst iz linkedin.md od prvog odeljka, doslovno', $notes === "## Firma\n\nCompany text.\n\n## Lični komentar\n\nMy comment (@Test Org).\n");
$msg = Core\Announce::message($first, 'https://example.test/blog/first/', $notes, 'Napomena: oznaka.');
$sep = Core\Announce::SEPARATOR;
check('najava: naslov i telo (link, odeljci odvojeni linijom, napomena iznad drugog odeljka)', $msg['subject'] === 'Novi članak: First'
    && $msg['body'] === "https://example.test/blog/first/\n\n$sep\n\n## Firma\n\nCompany text.\n\n$sep\n\nNapomena: oznaka.\n\n## Lični komentar\n\nMy comment (@Test Org).\n");
$second = Core\Announce::posts($ac, '2026-02-01')[0];
check('najava: bez linkedin.md – link i napomena', Core\Announce::notes($second) === null
    && str_contains(Core\Announce::message($second, 'u', null)['body'], 'Tekst za LinkedIn ne postoji (content/blog/second/linkedin.md)'));
$okPage = ['status' => 200, 'body' => '<meta property="og:image" content="https://example.test/blog/first/chip.png">'];
$calls = 0; $sleeps = [];
$fetch = function (string $u) use (&$calls, $okPage): array { $calls++; return str_ends_with($u, '.png') ? ['status' => 200, 'body' => ''] : $okPage; };
check('najava: vidljiv (strana i og:image 200)', Core\Announce::check($fetch, 'https://example.test/blog/first/', 3, 60, function (int $s) use (&$sleeps) { $sleeps[] = $s; }) === null && $calls === 2 && $sleeps === []);
$calls = 0; $sleeps = [];
$err = Core\Announce::check(function (string $u) use (&$calls): array { $calls++; return ['status' => 404, 'body' => '']; }, 'https://example.test/x/', 3, 60, function (int $s) use (&$sleeps) { $sleeps[] = $s; });
check('najava: nije vidljiv – 3 pokušaja, 2 čekanja po 60 s, greška', $err === 'članak vraća 404' && $calls === 3 && $sleeps === [60, 60]);
$err = Core\Announce::check(fn(string $u) => str_ends_with($u, '.png') ? ['status' => 404, 'body' => ''] : $okPage, 'https://example.test/blog/first/', 1, 0, fn(int $s) => null);
check('najava: og:image ne postoji – greška', is_string($err) && str_contains($err, 'og:image'));
$cli = dirname(__DIR__) . '/app/cli/announce.php';
check('najava CLI: iz pregledača ništa (samo komandna linija)', str_contains((string) file_get_contents($cli), "if (PHP_SAPI !== 'cli') { exit; }"));
$runCli = function (string $args) use ($cli, $root): array {
    $out = []; $code = 0;
    exec('SITE_ROOT=' . escapeshellarg($root) . ' CANONICAL_HOST=example.test ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cli) . ' ' . $args . ' 2>&1', $out, $code);
    return [implode("\n", $out), $code];
};
[$o, $c] = $runCli('--date=2026-01-02');
check('najava CLI: dan bez članka – bez ispisa, izlaz 0 (cron ne šalje mejl)', $o === '' && $c === 0, $o);
$otherHour = ((int) (new \DateTimeImmutable('now', new \DateTimeZone((string) $cfg->get('timezone'))))->format('G') + 1) % 24;
[$o, $c] = $runCli('--date=2026-01-01 --only-at=' . $otherHour);
check('najava CLI: --only-at drugi sat – bez ispisa, izlaz 0 (članak postoji, ali se ne proverava)', $o === '' && $c === 0, $o);
[$o, $c] = $runCli('--date=2026-01-01 --dry-run --tries=1 --delay=0 --resolve=127.0.0.1');
check('najava CLI: članak nije vidljiv – poruka i izlaz 1', $c === 1 && str_contains($o, 'nije vidljiv'), $o);
check('najava: strana bez og:image – greška', is_string(Core\Announce::check(fn(string $u) => ['status' => 200, 'body' => '<html>'], 'u', 1, 0, fn(int $s) => null)));
// ---------------------------------------------------------------- najava preko web adrese (announce_path + announce_key)
$anKey = str_repeat('k7', 20);
$anCfg = $cfg->with(['announce_path' => '/obavestenja', 'announce_key' => $anKey, 'mail_transport' => 'file',
    'mail_from' => 'site@example.test', 'announce_to' => 'me@example.test', 'today' => '2026-01-01']);
$anClean = function () use ($root): void {
    @unlink("$root/var/announce-sent.json");
    foreach (array_merge(glob("$root/var/announce/*.rate") ?: [], glob("$root/var/mail/*.eml") ?: []) as $f) {
        @unlink($f);
    }
};
$anClean();
$anGet = fn(Config $c, string $uri, array $srv = []) => (new App($root, $c))->respond('GET', $uri, $srv + ['REMOTE_ADDR' => '198.51.100.7']);
// „Kao nepostojeća strana”: bez kose crte 301 na kosu crtu (kao /nema-strane), sa kosom crtom 404 HTML.
$an404 = fn(Core\Response $r) => ($r->status === 404 && str_starts_with((string) $r->header('Content-Type'), 'text/html'))
    || ($r->status === 301 && str_contains((string) $r->header('Location'), '/obavestenja/'));
check('najava web: nepostojeća strana se ponaša isto (301 pa 404)', $anGet($anCfg, '/nema-strane')->status === 301 && $anGet($anCfg, '/nema-strane/')->status === 404
    && $anGet($anCfg, '/obavestenja?key=pogresan')->status === 301 && $anGet($anCfg, '/obavestenja/?key=pogresan')->status === 404);
check('najava web: isključeno (bez ključa) – 404 kao nepostojeća strana', $an404($anGet($anCfg->with(['announce_key' => '']), "/obavestenja?key=$anKey"))
    && $an404($anGet($anCfg->with(['announce_key' => '']), '/obavestenja/')));
check('najava web: ključ kraći od 32 znaka – isključeno (404)', $an404($anGet($anCfg->with(['announce_key' => str_repeat('a', 31)]), '/obavestenja?key=' . str_repeat('a', 31))));
check('najava web: bez ključa i sa pogrešnim ključem – 404', $an404($anGet($anCfg, '/obavestenja')) && $an404($anGet($anCfg, '/obavestenja?key=' . str_repeat('x', 40)))
    && $an404($anGet($anCfg, '/obavestenja?key[]=1')) && $an404($anGet($anCfg, '/obavestenja', ['HTTP_X_ANNOUNCE_KEY' => 'pogresno'])));
check('najava web: POST – 404', $an404((new App($root, $anCfg))->respond('POST', "/obavestenja?key=$anKey", ['REMOTE_ADDR' => '198.51.100.7'])));
$r = $anGet($anCfg->with(['today' => '2026-01-02']), "/obavestenja?key=$anKey");
check('najava web: nema članka danas – 200 "nothing today", text/plain, no-store, noindex', $r->status === 200 && $r->body === "nothing today\n"
    && $r->header('Content-Type') === 'text/plain; charset=utf-8' && $r->header('Cache-Control') === 'no-store' && $r->header('X-Robots-Tag') === 'noindex');
$r = $anGet($anCfg->with(['mail_transport' => '']), '/obavestenja', ['HTTP_X_ANNOUNCE_KEY' => $anKey]);
check('najava web: greška slanja – 500 "error: sending failed", bez putanja, bez oznake (sledeći poziv pokušava ponovo)', $r->status === 500
    && $r->body === "error: sending failed: first\n" && !is_file("$root/var/announce-sent.json") && !str_contains($r->body, $root), $r->body);
$r = $anGet($anCfg->with(['announce_to' => '', 'mail_from' => '']), "/obavestenja?key=$anKey");
check('najava web: primalac nije podešen – 500', $r->status === 500 && $r->body === "error: recipient not configured\n", $r->body);
$r = $anGet($anCfg, '/obavestenja/', ['HTTP_X_ANNOUNCE_KEY' => $anKey]);
$anState = json_decode((string) @file_get_contents("$root/var/announce-sent.json"), true);
$anMail = (string) @file_get_contents((glob("$root/var/mail/*.eml") ?: [''])[0]);
check('najava web: slanje (zaglavlje X-Announce-Key) – 200 "sent: first", mejl sa linkom i tekstom iz linkedin.md, oznaka u var/', $r->status === 200
    && $r->body === "sent: first\n" && count(glob("$root/var/mail/*.eml") ?: []) === 1 && str_contains($anMail, '/blog/first/')
    && isset($anState['first']['sent_at']) && $anState['first']['date'] === '2026-01-01', $r->body);
$r = $anGet($anCfg, "/obavestenja?key=$anKey");
check('najava web: ponovni poziv – "already sent: first", bez novog mejla', $r->status === 200 && $r->body === "already sent: first\n" && count(glob("$root/var/mail/*.eml") ?: []) === 1, $r->body);
$anClean();
$r = $anGet($anCfg->with(['today' => '2026-06-01']), "/obavestenja?key=$anKey");
check('najava web: datum se ne prima spolja (?date= se ne koristi)', $anGet($anCfg->with(['today' => '2026-01-02']), "/obavestenja?key=$anKey&date=2026-01-01")->body === "nothing today\n");
for ($i = 0; $i < Core\AnnounceEndpoint::RATE_MAX; $i++) {
    $anGet($anCfg, '/obavestenja?key=pogresan', ['REMOTE_ADDR' => '203.0.113.9']);
}
check('najava web: posle 10 pogrešnih ključeva sa iste adrese 404 i sa ispravnim; druga adresa radi',
    $an404($anGet($anCfg->with(['today' => '2026-01-02']), "/obavestenja?key=$anKey", ['REMOTE_ADDR' => '203.0.113.9']))
    && $anGet($anCfg->with(['today' => '2026-01-02']), "/obavestenja?key=$anKey", ['REMOTE_ADDR' => '203.0.113.10'])->body === "nothing today\n");
check('najava web: u var/ samo HMAC adrese (ne sama IP adresa)', !array_filter(glob("$root/var/announce/*") ?: [], fn($f) => str_contains($f, '203.0.113')));
check('najava web: adresa nije u sitemap-u ni u robots.txt', !str_contains($anGet($anCfg, '/sitemap.xml')->body, 'obavestenja') && !str_contains($anGet($anCfg, '/robots.txt')->body, 'obavestenja'));
$anClean();
// ---------------------------------------------------------------- podsetnici sa datumom (content/reminders/YYYY-MM-DD.md)
@mkdir("$root/content/reminders", 0775, true);
file_put_contents("$root/content/reminders/2026-01-03.md", "# Objava danas\n\n1. Prvi korak.\n2. Drugi korak: `gh release edit v1`.\n");
file_put_contents("$root/content/reminders/2026-01-01.md", "# Uz članak\n\nTekst.\n");
$rem = Core\Announce::reminder($anCfg, '2026-01-03');
check('podsetnik: naslov iz „# Naslov” u temi, telo bez tog reda (ostatak fajla kao tekst)', $rem !== null && $rem['subject'] === 'Podsetnik: Objava danas'
    && str_starts_with($rem['body'], "1. Prvi korak.\n") && !str_contains($rem['body'], '# Objava') && str_contains($rem['body'], '`gh release edit v1`') && $rem['key'] === 'reminder:2026-01-03');
check('podsetnik: nema fajla ili neispravan datum – null', Core\Announce::reminder($anCfg, '2026-01-04') === null && Core\Announce::reminder($anCfg, '../x') === null);
check('podsetnik: nije strana, ruter ga ne služi (sve putanje 404/301→404)', !array_filter((new Core\Content($anCfg))->all(), fn($p) => str_contains($p->file, 'reminders'))
    && !array_filter(['/reminders/2026-01-03.md', '/content/reminders/2026-01-03.md', '/reminders/2026-01-03/', '/private/content/reminders/2026-01-03.md', '/blog/../content/reminders/2026-01-03.md', '/reminders/'],
        fn($u) => !in_array($anGet($anCfg, $u)->status, [301, 404], true) || str_contains($anGet($anCfg, $u)->body, 'Drugi korak')));
check('podsetnik: nema ga u sitemap-u ni feed-u', !str_contains($anGet($anCfg, '/sitemap.xml')->body, 'reminder') && !str_contains($anGet($anCfg, '/feed.xml')->body, 'Objava danas'));
$anClean();
$r = $anGet($anCfg->with(['today' => '2026-01-03']), "/obavestenja?key=$anKey");
$remMail = (string) @file_get_contents((glob("$root/var/mail/*.eml") ?: [''])[0]);
check('podsetnik web: samo podsetnik – "reminder sent: datum", zaseban mejl sa naslovom', $r->status === 200 && $r->body === "reminder sent: 2026-01-03\n"
    && str_contains($remMail, 'Podsetnik: Objava danas') && str_contains($remMail, 'Drugi korak'), $r->body);
$r = $anGet($anCfg->with(['today' => '2026-01-03']), "/obavestenja?key=$anKey");
check('podsetnik web: ponovni poziv – "reminder already sent", bez novog mejla', $r->body === "reminder already sent: 2026-01-03\n" && count(glob("$root/var/mail/*.eml") ?: []) === 1, $r->body);
$r = $anGet($anCfg, "/obavestenja?key=$anKey");
check('podsetnik web: članak i podsetnik istog dana – dva mejla, dva reda', $r->status === 200 && $r->body === "sent: first\nreminder sent: 2026-01-01\n"
    && count(glob("$root/var/mail/*.eml") ?: []) === 3, $r->body);
$anClean();
$r = $anGet($anCfg->with(['today' => '2026-01-03', 'mail_transport' => '']), "/obavestenja?key=$anKey");
check('podsetnik web: greška slanja – 500, bez oznake', $r->status === 500 && $r->body === "error: reminder sending failed: 2026-01-03\n" && !is_file("$root/var/announce-sent.json"), $r->body);
[$o, $c] = $runCli('--date=2026-01-03 --dry-run');
check('podsetnik CLI: --dry-run ispisuje podsetnik (dan bez članka)', $c === 0 && str_contains($o, 'Subject: Podsetnik: Objava danas') && str_contains($o, 'Drugi korak'), $o);
[$o, $c] = $runCli('--date=2026-01-04');
check('podsetnik CLI: dan bez članka i podsetnika – tiho', $o === '' && $c === 0, $o);
$anClean();
unlink("$root/content/reminders/2026-01-03.md");
unlink("$root/content/reminders/2026-01-01.md");
rmdir("$root/content/reminders");
// ---------------------------------------------------------------- apsolutne adrese bez base_url (Host header)
$noBase = new App($root, $cfg->with(['base_url' => '', 'canonical_host' => 'example.test', 'force_https' => '1', 'allowed_hosts' => []]));
check('host: bez base_url, sa canonical_host – canonical na kanonskom hostu i za zahtev bez Host-a (alati)', str_contains($noBase->respond('GET', '/about/')->body, '<link rel="canonical" href="https://example.test/about/">'));
$spoof = $noBase->respond('GET', '/about/', ['HTTP_HOST' => 'example.test', 'HTTPS' => 'on'])->body;
check('host: sa canonical_host apsolutne adrese ne zavise od zaglavlja Host', str_contains($spoof, 'href="https://example.test/about/"') && !str_contains($spoof, 'evil'));

// ---------------------------------------------------------------- IP klijenta (ClientIp, TRUSTED_PROXIES)
$ip = new ClientIp('');
check('ip klijenta: direktan zahtev', $ip->resolve('203.0.113.7', null) === '203.0.113.7');
check('ip klijenta: bez pouzdanih proksija XFF se ignoriše', $ip->resolve('203.0.113.7', '198.51.100.1') === '203.0.113.7');
$ip = new ClientIp('172.18.0.0/16, 10.0.0.1');
check('ip klijenta: preko pouzdanog proksija', $ip->resolve('172.18.0.5', '198.51.100.1') === '198.51.100.1');
check('ip klijenta: lanac – prva zdesna koja nije proksi', $ip->resolve('172.18.0.5', '1.2.3.4, 198.51.100.1, 10.0.0.1') === '198.51.100.1');
check('ip klijenta: lažiran XFF od nepouzdanog izvora', $ip->resolve('203.0.113.7', '127.0.0.1') === '203.0.113.7');
check('ip klijenta: neispravan zapis u XFF', $ip->resolve('172.18.0.5', 'nije-ip') === '172.18.0.5');
check('ip klijenta: IPv6 proksi', (new ClientIp('fd00::/8'))->resolve('fd00::1', '2001:db8::1') === '2001:db8::1');

// ---------------------------------------------------------------- kanonski host i HTTPS
$canon = new App($root, $cfg->with(['canonical_host' => 'example.test', 'force_https' => '1', 'trusted_proxies' => '172.18.0.0/16']));
$srv = fn(string $host, bool $https, array $more = []) => ['HTTP_HOST' => $host, 'REMOTE_ADDR' => '203.0.113.7']
    + ($https ? ['HTTPS' => 'on', 'SERVER_PORT' => '443'] : ['SERVER_PORT' => '80']) + $more;
$r = $canon->respond('GET', '/about/?x=1&y=2', $srv('www.example.test', true));
check('kanonski: www → apex (301, putanja i upit ostaju)', $r->status === 301 && $r->header('Location') === 'https://example.test/about/?x=1&y=2', (string) $r->header('Location'));
$r = $canon->respond('GET', '/about/', $srv('example.test', false));
check('kanonski: http → https (301)', $r->status === 301 && $r->header('Location') === 'https://example.test/about/');
$r = $canon->respond('GET', '/about/?a=b', $srv('www.example.test', false));
check('kanonski: www i http odjednom = jedan skok', $r->status === 301 && $r->header('Location') === 'https://example.test/about/?a=b');
$r2 = $canon->respond('GET', '/about/?a=b', $srv('example.test', true));
check('kanonski: cilj skoka više ne preusmerava (bez petlje)', $r2->status === 200);
check('kanonski: već kanonski = bez preusmerenja', $canon->respond('GET', '/', $srv('example.test', true))->status === 200);
check('kanonski: port 443 bez HTTPS promenljive = https', $canon->respond('GET', '/', ['HTTP_HOST' => 'example.test', 'SERVER_PORT' => '443'])->status === 200);
check('kanonski: velika slova i tačka na kraju hosta', $canon->respond('GET', '/', $srv('Example.Test.', true))->status === 200);
$r = $canon->respond('GET', '/', $srv('example.test', false, ['HTTP_X_FORWARDED_PROTO' => 'https']));
check('kanonski: X-Forwarded-Proto od nepouzdanog izvora se ignoriše', $r->status === 301 && $r->header('Location') === 'https://example.test/');
$r = $canon->respond('GET', '/', ['HTTP_HOST' => 'example.test', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '172.18.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https']);
check('kanonski: X-Forwarded-Proto od pouzdanog proksija = https', $r->status === 200);
$r = $canon->respond('GET', '/', ['HTTP_HOST' => 'example.test', 'SERVER_PORT' => '80', 'REMOTE_ADDR' => '172.18.0.5', 'HTTP_X_FORWARDED_PROTO' => 'https, http']);
check('kanonski: od lanca X-Forwarded-Proto važi poslednja vrednost', $r->status === 301);
$r = $canon->respond('POST', '/kontakt/', $srv('www.example.test', true));
check('kanonski: POST dobija 308 (telo se ne gubi)', $r->status === 308);
check('kanonski: bez Host zaglavlja (alati) isključeno', $canon->respond('GET', '/')->status === 200);
check('kanonski: localhost isključen', $canon->respond('GET', '/', $srv('localhost:8080', false))->status === 200);
check('kanonski: 127.0.0.1 isključen', $canon->respond('GET', '/', $srv('127.0.0.1:8080', false))->status === 200);
check('kanonski: podrazumevano isključeno', $app->respond('GET', '/', $srv('www.example.test', false))->status === 200);
$r = (new App($root, $cfg->with(['canonical_host' => 'off', 'force_https' => 'false'])))->respond('GET', '/', $srv('www.example.test', false));
check('kanonski: CANONICAL_HOST=off i FORCE_HTTPS=false isključuju', $r->status === 200);
$r = (new App($root, $cfg->with(['force_https' => '1'])))->respond('GET', '/a/?q', $srv('other.example:8080', false));
check('kanonski: samo FORCE_HTTPS zadržava host bez porta', $r->status === 301 && $r->header('Location') === 'https://other.example/a/?q');
$r = $canon->respond('GET', '/', $srv('evil.example"><x', false));
check('kanonski: neispravan Host → kanonski host', $r->status === 301 && $r->header('Location') === 'https://example.test/');

// Dozvoljeni hostovi: drugi host (npr. alias hostinga) → 404 bez sadržaja i bez preusmerenja.
$hosts = new App($root, $cfg->with(['canonical_host' => 'example.test', 'force_https' => '1', 'allowed_hosts' => 'example.test, www.example.test']));
$r = $hosts->respond('GET', '/about/', $srv('alias.hosting.example', true));
check('hostovi: drugi host → 404 bez sadržaja i bez Location', $r->status === 404 && $r->header('Location') === null && !str_contains($r->body, 'About') && !str_contains($r->body, '<html'));
check('hostovi: drugi host preko http → isto 404 (ne https skok)', $hosts->respond('GET', '/', $srv('alias.hosting.example', false))->status === 404);
$r = $hosts->respond('GET', '/about/?a=1', $srv('www.example.test', true));
check('hostovi: www → apex (301)', $r->status === 301 && $r->header('Location') === 'https://example.test/about/?a=1');
check('hostovi: kanonski zahtev 200', $hosts->respond('GET', '/about/', $srv('example.test', true))->status === 200);
check('hostovi: port u Host zaglavlju', $hosts->respond('GET', '/about/', $srv('example.test:443', true))->status === 200);
check('hostovi: localhost i alati i dalje rade', $hosts->respond('GET', '/', $srv('localhost:8080', false))->status === 200 && $hosts->respond('GET', '/')->status === 200);
check('hostovi: ALLOWED_HOSTS=off isključuje', (new App($root, $cfg->with(['allowed_hosts' => 'off'])))->respond('GET', '/', $srv('alias.hosting.example', true))->status === 200);

// ---------------------------------------------------------------- paket (tools/package.php)
require_once __DIR__ . '/lib/Package.php';
@mkdir("$root/public", 0777, true);
copy(dirname(__DIR__) . '/public/.htaccess', "$root/public/.htaccess");
file_put_contents("$root/public/index.php", "<?php\n");
file_put_contents("$root/public/status.php", "<?php\n"); // dodatna ulazna tačka sajta (paket je uzima iz public/)
@mkdir("$root/theme/public", 0777, true);
file_put_contents("$root/theme/public/favicon.ico", 'ico');
$pkgCfg = $cfg->with(['canonical_host' => 'example.test', 'force_https' => '1', 'allowed_hosts' => ['example.test', 'www.example.test'],
    'package' => ['name' => 'test-site'], 'external_dirs' => ['downloads']]);
$pkg = new SiteTools\Package($root, $pkgCfg);
$ht = $pkg->htaccess();
check('paket: .htaccess – drugi host 404, .well-known prolazi, www/http → https jednim skokom',
    str_contains($ht, 'RewriteCond %{HTTP_HOST} !^(?:example\.test|www\.example\.test)\.?(?::[0-9]+)?$ [NC]') && str_contains($ht, "RewriteRule ^ - [R=404,L]")
    && strpos($ht, 'RewriteRule ^\.well-known/ - [L]') < strpos($ht, '[R=404,L]') && str_contains($ht, 'RewriteRule ^ https://example.test%{REQUEST_URI} [R=301,L,NE]')
    && strpos($ht, '[R=301,L,NE]') < strpos($ht, 'RewriteRule ^ index.php'));
check('paket: .htaccess zabranjuje private/, config.local.php, MANIFEST/UPUTSTVO, .md/.bak/.log, .git*',
    str_contains($ht, 'RewriteRule ^private(/|$) - [R=404,L]') && str_contains($ht, 'config\.local\.php|MANIFEST\.txt|UPUTSTVO\.txt')
    && str_contains($ht, 'RewriteRule (\.(md|bak|log|swp|orig)|~)$ - [R=404,L,NC]') && str_contains($ht, '<FilesMatch'));
check('paket: .htaccess bez MultiPHP bloka (CloudLinux ga čuva van .htaccess-a)', !str_contains($ht, 'cPanel-generated'));
$entries = $pkg->entries();
$paths = array_keys($entries);
check('paket: linkedin.md samo ispod private/ (zabranjeno spolja), nigde u javnom delu', isset($entries['private/content/blog/first/linkedin.md'])
    && !array_filter($paths ?? array_keys($entries), fn($p) => str_ends_with($p, 'linkedin.md') && !str_starts_with($p, 'private/')));
@mkdir("$root/content/reminders", 0775, true);
file_put_contents("$root/content/reminders/2026-01-03.md", "# P\n");
$remEntries = (new SiteTools\Package($root, $pkgCfg))->entries();
check('paket: podsetnik samo ispod private/content/reminders/, nigde u javnom delu', isset($remEntries['private/content/reminders/2026-01-03.md'])
    && !array_filter(array_keys($remEntries), fn($k) => str_contains($k, 'reminders') && !str_starts_with($k, 'private/')));
unlink("$root/content/reminders/2026-01-03.md");
rmdir("$root/content/reminders");
check('paket: announce.php ispod private/app/cli/ (jezgro iz ovog repoa)', isset((new SiteTools\Package($root, $pkgCfg, dirname(__DIR__)))->entries()['private/app/cli/announce.php']));
check('paket: raspored – javno u korenu, kod u private/', isset($entries['private/content/pages/en/home.md'], $entries['private/site/config.php'], $entries['index.php'],
    $entries['status.php'], $entries['.htaccess'], $entries['assets/css/site.css'], $entries['favicon.ico'], $entries['private/.htaccess']));
check('paket: private/.htaccess zabranjuje sve', str_contains($entries['private/.htaccess']['data'] ?? '', 'Require all denied') && str_contains($entries['private/.htaccess']['data'] ?? '', 'Deny from all'));
check('paket: u korenu samo fajlovi, assets/ i private/; bez site-root.php, config.local.php, var/',
    !array_filter($paths, fn($p) => str_contains($p, '/') && !preg_match('#^(assets|private)/#', $p))
    && !array_filter($paths, fn($p) => preg_match('#(^|/)(site-root\.php|config\.local\.php)$|^private/(var|tools|migration)/#', $p)));
check('paket: --out samo relativno ispod sajta (bez „..” i apsolutnih putanja)', SiteTools\Package::outDir('/s', 'dist/x') === '/s/dist/x'
    && !array_filter(['../x', '/tmp/x', 'dist/../../x', '', "a\0b"], function ($o) { try { SiteTools\Package::outDir('/s', $o); return true; } catch (\RuntimeException) { return false; } }));
$ng = (string) file_get_contents(dirname(__DIR__) . '/deploy/nginx.conf');
check('nginx: zabrane kao u .htaccess (private/, config.local.php, MANIFEST/UPUTSTVO, .md i rezervne kopije, skriveni fajlovi)', str_contains($ng, 'location ^~ /private/')
    && str_contains($ng, 'config\.local\.php|MANIFEST\.txt|UPUTSTVO\.txt') && str_contains($ng, '(\.(md|bak|log|swp|orig)|~)$') && str_contains($ng, 'location ~ /\.(?!well-known'));
foreach (['public_html/index.html', '.well-known/x', 'downloads/a', 'engine/app/x.php', 'config.local.php', 'private/config.local.php', 'private/var/cache/x', 'cgi-bin/x', 'private/tools/test.php', '../x', 'other/x'] as $bad) {
    check("paket: zabranjeno $bad", (function () use ($pkg, $bad) { try { $pkg->assertSafe([$bad]); } catch (\RuntimeException) { return true; } return false; })());
}
$zipFile = "$root/test.zip";
$zfiles = ['ž.txt' => str_repeat('ćirilica Ж ', 50), 'MANIFEST.txt' => SiteTools\Package::manifest(['ž.txt' => 'x'], ['commit' => 't'])];
SiteTools\Package::writeZip($zipFile, $zfiles);
check('paket: ZIP se čita nazad (UTF-8 ime)', SiteTools\Package::readFromZip($zipFile, 'MANIFEST.txt') === $zfiles['MANIFEST.txt']
    && SiteTools\Package::readFromZip($zipFile, 'ž.txt') === $zfiles['ž.txt']
    && SiteTools\Package::manifestPaths($zfiles['MANIFEST.txt']) === ['ž.txt']);
unlink($zipFile);
check('paket: bez allowed_hosts nema paketa', (function () use ($root, $cfg) { try { new SiteTools\Package($root, $cfg->with(['package' => ['name' => 'x']])); } catch (\RuntimeException) { return true; } return false; })());

// Zaštita od direktnog poziva: svaki PHP fajl koji ide u private/ je ima.
$unguarded = [];
foreach ([core_engine_root() . '/app', core_site_root() . '/site', core_site_root() . '/theme'] as $gdir) {
    if (!is_dir($gdir)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($gdir, FilesystemIterator::SKIP_DOTS)) as $gf) {
        if (str_ends_with($gf->getPathname(), '.php') && !preg_match("/\\A<\\?php(?:\\s|[^\\n]*\\n){0,40}?.*if \\(!defined\\('SITE_CORE'\\) && PHP_SAPI !== 'cli'\\) \\{ http_response_code\\(404\\); exit; \\}/s", substr((string) file_get_contents($gf->getPathname()), 0, 3000))) {
            $unguarded[] = substr($gf->getPathname(), strlen(dirname($gdir)) + 1);
        }
    }
}
check('private: svaki PHP fajl ima zaštitu od direktnog poziva', !$unguarded, implode(', ', $unguarded));
// ---------------------------------------------------------------- logovi
check('log: e-mail adrese se ne upisuju', App::logSafe("Invalid address: (Reply-To): ana.b+x@example.org\nnext") === 'Invalid address: (Reply-To): <email> next');
check('log: dužina je ograničena', Core\Utf8::length(App::logSafe(str_repeat('a', 1000))) === 300);

// ---------------------------------------------------------------- kontakt forma (MAIL_TRANSPORT=file)
$t0 = 1900000000;
$formCfg = $cfg->with(['mail_transport' => 'file', 'contact_email' => 'office@example.test', 'mail_from' => 'site@example.test',
    'form_secret' => 'test-secret', 'privacy_url' => '/privacy/', 'now' => $t0]);
$formApp = fn(int $dt) => new App($root, $formCfg->with(['now' => $t0 + $dt]));
$mails = fn() => glob("$root/var/mail/*.eml") ?: [];
$seen = [];
// Sadržaj poruke napisane posle prethodnog poziva (razlika skupova; imena u istoj sekundi nisu uređena).
$latest = function () use ($mails, &$seen): string {
    $new = array_values(array_diff($mails(), $seen));
    $seen = $mails();
    return count($new) === 1 ? quoted_printable_decode((string) file_get_contents($new[0])) : '';
};
$clearRate = function () use ($root) {
    foreach (glob("$root/var/forms/*.rate") ?: [] as $f) {
        unlink($f);
    }
};
$page = $formApp(0)->respond('GET', '/kontakt/?ref=newsletter');
preg_match('/name="_ts" value="([^"]+)"/', $page->body, $m);
$token = $m[1] ?? '';
check('forma: GET ima potpisano vreme', $token !== '' && str_starts_with($token, (string) $t0));
check('forma: GET prenosi ref', str_contains($page->body, 'name="_ref" value="newsletter"'));
check('forma: honeypot polje postoji', str_contains($page->body, 'name="website"'));
check('forma: napomena sa linkom ka /privacy/', str_contains($page->body, 'href="/privacy/"'));
check('forma: strana sa formom nije keširana', $page->header('Cache-Control') === 'no-store');
$good = ['first_name' => 'Ana', 'last_name' => 'Anić', 'email' => 'ana@example.org', 'phone' => '+381 64 123', 'topic' => 'IoT', 'message' => 'Hello, I need firmware help.',
    'website' => '', '_ts' => $token, '_src' => 'kontakt', '_ref' => 'newsletter'];
$post = fn(int $dt, array $data, string $ip = '198.51.100.7') => $formApp($dt)->respond('POST', '/kontakt/', ['REMOTE_ADDR' => $ip], $data);

$latest();
$n = count($mails());
$r = $post(10, $good);
check('forma: uspeh → 303 na ?sent=1 (PRG)', $r->status === 303 && $r->header('Location') === '/kontakt/?sent=1#form', $r->status . ' ' . $r->header('Location'));
check('forma: uspeh upisuje .eml', count($mails()) === $n + 1);
$eml = $latest();
check('forma: To', str_contains($eml, 'To: office@example.test'));
check('forma: From je nalog sajta', (bool) preg_match('/^From: .*site@example\.test/m', $eml));
check('forma: Reply-To je pošiljalac', (bool) preg_match('/^Reply-To: .*ana@example\.org/m', $eml));
check('forma: naslov sa imenom', preg_match('/^Subject: (.+(?:\r?\n[ \t].+)*)/m', $eml, $sm) === 1 && str_contains(decode_header($sm[1]), 'Inquiry: Ana Anić'), json_encode($sm[1] ?? null));
check('forma: telo ima polja, stranu, izvor i ref', str_contains($eml, 'Phone: +381 64 123') && str_contains($eml, 'Hello, I need firmware help.')
    && str_contains($eml, 'Page: https://example.test/kontakt/') && str_contains($eml, 'Ref: newsletter') && str_contains($eml, 'Source: kontakt'));
check('forma: select se prikazuje sa opcijama', str_contains($page->body, '<select id="f-topic" name="topic"') && str_contains($page->body, '<option value="RF Design">RF Design</option>'));
check('forma: izabrana opcija select-a je u poruci', str_contains($eml, 'IoT'));
$clearRate();
$bad = $post(12, ['topic' => 'Hack'] + $good);
check('forma: select van spiska opcija → 422 sa greškom', $bad->status === 422 && str_contains($bad->body, 'Please choose one of the options.'));
$keep = $post(13, ['email' => 'nije-adresa'] + $good);
check('forma: posle greške izabrana opcija ostaje izabrana', $keep->status === 422 && str_contains($keep->body, '<option value="IoT" selected>') && !str_contains($keep->body, '<option value="RF Design" selected>'));
check('forma: select bez opcija je greška sadržaja', throws(fn() => (new ReflectionMethod(Core\Blocks::class, 'fields'))->invoke(null, "- Topic | select | topic\n", 'x.md')));
check('forma: ?sent=1 prikazuje zahvalnost', str_contains($formApp(20)->respond('GET', '/kontakt/?sent=1')->body, 'form__sent'));

$clearRate();
$n = count($mails());
$r = $post(10, ['website' => 'http://spam.example'] + $good);
check('forma: honeypot → izgleda kao uspeh, ništa ne šalje', $r->status === 303 && count($mails()) === $n);
$r = $post(1, $good);
check('forma: prebrzo (< 3 s) → tiho odbijeno', $r->status === 303 && count($mails()) === $n);
$r = $post(7300, $good);
check('forma: prestaro (> 2 h) → poruka, vrednosti ostaju', $r->status === 422 && str_contains($r->body, 'expired') && str_contains($r->body, 'value="Ana"') && count($mails()) === $n);
$r = $post(10, ['_ts' => $t0 . '.' . str_repeat('0', 64)] + $good);
check('forma: loš potpis → tiho odbijeno', $r->status === 303 && count($mails()) === $n);
$r = $post(10, ['message' => 'see http://a.example http://b.example www.c.example'] + $good);
check('forma: više od 2 linka → poruka', $r->status === 422 && str_contains($r->body, 'at most 2 links') && count($mails()) === $n);
$r = $post(10, ['first_name' => "Ana\r\nBcc: victim@example.org"] + $good);
check('forma: header injection u imenu → tiho odbijeno', $r->status === 303 && count($mails()) === $n);
$r = $post(10, ['email' => "ana@example.org\r\nBcc: victim@example.org"] + $good);
check('forma: header injection u e-mailu → tiho odbijeno', $r->status === 303 && count($mails()) === $n);
$r = $post(10, ['email' => 'nije-email'] + $good);
check('forma: loš e-mail → poruka uz polje', $r->status === 422 && str_contains($r->body, 'err-email') && str_contains($r->body, 'aria-invalid="true"') && count($mails()) === $n);
$r = $post(10, ['first_name' => ''] + $good);
check('forma: obavezno polje → poruka', $r->status === 422 && str_contains($r->body, 'This field is required.'));
check('forma: unos se vraća escape-ovan', str_contains($post(10, ['email' => 'x', 'message' => '<script>x</script>'] + $good)->body, '&lt;script&gt;x&lt;/script&gt;'));
check('forma: greške ništa ne šalju', count($mails()) === $n);

$clearRate();
$n = count($mails());
for ($i = 0; $i < 5; $i++) {
    $post(10 + $i, $good, '203.0.113.50');
}
check('forma: 5 slanja sa jednog IP-a prolazi', count($mails()) === $n + 5);
$r = $post(20, $good, '203.0.113.50');
check('forma: 6. slanje u satu → tiho odbijeno', $r->status === 303 && count($mails()) === $n + 5);
check('forma: drugi IP i dalje prolazi', $post(21, $good, '203.0.113.51')->status === 303 && count($mails()) === $n + 6);
$rateFiles = glob("$root/var/forms/*.rate") ?: [];
check('forma: IP se čuva samo kao heš', $rateFiles !== [] && !str_contains(implode('', array_map('file_get_contents', $rateFiles)) . implode('', array_map('basename', $rateFiles)), '203.0.113'));
$tokLate = (string) (3600 + 100 + $t0) . '.' . hash_hmac('sha256', (3600 + 100 + $t0) . '|/kontakt/', 'test-secret');
$post(3600 + 110, ['_ts' => $tokLate] + $good, '203.0.113.99');
check('forma: zapisi stariji od 1 h se brišu', count(glob("$root/var/forms/*.rate") ?: []) === 1);
$clearRate();

$land = $formApp(0)->respond('GET', '/landing/');
preg_match('/name="_ts" value="([^"]+)"/', $land->body, $lm);
check('forma: landing šablon bez menija, sa izvorom', !str_contains($land->body, 'site-nav__list') && str_contains($land->body, 'name="_src" value="landing-x"'));
$latest();
$n = count($mails());
$r = $formApp(10)->respond('POST', '/landing/', ['REMOTE_ADDR' => '198.51.100.8'], ['email' => 'b@example.org', 'website' => '', '_ts' => $lm[1] ?? '', '_src' => 'landing-x', '_ref' => '']);
check('forma: landing forma šalje sa izvorom', $r->status === 303 && count($mails()) === $n + 1 && str_contains($latest(), 'Source: landing-x'));
check('forma: potpis vezan za stranu (token sa /kontakt/ ne važi na /landing/)',
    $formApp(10)->respond('POST', '/landing/', ['REMOTE_ADDR' => '198.51.100.10'], ['email' => 'c@example.org', 'website' => '', '_ts' => $token])->status === 303
    && count($mails()) === $n + 1);
check('forma: POST na stranu bez forme → 405', $formApp(10)->respond('POST', '/about/', ['REMOTE_ADDR' => '198.51.100.9'], [])->status === 405);
// var/forms nije upisiv (ovde: obični fajl umesto foldera) → ograničenje se preskače, ostalo radi.
$clearRate();
@rmdir("$root/var/forms");
file_put_contents("$root/var/forms", 'x');
$n = count($mails());
for ($i = 0; $i < 6; $i++) {
    $post(10 + $i, $good, '203.0.113.77');
}
check('forma: bez upisivog var/forms ograničenje se preskače, slanje radi', count($mails()) === $n + 6);
check('forma: bez upisivog var/forms honeypot i dalje radi', $post(30, ['website' => 'x'] + $good, '203.0.113.77')->status === 303 && count($mails()) === $n + 6);
unlink("$root/var/forms");

// Bez config.local.php (mail_transport nije podešen): posetilac dobija ljubaznu poruku, greška ide u log.
$clearRate();
$logFile = "$root/var/log/error.log";
$logBefore = is_file($logFile) ? (string) file_get_contents($logFile) : '';
$noMail = new App($root, $formCfg->with(['mail_transport' => '', 'now' => $t0 + 20]));
$r = $noMail->respond('POST', '/kontakt/', ['REMOTE_ADDR' => '198.51.100.99'], $good);
$logNew = substr(is_file($logFile) ? (string) file_get_contents($logFile) : '', strlen($logBefore));
check('forma: bez podešene pošte → 503 sa porukom i adresom za kontakt', $r->status === 503 && str_contains($r->body, 'could not be sent') && str_contains($r->body, 'office@example.test'));
check('forma: bez podešene pošte → greška u logu, bez podataka iz forme', str_contains($logNew, 'mail is not configured') && !str_contains($logNew, 'ana@example.org') && !str_contains($logNew, 'Anić'));
check('forma: bez podešene pošte uneti podaci ostaju u formi', str_contains($r->body, 'value="ana@example.org"'));
// Više primalaca (contact_email: niz ili spisak), provera svake adrese, zaštita zaglavlja.
$multiPost = function (mixed $to, int $dt) use ($formCfg, $t0, $good, $clearRate) {
    $clearRate();
    return (new App($GLOBALS['root'], $formCfg->with(['contact_email' => $to, 'now' => $t0 + $dt])))->respond('POST', '/kontakt/', ['REMOTE_ADDR' => '198.51.100.50'], $good);
};
$latest();
$n = count($mails());
$r = $multiPost(['info@example.test', 'projects@example.test'], 30);
$eml = $latest();
check('forma: dva primaoca (niz) → jedna poruka na oba', $r->status === 303 && count($mails()) === $n + 1 && (bool) preg_match('/^To: info@example\.test, projects@example\.test\r?$/m', $eml), (string) (preg_match('/^To: .*$/m', $eml, $tm) ? $tm[0] : ''));
$r = $multiPost('info@example.test, projects@example.test; INFO@example.test', 31);
$eml = $latest();
check('forma: spisak u tekstu (zarez, tačka-zarez), duplikat uklonjen', $r->status === 303 && substr_count($eml, 'info@example.test') + substr_count($eml, 'INFO@example.test') === 1 && str_contains($eml, 'projects@example.test'));
$n = count($mails());
foreach (['neispravna adresa' => ['info@example.test', 'nije-adresa'], 'ubacivanje zaglavlja (tekst)' => "info@example.test\r\nBcc: evil@example.org",
    'ubacivanje zaglavlja (niz)' => ["info@example.test\nBcc: evil@example.org"], 'prazan spisak' => ' , '] as $case => $to) {
    $r = $multiPost($to, 40);
    check("forma: primaoci – $case → ništa se ne šalje, 503", $r->status === 503 && count($mails()) === $n && !str_contains($r->body, 'evil@'));
}
check('forma: Forms::recipients prihvata niz i spisak', Core\Forms::recipients($formCfg->with(['contact_email' => 'a@example.test,b@example.test'])) === ['a@example.test', 'b@example.test']);

// ---------------------------------------------------------------- više jezika (prekidač, meni/podnožje po jeziku, forma, 404, sitemap)
$en = $get($app, '/about/')->body;
$sr = $get($app, '/sr/about/')->body;
check('jezici: prekidač na engleskoj strani – EN označen, SR vodi na prevod', str_contains($en, '<ul class="lang-switch" aria-label="Language">')
    && (bool) preg_match('#<a href="/about/" hreflang="en" lang="en" class="is-active" aria-current="true" title="English">EN</a>#', $en)
    && str_contains($en, '<a href="/sr/about/" hreflang="sr-Latn" lang="sr-Latn" title="Srpski">SR</a>'));
check('jezici: prekidač na srpskoj strani – SR označen, EN vodi na prevod, natpis po jeziku', str_contains($sr, 'aria-label="Jezik"')
    && str_contains($sr, '<a href="/sr/about/" hreflang="sr-Latn" lang="sr-Latn" class="is-active" aria-current="true" title="Srpski">SR</a>')
    && str_contains($sr, '<a href="/about/" hreflang="en" lang="en" title="English">EN</a>'));
check('jezici: strana bez prevoda – prekidač vodi na početnu drugog jezika', str_contains($get($app, '/blog/first/')->body, '<a href="/sr/" hreflang="sr-Latn"'));
check('jezici: spisak članaka – trenutni jezik vodi na isti spisak', str_contains($get($app, '/blog/')->body, '<a href="/blog/" hreflang="en" lang="en" class="is-active"'));
check('jezici: meni, dugme i podnožje po jeziku (engleski kao rezerva)', str_contains($sr, '>O nama</a>') && !str_contains($sr, '>About</a>') && str_contains($sr, '>Ponuda</a>')
    && str_contains($sr, '<h2 class="site-footer__company-title">Firma</h2>') && str_contains($en, '>About</a>') && str_contains($en, '>Quote</a>')
    && str_contains($en, '<h2 class="site-footer__company-title">Company</h2>'));
$activeItems = fn(string $html) => preg_match_all('#<a href="([^"]+)" class="is-active" aria-current="page">#', $html, $mm) ? $mm[1] : [];
check('meni: na srpskoj podstrani aktivna je samo ta stavka, ne „Početna”', $activeItems($sr) === ['/sr/about/'], implode(' ', $activeItems($sr)));
check('meni: na srpskoj početnoj aktivna je samo „Početna”', $activeItems($get($app, '/sr/')->body) === ['/sr/'], implode(' ', $activeItems($get($app, '/sr/')->body)));
check('meni: na engleskoj podstrani samo ta stavka, na početnoj samo „Home”', $activeItems($en) === ['/about/'] && $activeItems($get($app, '/')->body) === ['/']);
check('meni: Blog ostaje aktivan i u članku', $activeItems($get($app, '/blog/first/')->body) === ['/blog/'], implode(' ', $activeItems($get($app, '/blog/first/')->body)));
check('jezici: logo vodi na početnu jezika strane', str_contains($sr, '<a class="site-logo" href="/sr/">') && str_contains($en, '<a class="site-logo" href="/">'));
check('jezici: <html lang> i hreflang (en, sr-Latn, x-default)', str_contains($sr, '<html lang="sr-Latn">') && str_contains($sr, 'hreflang="x-default" href="https://example.test/about/"')
    && str_contains($en, 'hreflang="sr-Latn" href="https://example.test/sr/about/"'));
$nf = $get($app, '/sr/nema-strane/');
check('jezici: 404 po jeziku iz prefiksa adrese', $nf->status === 404 && str_contains($nf->body, 'Strana ne postoji') && str_contains($nf->body, '<html lang="sr-Latn">')
    && str_contains($nf->body, 'href="/sr/" class="btn') === false && str_contains($nf->body, '<a class="btn btn--primary" href="/sr/">'));
check('jezici: 404 bez prefiksa ostaje na podrazumevanom jeziku', str_contains($get($app, '/nema-strane/')->body, '<html lang="en">'));
$cl = $get($app, '/sr/clanci/')->body;
check('jezici: blok posts lang=en na srpskoj strani prikazuje engleske članke', str_contains($cl, 'Najnoviji članci (na engleskom)') && str_contains($cl, 'href="/blog/third/"'));
check('jezici: srpski datum (strings po jeziku)', str_contains($cl, '1. 3. 2026.'));
$sm = $get($app, '/sitemap.xml')->body;
check('jezici: sitemap sa xhtml:link alternativama (i x-default)', str_contains($sm, 'xmlns:xhtml="http://www.w3.org/1999/xhtml"')
    && str_contains($sm, '<xhtml:link rel="alternate" hreflang="sr-Latn" href="https://example.test/sr/about/"/>')
    && str_contains($sm, '<xhtml:link rel="alternate" hreflang="x-default" href="https://example.test/about/"/>'));
// Jednojezični sajt: bez prekidača, logo na „/”, sitemap bez xhtml imenskog prostora.
$one = new App($root, $cfg->with(['languages' => ['en' => ['prefix' => '', 'locale' => 'en']]]));
$oneAbout = $get($one, '/about/')->body;
check('jednojezični sajt: bez prekidača jezika, logo na „/”, meni iz menus', !str_contains($oneAbout, 'lang-switch') && str_contains($oneAbout, '<a class="site-logo" href="/">')
    && str_contains($oneAbout, '>About</a>') && !str_contains($oneAbout, 'O nama'));
check('jednojezični sajt: sitemap bez xhtml imenskog prostora', !str_contains($get($one, '/sitemap.xml')->body, 'xhtml'));
// Forma na srpskom: poruke o grešci, zahvalnost i naslov poruke po jeziku strane
$srPage = $formApp(0)->respond('GET', '/sr/kontakt/');
preg_match('/name="_ts" value="([^"]+)"/', $srPage->body, $m);
$srGood = ['first_name' => 'Ana', 'email' => 'ana@example.org', 'message' => 'Zdravo, treba mi pomoć.', 'website' => '', '_ts' => $m[1] ?? '', '_src' => '/sr/kontakt/', '_ref' => ''];
$clearRate();
$r = $formApp(10)->respond('POST', '/sr/kontakt/', ['REMOTE_ADDR' => '198.51.100.9'], ['message' => ''] + $srGood);
check('jezici: forma na srpskom – poruka o grešci na srpskom', $r->status === 422 && str_contains($r->body, 'Obavezno polje.') && !str_contains($r->body, 'This field is required.'), (string) $r->status);
$latest();
$r = $formApp(11)->respond('POST', '/sr/kontakt/', ['REMOTE_ADDR' => '198.51.100.9'], $srGood);
$eml = $latest();
check('jezici: forma na srpskom – naslov poruke po jeziku', $r->status === 303 && str_contains($eml, 'Subject: Upit: Ana'), $r->status . ' ' . substr($eml, 0, 0));
check('jezici: forma na srpskom – napomena ispod forme vodi na srpsku politiku privatnosti', str_contains($srPage->body, 'href="/sr/privatnost/"') && !str_contains($srPage->body, 'href="/privacy/"'));
check('jezici: forma na srpskom – zahvalnost na srpskom', str_contains($formApp(20)->respond('GET', '/sr/kontakt/?sent=1')->body, 'Hvala, poruka je poslata.'));
$clearRate();
// sitecheck: translation_key bez para (samo kad sajt ima više jezika)
$sc = []; exec('SITE_ROOT=' . escapeshellarg($root) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/sitecheck.php') . ' 2>&1', $sc);
check('jezici: sitecheck upozorava na translation_key bez para', (bool) preg_grep('#content/pages/sr/kontakt\.md.*translation_key `kontakt-sr` nema par#', $sc), implode(' | ', array_slice(preg_grep('/translation_key/', $sc), 0, 2)));

// ---------------------------------------------------------------- FTPS objava: nikad van korena FTP naloga
$bash = trim((string) @shell_exec('command -v bash 2>/dev/null'));
if ($bash !== '') {
    $pk = "$root/ftps-pkg";
    @mkdir("$pk/private/app", 0777, true);
    @mkdir("$pk/assets", 0777, true);
    file_put_contents("$pk/index.php", "<?php define('SITE_CORE', true);\n");
    file_put_contents("$pk/private/app/bootstrap.php", "<?php\n");
    file_put_contents("$pk/MANIFEST.txt", "x\n");
    $deploy = function (string $ftpRoot) use ($pk): int {
        $cmd = 'FTP_URL=' . escapeshellarg('file:///nonexistent-ftps-test') . ' FTP_ROOT=' . escapeshellarg($ftpRoot)
            . ' bash ' . escapeshellarg(core_engine_root() . '/deploy/ftps-deploy.sh') . ' ' . escapeshellarg($pk) . ' >/dev/null 2>&1';
        exec($cmd, $out, $code);
        return $code;
    };
    foreach (['../drugi-sajt', '/../x', '/a/../../b', 'public_html', '/a//b', '/a b'] as $badRoot) {
        check("ftps: FTP_ROOT „{$badRoot}” → prekid pre veze (izlaz 3)", $deploy($badRoot) === 3);
    }
    @symlink('/tmp', "$pk/assets/link");
    check('ftps: simbolička veza u paketu → prekid (izlaz 3)', $deploy('/') === 3);
    @unlink("$pk/assets/link");
    @mkdir("$pk/other", 0777, true);
    check('ftps: folder van assets/, private/ u paketu → prekid (izlaz 3)', $deploy('/') === 3);
    @rmdir("$pk/other");
    check("ftps: ispravan paket i FTP_ROOT „/” prolaze zaštitu (izlaz nije 3)", $deploy("/") !== 3);
}
// safe_rm_tmp iz obe skripte: tuđa putanja se odbija i ostaje, sopstveni sitecore-* folder pod temp-om se briše.
if ($bash !== '') {
    foreach (['deploy/ftps-deploy.sh', 'deploy/ftp-ca.sh'] as $sh) {
        $keep = sys_get_temp_dir() . '/nije-sitecore-' . bin2hex(random_bytes(4));
        mkdir($keep);
        $script = 'source <(sed -n "/^safe_rm_tmp()/,/esac; }/p" ' . escapeshellarg(core_engine_root() . "/$sh") . '); '
            . 'safe_rm_tmp ' . escapeshellarg(core_engine_root()) . '; safe_rm_tmp ' . escapeshellarg($keep) . '; '
            . 'd=$(mktemp -d "${TMPDIR:-/tmp}/sitecore-x-XXXXXXXX"); safe_rm_tmp "$d"; [ -e "$d" ] && echo OSTAO || echo OBRISAN';
        exec('bash -c ' . escapeshellarg($script) . ' 2>/dev/null', $o);
        check("brisanje: $sh safe_rm_tmp briše samo sopstveni temp folder", is_dir(core_engine_root() . '/tools') && is_dir($keep) && end($o) === 'OBRISAN');
        $o = [];
        @rmdir($keep); // static-ok: prazan folder napravljen ovde, nerekurzivno
    }
}

// ---------------------------------------------------------------- blok posts (najnoviji članci) i link u podnožju
$vesti = (new App($root, $cfg))->respond('GET', '/vesti/')->body;
check('posts: dva najnovija objavljena (Third, Second), bez starijeg, nacrta i zakazanog', str_contains($vesti, '>Third</a>') && str_contains($vesti, '>Second</a>')
    && strpos($vesti, '>Third</a>') < strpos($vesti, '>Second</a>') && !str_contains($vesti, '>First</a>') && !str_contains($vesti, 'Future') && !str_contains($vesti, 'Work in progress'));
check('posts: datum, link i uvod bloka', str_contains($vesti, '<time datetime="2026-03-01"') && str_contains($vesti, 'href="/blog/third/"') && str_contains($vesti, 'Latest articles') && !str_contains($vesti, '{{posts:'));
$vestiLater = (new App($root, $cfg->with(['today' => '2027-01-01'])))->respond('GET', '/vesti/')->body;
check('posts: spisak se ne kešira – zakazani članak se pojavi kad mu dođe datum', str_contains($vestiLater, '>Future</a>') && !str_contains($vestiLater, '>Second</a>'));
$footApp = new App($root, $cfg->with(['footer' => ['company' => ['title' => 'Firma', 'lines' => [['label' => '', 'value' => 'office@example.test', 'url' => 'mailto:office@example.test'], ['label' => 'MB', 'value' => '123']]]]]));
$foot = $footApp->respond('GET', '/about/')->body;
check('podnožje: linija sa url (mailto) je link, bez url običan tekst', str_contains($foot, '<a href="mailto:office@example.test">office@example.test</a>') && str_contains($foot, '<dt>MB:</dt> <dd>123</dd>'));
// ---------------------------------------------------------------- starteri (starters/) i tools/new-site.php
$startersDir = dirname(__DIR__) . '/starters';
// U sajtu napravljenom sa new-site.php jezgro u engine/ nema startere (ne kopiraju se): tada se ovi testovi
// preskaču. U repou jezgra (i u engine/ kao subtree) starteri moraju postojati.
if (is_dir($startersDir) || core_site_root() === core_engine_root()):
foreach (['en-blog' => [true, false], 'en' => [false, false], 'en-sr-blog' => [true, true], 'en-sr' => [false, true]] as $name => [$hasBlog, $hasSr]) {
    $sd = "$startersDir/$name";
    if (!is_dir($sd)) {
        check("starter $name postoji", false);
        continue;
    }
    $sa = new App($sd, Config::load($sd)->with(['today' => '2026-06-01', 'show_drafts' => '0']));
    $st = fn(string $u) => $sa->respond('GET', $u)->status;
    check("starter $name: strane 200 (početna, components, contact, landing, privacy, terms)", array_map($st, ['/', '/components/', '/contact/', '/landing/', '/privacy/', '/terms/']) === [200, 200, 200, 200, 200, 200]);
    $comp = $sa->respond('GET', '/components/')->body;
    check("starter $name: components ima sve blokove", (bool) array_product(array_map(fn($b) => str_contains($comp, "block--$b"), ['hero', 'section', 'cards', 'split', 'cta', 'faq', 'form'])) && ($hasBlog ? str_contains($comp, 'block--posts') : true));
    check("starter $name: zaglavlje – aliases (301), noindex, unlisted, landing", $sa->respond('GET', '/about-us/')->status === 301 && str_contains($sa->respond('GET', '/thank-you/')->body, 'noindex')
        && str_contains($sa->respond('GET', '/hidden/')->body, 'noindex') && !str_contains($sa->respond('GET', '/sitemap.xml')->body, '/hidden/') && !str_contains($sa->respond('GET', '/landing/')->body, 'site-nav__list'));
    if ($hasBlog) {
        check("starter $name: blog – objavljen sa slikom, zakazan/nacrt 404, unlisted dostupan, linkedin.md 404, feed 200", $st('/blog/') === 200 && $st('/blog/welcome/') === 200
            && str_contains($sa->respond('GET', '/blog/welcome/')->body, 'class="post__cover"') && $st('/blog/scheduled-post/') === 404 && $st('/blog/draft-post/') === 404
            && $st('/blog/unlisted-post/') === 200 && $st('/blog/welcome/linkedin.md') === 404 && $st('/feed.xml') === 200);
    } else {
        check("starter $name: bez bloga – /blog/ i /feed.xml 404, bez RSS ikonice", $st('/blog/') === 404 && $st('/feed.xml') === 404 && !str_contains($sa->respond('GET', '/')->body, 'social__rss'));
    }
    if ($hasSr) {
        $srHome = $sa->respond('GET', '/sr/')->body;
        check("starter $name: srpski – /sr/ i prevodi 200, prekidač jezika, hreflang", $st('/sr/') === 200 && $st('/sr/kontakt/') === 200 && $st('/sr/privatnost/') === 200
            && str_contains($srHome, 'class="lang-switch"') && str_contains($srHome, 'hreflang="x-default"'));
    } else {
        check("starter $name: jedan jezik – bez prekidača", !str_contains($sa->respond('GET', '/')->body, 'lang-switch'));
    }
    $htmlAll = implode('', array_map(fn($u) => $sa->respond('GET', $u)->body, ['/', '/components/', '/contact/', '/privacy/', '/assets/css/site.css']));
    check("starter $name: brend jezgra se ne pojavljuje u HTML-u i CSS-u sajta", stripos($htmlAll, strtok(CORE_PROJECT_NAME, ' ')) === false);
    $sc = []; exec('SITE_ROOT=' . escapeshellarg($sd) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/sitecheck.php') . ' 2>&1', $sc, $scCode);
    check("starter $name: sitecheck 0 grešaka", $scCode === 0 && (bool) preg_grep('/^sitecheck: 0 grešaka/', $sc), implode(' | ', array_slice($sc, -3)));
}
// new-site.php: pravi sajt iz startera u prazan folder, zamenjuje primer-vrednosti, bez brisanja bilo čega.
$ns = SiteTools\TempDir::create('newsite');
// Nasumičan domen: ne sme se pojaviti u kodu jezgra (test granice u napravljenom sajtu traži baš njega).
$nsDomain = 's' . bin2hex(random_bytes(5)) . '.test';
$out = []; exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/new-site.php') . ' --variant=en-sr --domain=' . $nsDomain . ' --company=' . escapeshellarg('Acme Ltd')
    . ' --email=hello@' . $nsDomain . ' --color=#aa3300 --dir=' . escapeshellarg("$ns/site") . ' < /dev/null 2>&1', $out, $nsCode);
$cfgText = (string) @file_get_contents("$ns/site/site/config.php");
check('new-site: sajt napravljen (jezgro u engine/, public/index.php, vrednosti zamenjene)', $nsCode === 0 && is_file("$ns/site/engine/app/bootstrap.php") && is_file("$ns/site/public/index.php")
    && !is_dir("$ns/site/engine/starters") && str_contains($cfgText, "'canonical_host' => '$nsDomain'") && str_contains($cfgText, 'Acme Ltd') && !str_contains($cfgText, 'example.com')
    && str_contains((string) @file_get_contents("$ns/site/theme/assets/css/site.css"), '#aa3300'), implode(' | ', array_slice($out, -3)));
$nsc = []; exec('SITE_ROOT=' . escapeshellarg("$ns/site") . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$ns/site/engine/tools/sitecheck.php") . ' 2>&1', $nsc, $nscCode);
check('new-site: napravljen sajt prolazi sitecheck', $nscCode === 0, implode(' | ', array_slice($nsc, -2)));
$nst = []; exec('cd ' . escapeshellarg("$ns/site") . ' && ' . escapeshellarg(PHP_BINARY) . ' engine/tools/test.php 2>&1', $nst, $nstCode);
check('new-site: testovi jezgra prolaze i u napravljenom sajtu (bez startera)', $nstCode === 0, implode(' | ', array_slice($nst, -3)));
$out2 = []; exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/new-site.php') . ' --variant=en --domain=' . $nsDomain . ' --company=X --email=a@' . $nsDomain . ' --color=#000000 --dir=' . escapeshellarg("$ns/site") . ' < /dev/null 2>&1', $out2, $nsCode2);
check('new-site: neprazan ciljni folder se odbija (ništa se ne prepisuje)', $nsCode2 !== 0 && str_contains(implode(' ', $out2), 'not empty'));
$out3 = []; exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/new-site.php') . ' --variant=en --domain=' . $nsDomain . ' --company=' . escapeshellarg('<script>') . ' --email=a@' . $nsDomain . ' --color=#000000 --dir=' . escapeshellarg("$ns/x") . ' < /dev/null 2>&1', $out3, $nsCode3);
check('new-site: ime firme sa < > " \' \\ se odbija', $nsCode3 !== 0 && !is_dir("$ns/x/site"));
SiteTools\TempDir::remove($ns);
endif; // starteri

// ---------------------------------------------------------------- brisanje: samo sopstveni privremeni folderi
$refused = function (string $p): bool {
    try {
        SiteTools\TempDir::remove($p);
    } catch (\RuntimeException) {
        return true;
    }
    return false;
};
$own = SiteTools\TempDir::create('selftest');
mkdir("$own/a/b", 0700, true);
file_put_contents("$own/a/b/f.txt", 'x');
$outside = SiteTools\TempDir::create('outside');
file_put_contents("$outside/keep.txt", 'keep');
@symlink($outside, "$own/a/link-out");
check('brisanje: sopstveni privremeni folder je „svoj”', SiteTools\TempDir::isOwn($own));
SiteTools\TempDir::remove($own);
check('brisanje: sopstveni folder obrisan, simbolička veza nije praćena (cilj ostaje)', !file_exists($own) && is_file("$outside/keep.txt"));
check('brisanje: koren sajta → odbijeno, ništa obrisano', $refused(core_site_root()) && is_dir(core_site_root()) && is_file(core_engine_root() . '/tools/test.php'));
check('brisanje: sys temp folder → odbijeno', $refused(sys_get_temp_dir()) && is_dir(sys_get_temp_dir()));
check('brisanje: / → odbijeno', $refused('/'));
check('brisanje: putanja sa .. iz temp-a ka jezgru → odbijeno', $refused(sys_get_temp_dir() . '/../' . ltrim(core_engine_root(), '/')));
@mkdir(sys_get_temp_dir() . '/nije-sitecore-' . bin2hex(random_bytes(2)));
$foreign = glob(sys_get_temp_dir() . '/nije-sitecore-*') ?: [];
check('brisanje: folder pod temp-om koji nije napravio TempDir → odbijeno', $foreign !== [] && $refused($foreign[0]) && is_dir($foreign[0]));
foreach ($foreign as $fd) {
    @rmdir($fd); // prazan, napravljen ovde; nerekurzivno
}
$linkToOwn = sys_get_temp_dir() . '/sitecore-link-' . bin2hex(random_bytes(4));
@symlink($outside, $linkToOwn);
check('brisanje: simbolička veza na sopstveni folder → odbijeno', $refused($linkToOwn) && is_file("$outside/keep.txt"));
@unlink($linkToOwn);
SiteTools\TempDir::remove($outside);
// Statička provera celog jezgra: rekurzivno brisanje postoji samo u tools/lib/TempDir.php; rmdir() samo nad
// putanjama fiksture u testovima; „rm -r…” u skriptama samo u zaštićenoj funkciji safe_rm_tmp.
$delFindings = [];
$codeDirs = array_filter(array_map(fn($d) => core_engine_root() . "/$d", ['app', 'tools', 'deploy', 'templates', 'public']), 'is_dir');
foreach ($codeDirs as $cd) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cd, FilesystemIterator::SKIP_DOTS)) as $cf) {
        $rel = substr($cf->getPathname(), strlen(core_engine_root()) + 1);
        if (!preg_match('/\.(php|sh)$/', $rel) || str_contains($rel, '/vendor/') || $rel === 'tools/lib/TempDir.php') {
            continue;
        }
        foreach (file($cf->getPathname()) ?: [] as $ln => $line) {
            if (preg_match('~^\s*(//|#|\*|/\*)~', $line)) {
                continue; // komentar
            }
            if (preg_match('/\brmdir\s*\(/', $line) && !preg_match('/rmdir\("\$(root|pk)\/|rmdir\(\$fd\)|\/\/ ?static-ok/', $line)) {
                $delFindings[] = "$rel:" . ($ln + 1);
            }
            if (preg_match('/\brm\s+-[a-zA-Z]*r/', $line) && !str_contains($line, 'safe_rm_tmp') && !preg_match('/preg_match|\$delFindings/', $line)) {
                $delFindings[] = "$rel:" . ($ln + 1);
            }
        }
    }
}
check('brisanje: u jezgru nema rekurzivnog brisanja van TempDir/safe_rm_tmp', !$delFindings, implode(', ', $delFindings));

// ---------------------------------------------------------------- pravi sajt (jezgro u repou sajta)
$siteRoot = core_site_root();
if (is_file("$siteRoot/site/config.php")) {
    $real = new App($siteRoot, Config::load($siteRoot)->with(['show_drafts' => '0', 'base_url' => 'https://example.test']));
    $realHome = $real->respond('GET', '/');
    check('sajt: naslovna 200', $realHome->status === 200, (string) $realHome->status);
    $lists = $real->respond('GET', '/blog/')->body . $real->respond('GET', '/feed.xml')->body . $real->respond('GET', '/sitemap.xml')->body;
    $drafts = array_filter($real->content()->all(), fn($p) => $p->type === 'blog' && $p->status() === 'draft');
    foreach ($drafts as $draftPost) {
        check("sajt: nacrt {$draftPost->url} → 404 na serveru", $real->respond('GET', $draftPost->url)->status === 404);
        check("sajt: nacrt {$draftPost->url} nije u /blog/, RSS-u ni sitemap-u", !str_contains($lists, $draftPost->url) && !str_contains($lists, htmlspecialchars($draftPost->title())));
    }
    // Ulazne tačke sajta su kopije iz jezgra (engine/public/); .htaccess sajt sme da prilagodi.
    if ($siteRoot !== core_engine_root()) {
        foreach (['index.php'] as $ep) {
            check("sajt: public/$ep je isti kao u jezgru (cp engine/public/$ep public/)",
                @hash_file('sha256', "$siteRoot/public/$ep") === hash_file('sha256', core_engine_root() . "/public/$ep"));
        }
    }
    // Granica: jezgro ne sme da sadrži ime ni host sajta koji ga koristi.
    if ($siteRoot !== core_engine_root()) {
        $realCfg = $real->config();
        $canonHost = (string) $realCfg->get('canonical_host');
        $needles = array_filter(array_unique(array_map('strtolower', [$canonHost, (string) (((array) $realCfg->get('package'))['name'] ?? ''),
            explode('.', $canonHost)[0]])), fn($n) => strlen($n) >= 4 && $n !== 'off');
        $leaks = [];
        // Kod i šabloni (dokumentacija sme da navede adresu repoa jezgra).
        $engineCode = array_filter(array_map(fn($d) => core_engine_root() . "/$d", ['app', 'tools', 'public', 'deploy', 'templates']), 'is_dir');
        $engineFiles = new AppendIterator();
        foreach ($engineCode as $d) {
            $engineFiles->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)));
        }
        foreach ($engineFiles as $ef) {
            $rel = substr($ef->getPathname(), strlen(core_engine_root()) + 1);
            if (!$ef->isFile() || $ef->getSize() > 2000000) {
                continue;
            }
            // Ime samog projekta jezgra nije ime sajta (sajt koji se zove isto kao projekat).
            $text = str_replace(strtolower(CORE_PROJECT_NAME), '', strtolower((string) file_get_contents($ef->getPathname())));
            foreach ($needles as $n) {
                if (str_contains($text, $n)) {
                    $leaks[] = "$rel ($n)";
                }
            }
        }
        check('granica: kod jezgra (engine/app, tools, public, deploy, templates) ne sadrži ime ni host ovog sajta', !$leaks, implode(', ', array_slice($leaks, 0, 5)));
    }
    // Testovi samog sajta (koriste $real, $lists, check(), throws()), u zasebnom opsegu: njihove
    // promenljive ne mogu da promene promenljive ovog fajla (npr. $root fiksture).
    if (is_file("$siteRoot/tests/site.php")) {
        (static function (string $__file, App $real, string $lists): void {
            require $__file;
        })("$siteRoot/tests/site.php", $real, $lists);
    }
}
// ---------------------------------------------------------------- kraj
// Briše se samo sopstvena fikstura (TempDir proverava realpath; sve drugo odbija bez brisanja).
try {
    SiteTools\TempDir::remove((string) TEST_FIXTURE_ROOT);
} catch (\RuntimeException $e) {
    fwrite(STDERR, 'test: ' . $e->getMessage() . "\n");
    $failed[] = 'fikstura nije obrisana: ' . TEST_FIXTURE_ROOT;
}

foreach ($failed as $f) {
    fwrite(STDERR, "NEUSPEH  $f\n");
}
echo sprintf("test: %d prošlo, %d palo\n", $passed, count($failed));
exit($failed ? 1 : 0);
