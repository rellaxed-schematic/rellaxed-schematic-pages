<?php
declare(strict_types=1);

// Jedina ulazna tačka. Radi i kao ruter za ugrađeni server:
//   php -S 127.0.0.1:8080 -t public public/index.php
//
// Koren sajta (site/, theme/, content/, var/): env SITE_ROOT, pa private/ pored ovog fajla (paket za
// hosting: sve u jednom folderu, jezgro u private/app/), pa folder iznad public/ (repo sajta i Docker:
// jezgro u engine/app/).
// config.local.php se čita i iz foldera ovog fajla (paket), pored korena sajta.

ini_set('display_errors', '0');
define('SITE_CORE', true);
header_remove('X-Powered-By'); // verzija PHP-a se ne otkriva, bez obzira na expose_php hostinga

if (PHP_SAPI === 'cli-server') {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $file = __DIR__ . rawurldecode($path);
    if ($path !== '/' && is_file($file) && realpath($file) !== __FILE__) {
        return false; // postojeći fajl u public/ služi sam server
    }
}

$siteRoot = (string) (getenv('SITE_ROOT') ?: (is_dir(__DIR__ . '/private/app') ? __DIR__ . '/private' : dirname(__DIR__)));
define('SITE_LOCAL_CONFIG', __DIR__ . '/config.local.php');
// Jezgro: paket private/app; repo sajta engine/app; inače jezgro u kom je ovaj fajl (npr. starter pokrenut iz repoa jezgra).
foreach (["$siteRoot/app", "$siteRoot/engine/app", dirname(__DIR__) . '/app'] as $app) {
    if (is_file("$app/bootstrap.php")) {
        require "$app/bootstrap.php";
        break;
    }
}

(new Core\App($siteRoot))->run();
