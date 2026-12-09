<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Blokovi u markdown-u: `::: tip opcija=vrednost opcija="sa razmacima"` … `:::`.
 * Svaki tip ima spisak dozvoljenih opcija; nepoznata opcija ili vrednost = greška.
 * Izgled je u šablonu blocks/<tip>.php (tema ga može prepisati) i u CSS-u teme.
 *
 * Unutar bloka:
 *   ### Naslov        počinje stavku (kartica, pitanje, stavka u heroju)
 *   ![alt](src)       kao prvi red stavke = slika stavke
 *   {{icon ime}}      kao prvi red stavke = ikonica stavke
 *   ::aside           odvaja bočni sadržaj (faq, section)
 *   - Labela* | tip | ime [| half]    polje forme (blok form); select: … | ime [| half] | opcija / opcija / …
 */
final class Blocks
{
    /** tip => [opcija => dozvoljene vrednosti (lista) ili null za slobodan tekst; prva vrednost liste je podrazumevana] */
    public const TYPES = [
        'hero' => ['id' => null, 'eyebrow' => null, 'bg' => null, 'overlay' => null,
            'size' => ['page', 'full'], 'align' => ['left', 'center'], 'divider' => ['none', 'peaks']],
        'section' => ['id' => null, 'eyebrow' => null, 'bg' => ['white', 'light', 'dark'],
            'align' => ['left', 'center'], 'width' => ['normal', 'narrow']],
        'cards' => ['id' => null, 'eyebrow' => null, 'cols' => ['3', '2', '4'],
            'style' => ['plain', 'boxed', 'photo', 'circle'], 'align' => ['left', 'center'], 'intro' => ['left', 'center'],
            'level' => ['3', '2', '4'],
            'bg' => ['white', 'light']],
        'split' => ['id' => null, 'eyebrow' => null, 'image' => null, 'alt' => null,
            'side' => ['left', 'right'], 'bg' => ['white', 'light']],
        'cta' => ['id' => null, 'eyebrow' => null, 'bg' => null, 'overlay' => null, 'icon' => null],
        'faq' => ['id' => null, 'eyebrow' => null, 'image' => null, 'alt' => null, 'open' => ['none', 'first'], 'style' => ['plain', 'boxed'],
            'bg' => ['white', 'light'], 'width' => ['normal', 'narrow']],
        'form' => ['id' => null, 'eyebrow' => null, 'submit' => null, 'source' => null, 'bg' => ['white', 'light']],
        // Najnoviji objavljeni članci jezika strane (spisak se popunjava pri svakom zahtevu, ne kešira se).
        'posts' => ['id' => null, 'eyebrow' => null, 'count' => ['3', '1', '2', '4', '6'], 'bg' => ['white', 'light'], 'lang' => null],
    ];

    public const FIELD_TYPES = ['text', 'email', 'tel', 'textarea', 'select'];

    public function __construct(private readonly View $view, private readonly Markdown $md)
    {
    }

    public function render(string $type, string $optString, string $inner, string $where): string
    {
        if (!isset(self::TYPES[$type])) {
            throw new ContentError("$where: unknown block `$type` (" . implode(', ', array_keys(self::TYPES)) . ')');
        }
        $o = $this->options($type, $optString, $where);

        [$main, $aside] = $this->splitAside($inner);
        if ($aside !== null && !in_array($type, ['faq', 'section'], true)) {
            throw new ContentError("$where: ::aside is only allowed in faq and section blocks");
        }
        $data = ['o' => $o, 'type' => $type, 'aside' => $aside === null ? '' : $this->md->text($aside)];

        switch ($type) {
            case 'hero':
            case 'cards':
            case 'faq':
                [$intro, $items] = $this->items($main, $where);
                $data['intro'] = $this->md->text($intro);
                $data['items'] = $items;
                break;
            case 'form':
                [$intro, $fields] = self::fields($main, $where);
                $data['intro'] = $this->md->text($intro);
                $data['fields'] = $fields;
                break;
            default:
                $data['body'] = $this->md->text($main);
        }
        foreach (['bg', 'image'] as $key) {
            $value = (string) ($o[$key] ?? '');
            $data['images'][$key] = $value !== '' ? array_map('trim', explode(',', $value)) : [];
        }
        return $this->view->render("blocks/$type", $data);
    }

    private function options(string $type, string $s, string $where): array
    {
        $allowed = self::TYPES[$type];
        $o = [];
        preg_match_all('/([a-z-]+)=(?:"([^"]*)"|(\S+))|(\S+)/', $s, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            if (!empty($m[4])) {
                throw new ContentError("$where: option `{$m[4]}` must be written as name=value");
            }
            $key = $m[1];
            $value = ($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? '');
            if (!array_key_exists($key, $allowed)) {
                throw new ContentError("$where: unknown option `$key` for block `$type` (" . implode(', ', array_keys($allowed)) . ')');
            }
            if (is_array($allowed[$key]) && !in_array($value, $allowed[$key], true)) {
                throw new ContentError("$where: `$key=$value` is not allowed (" . implode(', ', $allowed[$key]) . ')');
            }
            $o[$key] = $value;
        }
        foreach ($allowed as $key => $values) {
            if (!isset($o[$key])) {
                $o[$key] = is_array($values) ? $values[0] : '';
            }
        }
        foreach (['overlay'] as $key) {
            if (isset($o[$key]) && $o[$key] !== '' && (!is_numeric($o[$key]) || $o[$key] < 0 || $o[$key] > 1)) {
                throw new ContentError("$where: `$key` must be a number between 0 and 1");
            }
        }
        if ($o['id'] !== '' && !preg_match('/^[a-z][a-z0-9-]*$/', $o['id'])) {
            throw new ContentError("$where: invalid id `{$o['id']}`");
        }
        return $o;
    }

    /** @return array{0: string, 1: ?string} */
    private function splitAside(string $inner): array
    {
        $parts = preg_split('/^::aside\s*$/m', $inner, 2);
        return [$parts[0], $parts[1] ?? null];
    }

    /** Uvod (pre prvog ###) i stavke. */
    private function items(string $md, string $where): array
    {
        $intro = [];
        $items = [];
        $cur = null;
        foreach (explode("\n", $md) as $line) {
            if (preg_match('/^###\s+(.+?)\s*#*\s*$/', $line, $m)) {
                if ($cur !== null) {
                    $items[] = $cur;
                }
                $cur = ['title' => $m[1], 'lines' => []];
                continue;
            }
            if ($cur === null) {
                $intro[] = $line;
            } else {
                $cur['lines'][] = $line;
            }
        }
        if ($cur !== null) {
            $items[] = $cur;
        }
        $out = [];
        foreach ($items as $item) {
            $lines = $item['lines'];
            while ($lines && trim($lines[0]) === '') {
                array_shift($lines);
            }
            $image = null;
            $icon = null;
            if ($lines && preg_match('/^!\[([^\]]*)\]\((\S+?)\)\s*$/', $lines[0], $m)) {
                $image = ['alt' => $m[1], 'src' => $m[2]];
                array_shift($lines);
            } elseif ($lines && preg_match('/^\{\{icon ([a-z0-9-]+)\}\}\s*$/', $lines[0], $m)) {
                $icon = $m[1];
                array_shift($lines);
            }
            $out[] = [
                'title' => $this->md->line($item['title']),
                'html' => $this->md->text(implode("\n", $lines)),
                'image' => $image,
                'icon' => $icon,
            ];
        }
        return [implode("\n", $intro), $out];
    }

    /** Uvod forme i polja: `- Labela* | tip | ime [| half]`. */
    private static function fields(string $md, string $where): array
    {
        $intro = [];
        $fields = [];
        foreach (explode("\n", $md) as $line) {
            if (preg_match('/^-\s+(.+?)(\*)?\s*\|\s*([a-z]+)\s*\|\s*([a-z0-9_]+)(?:\s*\|\s*(half|full))?(?:\s*\|\s*(.+?))?\s*$/', $line, $m)) {
                if (!in_array($m[3], self::FIELD_TYPES, true)) {
                    throw new ContentError("$where: unknown field type `{$m[3]}` (" . implode(', ', self::FIELD_TYPES) . ')');
                }
                $options = isset($m[6]) && $m[6] !== '' ? array_values(array_filter(array_map('trim', explode(' / ', $m[6])), fn($o) => $o !== '')) : [];
                if ($m[3] === 'select' && count($options) < 2) {
                    throw new ContentError("$where: select field `{$m[4]}` needs at least two options (`| a / b / c`)");
                }
                if ($m[3] !== 'select' && $options) {
                    throw new ContentError("$where: options are allowed only for select fields (`{$m[4]}`)");
                }
                $fields[] = ['label' => $m[1], 'required' => $m[2] === '*', 'type' => $m[3], 'name' => $m[4], 'half' => ($m[5] ?? '') === 'half', 'options' => $options];
                continue;
            }
            if ($fields && trim($line) !== '') {
                throw new ContentError("$where: unexpected line after form fields: `$line`");
            }
            $intro[] = $line;
        }
        if (!$fields) {
            throw new ContentError("$where: form block has no fields");
        }
        return [implode("\n", $intro), $fields];
    }

    /**
     * Prvi blok `form` u markdown-u strane: opcije i polja (za obradu POST zahteva), ili null.
     * @return array{options: array<string, string>, fields: list<array{label: string, required: bool, type: string, name: string, half: bool}>}|null
     */
    public static function formDefinition(string $md, string $where = 'content'): ?array
    {
        $md = (string) preg_replace('/<!--.*?-->/s', '', str_replace("\r\n", "\n", $md));
        if (!preg_match('/^:::\s*form\b([^\n]*)\n(.*?)^:::\s*$/ms', $md, $m)) {
            return null;
        }
        $options = [];
        preg_match_all('/([a-z-]+)=(?:"([^"]*)"|(\S+))/', $m[1], $all, PREG_SET_ORDER);
        foreach ($all as $o) {
            $options[$o[1]] = ($o[2] ?? '') !== '' ? $o[2] : ($o[3] ?? '');
        }
        [, $fields] = self::fields($m[2], $where);
        return ['options' => $options, 'fields' => $fields];
    }
}
