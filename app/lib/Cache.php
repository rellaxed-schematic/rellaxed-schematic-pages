<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/** Keš u var/cache. Ako var/ nije upisiv, keš se tiho preskače. */
final class Cache
{
    private ?string $dir;

    public function __construct(Config $config)
    {
        $dir = $config->path('var/cache');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->dir = (is_dir($dir) && is_writable($dir)) ? $dir : null;
    }

    public function remember(string $key, callable $make): string
    {
        if ($this->dir === null) {
            return $make();
        }
        $file = $this->dir . '/' . sha1($key) . '.html';
        if (is_file($file)) {
            $hit = @file_get_contents($file);
            if ($hit !== false) {
                return $hit;
            }
        }
        $value = $make();
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $value) !== false) {
            @rename($tmp, $file);
        }
        return $value;
    }
}
