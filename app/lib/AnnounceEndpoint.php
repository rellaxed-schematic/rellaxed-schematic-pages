<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Najava članka preko web adrese (za hosting bez cron-a: poziva je spoljni cron servis jednom dnevno).
 *
 * Uključeno samo kad su podešeni announce_path (site/config.php) i announce_key (config.local.php ili env
 * ANNOUNCE_KEY, najmanje 32 znaka). Ključ: ?key=… ili zaglavlje X-Announce-Key, poređenje hash_equals.
 * Isključeno, pogrešan ili nedostajući ključ, ili previše pogrešnih pokušaja sa iste adrese → null (ruter vraća
 * istu stranu 404 kao za nepostojeću adresu).
 *
 * Datum se ne prima spolja: uvek današnji po timezone sajta. Svaki članak se najavljuje jednom: posle uspešnog
 * slanja slug i vreme idu u var/announce-sent.json; ponovni poziv vraća „already sent”. Odgovor je kratak
 * text/plain bez adresa, lozinki i putanja; greška → 500, da je spoljni servis prijavi.
 * Provera vidljivosti, poruka i linkedin.md su isti kao u app/cli/announce.php (klasa Announce).
 */
final class AnnounceEndpoint
{
    public const MIN_KEY = 32;
    public const RATE_MAX = 10;        // pogrešnih ključeva po IP adresi …
    public const RATE_WINDOW = 3600;   // … na sat; posle toga 404 bez provere

    private readonly int $now;

    /**
     * @param \Closure(string): array{status: int, body: string} $fetch  GET apsolutne adrese ovog sajta (interno, kroz ruter)
     * @param \Closure(string): string $absolute  apsolutna adresa za putanju
     */
    public function __construct(
        private readonly Config $config,
        private readonly Content $content,
        private readonly \Closure $fetch,
        private readonly \Closure $absolute,
        ?int $now = null,
    ) {
        $this->now = $now ?? time();
    }

    /** Putanja endpoint-a ('' = isključeno): announce_path bez kose crte na kraju, i ključ dovoljno dug. */
    public static function path(Config $config): string
    {
        $path = trim((string) $config->get('announce_path'));
        if ($path === '' || strlen((string) $config->get('announce_key')) < self::MIN_KEY) {
            return '';
        }
        return '/' . trim($path, '/');
    }

    /** null = 404 (ruter odgovara kao za nepostojeću stranu). */
    public function handle(string $method, array $query, array $server, string $ip): ?Response
    {
        $key = (string) $this->config->get('announce_key');
        if (strlen($key) < self::MIN_KEY || $method !== 'GET') {
            return null;
        }
        if ($this->failures($ip, $key, false) >= self::RATE_MAX) {
            return null; // previše pogrešnih pokušaja: bez provere ključa
        }
        $given = $query['key'] ?? ($server['HTTP_X_ANNOUNCE_KEY'] ?? '');
        if (!is_string($given) || !hash_equals($key, $given)) {
            $this->failures($ip, $key, true);
            return null;
        }
        return $this->run();
    }

    private function run(): Response
    {
        $dir = $this->config->path('var');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return $this->reply(500, ['error: state not writable']);
        }
        // Jedan poziv u isto vreme (dva istovremena poziva ne šalju dva mejla).
        $lock = @fopen("$dir/announce.lock", 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return $this->reply(500, ['error: state not writable']);
        }
        try {
            return $this->announce();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function announce(): Response
    {
        $date = $this->config->today();
        $posts = Announce::posts($this->content, $date);
        $reminder = Announce::reminder($this->config, $date);
        if (!$posts && $reminder === null) {
            return $this->reply(200, ['nothing today']);
        }
        $state = Announce::sentState($this->config);
        $to = (string) $this->config->get('announce_to') ?: (string) $this->config->get('mail_from');
        if ($to === '') {
            return $this->reply(500, ['error: recipient not configured']);
        }
        $lines = [];
        $failed = false;
        foreach ($posts as $p) {
            $slug = basename($p->url);
            if (isset($state[$slug])) {
                $lines[] = "already sent: $slug";
                continue;
            }
            $url = ($this->absolute)($p->url);
            $error = Announce::check($this->fetch, $url, 1, 0, function (int $s): void {});
            if ($error !== null) {
                $this->log("$slug: $error");
                $lines[] = "error: article not visible: $slug";
                $failed = true;
                continue;
            }
            $msg = Announce::message($p, $url, Announce::notes($p),
                $this->config->string('announce_note', 'Napomena: pri kucanju @oznake izaberi stranicu sa spiska koji LinkedIn ponudi.', $p->lang));
            $result = $this->send($to, $msg['subject'], $msg['body'], $slug, ['date' => $p->date(), 'sent_at' => gmdate('c', $this->now)]);
            $lines[] = $result === null ? "sent: $slug" : "error: $result: $slug";
            $failed = $failed || $result !== null;
        }
        if ($reminder !== null) {
            if (isset($state[$reminder['key']])) {
                $lines[] = "reminder already sent: $date";
            } else {
                $result = $this->send($to, $reminder['subject'], $reminder['body'], $reminder['key'], ['date' => $date, 'sent_at' => gmdate('c', $this->now)]);
                $lines[] = $result === null ? "reminder sent: $date" : "error: reminder $result: $date";
                $failed = $failed || $result !== null;
            }
        }
        return $this->reply($failed ? 500 : 200, $lines);
    }

    /** Šalje i upisuje oznaku; null = uspeh, inače kratak opis greške (detalji u var/log/announce.log). */
    private function send(string $to, string $subject, string $body, string $key, array $info): ?string
    {
        try {
            (new Mailer($this->config))->send($to, $subject, $body);
        } catch (\Throwable $e) {
            $this->log("$key: " . App::logSafe($e->getMessage()));
            return 'sending failed';
        }
        return Announce::markSent($this->config, $key, $info) ? null : 'sent but state not saved';
    }

    /** Broj pogrešnih pokušaja ove IP adrese u prozoru; $record = upiši još jedan. U var/ samo HMAC adrese. */
    private function failures(string $ip, string $key, bool $record): int
    {
        $dir = $this->config->path('var/announce');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return 0;
        }
        foreach (glob("$dir/*.rate") ?: [] as $f) {
            if (@filemtime($f) < $this->now - self::RATE_WINDOW) {
                @unlink($f);
            }
        }
        $file = $dir . '/' . hash_hmac('sha256', $ip, $key) . '.rate';
        $times = is_file($file) ? array_filter(array_map('intval', explode("\n", (string) @file_get_contents($file))),
            fn(int $t) => $t > $this->now - self::RATE_WINDOW) : [];
        if ($record) {
            $times[] = $this->now;
            @file_put_contents($file, implode("\n", $times), LOCK_EX);
            @touch($file, $this->now);
        }
        return count($times);
    }

    private function log(string $msg): void
    {
        $dir = $this->config->path('var/log');
        if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
            @file_put_contents("$dir/announce.log", gmdate('c', $this->now) . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    /** @param list<string> $lines */
    private function reply(int $status, array $lines): Response
    {
        return new Response($status, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
        ], implode("\n", $lines) . "\n");
    }
}
