<?php
declare(strict_types=1);

// New website from a starter (Rellaxed Schematic Pages).
//   php tools/new-site.php                         (asks for everything)
//   php tools/new-site.php --variant=en-blog --domain=<domain> --company="<company name>" --email=<email> \
//                          --color=<#rrggbb> --dir=<folder>
//
// Variants: en-blog, en, en-sr-blog, en-sr (starters/<variant>/). The target folder must not exist or must be empty.
// The result is a complete site: the starter, a copy of the core in engine/ and public/ entry points.
// Run it with:  cd <dir> && php engine/tools/publish.php -q && php engine/tools/serve.php
// Nothing outside the target folder is written, and nothing is ever deleted.

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$core = dirname(__DIR__);
$variants = ['en-blog' => 'one language with a blog', 'en' => 'one language without a blog',
    'en-sr-blog' => 'English and Serbian with a blog', 'en-sr' => 'English and Serbian without a blog'];

$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--(variant|domain|company|email|color|dir)=(.*)$/s', $a, $m)) {
        $opt[$m[1]] = trim($m[2]);
    } else {
        fwrite(STDERR, "usage: php tools/new-site.php [--variant=…] [--domain=…] [--company=…] [--email=…] [--color=#rrggbb] [--dir=…]\n");
        exit(2);
    }
}
$ask = function (string $key, string $question, callable $valid, string $default = '') use (&$opt): string {
    while (!isset($opt[$key]) || !$valid($opt[$key])) {
        if (isset($opt[$key])) {
            fwrite(STDERR, "invalid value for $key: {$opt[$key]}\n");
            if (!stream_isatty(STDIN)) {
                exit(2);
            }
        }
        if (!stream_isatty(STDIN) && feof(STDIN)) {
            fwrite(STDERR, "missing --$key\n");
            exit(2);
        }
        echo $question . ($default !== '' ? " [$default]" : '') . ': ';
        $line = trim((string) fgets(STDIN));
        $opt[$key] = $line === '' ? $default : $line;
    }
    return $opt[$key];
};

echo "Rellaxed Schematic Pages - new website\n\n";
foreach ($variants as $k => $label) {
    echo "  $k  $label\n";
}
$variant = $ask('variant', 'Variant', fn($v) => isset($variants[$v]), 'en-blog');
$domain = strtolower($ask('domain', 'Domain (e.g. example.com)', fn($v) => (bool) preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $v)));
$company = $ask('company', 'Company name', fn($v) => $v !== '' && strlen($v) <= 120 && !preg_match('/[\x00-\x1F\x7F<>"\'\\\\]/', $v));
$email = $ask('email', 'Contact email', fn($v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false, "office@$domain");
$color = strtolower($ask('color', 'Brand colour (#rrggbb)', fn($v) => (bool) preg_match('/^#[0-9a-f]{6}$/i', $v), '#2457a6'));
$dir = $ask('dir', 'Target folder', fn($v) => $v !== '', '../' . explode('.', $domain)[0] . '-site');

$src = "$core/starters/$variant";
if (!is_dir($src)) {
    fwrite(STDERR, "starter not found: $src\n");
    exit(1);
}
if (file_exists($dir) && (!is_dir($dir) || (new FilesystemIterator($dir))->valid())) {
    fwrite(STDERR, "target folder exists and is not empty: $dir\n");
    exit(1);
}
if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
    fwrite(STDERR, "cannot create $dir\n");
    exit(1);
}
$dir = (string) realpath($dir);

$replace = [
    'office@example.com' => $email,
    'Example Company' => $company,
    'example-site' => (string) preg_replace('/[^a-z0-9.-]+/', '-', $domain) . '-site',
    'www.example.com' => "www.$domain",
    'example.com' => $domain,
    '#2457a6' => $color,
];
$textExt = ['php', 'md', 'txt', 'css', 'svg', 'yml', 'yaml', 'example', 'gitignore', 'html', 'js', 'json'];

/** Copies a tree; in text files of the starter replaces the example values. Symlinks are never followed. */
$copy = function (string $from, string $to, bool $substitute, array $skip = []) use ($replace, $textExt): int {
    $n = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($from) + 1);
        foreach ($skip as $s) {
            if ($rel === $s || str_starts_with($rel, "$s/")) {
                continue 2;
            }
        }
        if ($f->isLink()) {
            continue;
        }
        $target = "$to/$rel";
        if ($f->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0775, true);
            }
            continue;
        }
        $data = (string) file_get_contents($f->getPathname());
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION) ?: ltrim(basename($rel), '.'));
        if ($substitute && in_array($ext, $textExt, true)) {
            $data = strtr($data, $replace);
        }
        file_put_contents($target, $data);
        $n++;
    }
    return $n;
};

$n = $copy($src, $dir, true);
// The core in engine/ (without starters, the repository's own CI and git metadata).
mkdir("$dir/engine", 0775, true);
$n += $copy($core, "$dir/engine", false, ['.git', '.github', '.gitea', 'starters', 'dist', 'var']);
// public/: entry point and .htaccess from the core.
if (!is_dir("$dir/public")) {
    mkdir("$dir/public", 0775, true);
}
copy("$core/public/index.php", "$dir/public/index.php");
copy("$core/public/.htaccess", "$dir/public/.htaccess");
$n += 2;

echo "\nCreated $dir ($n files): variant $variant, $domain, $company, $email, $color\n\n";
echo "Next steps:\n";
echo "  cd " . escapeshellarg($dir) . "\n";
echo "  php engine/tools/publish.php -q && php engine/tools/serve.php      # http://127.0.0.1:8080/\n";
echo "  - edit site/config.php (address, legal data, menus) and the [bracketed] values in content/legal/\n";
echo "  - replace theme/assets/img/logo.svg with your logo\n";
echo "  - php engine/tools/test.php && php engine/tools/sitecheck.php before publishing\n";
