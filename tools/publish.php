<?php
declare(strict_types=1);

// Objavljuje statičke fajlove jezgra (app/assets) i teme (theme/assets, theme/public) u public/.
// Poziv: php tools/publish.php [-q]   (pokreće se pri postavljanju u Docker-u; paket za hosting: tools/package.php)

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$config = Core\Config::load(core_site_root());
$quiet = in_array('-q', $argv, true);
$count = (new Core\Assets($config))->publish(function (string $path) use ($quiet): void {
    if (!$quiet) {
        echo "  public$path\n";
    }
});
echo "published $count files\n";
