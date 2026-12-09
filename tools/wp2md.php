<?php
declare(strict_types=1);

// WordPress članci → content/blog/<slug>/index.md (+ slike koje članak stvarno koristi).
//
//   php tools/wp2md.php --posts migration/wp-posts.json --uploads <wp-content/uploads> --domain example.com
//                       [--alt migration/wp2md-alt.tsv] [--out content/blog] [--max-width 1600]
//
// Ulaz (--posts): JSON lista članaka iz faze a (slug, url, title, date, modified, categories, tags,
//   featured_image, seo_description, excerpt_html, content_html, status, wp_id).
// --alt: TSV „ime-fajla<TAB>alt” za slike bez alt-a u WordPress-u.
// Tekst se ne menja, samo format: HTML → markdown (pasusi, h2–h4, liste, kod sa jezikom, linkovi,
// slike, citati, bold/italic, tabele). Gutenberg komentari se uklanjaju. Što se ne da čisto
// pretvoriti ostaje kao mali HTML blok i prijavljuje se. Ponovno pokretanje daje isti rezultat.

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';
if (!extension_loaded('dom')) {
    fwrite(STDERR, "wp2md: potrebna je PHP ekstenzija dom (paket php-xml); samo ovaj migracioni alat je koristi.\n");
    exit(1);
}

$opts = getopt('', ['posts:', 'uploads:', 'domain:', 'alt:', 'out:', 'max-width:']);
foreach (['posts', 'uploads', 'domain'] as $req) {
    if (empty($opts[$req])) {
        fwrite(STDERR, "upotreba: php tools/wp2md.php --posts <json> --uploads <dir> --domain <domen> [--alt <tsv>] [--out content/blog] [--max-width 1600]\n");
        exit(2);
    }
}
$root = core_site_root();
$posts = json_decode((string) file_get_contents($opts['posts']), true, 512, JSON_THROW_ON_ERROR);
$uploads = rtrim((string) $opts['uploads'], '/');
$domain = preg_quote((string) $opts['domain'], '#');
$out = $root . '/' . trim((string) ($opts['out'] ?? 'content/blog'), '/');
$maxWidth = (int) ($opts['max-width'] ?? 1600);
$altMap = [];
if (!empty($opts['alt']) && is_file($opts['alt'])) {
    foreach (file($opts['alt'], FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        [$name, $alt] = array_pad(explode("\t", $line, 2), 2, '');
        $altMap[trim($name)] = trim($alt);
    }
}
$magick = trim((string) shell_exec('command -v magick 2>/dev/null'));

// Adrese članaka po WordPress ID-u (za linkove /?p=ID među člancima).
$urlById = [];
foreach ($posts as $p) {
    $urlById[(int) ($p['wp_id'] ?? 0)] = (string) parse_url((string) $p['url'], PHP_URL_PATH);
}

$report = [];
foreach ($posts as $p) {
    if (($p['status'] ?? 'publish') !== 'publish') {
        continue;
    }
    $slug = (string) $p['slug'];
    $dir = "$out/$slug";
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $ctx = new Ctx($slug, $dir, $uploads, $domain, $altMap, $urlById, $magick, $maxWidth);

    $body = convert((string) $p['content_html'], $ctx);

    // Istaknuta slika
    $image = '';
    if (!empty($p['featured_image'])) {
        $image = $ctx->image((string) $p['featured_image'], '', true) ?? '';
    }

    // Opis: SEO opis, inače izvod; skraćen na ≤ 160 znakova po rečenicama/rečima.
    $src = trim((string) ($p['seo_description'] ?? '')) !== '' ? 'seo' : 'excerpt';
    $raw = $src === 'seo' ? (string) $p['seo_description'] : strip_tags((string) ($p['excerpt_html'] ?? ''));
    $raw = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(str_replace(['[&hellip;]', '[…]', '&hellip;'], '', $raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    [$description, $shortened] = shorten($raw, 160);
    if ($description === '') {
        $ctx->notes[] = 'nema opisa (ni SEO ni izvoda) – napisati ručno';
    } elseif ($shortened) {
        $ctx->notes[] = "opis skraćen sa " . Core\Utf8::length($raw) . " na " . Core\Utf8::length($description) . " znakova (izvor: $src)";
    }

    $tags = array_values(array_unique(array_filter(
        array_merge((array) ($p['categories'] ?? []), (array) ($p['tags'] ?? [])),
        fn($t) => $t !== '' && strcasecmp($t, 'Uncategorized') !== 0
    )));
    $date = substr((string) $p['date'], 0, 10);
    $updated = substr((string) ($p['modified'] ?? $p['date']), 0, 10);
    $url = (string) parse_url((string) $p['url'], PHP_URL_PATH);

    $head = "---\n"
        . 'title: ' . yamlText(html_entity_decode((string) $p['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) . "\n"
        . "slug: $slug\n"
        . "url: $url\n"
        . "date: $date\n"
        . ($updated !== $date ? "updated: $updated\n" : '')
        . 'description: ' . yamlText($description) . "\n"
        . 'tags: [' . implode(', ', array_map('yamlListItem', $tags)) . "]\n"
        . "lang: en\n"
        . "status: published\n"
        . ($image !== '' ? "image: $image\n" : '')
        . "---\n\n";
    $md = $head . "<!-- Preneto alatom tools/wp2md.php iz WordPress članka #" . (int) ($p['wp_id'] ?? 0) . ". -->\n\n" . rtrim($body) . "\n";
    file_put_contents("$dir/index.md", $md);
    $report[] = [$url, count(array_unique($ctx->images)), $ctx->notes];
}

foreach ($report as [$url, $n, $notes]) {
    echo "$url  slike: $n\n";
    foreach ($notes as $note) {
        echo "    - $note\n";
    }
}
echo 'članaka: ' . count($report) . "\n";

// ---------------------------------------------------------------- pomoćno

final class Ctx
{
    public array $images = [];
    public array $notes = [];
    /** @var array<int, array{0: string, 1: string}> */
    public array $code = [];

    public function __construct(
        public string $slug,
        public string $dir,
        public string $uploads,
        public string $domain,
        public array $altMap,
        public array $urlById,
        public string $magick,
        public int $maxWidth,
    ) {
    }

    /** Kopira original slike u folder članka i vraća ime fajla (ili null ako ne postoji). */
    public function image(string $src, string $alt, bool $featured = false): ?string
    {
        $path = (string) parse_url($src, PHP_URL_PATH);
        $pos = strpos($path, '/wp-content/uploads/');
        if ($pos === false) {
            $this->notes[] = "slika van uploads foldera ostavljena kao link: $src";
            return null;
        }
        $rel = substr($path, $pos + strlen('/wp-content/uploads/'));
        $original = (string) preg_replace('/-(\d+x\d+|scaled)(\.[a-z0-9]+)$/i', '$2', $rel);
        $file = $this->uploads . '/' . $original;
        if (!is_file($file)) {
            $file = $this->uploads . '/' . $rel;
        }
        if (!is_file($file)) {
            $this->notes[] = "slika ne postoji u uploads: $rel";
            return null;
        }
        $name = basename($file);
        $target = $this->dir . '/' . $name;
        $size = @getimagesize($file);
        if ($size && $size[0] > $this->maxWidth && $this->magick !== '') {
            shell_exec(escapeshellarg($this->magick) . ' ' . escapeshellarg($file) . ' -resize ' . $this->maxWidth . 'x -strip ' . escapeshellarg($target));
            $this->notes[] = "slika $name smanjena na {$this->maxWidth} px";
        } elseif (!is_file($target) || md5_file($target) !== md5_file($file)) {
            copy($file, $target);
        }
        $this->images[] = $name;
        if (!$featured && $alt === '') {
            $this->notes[] = isset($this->altMap[$name]) ? "alt za $name napisan ručno (WordPress ga nema)" : "slika $name nema alt";
        }
        return $name;
    }

    public function alt(string $name, string $alt): string
    {
        return $alt !== '' ? $alt : (string) ($this->altMap[$name] ?? '');
    }

    /** Link: sopstveni domen → putanja; /?p=ID → adresa članka. */
    public function href(string $href): string
    {
        $href = trim($href);
        if (preg_match('#^https?://(www\.)?' . $this->domain . '(?=/|$)#i', $href)) {
            $href = (string) preg_replace('#^https?://(www\.)?' . $this->domain . '#i', '', $href);
            $href = $href === '' ? '/' : $href;
        }
        if (preg_match('#^/\?p=(\d+)$#', $href, $m) && isset($this->urlById[(int) $m[1]])) {
            return $this->urlById[(int) $m[1]];
        }
        return $href;
    }
}

function convert(string $html, Ctx $ctx): string
{
    // Gutenberg/HTML komentari
    $html = (string) preg_replace('/<!--.*?-->/s', '', $html);
    // Elementor blokovi koda: <pre class="language-x"><code><xmp>sirov tekst</xmp></code></pre>
    $html = (string) preg_replace_callback(
        '#<pre\b([^>]*)>\s*<code\b([^>]*)>\s*<xmp>(.*?)</xmp>\s*</code>\s*</pre>#s',
        function (array $m) use ($ctx): string {
            $lang = '';
            if (preg_match('/language-([a-z0-9+#-]+)/i', $m[1] . ' ' . $m[2], $l)) {
                $lang = strtolower($l[1]);
            }
            $ctx->code[] = [$lang, rtrim($m[3], "\n\r\t ")];
            return '<pre data-code="' . (count($ctx->code) - 1) . '"></pre>';
        },
        $html
    );
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"><div id="wp2md-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $blocks = [];
    walk($doc->getElementById('wp2md-root'), $blocks, $ctx);
    $md = implode("\n\n", array_filter($blocks, fn($b) => trim($b) !== ''));
    return (string) preg_replace("/\n{3,}/", "\n\n", $md);
}

function walk(DOMNode $node, array &$blocks, Ctx $ctx): void
{
    foreach ($node->childNodes as $c) {
        if ($c instanceof DOMText) {
            $t = trim(text($c->nodeValue));
            if ($t !== '') {
                $blocks[] = $t;
            }
            continue;
        }
        if (!$c instanceof DOMElement) {
            continue;
        }
        $name = strtolower($c->nodeName);
        $class = ' ' . $c->getAttribute('class') . ' ';
        switch (true) {
            case in_array($name, ['script', 'style', 'noscript', 'button', 'svg'], true):
                break;
            case preg_match('/^h([1-6])$/', $name, $m) === 1:
                $lvl = max(2, min(4, (int) $m[1]));
                $t = trim(inline($c, $ctx));
                if ($t !== '') {
                    $blocks[] = str_repeat('#', $lvl) . ' ' . $t;
                }
                break;
            case $name === 'p':
                $t = trim(inline($c, $ctx));
                if ($t !== '' && $t !== '&nbsp;') {
                    $blocks[] = (string) preg_replace('/^(\d+)\. /', '$1\\. ', $t);
                }
                break;
            case $name === 'ul' || $name === 'ol':
                $blocks[] = listMd($c, 0, $ctx);
                break;
            case $name === 'pre':
                if ($c->hasAttribute('data-code')) {
                    [$lang, $code] = $ctx->code[(int) $c->getAttribute('data-code')];
                    $fence = str_contains($code, '```') ? '~~~~' : '```';
                    $blocks[] = $fence . $lang . "\n" . $code . "\n" . $fence;
                } else {
                    $blocks[] = "```\n" . rtrim($c->textContent) . "\n```";
                }
                break;
            case $name === 'blockquote':
                $inner = [];
                walk($c, $inner, $ctx);
                $blocks[] = implode("\n>\n", array_map(fn($b) => '> ' . str_replace("\n", "\n> ", $b), $inner));
                break;
            case $name === 'hr' || str_contains($class, ' elementor-divider '):
                $blocks[] = '---';
                break;
            case $name === 'img':
                $blocks[] = imageMd($c, $ctx);
                break;
            case $name === 'figure':
                $img = $c->getElementsByTagName('img')->item(0);
                $cap = $c->getElementsByTagName('figcaption')->item(0);
                if ($img instanceof DOMElement) {
                    $blocks[] = imageMd($img, $ctx);
                }
                if ($cap !== null && trim($cap->textContent) !== '') {
                    $blocks[] = '*' . trim(inline($cap, $ctx)) . '*';
                }
                break;
            case $name === 'table':
                $blocks[] = tableMd($c, $ctx);
                break;
            case in_array($name, ['div', 'section', 'article', 'span', 'main', 'header', 'footer', 'code'], true):
                walk($c, $blocks, $ctx);
                break;
            default:
                // Nepoznat element: ostaje kao mali HTML blok i prijavljuje se.
                $htmlBlock = trim($c->ownerDocument->saveHTML($c));
                $blocks[] = $htmlBlock;
                $ctx->notes[] = "ostavljen HTML blok <$name>: " . Core\Utf8::substr(preg_replace('/\s+/', ' ', strip_tags($htmlBlock)), 0, 60);
        }
    }
}

function inline(DOMNode $node, Ctx $ctx): string
{
    $out = '';
    foreach ($node->childNodes as $c) {
        if ($c instanceof DOMText) {
            $out .= escapeMd(text($c->nodeValue));
            continue;
        }
        if (!$c instanceof DOMElement) {
            continue;
        }
        $name = strtolower($c->nodeName);
        switch ($name) {
            case 'strong':
            case 'b':
                $t = inline($c, $ctx);
                $out .= trim($t) === '' ? $t : wrapEmphasis($t, '**');
                break;
            case 'em':
            case 'i':
                $t = inline($c, $ctx);
                $out .= trim($t) === '' ? $t : wrapEmphasis($t, '*');
                break;
            case 'code':
            case 'kbd':
                $t = $c->textContent;
                if (trim($t) === '') {
                    break;
                }
                $tick = str_contains($t, '`') ? '``' : '`';
                $out .= $tick . (str_starts_with($t, '`') ? ' ' : '') . $t . (str_ends_with($t, '`') ? ' ' : '') . $tick;
                break;
            case 'a':
                $t = trim(inline($c, $ctx));
                $href = $ctx->href($c->getAttribute('href'));
                $out .= $href === '' ? $t : '[' . ($t !== '' ? $t : $href) . '](' . str_replace([' ', ')'], ['%20', '%29'], $href) . ')';
                break;
            case 'br':
                $out .= "  \n";
                break;
            case 'img':
                $out .= imageMd($c, $ctx);
                break;
            case 'p':
                $out .= ($out !== '' ? "\n\n" : '') . trim(inline($c, $ctx));
                break;
            case 'ul':
            case 'ol':
                break; // podliste obrađuje listMd
            default:
                $out .= inline($c, $ctx);
        }
    }
    return $out;
}

function listMd(DOMElement $list, int $depth, Ctx $ctx): string
{
    $lines = [];
    $i = 1;
    foreach ($list->childNodes as $li) {
        if (!$li instanceof DOMElement || strtolower($li->nodeName) !== 'li') {
            continue;
        }
        $marker = strtolower($list->nodeName) === 'ol' ? ($i++) . '. ' : '- ';
        $text = trim((string) preg_replace("/\n\n+/", ' ', inline($li, $ctx)));
        $lines[] = str_repeat('  ', $depth) . $marker . $text;
        foreach ($li->childNodes as $sub) {
            if ($sub instanceof DOMElement && in_array(strtolower($sub->nodeName), ['ul', 'ol'], true)) {
                $lines[] = listMd($sub, $depth + 1, $ctx);
            }
        }
    }
    return implode("\n", $lines);
}

function imageMd(DOMElement $img, Ctx $ctx): string
{
    $src = $img->getAttribute('src');
    $alt = trim($img->getAttribute('alt'));
    $name = $ctx->image($src, $alt);
    if ($name === null) {
        return '![' . escapeMd($alt) . '](' . $src . ')';
    }
    return '![' . escapeMd($ctx->alt($name, $alt)) . '](' . $name . ')';
}

function tableMd(DOMElement $table, Ctx $ctx): string
{
    $rows = [];
    foreach ($table->getElementsByTagName('tr') as $tr) {
        $cells = [];
        foreach ($tr->childNodes as $td) {
            if ($td instanceof DOMElement && in_array(strtolower($td->nodeName), ['td', 'th'], true)) {
                if ($td->hasAttribute('colspan') || $td->hasAttribute('rowspan')) {
                    $ctx->notes[] = 'tabela sa spojenim ćelijama ostavljena kao HTML';
                    return trim($table->ownerDocument->saveHTML($table));
                }
                $cells[] = str_replace('|', '\|', trim((string) preg_replace('/\s+/', ' ', inline($td, $ctx))));
            }
        }
        $rows[] = $cells;
    }
    if (!$rows) {
        return '';
    }
    $n = max(array_map('count', $rows));
    $out = [];
    foreach ($rows as $i => $cells) {
        $out[] = '| ' . implode(' | ', array_pad($cells, $n, '')) . ' |';
        if ($i === 0) {
            $out[] = '|' . str_repeat(' --- |', $n);
        }
    }
    return implode("\n", $out);
}

function text(string $s): string
{
    return (string) preg_replace('/[ \t\r\n]+/', ' ', str_replace("\u{00A0}", ' ', $s));
}

/** Markdown/HTML znakovi u običnom tekstu dobijaju escape, da se tekst prikaže isto kao u WordPress-u. */
function escapeMd(string $s): string
{
    $s = str_replace('\\', '\\\\', $s);
    $s = (string) preg_replace('/([`*_\[\]])/', '\\\\$1', $s);
    return str_replace(['<', '>'], ['&lt;', '&gt;'], $s);
}

/** **tekst** – razmaci ostaju izvan oznaka (markdown ne prihvata „** tekst **”). */
function wrapEmphasis(string $t, string $mark): string
{
    preg_match('/^(\s*)(.*?)(\s*)$/s', $t, $m);
    return $m[1] . $mark . $m[2] . $mark . $m[3];
}

/** @return array{0: string, 1: bool} */
function shorten(string $s, int $max): array
{
    if (Core\Utf8::length($s) <= $max) {
        return [$s, false];
    }
    $out = '';
    foreach (preg_split('/(?<=[.!?])\s+/u', $s) ?: [] as $sentence) {
        if (Core\Utf8::length(trim($out . ' ' . $sentence)) > $max) {
            break;
        }
        $out = trim($out . ' ' . $sentence);
    }
    if ($out === '' || Core\Utf8::length($out) < 50) {
        $cut = Core\Utf8::substr($s, 0, $max - 1);
        $out = rtrim((string) preg_replace('/\s+\S*$/u', '', $cut), " ,;:-–") . '…';
    }
    return [$out, true];
}

function yamlText(string $s): string
{
    $s = trim($s);
    if ($s === '' || preg_match('/^[\[\'"]|: |#/', $s)) {
        return '"' . str_replace('"', '\'', $s) . '"';
    }
    return $s;
}

function yamlListItem(string $s): string
{
    return preg_match('/[,\[\]"]/', $s) ? '"' . str_replace('"', '\'', $s) . '"' : $s;
}
