<?php
declare(strict_types=1);

namespace SiteTools;

/**
 * Privremeni folderi alata i testova. JEDINO mesto u jezgru koje sme rekurzivno da briše.
 *
 * Pravilo: briše se samo folder koji je napravio TempDir::create (ime sitecore-<svrha>-<8 heksa>) i koji je,
 * posle realpath-a, direktno pod realpath(sys_get_temp_dir()). Sve drugo → izuzetak, ništa se ne briše.
 * Simboličke veze se nikad ne prate: briše se sama veza, ne ono na šta pokazuje.
 */
final class TempDir
{
    private const NAME = '/^sitecore-[a-z0-9]{1,20}-[0-9a-f]{8}$/';

    /** Novi prazan folder pod sys temp-om: sitecore-<svrha>-<nasumično>. */
    public static function create(string $purpose): string
    {
        if (!preg_match('/^[a-z0-9]{1,20}$/', $purpose)) {
            throw new \InvalidArgumentException("TempDir: neispravna svrha „{$purpose}”");
        }
        $dir = self::tempRoot() . "/sitecore-$purpose-" . bin2hex(random_bytes(4));
        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException("TempDir: ne mogu da napravim $dir");
        }
        return $dir;
    }

    /** Da li bi remove() prihvatio ovu putanju (bez brisanja). */
    public static function isOwn(string $dir): bool
    {
        if ($dir === '' || is_link($dir) || !is_dir($dir)) {
            return false;
        }
        $real = realpath($dir);
        return $real !== false && dirname($real) === self::tempRoot() && preg_match(self::NAME, basename($real)) === 1;
    }

    /** Rekurzivno briše sopstveni privremeni folder; za bilo koju drugu putanju baca izuzetak i ne briše ništa. */
    public static function remove(string $dir): void
    {
        if (!self::isOwn($dir)) {
            throw new \RuntimeException("TempDir: odbijeno brisanje van sopstvenog privremenog foldera: $dir");
        }
        self::removeTree((string) realpath($dir));
    }

    private static function tempRoot(): string
    {
        $t = realpath(sys_get_temp_dir());
        if ($t === false || $t === '/' || $t === '') {
            throw new \RuntimeException('TempDir: sys temp folder nije upotrebljiv');
        }
        return rtrim($t, '/');
    }

    private static function removeTree(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $p = "$dir/$name";
            if (is_link($p) || !is_dir($p)) {
                unlink($p);
            } else {
                self::removeTree($p);
            }
        }
        rmdir($dir);
    }
}
