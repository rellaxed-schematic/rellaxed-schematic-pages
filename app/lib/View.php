<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Šabloni i pomoćne funkcije za njih.
 * Šablon `ime` se traži prvo u theme/templates/ime.php, pa u app/templates/ime.php.
 */
final class View
{
    private string $basePath;
    private string $baseUrl;
    public string $currentPath = '/';
    public string $lang = '';
    /** @var list<string> jezici koji imaju blog (RSS oznaka u <head>) */
    public array $feedLangs = [];
    /** Prekidač jezika: jezik => adresa iste strane na tom jeziku (inače početna tog jezika). Popunjava App. */
    public array $alternates = [];

    public function __construct(public readonly Config $config, string $baseUrl)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->basePath = rtrim((string) parse_url($this->baseUrl, PHP_URL_PATH), '/');
    }

    public function find(string $name): string
    {
        if (!preg_match('#^[a-z0-9/_-]+$#', $name)) {
            throw new ContentError("invalid template name `$name`");
        }
        foreach ([$this->config->path("theme/templates/$name.php"), dirname(__DIR__) . "/templates/$name.php"] as $file) {
            if (is_file($file)) {
                return $file;
            }
        }
        throw new ContentError("template `$name` not found");
    }

    public function render(string $name, array $vars = []): string
    {
        $v = $this;
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $this->find($name);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }

    /** Putanja sajta → adresa sa BASE_URL putanjom (radi i u podfolderu). */
    public function url(string $path): string
    {
        if ($path === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|\#)#i', $path)) {
            return $path;
        }
        return $this->basePath . '/' . ltrim($path, '/');
    }

    /** Apsolutna adresa (za canonical i sl.). */
    public function absolute(string $path): string
    {
        $origin = preg_replace('#^([a-z]+://[^/]+).*$#i', '$1', $this->baseUrl);
        return $origin . $this->url($path);
    }

    /** Adresa fajla iz assets/ sa verzijom (vreme izmene) za keš pregledača. */
    public function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $version = '';
        foreach ([$this->config->path("public/assets/$path"), $this->config->path("theme/assets/$path"), dirname(__DIR__) . "/assets/$path"] as $file) {
            if (is_file($file)) {
                $version = '?v=' . filemtime($file);
                break;
            }
        }
        return $this->url("/assets/$path") . $version;
    }

    public function e(mixed $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Inline SVG ikonica iz app/icons/ (ili theme/icons/ ako postoji). */
    public function icon(string $name, string $class = 'icon'): string
    {
        static $cache = [];
        if (!preg_match('/^[a-z0-9-]+$/', $name)) {
            throw new ContentError("invalid icon name `$name`");
        }
        if (!isset($cache[$name])) {
            $file = $this->config->path("theme/icons/$name.svg");
            if (!is_file($file)) {
                $file = dirname(__DIR__) . "/icons/$name.svg";
            }
            if (!is_file($file)) {
                throw new ContentError("icon `$name` not found");
            }
            $cache[$name] = trim((string) file_get_contents($file));
        }
        return preg_replace('/^<svg /', '<svg class="' . $this->e($class) . '" aria-hidden="true" focusable="false" ', $cache[$name], 1);
    }

    public function isActive(string $url): bool
    {
        // Početna strana jezika (/, /sr/, …) je aktivna samo na tačno toj adresi; ostale stavke i na podstranama (Blog u članku).
        foreach ($this->config->languages() as $l => $_) {
            if ($url === $this->config->prefix((string) $l) . '/') {
                return $this->currentPath === $url;
            }
        }
        if ($url === '/') {
            return $this->currentPath === '/';
        }
        return str_starts_with($this->currentPath, $url);
    }

    /** Ugrađene putanje u HTML-u (href/src/srcset koje počinju sa /) dobijaju BASE_URL putanju. */
    public function rebase(string $html): string
    {
        if ($this->basePath === '') {
            return $html;
        }
        return (string) preg_replace('#\b(href|src|action)="/(?!/)#', '$1="' . $this->basePath . '/', $html);
    }

    public function string(string $key, string $default): string
    {
        return $this->config->string($key, $default, $this->lang !== '' ? $this->lang : null);
    }

    /** Datum YYYY-MM-DD u čitljivom obliku (format iz strings.date_format, podrazumevano „M j, Y”). */
    public function date(string $ymd): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
        return $d ? $d->format($this->string('date_format', 'M j, Y')) : $ymd;
    }
}
