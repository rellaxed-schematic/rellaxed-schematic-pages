<?php
declare(strict_types=1);
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ili komandne linije
if (PHP_SAPI !== 'cli') { exit; } // samo komandna linija (cron); nikad iz pregledača

// Mejl obaveštenje kad članak izađe, sa tekstom za LinkedIn (content/blog/<slug>/linkedin.md), i podsetnik za taj dan
// (content/reminders/YYYY-MM-DD.md, zaseban mejl „Podsetnik: <naslov>”, jednom: oznaka u var/announce-sent.json).
// Na hostingu (cPanel cron), iz paketa:   php <docroot>/private/app/cli/announce.php --only-at=8
// U repou sajta:                          php engine/app/cli/announce.php --date=2026-12-08 --dry-run
//
// Opcije: --date=YYYY-MM-DD (podrazumevano danas po timezone iz site/config.php), --dry-run (sve proveri, mejl ispiše),
//   --only-at=H (radi samo ako je sada H sati u timezone sajta; za cron koji se pokreće u više termina),
//   --to=adresa, --resolve=IP, --tries=3, --delay=60.
// Podešavanja: config.local.php (na hostingu pored index.php, van private/) ili env: mail_transport, smtp_*, mail_from,
//   announce_to (primalac; ako ga nema, mail_from).
// Ispis (cron šalje mejl za svaki ispis): ništa kad nema članka tog dana (ili nije zadati sat); jedan red po poslatom
//   mejlu; pri grešci poruka na stderr i izlaz 1.

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/lib/Announce.php';


$opt = ['date' => null, 'to' => null, 'resolve' => null, 'tries' => '3', 'delay' => '60', 'only-at' => null];
$dry = false;
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--dry-run') {
        $dry = true;
    } elseif (preg_match('/^--(date|to|resolve|tries|delay|only-at)=(.*)$/', $a, $m)) {
        $opt[$m[1]] = $m[2];
    } else {
        fwrite(STDERR, "upotreba: php announce.php [--date=YYYY-MM-DD] [--dry-run] [--only-at=H] [--to=adresa] [--resolve=IP] [--tries=3] [--delay=60]\n");
        exit(2);
    }
}
if (($opt['date'] !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $opt['date']))
    || ($opt['resolve'] !== null && filter_var($opt['resolve'], FILTER_VALIDATE_IP) === false)
    || ($opt['only-at'] !== null && !preg_match('/^\d{1,2}$/', $opt['only-at']))) {
    fwrite(STDERR, "announce: neispravna opcija (--date=YYYY-MM-DD, --resolve=IP, --only-at=sat)\n");
    exit(2);
}

$root = core_site_root();
// Na hostingu je koren sajta private/, a config.local.php (SMTP, announce_to) je pored index.php, folder iznad.
if (!defined('SITE_LOCAL_CONFIG') && basename($root) === 'private') {
    define('SITE_LOCAL_CONFIG', dirname($root) . '/config.local.php');
}
$config = \Core\Config::load($root)->with(['show_drafts' => '0']);
$tz = new \DateTimeZone((string) $config->get('timezone'));
if ($opt['only-at'] !== null && (int) (new \DateTimeImmutable('now', $tz))->format('G') !== (int) $opt['only-at']) {
    exit(0); // drugi termin cron-a (zimsko/letnje vreme ili vremenska zona servera): tiho
}
$date = $opt['date'] ?? $config->today();
$content = new \Core\Content($config);
$posts = \Core\Announce::posts($content, $date);
$reminder = \Core\Announce::reminder($config, $date);
if (!$posts && $reminder === null) {
    exit(0); // nema članka ni podsetnika tog dana: tiho
}
$host = (string) $config->get('canonical_host');
if ($posts && $host === '') {
    fwrite(STDERR, "announce: canonical_host nije podešen (site/config.php)\n");
    exit(1);
}
$to = $opt['to'] ?? ((string) $config->get('announce_to') ?: (string) $config->get('mail_from'));
if (!$dry && $to === '') {
    fwrite(STDERR, "announce: primalac nije podešen (announce_to ili mail_from u config.local.php)\n");
    exit(1);
}

$failed = 0;
foreach ($posts as $p) {
    $url = 'https://' . $host . $p->url;
    $error = \Core\Announce::check(fn(string $u) => \Core\Announce::get($u, $opt['resolve']), $url, max(1, (int) $opt['tries']),
        max(0, (int) $opt['delay']), function (int $s): void { sleep($s); });
    if ($error !== null) {
        fwrite(STDERR, "announce: članak nije vidljiv na sajtu ($error) - mejl nije poslat: $url\n");
        $failed++;
        continue;
    }
    $msg = \Core\Announce::message($p, $url, \Core\Announce::notes($p),
        $config->string('announce_note', 'Napomena: pri kucanju @oznake izaberi stranicu sa spiska koji LinkedIn ponudi.', $p->lang));
    if ($dry) {
        echo "---- mejl (--dry-run, nije poslat) ----\nTo: " . ($to !== '' ? $to : '(announce_to / mail_from)')
            . "\nSubject: {$msg['subject']}\n\n{$msg['body']}---- kraj ----\n";
        continue;
    }
    try {
        (new \Core\Mailer($config))->send($to, $msg['subject'], $msg['body']);
        echo "announce: poslato - {$msg['subject']}\n";
    } catch (\Throwable $e) {
        // Poruka greške bez adresa i kontrolnih znakova (kao log jezgra).
        fwrite(STDERR, 'announce: slanje nije uspelo: ' . \Core\App::logSafe($e->getMessage()) . " - $url\n");
        $failed++;
    }
}
// Podsetnik: jednom (već poslat = tiho; --dry-run ga samo ispisuje).
if ($reminder !== null && ($dry || !isset(\Core\Announce::sentState($config)[$reminder['key']]))) {
    if ($dry) {
        echo "---- mejl (--dry-run, nije poslat) ----\nTo: " . ($to !== '' ? $to : '(announce_to / mail_from)')
            . "\nSubject: {$reminder['subject']}\n\n{$reminder['body']}---- kraj ----\n";
    } else {
        try {
            (new \Core\Mailer($config))->send($to, $reminder['subject'], $reminder['body']);
            echo "announce: poslato - {$reminder['subject']}\n";
            if (!\Core\Announce::markSent($config, $reminder['key'], ['date' => $date, 'sent_at' => gmdate('c')])) {
                fwrite(STDERR, "announce: podsetnik poslat, ali oznaka nije upisana (var/ nije upisiv)\n");
                $failed++;
            }
        } catch (\Throwable $e) {
            fwrite(STDERR, 'announce: slanje podsetnika nije uspelo: ' . \Core\App::logSafe($e->getMessage()) . " - $date\n");
            $failed++;
        }
    }
}
exit($failed > 0 ? 1 : 0);
