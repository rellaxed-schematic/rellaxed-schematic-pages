<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Obrada <img> u sadržaju strane: dodaje width/height (getimagesize; za SVG iz viewBox) i
 * loading="lazy" svima osim prvoj slici na strani ako je u prvom bloku (heroj; ona se učitava odmah). Ako pored slike postoji
 * varijanta „ime@2x.ext” (bitmapa), dodaje srcset sa 1x i 2x.
 */
final class Images
{
    /** @param callable(string): ?string $locate  javna putanja → fajl na disku */
    public function __construct(private $locate)
    {
    }

    public function process(string $html): string
    {
        $first = true;
        // Granica prvog bloka: drugi <section> (ako ga nema, cela strana).
        $second = preg_match_all('/<section\b/i', $html, $sm, PREG_OFFSET_CAPTURE) >= 2 ? $sm[0][1][1] : PHP_INT_MAX;
        return (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $m) use (&$first, $second): string {
            $tag = $m[0][0];
            if ($m[0][1] >= $second) {
                $first = false; // prva slika je ispod prvog bloka: i ona je lenja
            }
            if (!preg_match('/\swidth="/i', $tag) && preg_match('/\ssrc="([^"]+)"/i', $tag, $src)) {
                $size = $this->size(html_entity_decode($src[1], ENT_QUOTES));
                if ($size !== null) {
                    $tag = preg_replace('/^<img\b/i', '<img width="' . $size[0] . '" height="' . $size[1] . '"', $tag);
                }
            }
            if (!preg_match('/\ssrcset="/i', $tag) && preg_match('/\ssrc="([^"]+)"/i', $tag, $src)) {
                $retina = $this->retina(html_entity_decode($src[1], ENT_QUOTES));
                if ($retina !== null) {
                    $set = $src[1] . ' 1x, ' . htmlspecialchars($retina, ENT_QUOTES) . ' 2x';
                    $tag = preg_replace('/^<img\b/i', '<img srcset="' . $set . '"', $tag);
                }
            }
            $tag = (string) preg_replace('/\sloading="[^"]*"/i', '', $tag);
            if (!$first) {
                $tag = (string) preg_replace('/^<img\b/i', '<img loading="lazy" decoding="async"', $tag);
            }
            $first = false;
            return $tag;
        }, $html, -1, $count, PREG_OFFSET_CAPTURE);
    }

    /** Javna adresa varijante „@2x” ako postoji (samo bitmape: jpg, png, webp, gif, avif). */
    public function retina(string $src): ?string
    {
        if (preg_match('#^([a-z]+:)?//#i', $src) || !preg_match('#^(.+?)(\.(?:jpe?g|png|webp|gif|avif))(\?.*)?$#i', $src, $m) || str_ends_with($m[1], '@2x')) {
            return null;
        }
        $candidate = $m[1] . '@2x' . $m[2];
        return ($this->locate)((string) parse_url($candidate, PHP_URL_PATH)) !== null ? $candidate : null;
    }

    /** @return array{0: int, 1: int}|null */
    public function size(string $src): ?array
    {
        if (preg_match('#^([a-z]+:)?//#i', $src)) {
            return null;
        }
        $path = (string) parse_url($src, PHP_URL_PATH);
        $file = ($this->locate)($path);
        if ($file === null) {
            return null;
        }
        return self::fileSize($file);
    }

    /** @return array{0: int, 1: int}|null */
    public static function fileSize(string $file): ?array
    {
        if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
            $svg = (string) file_get_contents($file, false, null, 0, 4096);
            if (preg_match('/viewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $svg, $m)) {
                return [(int) round((float) $m[1]), (int) round((float) $m[2])];
            }
            return null;
        }
        $info = @getimagesize($file);
        return $info ? [(int) $info[0], (int) $info[1]] : null;
    }
}
