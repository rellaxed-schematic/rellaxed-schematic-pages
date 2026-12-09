<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/** sitemap.xml, RSS (po jeziku) i robots.txt. Sadrže samo javne, indeksirane strane. */
final class Feeds
{
    public function __construct(private readonly View $v, private readonly Content $content)
    {
    }

    /** @return list<array{loc: string, lastmod: string, alternates: array<string, string>}> */
    public function sitemapEntries(): array
    {
        $entries = [];
        $alternates = [];
        foreach ($this->content->all() as $page) {
            if ($this->content->isIndexable($page) && $this->content->isListed($page)) {
                $entries[$page->url] = $page->updated();
                // Prevodi iste strane (translation_key): xhtml:link alternative u sitemap-u (samo kad ih ima).
                $alt = [];
                foreach ($this->content->translations($page) as $l => $t) {
                    $alt[(string) ($this->v->config->languages()[$l]['locale'] ?? $l)] = $t->url;
                }
                if ($alt) {
                    $default = $this->content->translations($page)[(string) $this->v->config->get('default_lang')] ?? null;
                    if ($default !== null) {
                        $alt['x-default'] = $default->url;
                    }
                    $alternates[$page->url] = $alt;
                }
            }
        }
        $min = (int) $this->v->config->get('blog')['tag_min_index'];
        foreach (array_keys($this->v->config->languages()) as $lang) {
            $posts = $this->content->posts((string) $lang);
            $prefix = $this->v->config->prefix((string) $lang);
            if ($posts && !isset($entries["$prefix/blog/"])) {
                $entries["$prefix/blog/"] = $posts[0]->updated();
            }
            foreach ($this->content->tags((string) $lang) as $slug => $tag) {
                if (count($tag['posts']) >= $min) {
                    $entries["$prefix/tags/$slug/"] = $tag['posts'][0]->updated();
                }
            }
        }
        ksort($entries);
        $out = [];
        foreach ($entries as $path => $lastmod) {
            $out[] = ['loc' => $path, 'lastmod' => $lastmod, 'alternates' => $alternates[$path] ?? []];
        }
        return $out;
    }

    public function sitemap(): string
    {
        $entries = $this->sitemapEntries();
        // Imenski prostor xhtml samo kad neka strana ima prevode (jednojezični sajt: sitemap bez promene).
        $multi = (bool) array_filter($entries, fn($e) => $e['alternates'] !== []);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            . ($multi ? ' xmlns:xhtml="http://www.w3.org/1999/xhtml"' : '') . '>' . "\n";
        foreach ($entries as $e) {
            $links = '';
            foreach ($e['alternates'] as $hreflang => $url) {
                $links .= '<xhtml:link rel="alternate" hreflang="' . $this->x($hreflang) . '" href="' . $this->x($this->v->absolute($url)) . '"/>';
            }
            $xml .= '  <url><loc>' . $this->x($this->v->absolute($e['loc'])) . '</loc>'
                . ($e['lastmod'] !== '' ? '<lastmod>' . $this->x($e['lastmod']) . '</lastmod>' : '') . $links . "</url>\n";
        }
        return $xml . "</urlset>\n";
    }

    /**
     * RSS 2.0 jednog jezika: poslednjih 20 objavljenih članaka (bez nacrta i zakazanih).
     * Po članku: title, link, guid, pubDate (RFC 822), dc:creator (autor iz podešavanja), category (oznake),
     * description (opis iz zaglavlja), content:encoded (ceo HTML, apsolutni URL-ovi, bez skripti) i enclosure
     * za sliku članka (tip i veličina). Kanal: title, link, description, language, lastBuildDate, image, atom:link.
     */
    public function rss(string $lang): string
    {
        $cfg = $this->v->config;
        $prefix = $cfg->prefix($lang);
        $tz = new \DateTimeZone((string) $cfg->get('timezone'));
        $posts = array_slice($this->content->posts($lang), 0, 20);
        $title = (string) $cfg->get('name') . ' – ' . $cfg->string('blog_title', 'Blog', $lang);
        $channelLink = $this->v->absolute("$prefix/blog/");
        $author = trim((string) (((array) $cfg->get('author'))['name'] ?? ''));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"><channel>' . "\n"
            . '<title>' . $this->x($title) . '</title>' . "\n"
            . '<link>' . $this->x($channelLink) . '</link>' . "\n"
            . '<atom:link href="' . $this->x($this->v->absolute("$prefix/feed.xml")) . '" rel="self" type="application/rss+xml"/>' . "\n"
            . '<description>' . $this->x((string) $cfg->get('description')) . '</description>' . "\n"
            . '<language>' . $this->x((string) ($cfg->languages()[$lang]['locale'] ?? $lang)) . '</language>' . "\n";
        if ($posts) {
            $last = max(array_map(fn(Page $p) => $p->updated() ?: $p->date(), $posts));
            $xml .= '<lastBuildDate>' . (new \DateTimeImmutable($last . ' 00:00:00', $tz))->format(DATE_RSS) . '</lastBuildDate>' . "\n";
        }
        $logo = $cfg->get('logo');
        if (is_array($logo) && !empty($logo['src'])) {
            $xml .= '<image><url>' . $this->x($this->v->absolute('/assets/' . ltrim((string) $logo['src'], '/'))) . '</url>'
                . '<title>' . $this->x($title) . '</title><link>' . $this->x($channelLink) . "</link></image>\n";
        }
        foreach ($posts as $p) {
            $date = new \DateTimeImmutable($p->date() . ' 00:00:00', $tz);
            $link = $this->v->absolute($p->url);
            $xml .= '<item><title>' . $this->x($p->title()) . '</title>'
                . '<link>' . $this->x($link) . '</link>'
                . '<guid isPermaLink="true">' . $this->x($link) . '</guid>'
                . '<pubDate>' . $date->format(DATE_RSS) . '</pubDate>';
            if ($author !== '') {
                $xml .= '<dc:creator>' . $this->x($author) . '</dc:creator>';
            }
            foreach ($p->tags() as $tag) {
                $xml .= '<category>' . $this->x($tag) . '</category>';
            }
            if (!empty($p->meta['description'])) {
                $xml .= '<description>' . $this->x((string) $p->meta['description']) . '</description>';
            }
            $xml .= '<content:encoded>' . $this->cdata($this->articleHtml($p)) . '</content:encoded>';
            $enclosure = $this->enclosure($p);
            if ($enclosure !== null) {
                $xml .= '<enclosure url="' . $this->x($enclosure['url']) . '" length="' . $enclosure['length'] . '" type="' . $this->x($enclosure['type']) . '"/>';
            }
            $xml .= "</item>\n";
        }
        return $xml . "</channel></rss>\n";
    }

    /** Ceo HTML članka za feed: apsolutni URL-ovi (src, href), bez skripti, stilova, iframe-ova i on*-atributa. */
    public function articleHtml(Page $p): string
    {
        $html = (new Markdown($this->v))->render($p->body, $p->file);
        if ($p->dir !== null) {
            // Relativne slike i linkovi u članku vode u folder članka (kao na strani).
            $html = (string) preg_replace('#\b(src|href)="(?![a-z][a-z0-9+.-]*:|/|\#)([^"]+)"#i', '$1="' . $this->v->url($p->url) . '$2"', $html);
        }
        $html = (string) preg_replace('#<(script|style|iframe|object|embed)\b.*?</\1\s*>#is', '', $html);
        $html = (string) preg_replace('#<(script|iframe|object|embed)\b[^>]*/?>#i', '', $html);
        $html = (string) preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = (string) preg_replace('#\b(src|href)\s*=\s*"\s*javascript:[^"]*"#i', '$1="#"', $html);
        $origin = (string) preg_replace('#^([a-z]+://[^/]+).*$#i', '$1', $this->v->absolute('/'));
        $link = $this->v->absolute($p->url);
        $html = (string) preg_replace_callback('#\b(src|href)="(/(?!/)[^"]*|\#[^"]*)"#i',
            fn($m) => $m[1] . '="' . ($m[2][0] === '#' ? $link . $m[2] : $origin . $m[2]) . '"', $html);
        return trim($html);
    }

    /** Slika članka (zaglavlje `image`) kao enclosure: apsolutni URL, veličina fajla i MIME tip; null ako fajl ne postoji. */
    private function enclosure(Page $p): ?array
    {
        $img = (string) ($p->meta['image'] ?? '');
        if ($img === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $img)) {
            return null;
        }
        if ($img[0] !== '/') {
            $file = $p->dir !== null ? $p->dir . '/' . $img : $this->v->config->path('theme/assets/' . $img);
            $path = $p->dir !== null ? $p->url . $img : '/assets/' . $img;
        } else {
            $path = $img;
            $rel = (string) preg_replace('#^/assets/#', '', $img);
            $file = is_file($this->v->config->path('public' . $img)) ? $this->v->config->path('public' . $img) : $this->v->config->path('theme/assets/' . $rel);
        }
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml'];
        $type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
        if ($type === null || !is_file($file) || str_contains($img, '..')) {
            return null;
        }
        return ['url' => $this->v->absolute($path), 'length' => (int) filesize($file), 'type' => $type];
    }

    private function cdata(string $s): string
    {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
    }

    public function robots(): string
    {
        return "User-agent: *\nDisallow:\n\nSitemap: " . $this->v->absolute('/sitemap.xml') . "\n";
    }

    private function x(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
