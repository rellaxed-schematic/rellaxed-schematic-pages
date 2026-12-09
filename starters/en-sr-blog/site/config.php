<?php
declare(strict_types=1);
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // only through index.php

// Site settings (English and Serbian with a blog (blog in English)). Values here are overridden by config.local.php and environment variables.
// Meaning and defaults of every key: engine/app/lib/Config.php. Brand colours and fonts: theme/assets/css/site.css.

return [
    'name' => 'Example Company',
    'base_url' => '',                 // empty = from canonical_host (production) or the request (local preview)
    'default_lang' => 'en',
    'languages' => [
        'en' => ['prefix' => '', 'label' => 'English', 'short' => 'EN', 'locale' => 'en'],
        // Serbian: pages under /sr/ (content/pages/sr/, content/legal/sr/). Keys below apply only to Serbian pages;
        // anything missing falls back to the shared (English) values.
        'sr' => [
            'prefix' => '/sr', 'label' => 'Srpski', 'short' => 'SR', 'locale' => 'sr-Latn',
            'menus' => ['main' => [
                ['label' => 'Početna', 'url' => '/sr/'],
                ['label' => 'O nama', 'url' => '/sr/o-nama/'],
                ['label' => 'Blog', 'url' => '/blog/'],
                ['label' => 'Kontakt', 'url' => '/sr/kontakt/'],
            ]],
            'header_cta' => ['label' => 'Pišite nam', 'url' => '/sr/kontakt/'],
            'footer' => [
                'company' => ['title' => 'Example Company', 'lines' => [
                    ['label' => 'Adresa', 'value' => '[ulica i broj, mesto]'],
                    ['label' => 'E-pošta', 'value' => 'office@example.com', 'url' => 'mailto:office@example.com'],
                ]],
                'columns' => [
                    ['title' => 'Strane', 'links' => [
                        ['label' => 'Početna', 'url' => '/sr/'],
                        ['label' => 'O nama', 'url' => '/sr/o-nama/'],
                        ['label' => 'Kontakt', 'url' => '/sr/kontakt/'],
                    ]],
                    ['title' => 'Pravno', 'links' => [
                        ['label' => 'Politika privatnosti', 'url' => '/sr/privatnost/'],
                        ['label' => 'Uslovi korišćenja', 'url' => '/sr/uslovi-koriscenja/'],
                    ]],
                ],
            ],
            'privacy_url' => '/sr/privatnost/',
            'strings' => [
                'lang_switch' => 'Jezik', 'menu' => 'Meni', 'main_menu' => 'Glavni meni', 'skip_to_content' => 'Pređi na sadržaj',
                'home_label' => 'Početna', 'date_format' => 'j. n. Y.', 'last_updated' => 'Poslednja izmena', 'updated' => 'Izmenjeno',
                'by' => 'Autor:', 'read_more' => 'Pročitajte više »',
                'not_found_title' => 'Strana nije pronađena', 'not_found_text' => 'Na ovoj adresi nema ničega.', 'not_found_home' => 'Nazad na početnu',
                'form_submit' => 'Pošalji', 'form_sent' => 'Hvala! Poruka je poslata. Odgovorićemo u najkraćem roku.',
                'form_failed' => 'Poruka nije mogla da bude poslata. Pišite nam direktno na {email}.', 'form_check' => 'Proverite označena polja.',
                'form_required' => 'Ovo polje je obavezno.', 'form_email' => 'Unesite ispravnu adresu e-pošte.', 'form_phone' => 'Unesite ispravan broj telefona.',
                'form_select' => 'Izaberite jednu od ponuđenih opcija.', 'form_links' => 'Poruka sadrži previše linkova (najviše {max}).',
                'form_too_long' => 'Tekst je predugačak (najviše {max} znakova).', 'form_expired' => 'Forma je istekla. Pošaljite je ponovo.',
                'form_privacy' => 'Podatke koje pošaljete koristimo samo da bismo odgovorili na vaš upit.', 'form_privacy_link' => 'Politika privatnosti',
                'form_subject' => '[example.com] Upit: {name}',
            ],
        ],
    ],
    'description' => 'Example Company - a short description of the company, between 50 and 160 characters.',
    'timezone' => 'Europe/Belgrade',
    'title_format' => '{title} - {site}',

    // One host and https only; any other host gets a 404 without content.
    'canonical_host' => 'example.com',
    'force_https' => true,
    'allowed_hosts' => ['example.com', 'www.example.com'],

    // Package for hosting without SSH (php engine/tools/package.php -> dist/<name>-<date>-<commit>.zip)
    'package' => ['name' => 'example-site'],
    // Folders in the docroot that are not part of the site (downloads etc.): never packaged or deleted.
    'external_dirs' => [],

    // JSON-LD Organization. Fill in only verified data.
    'organization' => [
        'name' => 'Example Company',
        'logo' => 'img/logo.svg',
        'email' => 'office@example.com',
    ],
    // Blog: articles in content/blog/<slug>/index.md. per_page = articles per list page; tag_min_index = minimum
    // articles for a tag page to be indexed. The feed (/feed.xml), the RSS icon and the RSS link exist only with articles.
    'blog' => ['per_page' => 6, 'tag_min_index' => 3],
    'author' => ['name' => 'Example Company', 'url' => '/about/'],

    'logo' => ['src' => 'img/logo.svg', 'alt' => 'Example Company', 'width' => 320, 'height' => 64],
    'og_image' => 'img/illustration-1.svg',
    'favicons' => [],

    'menus' => [
        'main' => [
            ['label' => 'Home', 'url' => '/'],
            ['label' => 'About', 'url' => '/about/'],
            ['label' => 'Components', 'url' => '/components/'],
            ['label' => 'Blog', 'url' => '/blog/'],
            ['label' => 'Contact', 'url' => '/contact/'],
        ],
    ],
    'header_cta' => ['label' => 'Get in touch', 'url' => '/contact/'],

    'footer' => [
        'company' => [
            'title' => 'Example Company',
            'lines' => [
                ['label' => 'Address', 'value' => '[street and number, city]'],
                ['label' => 'Email', 'value' => 'office@example.com', 'url' => 'mailto:office@example.com'],
            ],
        ],
        'columns' => [
            ['title' => 'Pages', 'links' => [
                ['label' => 'Home', 'url' => '/'],
                ['label' => 'About', 'url' => '/about/'],
                ['label' => 'Contact', 'url' => '/contact/'],
            ]],
            ['title' => 'Legal', 'links' => [
                ['label' => 'Privacy Policy', 'url' => '/privacy/'],
                ['label' => 'Terms of Use', 'url' => '/terms/'],
            ]],
        ],
        'social' => [],
    ],

    'contact_email' => 'office@example.com',   // recipient(s) of the contact form: one address, a list, or "a@x, b@y"
    'privacy_url' => '/privacy/',              // link below the form

    'strings' => [
        'form_subject' => '[example.com] Inquiry: {name}',
    ],
];
