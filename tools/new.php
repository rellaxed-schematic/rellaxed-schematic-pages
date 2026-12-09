<?php
declare(strict_types=1);

// Nova strana ili članak, kao nacrt.
//   php tools/new.php post "Naslov članka" [--lang sr]   → content/blog/<slug>/index.md
//   php tools/new.php page "Naslov strane" [--lang sr]   → content/pages/<jezik>/<slug>.md

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_slice($argv, 1);
$lang = null;
if (($i = array_search('--lang', $args, true)) !== false) {
    $lang = $args[$i + 1] ?? null;
    array_splice($args, $i, 2);
}
[$kind, $title] = array_pad($args, 2, null);
if (!in_array($kind, ['post', 'page'], true) || $title === null || trim($title) === '') {
    fwrite(STDERR, "upotreba: php tools/new.php post|page \"Naslov\" [--lang sr]\n");
    exit(2);
}

$config = Core\Config::load(core_site_root());
$default = (string) $config->get('default_lang');
$lang ??= $default;
if (!isset($config->languages()[$lang])) {
    fwrite(STDERR, "nepoznat jezik: $lang (" . implode(', ', array_keys($config->languages())) . ")\n");
    exit(2);
}
$slug = Core\Content::slugify($title);
if ($slug === '') {
    fwrite(STDERR, "od naslova ne može da se napravi slug\n");
    exit(2);
}
$today = $config->today();
$quoted = str_contains($title, ':') || str_starts_with($title, '[') ? '"' . str_replace('"', "'", $title) . '"' : $title;

if ($kind === 'post') {
    $dir = $config->path("content/blog/$slug");
    $file = "$dir/index.md";
} else {
    $dir = $config->path("content/pages/$lang");
    $file = "$dir/$slug.md";
}
if (file_exists($file)) {
    fwrite(STDERR, "već postoji: $file\n");
    exit(1);
}
$head = "---\ntitle: $quoted\ndescription: \ndate: $today\n";
if ($kind === 'post' || $lang !== $default) {
    $head .= "lang: $lang\n";
}
if ($kind === 'post') {
    $head .= "tags: []\n";
}
$head .= "status: draft\n---\n\n";
$body = $kind === 'post'
    ? "Uvodni pasus.\n\n## Naslov odeljka\n\nTekst. Slike stavi pored ovog fajla i ubaci ih sa `![opis](slika.png)`.\n"
    : "::: hero\n# $title\n\nKratak uvod.\n:::\n\nTekst strane.\n";

if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    fwrite(STDERR, "ne mogu da napravim $dir\n");
    exit(1);
}
file_put_contents($file, $head . $body);
echo substr($file, strlen($config->path()) + 1), "\n";
