<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ili komandne linije

/**
 * Najava novog članka mejlom (app/cli/announce.php, na hostingu private/app/cli/announce.php iz cron-a): članci objavljeni na zadati dan, provera da su vidljivi
 * na produkciji (strana i og:image vraćaju 200) i poruka sa linkom i tekstom za LinkedIn iz linkedin.md.
 *
 * linkedin.md (pored index.md članka) je privatna beleška: ruter ne služi .md fajlove iz foldera članka, na serveru je
 * samo ispod private/ (zabranjeno spolja), a nije ni strana (nema je u spiskovima, sitemap-u ni feed-u).
 */
final class Announce
{
    public const NOTES = 'linkedin.md';

    /**
     * Objavljeni (status published) članci čiji je datum objave tačno $date, najnoviji redom kao u fajlovima.
     * @return list<Page>
     */
    public static function posts(Content $content, string $date): array
    {
        return array_values(array_filter($content->all(), fn(Page $p) => $p->type === 'blog'
            && $p->status() === 'published' && $p->date() === $date));
    }

    /** Tekst za LinkedIn: sve od prvog naslova „## …” do kraja, doslovno (bez komentara i praznina pre njega); null ako fajla nema. */
    public static function notes(Page $p): ?string
    {
        $file = $p->dir !== null ? $p->dir . '/' . self::NOTES : null;
        if ($file === null || !is_file($file)) {
            return null;
        }
        $text = str_replace("\r\n", "\n", (string) file_get_contents($file));
        $pos = preg_match('/^## /m', $text, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : 0;
        return rtrim(substr($text, $pos)) . "\n";
    }

    /** Podsetnici sa datumom: content/reminders/YYYY-MM-DD.md (privatni, kao linkedin.md: nisu strane, ruter ih ne služi). */
    public const REMINDERS = 'content/reminders';
    /** Oznaka „već poslato” (članci preko web adrese, podsetnici i iz CLI-ja): slug ili reminder:<datum> => vreme. */
    public const STATE = 'var/announce-sent.json';

    /**
     * Podsetnik za dan: naslov iz prvog reda „# Naslov”, telo = ostatak fajla kao običan tekst; null ako fajla nema.
     * @return array{key: string, subject: string, body: string}|null
     */
    public static function reminder(Config $config, string $date): ?array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        $file = $config->path(self::REMINDERS . "/$date.md");
        if (!is_file($file)) {
            return null;
        }
        $text = rtrim(str_replace("\r\n", "\n", (string) file_get_contents($file))) . "\n";
        // Prvi red „# Naslov” ide u temu mejla, a ne u telo (prazni redovi posle njega se takođe izostavljaju).
        $title = $date;
        if (preg_match('/\A\s*#\s+(.+?)[ \t]*(\n|\z)/', $text, $m)) {
            $title = $m[1];
            $text = ltrim(substr($text, strlen($m[0])), "\n");
        }
        return ['key' => "reminder:$date", 'subject' => 'Podsetnik: ' . $title, 'body' => $text];
    }

    /** @return array<string, array<string, string>> */
    public static function sentState(Config $config): array
    {
        $file = $config->path(self::STATE);
        $state = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        return is_array($state) ? $state : [];
    }

    /** Upisuje oznaku „poslato”; false ako var/ nije upisiv. */
    public static function markSent(Config $config, string $key, array $info): bool
    {
        $dir = $config->path('var');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $state = self::sentState($config);
        $state[$key] = $info;
        return @file_put_contents($config->path(self::STATE), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX) !== false;
    }

    public const SEPARATOR = '----------------------------------------';

    /**
     * Poruka: link, pa odeljci iz linkedin.md (## Firma, ## Lični komentar) odvojeni praznim redom i linijom, da se svaki
     * kopira u celosti. $note (npr. kako se bira oznaka stranice) ide kao zaseban red iznad drugog odeljka (lični komentar).
     * @return array{subject: string, body: string}
     */
    public static function message(Page $p, string $url, ?string $notes, string $note = ''): array
    {
        $body = $url . "\n";
        if ($notes === null) {
            $body .= "\nTekst za LinkedIn ne postoji (content/blog/" . basename((string) $p->dir) . '/' . self::NOTES . ").\n";
        } else {
            $sections = preg_split('/^(?=## )/m', $notes, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach (array_values($sections) as $i => $section) {
                $body .= "\n" . self::SEPARATOR . "\n\n";
                if ($i === 1 && $note !== '') {
                    $body .= $note . "\n\n";
                }
                $body .= rtrim($section) . "\n";
            }
        }
        return ['subject' => 'Novi članak: ' . $p->title(), 'body' => $body];
    }

    /**
     * Da li je članak vidljiv na produkciji: strana vraća 200 i ima og:image koji vraća 200.
     * Do $tries pokušaja, između njih $sleep($delay). Vraća null ako je vidljiv, inače opis poslednje greške.
     * @param callable(string): array{status: int, body: string, error?: string} $fetch
     * @param callable(int): void $sleep
     */
    public static function check(callable $fetch, string $url, int $tries, int $delay, callable $sleep): ?string
    {
        $error = 'nije provereno';
        for ($i = 1; $i <= $tries; $i++) {
            if ($i > 1) {
                $sleep($delay);
            }
            $r = $fetch($url);
            if ($r['status'] !== 200) {
                $error = "članak vraća " . ($r['status'] ?: ($r['error'] ?? 'grešku veze'));
                continue;
            }
            if (!preg_match('/<meta property="og:image" content="([^"]+)"/', $r['body'], $m)) {
                $error = 'strana nema og:image (možda nije članak ili je anti-bot strana hostinga)';
                continue;
            }
            $img = html_entity_decode($m[1], ENT_QUOTES);
            $ri = $fetch($img);
            if ($ri['status'] !== 200) {
                $error = "og:image ($img) vraća " . ($ri['status'] ?: ($ri['error'] ?? 'grešku veze'));
                continue;
            }
            return null;
        }
        return $error;
    }

    /**
     * Jednostavan HTTP GET (bez curl-a): status i telo; $resolve = IP adresa na koju idu svi zahtevi
     * (Host i SNI ostaju pravi), kao deploycheck --resolve.
     * @return array{status: int, body: string, error: string}
     */
    public static function get(string $url, ?string $resolve = null): array
    {
        $http = ['method' => 'GET', 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20,
            'user_agent' => 'announce', 'protocol_version' => 1.1, 'header' => "Connection: close\r\n"];
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        if ($resolve !== null && preg_match('#^(https?)://([^/:]+)(:\d+)?(.*)$#i', $url, $u)) {
            $ip = str_contains($resolve, ':') ? "[$resolve]" : $resolve;
            $http['header'] .= 'Host: ' . $u[2] . ($u[3] ?? '') . "\r\n";
            $ssl['peer_name'] = $u[2];
            $url = $u[1] . '://' . $ip . ($u[3] ?? '') . $u[4];
        }
        $error = '';
        set_error_handler(function (int $no, string $msg) use (&$error): bool {
            $error = (string) preg_replace('/^.*?: /', '', $msg);
            return true;
        });
        $stream = fopen($url, 'r', false, stream_context_create(['http' => $http, 'ssl' => $ssl]));
        restore_error_handler();
        if ($stream === false) {
            return ['status' => 0, 'body' => '', 'error' => $error !== '' ? $error : 'veza nije uspela'];
        }
        $meta = stream_get_meta_data($stream);
        $body = (string) stream_get_contents($stream);
        fclose($stream);
        $status = 0;
        foreach ((array) ($meta['wrapper_data'] ?? []) as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return ['status' => $status, 'body' => $body, 'error' => ''];
    }
}
