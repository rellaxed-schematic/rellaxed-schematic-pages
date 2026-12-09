<?php
declare(strict_types=1);

// Paket za postavljanje na hosting bez SSH-a: dist/<ime>-<datum>-<commit>.zip. Koren zip-a je sadržaj
// docroot foldera domena: upload zip-a u taj folder → Extract tu → obrisati zip. Vidi deploy/README.md.
//   php tools/package.php [--out dist]
//
// Pre pakovanja obavezno prolaze tools/extcheck.php, tools/test.php i tools/sitecheck.php.
// U paketu: index.php (+ dodatne .php ulazne tačke sajta), .htaccess, favicon…, assets/, private/ (app, site, theme, content),
// MANIFEST.txt (sha256 svakog fajla), UPUTSTVO.txt. Nikad: config.local.php, var/, .well-known,
// external_dirs iz podešavanja, cgi-bin, tools/, migration/, engine/, .git.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/lib/Package.php';

use Core\Config;
use SiteTools\Package;

$opts = getopt('', ['out:']);
$root = core_site_root();
$engine = core_engine_root();
$tools = $engine === $root ? 'tools' : substr($engine, strlen($root) + 1) . '/tools'; // engine/tools u repou sajta

// 1. Provere
foreach (['extcheck.php' => '', 'test.php' => '', 'sitecheck.php' => ' -q'] as $tool => $args) {
    echo "== $tool\n";
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $tool) . $args, $code);
    if ($code !== 0) {
        fwrite(STDERR, "package: $tool nije prošao, paket nije napravljen\n");
        exit(1);
    }
}

try {
    $pkg = new Package($root, Config::load($root), $engine);
    $entries = $pkg->entries();
} catch (\Throwable $e) {
    fwrite(STDERR, 'package: ' . $e->getMessage() . "\n");
    exit(1);
}
$s = $pkg->settings();

// 2. Oznaka commit-a
$commit = trim((string) @shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --short=7 HEAD 2>/dev/null'));
if ($commit === '') {
    $commit = substr((string) getenv('GITHUB_SHA'), 0, 7) ?: 'nocommit';
}
if (trim((string) @shell_exec('git -C ' . escapeshellarg($root) . ' status --porcelain -- ' . ($engine === $root ? 'app' : escapeshellarg($engine . '/app')) . ' site theme content public 2>/dev/null')) !== '') {
    $commit .= '-dirty';
    fwrite(STDERR, "UPOZORENJE: nesačuvane izmene u jezgru (app/), site/ theme/ content/ public/ (oznaka -dirty)\n");
}

// 3. Fajlovi
$files = [];
foreach ($entries as $path => $e) {
    $files[$path] = $e['data'] ?? (string) file_get_contents($e['file']);
}
$date = date('Y-m-d H:i');
$keep = implode(', ', array_merge(['config.local.php', '.well-known/'], array_map(fn($d) => "$d/", $s['external'])));
$files['UPUTSTVO.txt'] = <<<TXT
Paket sajta {$s['canonical']} – commit $commit, $date

Sve ide u docroot folder domena (cPanel: public_html/{$s['canonical']}/).

Prvo postavljanje
  1. File Manager → folder domena → Upload ovog zip-a → desni klik → Extract (tu) → obrisati zip.
  2. Napraviti config.local.php pored index.php (SMTP i FORM_SECRET; deploy/README.md), prava 600.
  3. MultiPHP Manager: proveriti da domen ima ea-php84.
  4. Provera: php $tools/deploycheck.php https://{$s['canonical']} --quick --form=/contact/ (posle većih promena --full)

Sledeća objava
  1. U folderu domena obrisati private/ i assets/ (ostaju: $keep).
  2. Upload → Extract (zameni postojeće) → obrisati zip.
  3. MultiPHP Manager: proveriti da domen ima ea-php84; provera kao gore.

MANIFEST.txt: sha256 svakog fajla. private/, config.local.php, MANIFEST.txt i UPUTSTVO.txt nisu dostupni spolja.

TXT;
ksort($files);
$files['MANIFEST.txt'] = Package::manifest($files, ['paket' => $s['canonical'], 'commit' => $commit, 'datum' => $date, 'fajlova' => (string) (count($files) + 1)]);
$pkg->assertSafe(array_keys($files));

// 4. ZIP
try {
    $outDir = Package::outDir($root, (string) ($opts['out'] ?? 'dist'));
} catch (\RuntimeException $e) {
    fwrite(STDERR, 'package: ' . $e->getMessage() . "\n");
    exit(1);
}
if (!is_dir($outDir) && !mkdir($outDir, 0775, true)) {
    fwrite(STDERR, "package: ne mogu da napravim $outDir\n");
    exit(1);
}
$zipPath = "$outDir/{$s['name']}-" . date('Ymd') . "-$commit.zip";
Package::writeZip($zipPath, $files);

echo "\npaket: $zipPath\n";
echo sprintf("fajlova: %d, veličina: %.1f MB (%d bajtova)\nsha256: %s\n", count($files), filesize($zipPath) / 1048576,
    filesize($zipPath), hash_file('sha256', $zipPath));
