<?php
declare(strict_types=1);

// Statička provera: jezgro i alati zovu samo funkcije i klase iz dozvoljenih PHP ekstenzija.
//   php tools/extcheck.php [-v]
// Skenira PHP kod jezgra (app/ bez app/lib/vendor/, tools/*.php, public/*.php) i sajta (site/, theme/,
// public/*.php; u repou sajta jezgro je u engine/, sajt je folder iznad). Za svaki
// poziv funkcije (ime + „(”) i svaku klasu (new X, X::, instanceof X, catch (X …)) traži ekstenziju
// preko Reflection-a. Greška: ekstenzija van spiska, ili funkcija/klasa koja ne postoji u ovom PHP-u
// i nije definisana u našem kodu (najčešće: ekstenzija nije ni učitana, npr. mbstring u CI-ju).
// Spisak i razlozi: ARCHITECTURE.md → „PHP ekstenzije”. Izlazni kod 1 ako ima nalaza.
//
// Opcioni poziv (uz function_exists i rezervnu putanju) se dozvoljava oznakom u istom redu:
//   // ext-optional: <ekstenzija>

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/** Ekstenzije na koje se jezgro i alati oslanjaju (imena kao u Reflection getExtensionName()). */
const ALLOWED = ['Core', 'standard', 'date', 'pcre', 'SPL', 'json', 'hash', 'random', 'Reflection', 'filter'];

/** Izuzeci po fajlu: samo migracioni alat koji se pokreće lokalno, nikad na serveru ni u CI-ju. */
const FILE_EXTRA = ['tools/wp2md.php' => ['dom', 'libxml']];

/** Imena po kojima se ekstenzija iz izuzetka prepoznaje i kad nije učitana. */
const EXTRA_NAMES = ['dom' => '/^DOM/i', 'libxml' => '/^libxml_/i'];

const KEYWORDS = ['array', 'list', 'isset', 'empty', 'unset', 'eval', 'exit', 'die', 'print', 'echo', 'include',
    'include_once', 'require', 'require_once', 'match', 'fn', 'function', 'if', 'elseif', 'else', 'while', 'for',
    'foreach', 'switch', 'catch', 'return', 'and', 'or', 'xor', 'declare', 'use', 'clone', 'new', 'static', 'self',
    'parent', 'yield', 'throw', 'case', 'default', 'global', 'instanceof', 'insteadof', 'as', 'do', 'try', 'finally',
    'const', 'class', 'interface', 'trait', 'enum', 'extends', 'implements', 'namespace', 'abstract', 'final',
    'readonly', 'public', 'protected', 'private', 'never', 'void', 'null', 'true', 'false', 'goto', '__halt_compiler'];

$root = dirname(__DIR__); // jezgro
$site = (string) (getenv('SITE_ROOT') ?: (basename($root) === 'engine' && is_dir(dirname($root) . '/site') ? dirname($root) : $root));
$verbose = in_array('-v', $argv, true);

$files = [];
foreach (["$root/app", "$site/site", "$site/theme"] as $dir) {
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (str_ends_with($f->getPathname(), '.php')) {
                $files[] = $f->getPathname();
            }
        }
    }
}
$files = array_merge($files, glob("$root/public/*.php") ?: [], glob("$root/tools/*.php") ?: [], glob("$root/tools/lib/*.php") ?: []);
if ($site !== $root) {
    $files = array_merge($files, glob("$site/public/*.php") ?: []);
}
$files = array_values(array_unique($files));
sort($files);

/** Putanja za ispis: u jezgru relativno na jezgro (tools/wp2md.php), u sajtu relativno na sajt. */
function rel_path(string $file, string $root, string $site): string
{
    return str_starts_with($file, "$root/") ? substr($file, strlen($root) + 1) : substr($file, strlen($site) + 1);
}

/** PHP kod bez HTML-a, komentara i stringova; broj redova ostaje isti. */
function php_code(string $src): string
{
    $keepLines = fn(string $s) => str_repeat("\n", substr_count($s, "\n"));
    $parts = preg_split('/(<\?(?:php\b|=).*?(?:\?>|\z))/s', $src, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $code = '';
    foreach ($parts as $i => $p) {
        $code .= $i % 2 === 1 ? $p : $keepLines($p);
    }
    $re = '~<<<\s*([\'"]?)(\w+)\1\R.*?\R\s*\2\b'     // heredoc / nowdoc
        . '|\'(?:\\\\.|[^\'\\\\])*\''                  // '…'
        . '|"(?:\\\\.|[^"\\\\])*"'                     // "…"
        . '|/\*.*?\*/'                                 // /* … */
        . '|(?://|#(?!\[))[^\n]*?(?=\?>|\n|$)~s';      // // … i # … (ne #[atribut])
    return (string) preg_replace_callback($re, fn($m) => $keepLines($m[0]), $code);
}

// Definicije iz našeg koda (i vendor-a): funkcije i klase koje Reflection ne zna kao ugrađene.
$defined = ['functions' => [], 'classes' => []];
$sources = [];
foreach (array_merge($files, glob("$root/app/lib/vendor/*.php") ?: [], glob("$root/app/lib/vendor/*/*.php") ?: []) as $file) {
    $code = php_code((string) file_get_contents($file));
    if (!str_contains($file, '/vendor/')) {
        $sources[$file] = $code;
    }
    preg_match_all('/\bfunction\s+&?\s*([A-Za-z_]\w*)\s*\(/', $code, $m);
    foreach ($m[1] as $n) {
        $defined['functions'][strtolower($n)] = true;
    }
    preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z_]\w*)/', $code, $m);
    foreach ($m[1] as $n) {
        $defined['classes'][strtolower($n)] = true;
    }
}

$findings = [];
$used = [];
foreach ($sources as $file => $code) {
    $rel = rel_path($file, $root, $site);
    if (str_starts_with($rel, 'app/lib/vendor/')) {
        continue;
    }
    $allowed = array_merge(ALLOWED, FILE_EXTRA[$rel] ?? []);
    $lines = explode("\n", (string) file_get_contents($file));
    $optional = function (int $line, string $ext) use ($lines): bool {
        $want = $ext === '' ? '\w+' : preg_quote($ext, '/');
        return (bool) preg_match('/ext-optional:\s*' . $want . '\b/i', $lines[$line - 1] ?? '');
    };
    $knownExtra = function (string $name) use ($rel): bool {
        foreach (FILE_EXTRA[$rel] ?? [] as $ext) {
            if (isset(EXTRA_NAMES[$ext]) && preg_match(EXTRA_NAMES[$ext], ltrim($name, '\\'))) {
                return true;
            }
        }
        return false;
    };
    $lineOf = fn(int $offset) => substr_count(substr($code, 0, $offset), "\n") + 1;

    // Pozivi funkcija: ime( koje nije metoda, definicija ni ključna reč.
    preg_match_all('/(?<![\w$>:\\\\])(\\\\?(?:[A-Za-z_]\w*\\\\)*)([A-Za-z_]\w*)\s*\(/', $code, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    foreach ($m as $x) {
        $name = $x[2][0];
        $lower = strtolower($name);
        $before = rtrim(substr($code, max(0, $x[0][1] - 12), min(12, $x[0][1])));
        if (in_array($lower, KEYWORDS, true) || preg_match('/(?:->|::|\?->|\bfunction|\bnew|\bfn|&)$/', $before)) {
            continue;
        }
        $line = $lineOf($x[0][1]);
        if (function_exists($name)) {
            $ext = (string) ((new ReflectionFunction($name))->getExtensionName() ?: 'user');
            if ($ext === 'user') {
                continue;
            }
            $used[$ext][$name] = true;
            if (!in_array($ext, $allowed, true) && !$optional($line, $ext)) {
                $findings[] = "$rel:$line: $name() je iz ekstenzije `$ext`";
            }
        } elseif ($knownExtra($name)) {
            continue;
        } elseif (!isset($defined['functions'][$lower]) && !$optional($line, '')) {
            $findings[] = "$rel:$line: $name() ne postoji u ovom PHP-u (ekstenzija nije učitana?)";
        }
    }

    // Klase: new X, X::, instanceof X, catch (X | Y $e)
    $classRefs = [];
    preg_match_all('/\b(?:new|instanceof)\s+(\\\\?[A-Za-z_][\w\\\\]*)/', $code, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as $x) {
        $classRefs[] = $x;
    }
    preg_match_all('/(?<![\w$\\\\>])(\\\\?[A-Za-z_][\w\\\\]*)::/', $code, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as $x) {
        $classRefs[] = $x;
    }
    preg_match_all('/\bcatch\s*\(([^)$]*)/', $code, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as $x) {
        foreach (explode('|', $x[0]) as $c) {
            $classRefs[] = [trim($c), $x[1]];
        }
    }
    foreach ($classRefs as [$cls, $offset]) {
        $cls = ltrim($cls, '\\');
        $short = strtolower((string) substr((string) strrchr('\\' . $cls, '\\'), 1));
        if ($cls === '' || in_array(strtolower($cls), ['self', 'static', 'parent'], true)) {
            continue;
        }
        $line = $lineOf($offset);
        $exists = class_exists($cls) || interface_exists($cls) || enum_exists($cls);
        if ($exists && !isset($defined['classes'][$short])) {
            $ext = (string) ((new ReflectionClass($cls))->getExtensionName() ?: 'user');
            if ($ext === 'user') {
                continue;
            }
            $used[$ext][$cls] = true;
            if (!in_array($ext, $allowed, true) && !$optional($line, $ext)) {
                $findings[] = "$rel:$line: klasa $cls je iz ekstenzije `$ext`";
            }
        } elseif ($knownExtra($cls)) {
            continue;
        } elseif (!$exists && !isset($defined['classes'][$short])) {
            $findings[] = "$rel:$line: klasa $cls ne postoji u ovom PHP-u (ekstenzija nije učitana?)";
        }
    }
}

if ($verbose) {
    ksort($used);
    foreach ($used as $ext => $names) {
        echo str_pad($ext, 12) . count($names) . ': ' . implode(', ', array_slice(array_keys($names), 0, 12)) . (count($names) > 12 ? ', …' : '') . "\n";
    }
}
$findings = array_values(array_unique($findings));
foreach ($findings as $f) {
    fwrite(STDERR, "GREŠKA  $f\n");
}
echo sprintf("extcheck: %d fajlova, %d nalaza (dozvoljeno: %s)\n", count($sources), count($findings), implode(', ', ALLOWED));
exit($findings ? 1 : 0);
