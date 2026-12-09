<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Obrada forme (blok `form`) bez spoljnih servisa.
 *
 * Zaštita od spama:
 *  - skriveno polje (honeypot) `website`;
 *  - potpisano vreme `_ts` = vreme.HMAC(vreme|strana, FORM_SECRET): odbija se slanje brže od 3 s
 *    ili posle 2 h, kao i neispravan potpis (ujedno CSRF zaštita);
 *  - najviše 5 slanja po IP adresi na sat; u var/ se čuva samo heš IP-a sa solju, zapisi stariji od
 *    1 h se brišu; ako var/ nije upisiv, ograničenje se preskače;
 *  - najviše 2 linka u poruci, ograničenja dužine, provera e-maila, zabrana novih redova u
 *    jednorednim poljima (zaštita zaglavlja poruke).
 * Odbijanje spama izgleda kao uspeh (isti odgovor), ali se ništa ne šalje.
 * Podaci iz forme se ne čuvaju na serveru (osim heša IP-a za ograničenje, do 1 h).
 */
final class Forms
{
    public const MIN_SECONDS = 3;
    public const MAX_SECONDS = 7200;
    public const RATE_MAX = 5;
    public const RATE_WINDOW = 3600;
    public const MAX_LINKS = 2;
    public const LIMITS = ['text' => 200, 'email' => 254, 'tel' => 40, 'textarea' => 5000, 'select' => 200];
    public const HONEYPOT = 'website';

    private int $now;

    public function __construct(private readonly Config $config, ?int $now = null, private readonly ?string $lang = null)
    {
        $this->now = $now ?? ((int) $config->get('now', 0) ?: time()); // 'now' samo za testove
    }

    /** Tajna za potpis: FORM_SECRET, inače var/form-secret (pravi se jednom). Null = forma ne može da radi. */
    public function secret(): ?string
    {
        $secret = (string) $this->config->get('form_secret');
        if ($secret !== '') {
            return $secret;
        }
        $file = $this->config->path('var/form-secret');
        if (is_file($file)) {
            $s = trim((string) @file_get_contents($file));
            return $s !== '' ? $s : null;
        }
        $dir = dirname($file);
        if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
            $s = bin2hex(random_bytes(32));
            if (@file_put_contents($file, $s, LOCK_EX) !== false) {
                @chmod($file, 0600);
                return $s;
            }
        }
        return null;
    }

    public function token(string $pageUrl): string
    {
        $secret = $this->secret();
        if ($secret === null) {
            return '';
        }
        return $this->now . '.' . hash_hmac('sha256', $this->now . '|' . $pageUrl, $secret);
    }

    /** @return 'ok'|'fast'|'old'|'bad' */
    public function checkToken(string $token, string $pageUrl): string
    {
        $secret = $this->secret();
        if ($secret === null || !preg_match('/^(\d{9,11})\.([0-9a-f]{64})$/', $token, $m)) {
            return 'bad';
        }
        if (!hash_equals(hash_hmac('sha256', $m[1] . '|' . $pageUrl, $secret), $m[2])) {
            return 'bad';
        }
        $age = $this->now - (int) $m[1];
        if ($age < self::MIN_SECONDS) {
            return 'fast';
        }
        return $age > self::MAX_SECONDS ? 'old' : 'ok';
    }

    /** Beleži pokušaj i vraća true ako je IP prešao ograničenje. Bez upisivog var/ uvek false. */
    public function rateLimited(string $ip): bool
    {
        $dir = $this->config->path('var/forms');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        if (!is_writable($dir)) {
            return false;
        }
        // Čišćenje: zapisi stariji od prozora se brišu.
        foreach (glob("$dir/*.rate") ?: [] as $f) {
            if (@filemtime($f) < $this->now - self::RATE_WINDOW) {
                @unlink($f);
            }
        }
        $salt = (string) $this->secret();
        $file = $dir . '/' . hash('sha256', $salt . '|' . $ip) . '.rate';
        $times = [];
        if (is_file($file)) {
            $times = array_filter(array_map('intval', explode("\n", (string) @file_get_contents($file))),
                fn(int $t) => $t > $this->now - self::RATE_WINDOW);
        }
        $limited = count($times) >= self::RATE_MAX;
        $times[] = $this->now;
        @file_put_contents($file, implode("\n", $times), LOCK_EX);
        @touch($file, $this->now);
        return $limited;
    }

    /**
     * @param array{options: array, fields: list<array>} $form  definicija iz Blocks::formDefinition()
     * @return array{status: 'sent'|'spam'|'invalid'|'error', errors: array<string, string>, values: array<string, string>, mail?: ?string}
     */
    public function handle(Page $page, array $form, array $post, string $ip, string $pageAbsUrl): array
    {
        $values = [];
        foreach ($form['fields'] as $f) {
            $v = $post[$f['name']] ?? '';
            $values[$f['name']] = is_string($v) ? trim(str_replace("\r\n", "\n", $v)) : '';
        }
        $result = fn(string $status, array $errors = []) => ['status' => $status, 'errors' => $errors, 'values' => $values];

        // Tihi spam: honeypot, potpis, prebrzo, nov red u jednorednom polju, ograničenje po IP-u.
        $hp = $post[self::HONEYPOT] ?? '';
        if (!is_string($hp) || $hp !== '') {
            return $result('spam');
        }
        $token = $this->checkToken(is_string($post['_ts'] ?? null) ? $post['_ts'] : '', $page->url);
        if ($token === 'bad' || $token === 'fast') {
            return $result('spam');
        }
        foreach ($form['fields'] as $f) {
            if ($f['type'] !== 'textarea' && preg_match('/[\r\n\x00]/', (string) ($post[$f['name']] ?? ''))) {
                return $result('spam');
            }
        }
        if ($this->rateLimited($ip)) {
            return $result('spam');
        }

        // Greške koje korisnik vidi.
        $errors = [];
        if ($token === 'old') {
            $errors['_form'] = $this->config->string('form_expired', 'The form has expired. Please send it again.', $this->lang);
        }
        $links = 0;
        foreach ($form['fields'] as $f) {
            $v = $values[$f['name']];
            $max = self::LIMITS[$f['type']] ?? 200;
            if ($f['required'] && $v === '') {
                $errors[$f['name']] = $this->config->string('form_required', 'This field is required.', $this->lang);
            } elseif (Utf8::length($v) > $max) {
                $errors[$f['name']] = str_replace('{max}', (string) $max, $this->config->string('form_too_long', 'Please use at most {max} characters.', $this->lang));
            } elseif ($f['type'] === 'email' && $v !== '' && !self::validEmail($v)) {
                $errors[$f['name']] = $this->config->string('form_email', 'Please enter a valid e-mail address.', $this->lang);
            } elseif ($f['type'] === 'tel' && $v !== '' && !preg_match('/^[0-9 +()\/.-]{3,40}$/', $v)) {
                $errors[$f['name']] = $this->config->string('form_phone', 'Please enter a valid phone number.', $this->lang);
            } elseif ($f['type'] === 'select' && $v !== '' && !in_array($v, (array) ($f['options'] ?? []), true)) {
                $errors[$f['name']] = $this->config->string('form_select', 'Please choose one of the options.', $this->lang);
            }
            $links += preg_match_all('#(https?://|www\.)#i', $v);
        }
        if ($links > self::MAX_LINKS) {
            $errors['_form'] = str_replace('{max}', (string) self::MAX_LINKS, $this->config->string('form_links', 'Please include at most {max} links.', $this->lang));
        }
        if ($errors) {
            return $result('invalid', $errors);
        }

        // Poruka.
        $email = '';
        $nameParts = [];
        foreach ($form['fields'] as $f) {
            if ($f['type'] === 'email' && $email === '') {
                $email = $values[$f['name']];
            }
            if (str_contains($f['name'], 'name') && $values[$f['name']] !== '') {
                $nameParts[] = $values[$f['name']];
            }
        }
        $name = $nameParts ? implode(' ', $nameParts) : $email;
        $subject = strtr($this->config->string('form_subject', '[{site}] Inquiry: {name}', $this->lang), [
            '{site}' => (string) $this->config->get('name'),
            '{name}' => self::oneLine($name, 80),
        ]);
        $lines = [];
        $long = [];
        foreach ($form['fields'] as $f) {
            $v = $values[$f['name']];
            if ($v === '') {
                continue;
            }
            if ($f['type'] === 'textarea') {
                $long[] = $f['label'] . ":\n" . $v;
            } else {
                $lines[] = $f['label'] . ': ' . $v;
            }
        }
        $meta = ['Page: ' . $pageAbsUrl];
        $src = is_string($post['_src'] ?? null) ? self::oneLine($post['_src'], 80) : '';
        if ($src !== '') {
            $meta[] = 'Source: ' . $src;
        }
        $ref = is_string($post['_ref'] ?? null) ? self::cleanRef($post['_ref']) : '';
        if ($ref !== '') {
            $meta[] = 'Ref: ' . $ref;
        }
        $body = implode("\n", $lines) . "\n\n" . implode("\n\n", $long) . "\n\n--\n" . implode("\n", $meta) . "\n";

        try {
            $file = (new Mailer($this->config))->send(self::recipients($this->config), $subject, $body, $email, self::oneLine($name, 80));
        } catch (\Throwable $e) {
            $this->log($e->getMessage());
            return ['status' => 'error', 'errors' => ['_form' => str_replace('{email}', self::displayRecipients($this->config),
                $this->config->string('form_failed', 'Your message could not be sent. Please email us at {email}.', $this->lang))], 'values' => $values];
        }
        return ['status' => 'sent', 'errors' => [], 'values' => [], 'mail' => $file];
    }

    /**
     * Popunjava oznake u HTML-u forme: {{form:token}}, {{form:ref}}, {{form:value:ime}}, {{form:error:ime}},
     * {{form:selected:ime:heks-vrednosti}}, {{form:status}}; uz uspeh zamenjuje formu porukom zahvalnosti.
     */
    public function fill(string $html, string $token, string $ref, array $state, bool $sent): string
    {
        if (!str_contains($html, '{{form:')) {
            return $html;
        }
        $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if ($sent) {
            $msg = '<div class="form__sent" role="status"><p>' . $e($this->config->string('form_sent', 'Thank you! Your message has been sent. We will reply as soon as possible.', $this->lang)) . '</p></div>';
            $html = (string) preg_replace('#<!--form:start-->.*?<!--form:end-->#s', $msg, $html);
        }
        $errors = $state['errors'] ?? [];
        $values = $state['values'] ?? [];
        $html = (string) preg_replace_callback('/\{\{form:value:([a-z0-9_]+)\}\}/', fn($m) => $e((string) ($values[$m[1]] ?? '')), $html);
        $html = (string) preg_replace_callback('/\{\{form:selected:([a-z0-9_]+):([0-9a-f]*)\}\}/', fn($m) => (string) ($values[$m[1]] ?? '') !== '' && (string) ($values[$m[1]] ?? '') === (string) hex2bin($m[2]) ? ' selected' : '', $html);
        $html = (string) preg_replace_callback('/\{\{form:error:([a-z0-9_]+)\}\}/', fn($m) => isset($errors[$m[1]])
            ? '<span class="form__error" id="err-' . $e($m[1]) . '">' . $e($errors[$m[1]]) . '</span>' : '', $html);
        $html = (string) preg_replace_callback('/\{\{form:invalid:([a-z0-9_]+)\}\}/', fn($m) => isset($errors[$m[1]])
            ? ' aria-invalid="true" aria-describedby="err-' . $e($m[1]) . '"' : '', $html);
        $status = '';
        if ($errors) {
            $status = '<p class="form__status" role="alert">' . $e($errors['_form'] ?? $this->config->string('form_check', 'Please check the highlighted fields.', $this->lang)) . '</p>';
        }
        return strtr($html, ['{{form:token}}' => $e($token), '{{form:ref}}' => $e($ref), '{{form:status}}' => $status]);
    }

    /**
     * Primaoci poruka forme iz `contact_email` (niz ili spisak razdvojen zarezom / tačkom-zarezom / razmakom).
     * Svaka adresa mora biti ispravna i bez kontrolnih znakova (zaštita zaglavlja); duplikati se uklanjaju.
     * Neispravan ili prazan spisak → izuzetak (forma tada ništa ne šalje, posetilac dobija poruku, greška ide u log).
     * @return list<string>
     */
    public static function recipients(Config $config): array
    {
        $raw = $config->get('contact_email');
        $items = is_array($raw) ? array_map(fn($x) => (string) $x, $raw) : (preg_split('/[\s,;]+/', (string) $raw) ?: []);
        $out = [];
        foreach ($items as $item) {
            if (preg_match('/[\x00-\x1F\x7F]/', $item)) {
                throw new \RuntimeException('contact_email: control characters in a recipient address');
            }
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (!self::validEmail($item) || preg_match('/[\s,;<>"]/', $item)) {
                throw new \RuntimeException('contact_email: invalid recipient address');
            }
            $out[strtolower($item)] = $item;
        }
        if (!$out) {
            throw new \RuntimeException('contact_email is not configured');
        }
        return array_values($out);
    }

    /** Adrese za poruku posetiocu kad slanje ne uspe (samo ispravne; prazno ako ih nema). */
    public static function displayRecipients(Config $config): string
    {
        try {
            return implode(', ', self::recipients($config));
        } catch (\RuntimeException) {
            return '';
        }
    }

    public static function validEmail(string $email): bool
    {
        return !preg_match('/[\r\n\s,;<>]/', $email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function oneLine(string $s, int $max): string
    {
        $s = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s));
        return Utf8::substr($s, 0, $max);
    }

    public static function cleanRef(string $ref): string
    {
        return preg_match('/^[A-Za-z0-9._-]{1,64}$/', $ref) ? $ref : '';
    }

    private function log(string $msg): void
    {
        $dir = $this->config->path('var/log');
        if ((is_dir($dir) || @mkdir($dir, 0775, true)) && is_writable($dir)) {
            @error_log(date('c') . ' form: ' . App::logSafe($msg) . "\n", 3, "$dir/error.log");
        }
    }
}
