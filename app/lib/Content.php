<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/** Jedan fajl sadržaja. */
final class Page
{
    public function __construct(
        public readonly string $file,      // putanja relativno na koren sajta
        public readonly string $type,      // page | legal | blog | product
        public readonly string $lang,
        public readonly string $url,       // putanja bez BASE_URL, npr. /about/
        public readonly array $meta,
        public readonly string $body,
        public readonly ?string $dir = null, // folder članka (slike pored) ili null
    ) {
    }

    public function status(): string
    {
        return (string) $this->meta['status'];
    }

    public function title(): string
    {
        return (string) $this->meta['title'];
    }

    public function date(): string
    {
        return (string) ($this->meta['date'] ?? '');
    }

    public function updated(): string
    {
        return (string) ($this->meta['updated'] ?? $this->meta['date'] ?? '');
    }

    public function template(): string
    {
        return (string) ($this->meta['template'] ?? 'default');
    }

    /** @return list<string> */
    public function tags(): array
    {
        return array_values((array) ($this->meta['tags'] ?? []));
    }
}

/**
 * Skladište sadržaja:
 *   content/pages/<jezik>/*.md, content/legal/<jezik>/*.md   strane
 *   content/blog/<slug>/index.md                              članci (slike pored)
 *   content/products/*.md                                     proizvodi
 * Adresa se izvodi iz tipa, jezika i slug-a, ili je zadata poljem `url`. Dve iste adrese = greška.
 */
final class Content
{
    /** @var array<string, Page>|null */
    private ?array $byUrl = null;
    /** @var array<string, string> alias => url */
    private array $aliases = [];

    public function __construct(private readonly Config $config)
    {
    }

    /** @return array<string, Page> sve strane, bez obzira na status */
    public function all(): array
    {
        if ($this->byUrl !== null) {
            return $this->byUrl;
        }
        $this->byUrl = [];
        $root = $this->config->path('content');
        $default = (string) $this->config->get('default_lang');

        foreach (['pages' => 'page', 'legal' => 'legal'] as $dir => $type) {
            foreach (array_keys($this->config->languages()) as $lang) {
                foreach (glob("$root/$dir/$lang/*.md") ?: [] as $file) {
                    $this->add($file, $type, (string) $lang, false, basename($file, '.md'), null);
                }
            }
        }
        foreach (glob("$root/blog/*/index.md") ?: [] as $file) {
            $dir = dirname($file);
            $this->add($file, 'blog', $default, false, ltrim(basename($dir), '_'), $dir);
        }
        foreach (glob("$root/products/*.md") ?: [] as $file) {
            $this->add($file, 'product', $default, true, basename($file, '.md'), null);
        }
        return $this->byUrl;
    }

    private function add(string $file, string $type, string $lang, bool $product, string $defaultSlug, ?string $dir): void
    {
        $rel = substr($file, strlen($this->config->path()) + 1);
        [$meta, $body] = FrontMatter::parse((string) file_get_contents($file), $rel, $product);
        $languages = $this->config->languages();
        if (isset($meta['lang'])) {
            if (!isset($languages[$meta['lang']])) {
                throw new ContentError("$rel: unknown lang `{$meta['lang']}`");
            }
            if (($type === 'page' || $type === 'legal') && $meta['lang'] !== $lang) {
                throw new ContentError("$rel: lang `{$meta['lang']}` does not match folder `$lang`");
            }
            $lang = (string) $meta['lang'];
        }
        if ($type === 'blog' && !isset($meta['date'])) {
            throw new ContentError("$rel: blog posts need `date`");
        }
        $slug = (string) ($meta['slug'] ?? $defaultSlug);
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $slug)) {
            throw new ContentError("$rel: invalid slug `$slug`");
        }
        $prefix = $this->config->prefix($lang);
        $url = isset($meta['url']) ? (string) $meta['url'] : match ($type) {
            'blog' => "$prefix/blog/$slug/",
            'product' => "$prefix/products/$slug/",
            default => $slug === 'home' ? "$prefix/" : "$prefix/$slug/",
        };
        if (isset($this->byUrl[$url])) {
            throw new ContentError("$rel: url $url is already used by " . $this->byUrl[$url]->file);
        }
        $this->byUrl[$url] = new Page($rel, $type, $lang, $url, $meta, $body, $dir);
        foreach ((array) ($meta['aliases'] ?? []) as $alias) {
            if (!preg_match('#^/#', $alias)) {
                throw new ContentError("$rel: alias `$alias` must start with /");
            }
            $this->aliases[$alias] = $url;
        }
    }

    public function find(string $path): ?Page
    {
        return $this->all()[$path] ?? null;
    }

    public function aliasTarget(string $path): ?string
    {
        $this->all();
        return $this->aliases[$path] ?? null;
    }

    /** Datum objave je u budućnosti (zakazano). */
    public function isScheduled(Page $page): bool
    {
        return $page->date() !== '' && $page->date() > $this->config->today();
    }

    /** Da li se strana otvara preko adrese. */
    public function isVisible(Page $page): bool
    {
        if ($this->config->showDrafts()) {
            return true;
        }
        return $page->status() !== 'draft' && !$this->isScheduled($page);
    }

    /** Da li se strana pojavljuje u spiskovima, RSS-u i sitemap-u. */
    public function isListed(Page $page): bool
    {
        if ($page->status() === 'unlisted' || $page->type === 'product' && $page->status() !== 'published') {
            return false;
        }
        return $this->isVisible($page);
    }

    /** Da li pretraživači smeju da je indeksiraju. */
    public function isIndexable(Page $page): bool
    {
        return $page->status() === 'published' && !$this->isScheduled($page)
            && ($page->meta['noindex'] ?? 'false') !== 'true';
    }

    /**
     * Da li jezik ima blog: bar jedan objavljen (vidljiv) članak, ili `blog.enabled` u podešavanjima.
     * Bez bloga nema ni /feed.xml (404) ni oznake za RSS u <head>.
     */
    public function hasBlog(string $lang): bool
    {
        $enabled = ((array) $this->config->get('blog'))['enabled'] ?? false;
        return in_array($enabled, [true, 1, '1', 'true', 'yes', 'on'], true) || $this->posts($lang) !== [];
    }

    /** Objavljeni članci jednog jezika, najnoviji prvi. @return list<Page> */
    public function posts(string $lang): array
    {
        $posts = array_values(array_filter($this->all(), fn(Page $p) => $p->type === 'blog' && $p->lang === $lang && $this->isListed($p)));
        usort($posts, fn(Page $a, Page $b) => [$b->date(), $a->url] <=> [$a->date(), $b->url]);
        return $posts;
    }

    /** Oznake jednog jezika: slug => ['label' => …, 'posts' => list<Page>]. */
    public function tags(string $lang): array
    {
        $tags = [];
        foreach ($this->posts($lang) as $post) {
            foreach ($post->tags() as $label) {
                $slug = self::slugify($label);
                $tags[$slug] ??= ['label' => $label, 'posts' => []];
                $tags[$slug]['posts'][] = $post;
            }
        }
        ksort($tags);
        return $tags;
    }

    /** Prevodi strane (isti translation_key): lang => Page. */
    public function translations(Page $page): array
    {
        $key = $page->meta['translation_key'] ?? null;
        if ($key === null) {
            return [];
        }
        $out = [];
        foreach ($this->all() as $p) {
            if (($p->meta['translation_key'] ?? null) === $key && $p->type === $page->type && $this->isIndexable($p)) {
                $out[$p->lang] = $p;
            }
        }
        return count($out) > 1 ? $out : [];
    }

    /** Članak sa datim slug-om (iz `slug` ili imena foldera), ako je vidljiv; za stare WordPress adrese /YYYY/MM/DD/<slug>/. */
    public function postBySlug(string $slug): ?Page
    {
        foreach ($this->all() as $p) {
            if ($p->type === 'blog' && (string) ($p->meta['slug'] ?? ltrim(basename((string) $p->dir), '_')) === $slug && $this->isVisible($p)) {
                return $p;
            }
        }
        return null;
    }

    /** Fajl uz članak (slika pored index.md) za javnu putanju, npr. /blog/primer/slika.png. */
    public function bundleFile(string $path): ?string
    {
        $dir = dirname($path) . '/';
        $page = $this->find($dir);
        if ($page === null || $page->dir === null || !$this->isVisible($page)) {
            return null;
        }
        $name = basename($path);
        // .md fajlovi uz članak (index.md, privatne beleške kao linkedin.md) se ne služe.
        if (str_ends_with(strtolower($name), '.md') || str_starts_with($name, '.') || str_contains($name, '..')) {
            return null;
        }
        $file = $page->dir . '/' . $name;
        return is_file($file) ? $file : null;
    }

    public static function slugify(string $text): string
    {
        $map = ['č' => 'c', 'ć' => 'c', 'đ' => 'dj', 'š' => 's', 'ž' => 'z', 'Č' => 'c', 'Ć' => 'c', 'Đ' => 'dj', 'Š' => 's', 'Ž' => 'z'];
        $text = strtr($text, $map);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);  // ext-optional: iconv (rezervna putanja: samo tabela č/ć/đ/š/ž)
            if ($converted !== false) {
                $text = $converted;
            }
        }
        $text = strtolower($text);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
