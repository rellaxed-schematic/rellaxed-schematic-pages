<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * UTF-8 bez mbstring-a (jezgro radi samo sa osnovnim ekstenzijama: PCRE sa /u je uvek tu).
 * Dužina i isecanje broje znakove (kodne tačke), kao mb_strlen/mb_substr; znak se nikad ne seče na pola.
 * Neispravan UTF-8 se prvo popravlja (neispravni bajtovi → U+FFFD), kao mb_scrub.
 */
final class Utf8
{
    public static function scrub(string $s): string
    {
        if ($s === '' || preg_match('//u', $s) === 1) {
            return $s;
        }
        // htmlspecialchars sa ENT_SUBSTITUTE menja neispravne nizove sa U+FFFD (ext/standard).
        return htmlspecialchars_decode(htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);
    }

    public static function length(string $s): int
    {
        if ($s === '') {
            return 0;
        }
        return (int) preg_match_all('/./su', self::scrub($s));
    }

    /** Kao mb_substr($s, $start, $length) za $start ≥ 0. */
    public static function substr(string $s, int $start, ?int $length = null): string
    {
        $s = self::scrub($s);
        if ($start === 0 && ($length === null || strlen($s) <= $length)) {
            return $s; // brzo: bajtova ≤ $length ⇒ i znakova ≤ $length
        }
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode('', array_slice($chars, $start, $length));
    }
}
