<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Statički fajlovi jezgra (app/assets) i teme (theme/assets, theme/public).
 * U produkciji ih `php tools/publish.php` kopira u public/; dok nisu objavljeni,
 * ruter ih služi direktno odavde (npr. lokalno sa `php -S`).
 */
final class Assets
{
    public const TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'txt' => 'text/plain; charset=utf-8',
        'xml' => 'application/xml; charset=utf-8',
        'webmanifest' => 'application/manifest+json',
        'pdf' => 'application/pdf',
    ];

    public function __construct(private readonly Config $config)
    {
    }

    /** Izvori u redosledu prednosti: [izvorni folder, javna putanja]. Tema prepisuje jezgro. */
    public function sources(): array
    {
        return [
            [dirname(__DIR__) . '/assets', '/assets'],
            [$this->config->path('theme/assets'), '/assets'],
            [$this->config->path('theme/public'), ''],
        ];
    }

    /** Pronalazi fajl za javnu putanju (npr. /assets/css/site.css ili /favicon.ico). */
    public function locate(string $path): ?string
    {
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            return null;
        }
        foreach (array_reverse($this->sources()) as [$dir, $prefix]) {
            if ($prefix !== '' && !str_starts_with($path, $prefix . '/')) {
                continue;
            }
            if ($prefix === '' && substr_count($path, '/') !== 1) {
                continue; // theme/public služi samo fajlove u korenu (favicon.ico, robots.txt)
            }
            $file = $dir . substr($path, strlen($prefix));
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    public function response(string $file, string $ifModifiedSince = ''): Response
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mtime = (int) filemtime($file);
        $headers = [
            'Content-Type' => self::TYPES[$ext] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
            'Last-Modified' => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($ifModifiedSince !== '' && strtotime($ifModifiedSince) >= $mtime) {
            return new Response(304, $headers);
        }
        $headers['Content-Length'] = (string) filesize($file);
        return new Response(200, $headers, '', $file);
    }

    /**
     * Kopira sve izvore u public/ (tema prepisuje jezgro). Vraća broj kopiranih fajlova.
     * Ne dira public/index.php, public/.htaccess ni foldere koji nisu iz izvora (npr. external_dirs).
     */
    public function publish(callable $log): int
    {
        $public = $this->config->path('public');
        $count = 0;
        foreach ($this->sources() as [$dir, $prefix]) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $rel = substr($file->getPathname(), strlen($dir));
                if ($prefix === '' && in_array($rel, ['/index.php', '/.htaccess'], true)) {
                    continue;
                }
                $target = $public . $prefix . $rel;
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0775, true);
                }
                if (!copy($file->getPathname(), $target)) {
                    throw new \RuntimeException("cannot copy to $target");
                }
                touch($target, $file->getMTime());
                $log($prefix . $rel);
                $count++;
            }
        }
        return $count;
    }
}
