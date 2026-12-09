<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Oznake u <head>: naslov po šablonu, description, canonical, robots, hreflang, og:*, twitter:*,
 * JSON-LD (Organization na svim stranama, BlogPosting za članke, BreadcrumbList, SoftwareApplication
 * samo za objavljene strane proizvoda). Svi podaci sajta dolaze iz podešavanja.
 */
final class Seo
{
    public function __construct(private readonly View $v, private readonly Content $content)
    {
    }

    /**
     * @param array{title: string, description?: string, path?: ?string, type?: string, image?: string,
     *              robots?: ?string, page?: ?Page, lang: string, home?: bool, breadcrumbs?: list<array{0: string, 1: string}>} $ctx
     */
    public function head(array $ctx): string
    {
        $cfg = $this->v->config;
        $site = (string) $cfg->get('name');
        $page = $ctx['page'] ?? null;
        $title = ($ctx['home'] ?? false) || $ctx['title'] === ''
            ? $site
            : strtr((string) $cfg->get('title_format'), ['{title}' => $ctx['title'], '{site}' => $site]);
        $description = (string) ($ctx['description'] ?? '');
        if ($description === '') {
            $description = (string) $cfg->get('description');
        }
        $path = $ctx['path'] ?? null;
        $e = fn($s) => $this->v->e($s);

        $out = [];
        $out[] = '<title>' . $e($title) . '</title>';
        if ($description !== '') {
            $out[] = '<meta name="description" content="' . $e($description) . '">';
        }
        if (!empty($ctx['robots'])) {
            $out[] = '<meta name="robots" content="' . $e($ctx['robots']) . '">';
        }
        if ($path !== null) {
            $out[] = '<link rel="canonical" href="' . $e($this->v->absolute($path)) . '">';
        }
        if ($page !== null) {
            $translations = $this->content->translations($page);
            foreach ($translations as $lang => $t) {
                $locale = (string) ($cfg->languages()[$lang]['locale'] ?? $lang);
                $out[] = '<link rel="alternate" hreflang="' . $e($locale) . '" href="' . $e($this->v->absolute($t->url)) . '">';
            }
            $default = (string) $cfg->get('default_lang');
            if (isset($translations[$default])) {
                $out[] = '<link rel="alternate" hreflang="x-default" href="' . $e($this->v->absolute($translations[$default]->url)) . '">';
            }
        }

        // Open Graph i Twitter
        $image = (string) ($ctx['image'] ?? '');
        if ($image === '' && (string) $cfg->get('og_image') !== '') {
            $image = '/assets/' . ltrim((string) $cfg->get('og_image'), '/');
        }
        $locale = (string) ($cfg->languages()[$ctx['lang']]['locale'] ?? $ctx['lang']);
        $og = [
            'og:type' => $ctx['type'] ?? 'website',
            'og:site_name' => $site,
            'og:title' => ($ctx['home'] ?? false) ? $site : $ctx['title'],
            'og:description' => $description,
            'og:locale' => str_replace('-', '_', $locale),
        ];
        if ($path !== null) {
            $og['og:url'] = $this->v->absolute($path);
        }
        if ($image !== '') {
            $og['og:image'] = $this->v->absolute($image);
        }
        if (($ctx['type'] ?? '') === 'article' && $page !== null) {
            $og['article:published_time'] = $page->date();
            $og['article:modified_time'] = $page->updated();
        }
        foreach ($og as $k => $val) {
            if ($val !== '') {
                $out[] = '<meta property="' . $e($k) . '" content="' . $e($val) . '">';
            }
        }
        $out[] = '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . '">';
        $out[] = '<meta name="twitter:title" content="' . $e($og['og:title']) . '">';
        if ($description !== '') {
            $out[] = '<meta name="twitter:description" content="' . $e($description) . '">';
        }
        if ($image !== '') {
            $out[] = '<meta name="twitter:image" content="' . $e($this->v->absolute($image)) . '">';
        }

        foreach ($this->jsonLd($ctx, $description, $image) as $data) {
            $out[] = '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        }
        return implode("\n", $out) . "\n";
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(array $ctx, string $description, string $image): array
    {
        $cfg = $this->v->config;
        $org = $this->organization();
        $items = $org !== null ? [$org] : [];
        $page = $ctx['page'] ?? null;

        if ($page !== null && $page->type === 'blog' && $ctx['path'] !== null) {
            $author = (array) $cfg->get('author');
            $post = [
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'headline' => $page->title(),
                'datePublished' => $page->date(),
                'dateModified' => $page->updated(),
                'mainEntityOfPage' => $this->v->absolute($ctx['path']),
                'inLanguage' => (string) ($cfg->languages()[$page->lang]['locale'] ?? $page->lang),
            ];
            if ($description !== '') {
                $post['description'] = $description;
            }
            if ($image !== '') {
                $post['image'] = $this->v->absolute($image);
            }
            if (!empty($author['name'])) {
                $post['author'] = array_filter(['@type' => 'Person', 'name' => $author['name'],
                    'url' => !empty($author['url']) ? $this->v->absolute((string) $author['url']) : null]);
            }
            if ($org !== null) {
                $post['publisher'] = array_filter(['@type' => 'Organization', 'name' => $org['name'], 'logo' => $org['logo'] ?? null]);
            }
            if ($page->tags()) {
                $post['keywords'] = implode(', ', $page->tags());
            }
            $items[] = $post;
        }

        if ($page !== null && $page->type === 'product' && $page->status() === 'published' && $ctx['path'] !== null) {
            $items[] = array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => (string) ($page->meta['name'] ?? $page->title()),
                'softwareVersion' => $page->meta['release'] ?? null,
                'description' => $description ?: null,
                'url' => $this->v->absolute($ctx['path']),
                'image' => $image !== '' ? $this->v->absolute($image) : null,
            ]);
        }

        $crumbs = $ctx['breadcrumbs'] ?? [];
        if (count($crumbs) > 1) {
            $list = [];
            foreach ($crumbs as $i => [$name, $path]) {
                $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $this->v->absolute($path)];
            }
            $items[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
        }
        return $items;
    }

    /** @return array<string, mixed>|null */
    private function organization(): ?array
    {
        $o = (array) $this->v->config->get('organization');
        if (empty($o['name'])) {
            return null;
        }
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $o['name'],
            'url' => $this->v->absolute('/'),
        ];
        if (!empty($o['legal_name'])) {
            $data['legalName'] = $o['legal_name'];
        }
        if (!empty($o['founding_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $o['founding_date'])) {
            $data['foundingDate'] = (string) $o['founding_date'];
        }
        if (!empty($o['logo'])) {
            $data['logo'] = $this->v->absolute('/assets/' . ltrim((string) $o['logo'], '/'));
        }
        if (!empty($o['email'])) {
            $data['email'] = $o['email'];
        }
        if (!empty($o['address'])) {
            $a = (array) $o['address'];
            $data['address'] = array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $a['street'] ?? null,
                'addressLocality' => $a['locality'] ?? null,
                'postalCode' => $a['postal_code'] ?? null,
                'addressCountry' => $a['country'] ?? null,
            ]);
        }
        if (!empty($o['knows_about'])) {
            $data['knowsAbout'] = array_values(array_filter(array_map(fn($x) => trim((string) $x), (array) $o['knows_about']), fn($x) => $x !== ''));
        }
        if (!empty($o['same_as'])) {
            $data['sameAs'] = array_values((array) $o['same_as']);
        }
        return $data;
    }
}
