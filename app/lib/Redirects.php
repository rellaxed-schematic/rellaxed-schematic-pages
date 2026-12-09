<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Preusmerenja iz site/redirects.txt. Jedno pravilo po redu: `od do [kod]`, # je komentar.
 *   od:  tačna putanja (/staro/), sa * kao džokerom (/wp-admin*, * /feed/ bez razmaka),
 *        ili sa upitom (/?p=15 = putanja / i parametar p=15; /?p=* = bilo koja vrednost p).
 *   do:  putanja ili puna adresa; `-` kad je kod 410.
 *   kod: 301 (podrazumevano), 302, 307, 308 ili 410.
 * Prvo pravilo koje se poklopi pobeđuje.
 */
final class Redirects
{
    /** @var list<array{from: string, re: string, query: ?array, to: string, code: int, line: int}> */
    private array $rules = [];

    public function __construct(private readonly string $file)
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $n => $line) {
            $line = trim((string) preg_replace('/(^|\s)#.*$/', '', $line));
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $line);
            $where = basename(dirname($file)) . '/' . basename($file) . ':' . ($n + 1);
            if (count($parts) < 2 || count($parts) > 3) {
                throw new ContentError("$where: expected `from to [code]`");
            }
            $code = (int) ($parts[2] ?? 301);
            if (!in_array($code, [301, 302, 307, 308, 410], true)) {
                throw new ContentError("$where: unsupported code $code");
            }
            if ($code !== 410 && $parts[1] === '-') {
                throw new ContentError("$where: target `-` is only allowed with 410");
            }
            [$path, $query] = array_pad(explode('?', $parts[0], 2), 2, null);
            $q = null;
            if ($query !== null) {
                [$k, $v] = array_pad(explode('=', $query, 2), 2, '*');
                $q = [$k, $v];
            }
            $re = '#^' . str_replace('\*', '.*', preg_quote($path, '#')) . '$#';
            $this->rules[] = ['from' => $parts[0], 're' => $re, 'query' => $q, 'to' => $parts[1], 'code' => $code, 'line' => $n + 1];
        }
    }

    /** @return array{to: string, code: int}|null */
    public function match(string $path, array $query): ?array
    {
        foreach ($this->rules as $r) {
            if (!preg_match($r['re'], $path)) {
                continue;
            }
            if ($r['query'] !== null) {
                [$k, $v] = $r['query'];
                if (!isset($query[$k]) || ($v !== '*' && (string) $query[$k] !== $v)) {
                    continue;
                }
            } elseif ($path === '/' && $query !== [] && $r['from'] === '/') {
                continue;
            }
            return ['to' => $r['to'], 'code' => $r['code']];
        }
        return null;
    }

    /** @return list<array{from: string, to: string, code: int, line: int}> */
    public function rules(): array
    {
        return array_map(fn($r) => ['from' => $r['from'], 'to' => $r['to'], 'code' => $r['code'], 'line' => $r['line']], $this->rules);
    }
}
