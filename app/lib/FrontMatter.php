<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Zaglavlje sadržaja: ograničen podskup YAML-a između linija `---`.
 *   ključ: tekst            (navodnici nisu obavezni)
 *   ključ: 2026-12-02       (datum)
 *   ključ: [a, b, c]        (lista u jednom redu)
 * Nepoznato polje, dupli ključ ili pogrešan oblik vrednosti = greška.
 */
final class FrontMatter
{
    public const FIELDS = ['title', 'slug', 'url', 'date', 'updated', 'description', 'tags', 'lang',
        'translation_key', 'status', 'image', 'aliases', 'template', 'noindex'];
    public const PRODUCT_FIELDS = ['name', 'tagline', 'logo', 'accent', 'prices', 'buy_url', 'release'];
    public const LISTS = ['tags', 'aliases', 'prices'];
    public const DATES = ['date', 'updated'];
    public const STATUSES = ['draft', 'unlisted', 'published'];
    public const TEMPLATES = ['default', 'landing'];

    /** @return array{0: array<string, string|list<string>>, 1: string} [polja, telo] */
    public static function parse(string $raw, string $file, bool $product = false): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        if (!str_starts_with($raw, "---\n")) {
            throw new ContentError("$file: missing front matter (file must start with ---)");
        }
        $end = strpos($raw, "\n---\n", 3);
        if ($end === false) {
            if (str_ends_with($raw, "\n---")) {
                $end = strlen($raw) - 4;
            } else {
                throw new ContentError("$file: front matter is not closed with ---");
            }
        }
        $head = substr($raw, 4, $end - 4);
        $body = (string) substr($raw, $end + 5);

        $allowed = $product ? array_merge(self::FIELDS, self::PRODUCT_FIELDS) : self::FIELDS;
        $meta = [];
        foreach (explode("\n", $head) as $n => $line) {
            $lineNo = $n + 2;
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            if (!preg_match('/^([a-z_]+):(?:\s+(.*))?$/', $line, $m)) {
                throw new ContentError("$file:$lineNo: expected `key: value`");
            }
            $key = $m[1];
            $value = trim($m[2] ?? '');
            if (!in_array($key, $allowed, true)) {
                throw new ContentError("$file:$lineNo: unknown field `$key`");
            }
            if (array_key_exists($key, $meta)) {
                throw new ContentError("$file:$lineNo: duplicate field `$key`");
            }
            $isList = str_starts_with($value, '[');
            if (in_array($key, self::LISTS, true)) {
                if (!$isList || !str_ends_with($value, ']')) {
                    throw new ContentError("$file:$lineNo: `$key` must be a list like [a, b]");
                }
                $inner = trim(substr($value, 1, -1));
                $meta[$key] = $inner === '' ? [] : array_map([self::class, 'unquote'], array_map('trim', explode(',', $inner)));
                continue;
            }
            if ($isList) {
                throw new ContentError("$file:$lineNo: `$key` must not be a list");
            }
            $value = self::unquote($value);
            if (in_array($key, self::DATES, true) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                throw new ContentError("$file:$lineNo: `$key` must be a date YYYY-MM-DD");
            }
            $meta[$key] = $value;
        }

        if (($meta['title'] ?? '') === '') {
            throw new ContentError("$file: `title` is required");
        }
        if (!isset($meta['status'])) {
            throw new ContentError("$file: `status` is required (" . implode(', ', self::STATUSES) . ')');
        }
        if (!in_array($meta['status'], self::STATUSES, true)) {
            throw new ContentError("$file: unknown status `{$meta['status']}` (" . implode(', ', self::STATUSES) . ')');
        }
        if (isset($meta['template']) && !in_array($meta['template'], self::TEMPLATES, true)) {
            throw new ContentError("$file: unknown template `{$meta['template']}` (" . implode(', ', self::TEMPLATES) . ')');
        }
        if (isset($meta['noindex']) && !in_array($meta['noindex'], ['true', 'false'], true)) {
            throw new ContentError("$file: `noindex` must be true or false");
        }
        if (isset($meta['release']) && !preg_match('/^\d+\.\d+\.\d+$/', (string) $meta['release'])) {
            throw new ContentError("$file: `release` must be a version like 1.0.0");
        }
        if (isset($meta['url']) && !preg_match('#^/([a-z0-9._~-]+/)*$#', (string) $meta['url'])) {
            throw new ContentError("$file: `url` must be a path like /about/");
        }
        return [$meta, $body];
    }

    private static function unquote(string $v): string
    {
        $len = strlen($v);
        if ($len >= 2 && (($v[0] === '"' && $v[$len - 1] === '"') || ($v[0] === "'" && $v[$len - 1] === "'"))) {
            return substr($v, 1, -1);
        }
        return $v;
    }
}
