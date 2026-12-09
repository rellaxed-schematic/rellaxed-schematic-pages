<?php
declare(strict_types=1);

namespace SiteTools;

use Core\Assets;
use Core\Config;

/**
 * Paket za hosting bez SSH-a: koren zip-a = sadržaj docroot foldera domena (upload + Extract tu).
 *   index.php (+ dodatne .php ulazne tačke sajta), .htaccess, favicon…, assets/      javno
 *   private/ (app, site, theme, content; var/ nastaje sam)  zabranjeno spolja (.htaccess + zaštita u PHP-u)
 *   MANIFEST.txt, UPUTSTVO.txt                              zabranjeno spolja (.htaccess)
 * config.local.php pravi se ručno pored index.php i nikad nije u paketu.
 * Podešavanja: package.name (ime zip-a), canonical_host, allowed_hosts, force_https, external_dirs (folderi u
 * docroot-u koji nisu deo koda, npr. fajlovi za preuzimanje: paket ih nikad ne sadrži, objava ih ne dira).
 * private/app/ dolazi iz jezgra (engine/app/ u repou sajta), ostalo iz korena sajta.
 */
final class Package
{
    /** Nikad u paketu (bilo gde u putanji). */
    public const FORBIDDEN = ['.well-known', 'cgi-bin', 'config.local.php', '.git', '.env', 'tools', 'migration', 'var', 'engine'];
    /** Dozvoljeni folderi u korenu paketa. */
    public const TOP_DIRS = ['assets', 'private'];
    public const PRIVATE_HTACCESS = "# Ništa iz ovog foldera se ne služi spolja (kod, sadržaj, var/). Sajt ga čita samo preko index.php.\n"
        . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";

    private array $settings;
    private readonly string $engine;
    /** @var list<string> */
    private readonly array $forbidden;

    public function __construct(private readonly string $root, private readonly Config $config, ?string $engineRoot = null)
    {
        $this->engine = $engineRoot ?? $root;
        $name = (string) (((array) $config->get('package'))['name'] ?? '');
        if (!preg_match('#^[A-Za-z0-9._-]+$#', $name)) {
            throw new \RuntimeException('package.name: ime paketa (slova, brojevi, . _ -)');
        }
        $hosts = (array) $config->get('allowed_hosts');
        $canonical = (string) $config->get('canonical_host');
        if ($canonical === '' || !$hosts || !in_array($canonical, $hosts, true)) {
            throw new \RuntimeException('canonical_host i allowed_hosts moraju biti zadati (kanonski host je u spisku)');
        }
        $external = array_values(array_filter(array_map(fn($d) => trim((string) $d, '/'), (array) $config->get('external_dirs', [])), fn($d) => $d !== ''));
        foreach ($external as $d) {
            if (!preg_match('#^[A-Za-z0-9._-]+$#', $d) || in_array($d, self::TOP_DIRS, true)) {
                throw new \RuntimeException("external_dirs: neispravan folder $d (jedan segment, ne assets/private)");
            }
        }
        $this->forbidden = array_merge(self::FORBIDDEN, $external);
        $this->settings = ['name' => $name, 'canonical' => $canonical, 'hosts' => $hosts, 'force_https' => $config->get('force_https') === '1', 'external' => $external];
    }

    public function settings(): array
    {
        return $this->settings;
    }

    /** .htaccess za docroot: public/.htaccess + pravila hosta (pre svih ostalih). */
    public function htaccess(): string
    {
        $base = str_replace("\r\n", "\n", (string) file_get_contents($this->root . '/public/.htaccess'));
        $s = $this->settings;
        $alt = implode('|', array_map(fn($h) => preg_quote($h, '#'), $s['hosts']));
        $canon = preg_quote($s['canonical'], '#');
        $rules = "# Paket (tools/package.php): sajt služi samo hostove " . implode(', ', $s['hosts']) . ".\n"
            . "# Provera domena za SSL (AutoSSL, .well-known) uvek prolazi, bez preusmerenja.\n"
            . "RewriteRule ^\\.well-known/ - [L]\n"
            . "# Drugi host (npr. alias naloga) → 404 bez sadržaja sajta i bez preusmerenja.\n"
            . "RewriteCond %{HTTP_HOST} !^(?:$alt)\\.?(?::[0-9]+)?$ [NC]\n"
            . "RewriteRule ^ - [R=404,L]\n"
            . "# www → kanonski host" . ($s['force_https'] ? " i http → https" : '') . ", jednim skokom (isto radi i PHP; ovde i za statičke fajlove).\n"
            . "RewriteCond %{HTTP_HOST} !^$canon\\.?(?::[0-9]+)?$ [NC" . ($s['force_https'] ? ',OR' : '') . "]\n"
            . ($s['force_https'] ? "RewriteCond %{HTTPS} !=on\n" : '')
            . "RewriteRule ^ " . ($s['force_https'] ? 'https' : '%{REQUEST_SCHEME}') . "://{$s['canonical']}%{REQUEST_URI} [R=301,L,NE]\n";
        if (substr_count($base, "RewriteEngine On\n") !== 1) {
            throw new \RuntimeException('public/.htaccess: očekuje se tačno jedan red „RewriteEngine On”');
        }
        return str_replace("RewriteEngine On\n", "RewriteEngine On\n$rules", $base);
    }

    /**
     * Sadržaj paketa: putanja u zip-u => ['file' => izvor] ili ['data' => tekst]. Bez MANIFEST/UPUTSTVO.
     * @return array<string, array{file?: string, data?: string}>
     */
    public function entries(): array
    {
        $out = [];
        foreach (['app' => $this->engine, 'site' => $this->root, 'theme' => $this->root, 'content' => $this->root] as $dir => $base) {
            if (!is_dir("$base/$dir")) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$base/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = substr($f->getPathname(), strlen($base) + 1);
                if ($f->isFile() && !preg_match('#(^|/)\.#', $rel)) {
                    $out["private/$rel"] = ['file' => $f->getPathname()];
                }
            }
        }
        $out['private/.htaccess'] = ['data' => self::PRIVATE_HTACCESS];
        // Statički fajlovi kao posle tools/publish.php (tema prepisuje jezgro), direktno iz izvora.
        foreach ((new Assets($this->config))->sources() as [$dir, $prefix]) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = substr($f->getPathname(), strlen($dir));
                if ($f->isFile() && !($prefix === '' && in_array($rel, ['/index.php', '/.htaccess'], true))) {
                    $out[ltrim($prefix . $rel, '/')] = ['file' => $f->getPathname()];
                }
            }
        }
        $out['index.php'] = ['file' => "{$this->root}/public/index.php"];
        // Dodatne PHP ulazne tačke sajta (npr. sopstveni mali endpoint) iz public/ sajta, ako postoje.
        foreach (glob("{$this->root}/public/*.php") ?: [] as $ep) {
            if (basename($ep) !== 'index.php') {
                $out[basename($ep)] = ['file' => $ep];
            }
        }
        $out['.htaccess'] = ['data' => $this->htaccess()];
        ksort($out);
        $this->assertSafe(array_keys($out));
        return $out;
    }

    /**
     * Folder za zip (--out): relativna putanja ispod korena sajta, bez „..” i apsolutnih putanja.
     * Vraća punu putanju ili baca izuzetak (paket se nikad ne piše van sajta).
     */
    public static function outDir(string $root, string $out): string
    {
        $out = trim($out);
        if ($out === '' || str_starts_with($out, '/') || str_contains($out, '\\') || preg_match('#(^|/)\.\.(/|$)#', $out) || str_contains($out, "\0")) {
            throw new \RuntimeException("--out mora biti relativna putanja ispod korena sajta, bez „..”: $out");
        }
        return rtrim($root, '/') . '/' . trim($out, '/');
    }

    /** U korenu samo fajlovi i folderi assets/, private/; nigde zabranjena imena. */
    public function assertSafe(array $paths): void
    {
        foreach ($paths as $p) {
            if ($p === '' || str_contains($p, '..') || str_starts_with($p, '/') || str_contains($p, '\\')) {
                throw new \RuntimeException("neispravna putanja: $p");
            }
            $segs = explode('/', $p);
            if (count($segs) > 1 && !in_array($segs[0], self::TOP_DIRS, true)) {
                throw new \RuntimeException("folder van dozvoljenih (assets/, private/): $p");
            }
            foreach ($segs as $seg) {
                if (in_array($seg, $this->forbidden, true)) {
                    throw new \RuntimeException("zabranjeno u paketu: $p");
                }
            }
        }
    }

    /** MANIFEST.txt: zaglavlje + „sha256  putanja” za svaki fajl. */
    public static function manifest(array $files, array $header): string
    {
        $lines = array_map(fn($k, $v) => "# $k: $v", array_keys($header), $header);
        foreach ($files as $path => $data) {
            $lines[] = hash('sha256', $data) . '  ' . $path;
        }
        return implode("\n", $lines) . "\n";
    }

    /** Putanje iz MANIFEST teksta. @return list<string> */
    public static function manifestPaths(string $manifest): array
    {
        preg_match_all('/^[0-9a-f]{64}  (.+)$/m', $manifest, $m);
        return $m[1];
    }

    /**
     * ZIP bez ZipArchive-a: UTF-8 imena, prava 644 (Unix); deflate ako postoji zlib, inače bez kompresije.
     * @param array<string, string> $files putanja => sadržaj
     */
    public static function writeZip(string $path, array $files): void
    {
        $out = '';
        $central = '';
        $t = getdate();
        $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $dosDate = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $method = 0;
            $body = $data;
            if (function_exists('gzdeflate')) { // ext-optional: zlib
                $deflated = gzdeflate($data, 9); // ext-optional: zlib
                if ($deflated !== false && strlen($deflated) < strlen($data)) {
                    $method = 8;
                    $body = $deflated;
                }
            }
            $offset = strlen($out);
            $common = pack('vvvvVVVv', 0x0800, $method, $dosTime, $dosDate, $crc, strlen($body), strlen($data), strlen($name));
            $out .= pack('Vv', 0x04034b50, 20) . $common . pack('v', 0) . $name . $body;
            $central .= pack('Vvv', 0x02014b50, (3 << 8) | 20, 20) . $common
                . pack('vvvvVV', 0, 0, 0, 0, (0100644 << 16), $offset) . $name;
        }
        $out .= $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($out), 0);
        if (count($files) > 65535 || strlen($out) > 0xFFFFFFFF) {
            throw new \RuntimeException('paket je prevelik za običan ZIP');
        }
        if (file_put_contents($path, $out) === false) {
            throw new \RuntimeException("ne mogu da upišem $path");
        }
    }

    /** Čita jedan fajl iz ZIP-a koji je napravio writeZip (nekomprimovan, ili deflate uz zlib). */
    public static function readFromZip(string $zipPath, string $name): ?string
    {
        $zip = (string) file_get_contents($zipPath);
        $eocd = strrpos($zip, pack('V', 0x06054b50));
        if ($eocd === false) {
            return null;
        }
        $e = unpack('vdisk/vcdisk/ventries/vtotal/Vsize/Voffset', substr($zip, $eocd + 4, 16));
        $pos = $e['offset'];
        for ($i = 0; $i < $e['total']; $i++) {
            $h = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Voffset', substr($zip, $pos, 46));
            if (substr($zip, $pos + 46, $h['nlen']) === $name) {
                $l = unpack('Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen', substr($zip, $h['offset'], 30));
                $data = substr($zip, $h['offset'] + 30 + $l['nlen'] + $l['elen'], $h['csize']);
                if ($h['method'] === 8) {
                    $data = function_exists('gzinflate') ? gzinflate($data) : false; // ext-optional: zlib
                }
                return is_string($data) ? $data : null;
            }
            $pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
        }
        return null;
    }
}
