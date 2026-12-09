<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Slanje pošte preko PHPMailer-a (LGPL-2.1, app/lib/vendor/PHPMailer/).
 * MAIL_TRANSPORT: smtp (SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_SECURE=tls|ssl),
 *                 mail (PHP mail()), file (.eml u var/mail/ – za razvoj i testove).
 * Pošiljalac (From) je MAIL_FROM / mail_from iz podešavanja; odgovor ide na Reply-To.
 */
final class Mailer
{
    public function __construct(private readonly Config $config)
    {
        foreach (['Exception', 'PHPMailer', 'SMTP'] as $f) {
            require_once __DIR__ . "/vendor/PHPMailer/$f.php";
        }
    }

    /**
     * Šalje čist tekst jednom ili više primalaca (sve adrese već proverene, npr. Forms::recipients).
     * Vraća putanju .eml fajla za transport „file”, inače null. Baca izuzetak pri grešci.
     * @param string|list<string> $to
     */
    public function send(string|array $to, string $subject, string $body, string $replyTo = '', string $replyName = ''): ?string
    {
        $to = array_values((array) $to);
        if (!$to) {
            throw new \RuntimeException('mail: no recipients');
        }
        $from = (string) ($this->config->get('mail_from') ?: $this->config->get('smtp_user') ?: $to[0]);
        $m = new \PHPMailer\PHPMailer\PHPMailer(true);
        $m->CharSet = 'UTF-8';
        $m->Encoding = 'quoted-printable';
        $m->XMailer = ' ';
        $m->setFrom($from, (string) $this->config->get('name'), false);
        foreach ($to as $addr) {
            $m->addAddress((string) $addr);
        }
        if ($replyTo !== '') {
            $m->addReplyTo($replyTo, $replyName);
        }
        $m->Subject = $subject;
        $m->isHTML(false);
        $m->Body = \PHPMailer\PHPMailer\PHPMailer::normalizeBreaks($body);

        $transport = (string) $this->config->get('mail_transport');
        switch ($transport) {
            case 'smtp':
                $m->isSMTP();
                $m->Host = (string) $this->config->get('smtp_host');
                $m->Port = (int) $this->config->get('smtp_port');
                $m->SMTPAuth = (string) $this->config->get('smtp_user') !== '';
                $m->Username = (string) $this->config->get('smtp_user');
                $m->Password = (string) $this->config->get('smtp_pass');
                $secure = (string) $this->config->get('smtp_secure');
                $m->SMTPSecure = $secure === 'ssl' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                    : ($secure === 'tls' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
                $m->SMTPAutoTLS = $secure !== '';
                $m->Timeout = 15;
                $m->send();
                return null;
            case 'mail':
                $m->isMail();
                $m->send();
                return null;
            case 'file':
                $dir = $this->config->path('var/mail');
                if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                    throw new \RuntimeException('var/mail is not writable');
                }
                $m->preSend();
                $file = $dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
                if (@file_put_contents($file, $m->getSentMIMEMessage()) === false) {
                    throw new \RuntimeException('cannot write ' . $file);
                }
                return $file;
            case '':
                throw new \RuntimeException('mail is not configured: set mail_transport in config.local.php (or MAIL_TRANSPORT)');
            default:
                throw new \RuntimeException("unknown MAIL_TRANSPORT `$transport` (smtp, mail, file)");
        }
    }
}
