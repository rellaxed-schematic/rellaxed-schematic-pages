<?php
declare(strict_types=1);
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

// Podešavanja sajta (šablon iz engine/templates/site/). Sve što još nije poznato je TODO.
// Env promenljive i config.local.php imaju prednost nad vrednostima ovde. Podrazumevane vrednosti i
// značenje ključeva: engine/app/lib/Config.php.

return [
    'name' => 'TODO ime sajta',
    'base_url' => '',
    'default_lang' => 'en',
    'languages' => [
        'en' => ['prefix' => '', 'label' => 'English', 'locale' => 'en'],
    ],
    'description' => 'TODO opis sajta (50–160 znakova).',
    'timezone' => 'Europe/Belgrade',
    'title_format' => '{title} – {site}',

    // Jedan host i samo https; svaki drugi host dobija 404 bez sadržaja.
    'canonical_host' => 'example.com',
    'force_https' => true,
    'allowed_hosts' => ['example.com', 'www.example.com'],

    // Paket za hosting bez SSH-a (php engine/tools/package.php)
    'package' => ['name' => 'example-site'],
    // Folderi u docroot-u koji nisu deo koda (paket ih ne sadrži, objava ih ne dira), npr. ['downloads']
    'external_dirs' => [],

    'organization' => [],
    'logo' => null,
    'favicons' => [],
    'menus' => ['main' => [['label' => 'Home', 'url' => '/']]],
    'header_cta' => null,
    'footer' => [],

    'contact_email' => '',   // TODO: To za poruke kontakt forme
    'mail_from' => '',       // TODO: From = SMTP nalog; env MAIL_FROM / config.local.php imaju prednost
    'privacy_url' => '',

    'strings' => [],
];
