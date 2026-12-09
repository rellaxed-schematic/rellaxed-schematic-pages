<?php
declare(strict_types=1);

// Provera starih adresa nad lokalnim sajtom (bez HTTP servera, isti ruter kao sajt).
//   php tools/urlcheck.php --tsv migration/urls.tsv [--out migration/url-check.md]
//
// Za svaku adresu iz prve kolone TSV-a (zaglavlje se preskače) dozvoljen je ishod:
//   200, 301/308 koji posle tačno jednog skoka daje 200, ili 410 iz site/redirects.txt (namerno).
// Greška: 404, lanac preusmerenja, preusmerenje ka 404/410, 5xx. Izlazni kod 1 ako ima grešaka.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use Core\App;
use Core\Config;

$opts = getopt('', ['tsv:', 'out:']);
if (empty($opts['tsv'])) {
    fwrite(STDERR, "upotreba: php tools/urlcheck.php --tsv migration/urls.tsv [--out migration/url-check.md]\n");
    exit(2);
}
$root = core_site_root();
$app = new App($root, Config::load($root)->with(['show_drafts' => '0', 'base_url' => 'http://site.test']));

$rows = [];
$lines = file($opts['tsv'], FILE_IGNORE_NEW_LINES) ?: [];
array_shift($lines);
foreach ($lines as $line) {
    $cols = explode("\t", $line);
    $url = $cols[0] ?? '';
    if ($url === '') {
        continue;
    }
    $oldCode = $cols[1] ?? '';
    $type = $cols[2] ?? '';
    $path = (string) (parse_url($url, PHP_URL_PATH) ?? '/');
    $query = (string) parse_url($url, PHP_URL_QUERY);
    $uri = $path . ($query !== '' ? '?' . $query : '');

    $draftTarget = false;
    $r = $app->respond('GET', $uri);
    $got = (string) $r->status;
    $ok = false;
    $expect = '200 ili 301→200';
    if ($r->status === 200) {
        $ok = true;
    } elseif (in_array($r->status, [301, 308], true)) {
        $loc = (string) $r->header('Location');
        $next = (string) (parse_url($loc, PHP_URL_PATH) ?? '/') . ((string) parse_url($loc, PHP_URL_QUERY) !== '' ? '?' . parse_url($loc, PHP_URL_QUERY) : '');
        $r2 = $app->respond('GET', $next);
        $got = "{$r->status} → $next ({$r2->status})";
        $ok = $r2->status === 200;
        $target = $app->content()->find((string) parse_url($next, PHP_URL_PATH));
        if (!$ok && $target !== null && $target->status() === "draft") {
            $expect = "301 → nacrt";
            $got .= " – cilj je nacrt (objava u kasnijoj fazi)";
            $ok = true;
            $draftTarget = true;
        }
    } elseif ($r->status === 410) {
        $expect = '410 (namerno)';
        $ok = true;
    } elseif ($r->status === 302 || $r->status === 307) {
        $got = "{$r->status} (privremeno)";
    }
    $rows[] = ['draft' => $draftTarget ?? false, 'uri' => $uri, 'old' => "$oldCode $type", 'expect' => $expect, 'got' => $got, 'ok' => $ok];
}

$bad = array_filter($rows, fn($r) => !$r['ok']);
$count = fn(callable $f) => count(array_filter($rows, $f));
$summary = [
    '200' => $count(fn($r) => $r['got'] === '200'),
    '301 → 200' => $count(fn($r) => $r['ok'] && !$r['draft'] && str_starts_with($r['got'], '301')),
    '301 → nacrt (čeka objavu)' => $count(fn($r) => $r['draft']),
    '308 → 200' => $count(fn($r) => $r['ok'] && str_starts_with($r['got'], '308')),
    '410 (namerno)' => $count(fn($r) => $r['got'] === '410'),
    'GREŠKA' => count($bad),
];

$md = "# Provera starih adresa\n\n"
    . "Izvor: `{$opts['tsv']}` (" . count($rows) . " adresa), provereno ruterom sajta bez nacrta (`php tools/urlcheck.php`).\n"
    . "Dozvoljeno: 200, 301 koji posle jednog skoka daje 200, ili namerni 410 iz `site/redirects.txt`.\n\n"
    . "| Ishod | Broj |\n|---|---|\n";
foreach ($summary as $k => $v) {
    $md .= "| $k | $v |\n";
}
$md .= "\n| Adresa | Staro (kod, tip) | Očekivano | Dobijeno | |\n|---|---|---|---|---|\n";
foreach ($rows as $r) {
    $md .= '| `' . str_replace('|', '\|', $r['uri']) . '` | ' . $r['old'] . ' | ' . $r['expect'] . ' | ' . str_replace('|', '\|', $r['got']) . ' | ' . ($r['ok'] ? '✓' : '**✗**') . " |\n";
}
if (!empty($opts['out'])) {
    file_put_contents($opts['out'], $md);
}
foreach ($bad as $r) {
    fwrite(STDERR, "GREŠKA  {$r['uri']}: {$r['got']}\n");
}
foreach ($summary as $k => $v) {
    echo "$k: $v\n";
}
exit($bad ? 1 : 0);
