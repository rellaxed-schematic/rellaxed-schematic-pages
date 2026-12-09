<?php
declare(strict_types=1);

// Lokalni server sa prikazom nacrta (SHOW_DRAFTS=1) i ispisom grešaka sadržaja (SITE_ENV=dev).
//   php tools/serve.php [--port 8080] [--host 127.0.0.1] [--site starters/blog-en]

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
$args = array_slice($argv, 1);
$opt = function (string $name, string $default) use ($args): string {
    $i = array_search("--$name", $args, true);
    return $i !== false && isset($args[$i + 1]) ? $args[$i + 1] : $default;
};
$host = $opt('host', '127.0.0.1');
$port = (int) $opt('port', '8080');
$root = core_site_root();
// --site <folder>: drugi sajt (npr. starters/blog-en) sa ovim jezgrom, bez kopiranja jezgra u njega.
$site = $opt('site', '');
if ($site !== '') {
    $root = realpath($site) ?: '';
    if ($root === '' || !is_file("$root/site/config.php")) {
        fwrite(STDERR, "serve: --site mora biti folder sajta (sa site/config.php): $site\n");
        exit(2);
    }
    putenv("SITE_ROOT=$root");
}
$public = is_file("$root/public/index.php") ? "$root/public" : dirname(__DIR__) . '/public';

putenv('SHOW_DRAFTS=1');
putenv('SITE_ENV=dev');
echo "http://$host:$port/  (nacrti se vide; Ctrl+C za kraj)\n";
$cmd = escapeshellarg(PHP_BINARY) . ' -S ' . escapeshellarg("$host:$port") . ' -t ' . escapeshellarg($public) . ' ' . escapeshellarg("$public/index.php");
passthru($cmd, $code);
exit($code);
