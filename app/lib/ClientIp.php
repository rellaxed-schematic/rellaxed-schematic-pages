<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * IP adresa klijenta.
 * X-Forwarded-For se uzima u obzir samo kad je REMOTE_ADDR pouzdan proksi (TRUSTED_PROXIES, lista CIDR
 * opsega). Lista se tada čita zdesna i vraća se prva ispravna adresa koja nije pouzdan proksi.
 * U svim ostalim slučajevima vraća se REMOTE_ADDR. Client-IP i slična zaglavlja se ne koriste.
 */
final class ClientIp
{
    /** @var list<array{0: string, 1: int}> */
    private array $trusted = [];

    public function __construct(string $trustedProxies)
    {
        foreach (preg_split('/[\s,]+/', trim($trustedProxies)) ?: [] as $cidr) {
            if ($cidr === '') {
                continue;
            }
            [$ip, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
            $bin = @inet_pton((string) $ip);
            if ($bin === false) {
                continue;
            }
            $max = strlen($bin) * 8;
            $bits = $bits === null ? $max : (int) $bits;
            if ($bits < 0 || $bits > $max) {
                continue;
            }
            $this->trusted[] = [$bin, $bits];
        }
    }

    public function resolve(string $remoteAddr, ?string $forwardedFor): string
    {
        if ($forwardedFor === null || $forwardedFor === '' || !$this->isTrusted($remoteAddr)) {
            return $remoteAddr;
        }
        $hops = array_reverse(array_map('trim', explode(',', $forwardedFor)));
        foreach ($hops as $hop) {
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                return $remoteAddr; // neispravan zapis: ne verujemo ostatku liste
            }
            if (!$this->isTrusted($hop)) {
                return $hop;
            }
        }
        return $remoteAddr;
    }

    public function isTrusted(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($this->trusted as [$net, $bits]) {
            if (strlen($net) !== strlen($bin)) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($net, 0, $bytes) !== substr($bin, 0, $bytes)) {
                continue;
            }
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($net[$bytes]) & $mask) === (ord($bin[$bytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }
}
