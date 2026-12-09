<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Podešavanja: podrazumevane vrednosti jezgra ← site/config.php ← config.local.php ← env.
 * Sve što je specifično za sajt (ime, meniji, podaci firme…) dolazi iz site/config.php.
 */
final class Config
{
    /** Env promenljive koje prepisuju podešavanja (env ime => ključ). */
    private const ENV = [
        'BASE_URL' => 'base_url',
        'SITE_ENV' => 'env',
        'SHOW_DRAFTS' => 'show_drafts',
        'MAIL_TRANSPORT' => 'mail_transport',
        'SMTP_HOST' => 'smtp_host',
        'SMTP_PORT' => 'smtp_port',
        'SMTP_USER' => 'smtp_user',
        'SMTP_PASS' => 'smtp_pass',
        'SMTP_SECURE' => 'smtp_secure',
        'TRUSTED_PROXIES' => 'trusted_proxies',
        'CONTACT_EMAIL' => 'contact_email',
        'FORM_SECRET' => 'form_secret',
        'MAIL_FROM' => 'mail_from',
        'ANNOUNCE_TO' => 'announce_to',
        'ANNOUNCE_KEY' => 'announce_key',
        'CANONICAL_HOST' => 'canonical_host',
        'FORCE_HTTPS' => 'force_https',
        'ALLOWED_HOSTS' => 'allowed_hosts',
    ];

    private const DEFAULTS = [
        'name' => 'Site',
        'base_url' => '',          // prazno = izvodi se iz zahteva
        'env' => 'prod',           // prod | dev (dev ispisuje greške sadržaja na strani)
        'show_drafts' => '0',      // 1 = nacrti i zakazani članci se vide (samo lokalno)
        'timezone' => 'UTC',
        'today' => '',             // za testove: zamena za današnji datum (YYYY-MM-DD)
        'default_lang' => 'en',
        'languages' => ['en' => ['prefix' => '', 'label' => 'English', 'locale' => 'en']],
        'description' => '',
        'title_format' => '{title} – {site}',
        'logo' => null,            // ['src' => 'img/…', 'alt' => …, 'width' => …, 'height' => …]
        'og_image' => '',          // podrazumevana slika za deljenje (putanja u assets/)
        'favicons' => [],
        'menus' => [],             // 'main' => [['label' => …, 'url' => …], …]
        'header_cta' => null,      // ['label' => …, 'url' => …]
        'footer' => [],
        'organization' => [],      // JSON-LD Organization: name, legal_name, url, logo, email, address, same_as
        'author' => [],            // podrazumevani autor članaka: name, url
        'blog' => ['per_page' => 6, 'tag_min_index' => 3, 'enabled' => false], // enabled: blog (feed) i bez ijednog članka
        'contact_email' => '',
        'mail_from' => '',          // From za poruke forme (npr. SMTP nalog); prazno = smtp_user, pa contact_email
        'announce_to' => '',        // primalac najave članka (app/cli/announce.php, announce_path); prazno = mail_from
        'announce_path' => '',      // web adresa najave za spoljni cron (npr. /announce); radi samo uz announce_key
        'announce_key' => '',       // tajni ključ te adrese (najmanje 32 znaka) – SAMO u config.local.php ili env
        'form_secret' => '',        // HMAC tajna forme; prazno = var/form-secret (pravi se jednom)
        'privacy_url' => '',        // link u napomeni ispod forme
        'mail_transport' => '',    // smtp | mail | file; '' = nije podešeno (forma: poruka posetiocu, greška u log)
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_secure' => 'tls',
        'trusted_proxies' => '',
        'canonical_host' => '',    // npr. example.com: drugi host (www.) → 301 na ovaj; '' ili off = isključeno
        'force_https' => '0',      // 1 = http → 301 na https (HTTPS iza proksija samo uz TRUSTED_PROXIES)
        'allowed_hosts' => [],     // npr. ['example.com', 'www.example.com']: drugi host → 404 bez sadržaja; [] = svi
        'package' => [],           // tools/package.php: name (ime zip-a)
        'strings' => [],           // prevodi tekstova jezgra; po jeziku: languages.<lang>.strings
    ];

    private array $data;
    public readonly string $root;

    private function __construct(string $root, array $data)
    {
        $this->root = $root;
        $this->data = $data;
    }

    public static function load(string $root): self
    {
        $data = self::DEFAULTS;
        // config.local.php: u korenu sajta, ili pored index.php (paket: koren foldera domena, van private/).
        $local = defined('SITE_LOCAL_CONFIG') ? [(string) constant('SITE_LOCAL_CONFIG')] : [];
        foreach (array_unique([$root . '/site/config.php', $root . '/config.local.php', ...$local]) as $file) {
            if (is_file($file)) {
                $more = require $file;
                if (!is_array($more)) {
                    throw new ContentError(basename($file) . ' must return an array');
                }
                $data = array_replace($data, $more);
            }
        }
        foreach (self::ENV as $env => $key) {
            $value = getenv($env);
            if ($value !== false && $value !== '') {
                $data[$key] = $value;
            }
        }
        return (new self($root, $data))->normalized();
    }

    /** Kopija sa izmenjenim vrednostima (testovi, alati). */
    public function with(array $override): self
    {
        return (new self($this->root, array_replace($this->data, $override)))->normalized();
    }

    private function normalized(): self
    {
        $this->data['env'] = $this->data['env'] === 'dev' ? 'dev' : 'prod';
        $this->data['show_drafts'] = in_array((string) $this->data['show_drafts'], ['1', 'true', 'yes'], true) ? '1' : '0';
        $this->data['force_https'] = in_array(strtolower((string) $this->data['force_https']), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
        $host = strtolower(trim((string) $this->data['canonical_host']));
        $this->data['canonical_host'] = in_array($host, ['off', '-', 'none', 'false', '0'], true) ? '' : rtrim($host, '.');
        $hosts = $this->data['allowed_hosts'];
        $hosts = is_array($hosts) ? $hosts : (preg_split('/[\s,]+/', strtolower(trim((string) $hosts))) ?: []);
        $hosts = array_values(array_filter(array_map(fn($h) => rtrim(strtolower(trim((string) $h)), '.'), $hosts), fn($h) => !in_array($h, ['', 'off', '*', '-'], true)));
        $this->data['allowed_hosts'] = $hosts;
        $this->data['blog'] = array_replace(self::DEFAULTS['blog'], (array) $this->data['blog']);
        return $this;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function isDev(): bool
    {
        return $this->data['env'] === 'dev';
    }

    public function showDrafts(): bool
    {
        return $this->data['show_drafts'] === '1';
    }

    /** Današnji datum u vremenskoj zoni sajta (YYYY-MM-DD). */
    public function today(): string
    {
        if ($this->data['today'] !== '') {
            return (string) $this->data['today'];
        }
        return (new \DateTimeImmutable('now', new \DateTimeZone((string) $this->data['timezone'])))->format('Y-m-d');
    }

    /** Tekst jezgra; prvo languages.<lang>.strings, pa strings, pa podrazumevani. */
    public function string(string $key, string $default, ?string $lang = null): string
    {
        $lang ??= (string) $this->data['default_lang'];
        $byLang = $this->data['languages'][$lang]['strings'][$key] ?? null;
        return (string) ($byLang ?? $this->data['strings'][$key] ?? $default);
    }

    /** Podešavanje po jeziku: languages.<lang>.<key>, inače <key> (npr. menus, header_cta, footer). */
    public function forLang(string $key, ?string $lang = null, mixed $default = null): mixed
    {
        $lang ??= (string) $this->data['default_lang'];
        return $this->data['languages'][$lang][$key] ?? $this->data[$key] ?? $default;
    }

    public function languages(): array
    {
        return (array) $this->data['languages'];
    }

    public function prefix(string $lang): string
    {
        return (string) ($this->data['languages'][$lang]['prefix'] ?? '');
    }

    public function path(string $relative = ''): string
    {
        return $this->root . ($relative === '' ? '' : '/' . ltrim($relative, '/'));
    }
}
