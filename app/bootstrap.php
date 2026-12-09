<?php
declare(strict_types=1);
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

// Jezgro: učitava klase i podešavanja. Ne sadrži ništa specifično za jedan sajt.

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit("PHP 8.1+ is required\n");
}

require_once __DIR__ . '/lib/vendor/Parsedown.php';
foreach (['ContentError', 'Response', 'Config', 'FrontMatter', 'Content', 'Cache', 'View', 'Blocks', 'Markdown', 'Assets', 'Images', 'Redirects', 'ClientIp', 'Utf8', 'Seo', 'Feeds', 'Mailer', 'Forms', 'Announce', 'AnnounceEndpoint', 'App'] as $class) {
    require_once __DIR__ . '/lib/' . $class . '.php';
}

/** Koren jezgra (folder sa app/ i tools/): u repou sajta engine/, u paketu private/. */
function core_engine_root(): string
{
    return dirname(__DIR__);
}

/**
 * Koren sajta (site/, theme/, content/, var/): SITE_ROOT iz okruženja; inače folder iznad app/
 * (paket: private/), a kad je jezgro uključeno kao engine/ u repou sajta, folder iznad engine/.
 */
function core_site_root(): string
{
    $root = getenv('SITE_ROOT');
    if ($root === false || $root === '') {
        $root = core_engine_root();
        if (basename($root) === 'engine' && !is_dir("$root/site") && is_dir(dirname($root) . '/site')) {
            $root = dirname($root);
        }
    }
    return rtrim($root, '/');
}
