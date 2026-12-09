<?php
declare(strict_types=1);

// Elementor strane → migration/wp-pages/<slug>.md (tekst po sekcijama, za ručni prenos u content/).
//
//   php tools/elementor2md.php --in <strane.json> --domain example.com [--out migration/wp-pages]
//
// Ulaz (--in): JSON lista zapisa iz baze starog sajta (id, type, status, slug, title, date, modified,
//   template, template_type, elementor_data, content; opciono path = putanja sa roditeljima, npr. services/x). Zapis tipa elementor_library sa template_type
//   header/footer postaje _header.md/_footer.md; kit i ostali šabloni se preskaču.
// Izlaz: zaglavlje (wp_id, slug, url, title, datumi, šablon), pa „## Sekcija N: <prvi naslov>” sa
//   data-id i tekstom vidžeta redom prikaza: naslovi, tekst (HTML → markdown), slike, dugmad
//   ([[tekst|url]]), kartice sa ikonicom, liste, brojači, galerije, mape, video, preporuke, forme.
//   Nepoznat vidžet: tekstualna podešavanja (title/text/description…), slike i linkovi, uz ime vidžeta.
//   Skriveni elementi dobijaju napomenu „(skriveno: …)”. Samo čita podatke; ništa ne preuzima.
// Ponovno pokretanje daje isti rezultat. Bez DOM ekstenzije (HTML se čisti preko PCRE-a).

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['in:', 'domain:', 'out:']);
if (empty($opts['in']) || empty($opts['domain'])) {
    fwrite(STDERR, "upotreba: php tools/elementor2md.php --in <strane.json> --domain <domen> [--out migration/wp-pages]\n");
    exit(2);
}
$items = json_decode((string) file_get_contents((string) $opts['in']), true);
if (!is_array($items)) {
    fwrite(STDERR, "elementor2md: --in nije JSON lista\n");
    exit(1);
}
$domain = (string) $opts['domain'];
$outArg = (string) ($opts['out'] ?? 'migration/wp-pages');
$out = str_starts_with($outArg, '/') ? $outArg : core_site_root() . '/' . trim($outArg, '/');
if (!is_dir($out) && !mkdir($out, 0775, true)) {
    fwrite(STDERR, "elementor2md: ne mogu da napravim $out\n");
    exit(1);
}

/** HTML iz editora → jednostavan markdown (pasusi, liste, linkovi, bold/italic, naslovi). */
function e2m_html(string $html): string
{
    $h = str_replace(["\r\n", "\r"], "\n", $html);
    $h = (string) preg_replace('#<(script|style)\b.*?</\1>#is', '', $h);
    $h = (string) preg_replace_callback('#<h([1-6])[^>]*>(.*?)</h\1>#is', fn($m) => "\n\n" . str_repeat('#', max(3, (int) $m[1])) . ' ' . trim(strip_tags($m[2])) . "\n\n", $h);
    $h = (string) preg_replace_callback('#<a\s[^>]*href=["\']([^"\']*)["\'][^>]*>(.*?)</a>#is', fn($m) => '[' . trim(strip_tags($m[2])) . '](' . $m[1] . ')', $h);
    $h = (string) preg_replace('#<(strong|b)\b[^>]*>(.*?)</\1>#is', '**$2**', $h);
    $h = (string) preg_replace('#<(em|i)\b[^>]*>(.*?)</\1>#is', '*$2*', $h);
    $h = (string) preg_replace('#<li[^>]*>#i', "\n- ", $h);
    $h = (string) preg_replace('#<br\s*/?>#i', "\n", $h);
    $h = (string) preg_replace('#</(p|div|ul|ol|li|h\d)>#i', "\n\n", $h);
    $h = html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $h = (string) preg_replace("/[ \t\xC2\xA0]+/u", ' ', $h);
    $h = (string) preg_replace("/ *\n */", "\n", $h);
    return trim((string) preg_replace("/\n{3,}/", "\n\n", $h));
}

function e2m_text(mixed $v): string
{
    return is_string($v) ? trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', $v)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
}

function e2m_url(mixed $v): string
{
    return is_array($v) ? (string) ($v['url'] ?? '') : '';
}

function e2m_icon(mixed $v): string
{
    if (is_array($v) && isset($v['value'])) {
        return is_array($v['value']) ? 'svg' : (string) $v['value'];
    }
    return '';
}

function e2m_link(string $label, string $url): string
{
    $label = trim($label);
    return $label === '' ? '' : ($url !== '' ? "[[$label|$url]]" : "[[$label]]");
}

function e2m_hidden(array $s): string
{
    $h = [];
    foreach (['desktop', 'tablet', 'mobile'] as $d) {
        if (($s["hide_$d"] ?? '') !== '') {
            $h[] = $d;
        }
    }
    return $h ? ' <!-- skriveno: ' . implode(', ', $h) . ' -->' : '';
}

/** Tekstualna podešavanja nepoznatog vidžeta (rekurzivno kroz liste). */
function e2m_generic(array $s, array &$lines, int $depth = 0): void
{
    foreach ($s as $k => $v) {
        if (str_starts_with((string) $k, '_') || $k === '__globals__' || $k === '__dynamic__') {
            continue;
        }
        if (is_string($v) && preg_match('/(title|text|heading|desc|content|label|name|subtitle|review|designation|editor|caption|address)/i', (string) $k)
            && !preg_match('/(typography|font|color|align|size|style|position|width|height|border|background|shadow|animation|icon_?type|_type$|tag$|html_tag|css)/i', (string) $k)
            && preg_match('/\pL{2}/u', $v)) {
            $t = str_contains($v, '<') ? e2m_html($v) : e2m_text($v);
            if ($t !== '') {
                $lines[] = str_repeat('  ', $depth) . "- $k: $t";
            }
        } elseif (is_string($v) && preg_match('#^https?://\S+$#', $v) && preg_match('/(url|link)/i', (string) $k)) {
            $lines[] = str_repeat('  ', $depth) . "- $k: <$v>";
        } elseif (is_array($v) && isset($v['url']) && is_string($v['url']) && $v['url'] !== '') {
            $isImg = preg_match('/\.(jpe?g|png|gif|webp|svg|avif)(\?|$)/i', $v['url']);
            $lines[] = str_repeat('  ', $depth) . ($isImg ? "- ![]({$v['url']})" : "- $k: <{$v['url']}>");
        } elseif (is_array($v) && isset($v[0]) && is_array($v[0])) {
            foreach ($v as $row) {
                $sub = [];
                e2m_generic($row, $sub, $depth + 1);
                if ($sub) {
                    $lines[] = str_repeat('  ', $depth) . '- (stavka)';
                    array_push($lines, ...$sub);
                }
            }
        }
    }
}

/** Jedan vidžet → redovi markdown-a. */
function e2m_widget(array $e): array
{
    $s = (array) ($e['settings'] ?? []);
    $t = (string) ($e['widgetType'] ?? '');
    $hid = e2m_hidden($s);
    $L = [];
    switch ($t) {
        case 'heading':
            $lvl = (int) substr((string) ($s['header_size'] ?? 'h2'), 1) ?: 2;
            $L[] = str_repeat('#', max(3, $lvl + 1)) . ' ' . e2m_text($s['title'] ?? '') . $hid;
            break;
        case 'text-editor':
            $L[] = e2m_html((string) ($s['editor'] ?? '')) . $hid;
            break;
        case 'button':
            $L[] = e2m_link(e2m_text($s['text'] ?? ''), e2m_url($s['link'] ?? null)) . $hid;
            break;
        case 'image':
            $L[] = '![' . e2m_text($s['image']['alt'] ?? '') . '](' . e2m_url($s['image'] ?? null) . ')' . $hid;
            break;
        case 'icon-box':
        case 'image-box':
            $L[] = '- (' . ($t === 'icon-box' ? 'ikonica: ' . e2m_icon($s['selected_icon'] ?? null) : 'slika: ' . e2m_url($s['image'] ?? null)) . ') — **'
                . e2m_text($s['title_text'] ?? '') . '** — ' . e2m_text($s['description_text'] ?? '') . $hid;
            break;
        case 'icon-list':
            foreach ((array) ($s['icon_list'] ?? []) as $i) {
                $L[] = '- (ikonica: ' . e2m_icon($i['selected_icon'] ?? null) . ') ' . e2m_text($i['text'] ?? '') . (e2m_url($i['link'] ?? null) !== '' ? ' → ' . e2m_url($i['link']) : '');
            }
            break;
        case 'icon':
            $L[] = '(ikonica: ' . e2m_icon($s['selected_icon'] ?? null) . ')' . (e2m_url($s['link'] ?? null) !== '' ? ' → ' . e2m_url($s['link']) : '') . $hid;
            break;
        case 'counter':
            $L[] = '- (brojač) **' . ($s['prefix'] ?? '') . ($s['ending_number'] ?? '') . ($s['suffix'] ?? '') . '** ' . e2m_text($s['title'] ?? '') . $hid;
            break;
        case 'divider':
        case 'spacer':
            return [];
        case 'image-carousel':
        case 'image-gallery':
            foreach ((array) ($s['carousel'] ?? $s['gallery'] ?? []) as $i) {
                $L[] = '- ![](' . ($i['url'] ?? '') . ')';
            }
            array_unshift($L, "($t)");
            break;
        case 'media-carousel':
            $L[] = '(media-carousel)';
            foreach ((array) ($s['slides'] ?? []) as $i) {
                $L[] = '- ![](' . e2m_url($i['image'] ?? null) . ')';
            }
            break;
        case 'google_maps':
            $L[] = '(mapa: ' . e2m_text($s['address'] ?? '') . ')' . $hid;
            break;
        case 'video':
            $L[] = '(video: ' . ($s['youtube_url'] ?? $s['vimeo_url'] ?? '') . ')' . $hid;
            break;
        case 'form':
        case 'metform':
            $L[] = '(forma: ' . ($t === 'metform' ? 'MetForm #' . ($s['mf_form_id'] ?? '?') : e2m_text($s['form_name'] ?? '')) . ')' . $hid;
            break;
        case 'nav-menu':
        case 'ekit-nav-menu':
            $L[] = '(meni: ' . ($s['menu'] ?? $s['elementskit_nav_menu'] ?? '') . ')' . (e2m_url($s['elementskit_nav_menu_logo'] ?? null) !== '' ? ' logo ' . e2m_url($s['elementskit_nav_menu_logo']) : '');
            break;
        case 'accordion':
        case 'toggle':
            foreach ((array) ($s['tabs'] ?? []) as $i) {
                $L[] = '- **' . e2m_text($i['tab_title'] ?? '') . '** — ' . e2m_html((string) ($i['tab_content'] ?? ''));
            }
            break;
        default:
            $L[] = "($t)$hid";
            e2m_generic($s, $L);
    }
    return array_values(array_filter($L, fn($l) => trim($l) !== '' && trim(strip_tags($l)) !== '' && $l !== '[[]]'));
}

/** Elementi sekcije redom prikaza. */
function e2m_walk(array $els, array &$lines): void
{
    foreach ($els as $e) {
        if (($e['elType'] ?? '') === 'widget') {
            foreach (e2m_widget($e) as $l) {
                $lines[] = $l;
            }
        } else {
            e2m_walk((array) ($e['elements'] ?? []), $lines);
        }
    }
}

function e2m_first_heading(array $els): string
{
    foreach ($els as $e) {
        if (($e['elType'] ?? '') === 'widget') {
            $s = (array) ($e['settings'] ?? []);
            foreach (['title', 'text', 'title_text', 'ekit_heading_title'] as $k) {
                if (in_array($e['widgetType'] ?? '', ['heading', 'rkit_advanced_heading', 'elementskit-heading'], true) && e2m_text($s[$k] ?? '') !== '') {
                    return e2m_text($s[$k]);
                }
            }
        } elseif (($h = e2m_first_heading((array) ($e['elements'] ?? []))) !== '') {
            return $h;
        }
    }
    return '';
}

$written = [];
foreach ($items as $p) {
    $type = (string) ($p['type'] ?? '');
    $name = (string) ($p['slug'] ?? '');
    if ($type === 'elementor_library') {
        $tt = (string) ($p['template_type'] ?? '');
        if (!in_array($tt, ['header', 'footer'], true)) {
            continue;
        }
        $name = "_$tt";
    }
    if (!preg_match('/^[a-z0-9_-]+$/', $name)) {
        fwrite(STDERR, "elementor2md: preskočeno, neispravan slug „{$name}” (#{$p['id']})\n");
        continue;
    }
    $data = json_decode((string) ($p['elementor_data'] ?? ''), true);
    $title = e2m_text($p['title'] ?? '');
    $path = trim((string) ($p['path'] ?? ''), '/'); // npr. roditelj/strana; bez njega slug
    $url = $type === 'page' ? "https://$domain/" . ($path !== '' ? "$path/" : ($name === 'home' ? '' : "$name/")) : '';
    $md = "---\nwp_id: " . (int) ($p['id'] ?? 0) . "\nslug: $name\nurl: $url\ntitle: $title\ndate: " . str_replace(' ', 'T', (string) ($p['date'] ?? ''))
        . "\nmodified: " . str_replace(' ', 'T', (string) ($p['modified'] ?? '')) . "\ntemplate: " . ($p['template'] ?? '') . "\nstatus: " . ($p['status'] ?? '') . "\n---\n\n"
        . "<!-- Izvor: baza starog sajta (_elementor_data), alat tools/elementor2md.php. Tekst redom prikaza; izgled i stilovi se ne prenose. -->\n\n# $title\n";
    if (is_array($data) && $data) {
        foreach ($data as $i => $sec) {
            $lines = [];
            e2m_walk([$sec], $lines);
            $h = e2m_first_heading([$sec]);
            $md .= "\n## Sekcija " . ($i + 1) . ($h !== '' ? ": $h" : '') . e2m_hidden((array) ($sec['settings'] ?? [])) . "\n\n<!-- data-id=" . ($sec['id'] ?? '') . " -->\n\n"
                . ($lines ? implode("\n\n", $lines) . "\n" : "(prazno)\n");
        }
    } elseif (trim((string) ($p['content'] ?? '')) !== '') {
        $md .= "\n" . e2m_html((string) preg_replace('/<!--.*?-->/s', '', (string) $p['content'])) . "\n";
    }
    $md = (string) preg_replace("/\n{3,}/", "\n\n", $md);
    file_put_contents("$out/$name.md", $md);
    $written[] = "$name.md";
}
sort($written);
echo "elementor2md: " . count($written) . " fajlova u $out: " . implode(', ', $written) . "\n";
