<?php
declare(strict_types=1);

namespace Core;
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php

/**
 * Ruter. respond() vraća Response bez slanja (koriste ga testovi i sitecheck); run() ga šalje.
 * Redosled: kanonski oblik adrese → statički fajlovi → robots/sitemap/feed → preusmerenja
 * (site/redirects.txt) → kosa crta na kraju → sadržaj i aliasi → spiskovi (blog, oznake) → 404.
 */
final class App
{
    private Config $config;
    private View $view;
    private Content $content;

    public function __construct(string $root, ?Config $config = null)
    {
        $this->config = $config ?? Config::load($root);
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function run(): void
    {
        // Greške se nikad ne prikazuju posetiocu u produkciji; log je u var/log/ (van javnog foldera).
        ini_set('display_errors', $this->config->isDev() ? '1' : '0');
        ini_set('log_errors', '1');
        $log = $this->config->path('var/log');
        if ((is_dir($log) || @mkdir($log, 0775, true)) && is_writable($log)) {
            ini_set('error_log', $log . '/php-error.log');
        }
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $response = $this->respond($method, (string) ($_SERVER['REQUEST_URI'] ?? '/'), $_SERVER, $method === 'POST' ? $_POST : []);
        if ($response->status === 304) {
            $response->send(true);
            return;
        }
        $response->send($method === 'HEAD');
    }

    public function respond(string $method, string $uri, array $server = [], array $post = []): Response
    {
        try {
            return $this->handle($method, $uri, $server, $post);
        } catch (\Throwable $e) {
            return $this->fail($e);
        }
    }

    /** Instanca sadržaja i pogleda za alate (sitecheck) posle respond(). */
    public function content(): Content
    {
        return $this->content ??= new Content($this->config);
    }

    public function view(): View
    {
        return $this->view;
    }

    /** Putanja tekućeg zahteva (za jezik strane 404). */
    private string $requestPath = '/';

    private function handle(string $method, string $uri, array $server, array $post): Response
    {
        $hostRedirect = $this->canonicalHostRedirect($method, $uri, $server);
        if ($hostRedirect !== null) {
            return $hostRedirect;
        }
        $baseUrl = $this->baseUrl($server);
        $this->view = new View($this->config, $baseUrl);
        $this->content = new Content($this->config);
        // Jezici sa blogom (za RSS oznaku u <head>); računa se po zahtevu, jer zavisi od datuma (zakazani članci).
        $this->view->feedLangs = array_values(array_filter(array_map('strval', array_keys($this->config->languages())), fn($l) => $this->content->hasBlog($l)));
        // Prekidač jezika: podrazumevano početna svakog jezika; strana sa prevodom (translation_key) to zamenjuje.
        foreach (array_keys($this->config->languages()) as $l) {
            $this->view->alternates[(string) $l] = $this->config->prefix((string) $l) . '/';
        }

        $basePath = rtrim((string) parse_url($baseUrl, PHP_URL_PATH), '/');
        // parse_url bi //putanja protumačio kao host, pa se putanja i upit razdvajaju ručno.
        [$rawPath, $queryString] = array_pad(explode('?', (string) preg_replace('/#.*$/', '', $uri), 2), 2, '');
        if (preg_match('#^[a-z][a-z0-9+.-]*://[^/]*#i', $rawPath, $m)) {
            $rawPath = substr($rawPath, strlen($m[0])) ?: '/';
        }
        parse_str($queryString, $query);
        $path = rawurldecode($rawPath);
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        $this->requestPath = $path;
        // 0. Odmah 404, pre svake normalizacije i preusmerenja:
        //  - segment koji počinje tačkom (/.git/config, /.env, /a/.hidden/), osim /.well-known/;
        //  - Apache ErrorDocument koji završi ovde (REDIRECT_STATUS ≥ 400, npr. 404/403 iz .htaccess):
        //    adresa je originalna, pa bi dodavanje kose crte pretvorilo zabranu u preusmerenje.
        $errorStatus = (int) ($server['REDIRECT_STATUS'] ?? 0);
        if ($errorStatus >= 400) {
            return $this->notFound(in_array($errorStatus, [403, 404, 410], true) ? $errorStatus : 404);
        }
        if (preg_match('#(^|/)\.(?!well-known(/|$))#', $path) || str_contains($path, "\0")) {
            return $this->notFound();
        }
        if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
            $r = $this->notFound(405);
            $r->headers['Allow'] = 'GET, HEAD';
            return $r;
        }
        $hasExt = pathinfo($path, PATHINFO_EXTENSION) !== '';

        // 1. Jedan oblik adrese: bez duplih kosih crta, mala slova (osim fajlova).
        $canonical = (string) preg_replace('#/{2,}#', '/', $path);
        if (!$hasExt) {
            $canonical = strtolower($canonical);
        }
        if ($canonical !== $path) {
            return $this->redirect($canonical, 301, $queryString);
        }

        // 1a. Najava članka za spoljni cron (announce_path + announce_key). Bez ispravnog ključa zahtev ide dalje kao
        // svaki drugi (301 na kosu crtu, pa 404): adresa se ne razlikuje od nepostojeće strane.
        $announcePath = AnnounceEndpoint::path($this->config);
        if ($announcePath !== '' && ($path === $announcePath || $path === $announcePath . '/')) {
            $announced = $this->announce($method, $query, $server);
            if ($announced !== null) {
                return $announced;
            }
        }

        // 2. Statički fajlovi jezgra/teme (pre objavljivanja) i fajlovi uz članke.
        if ($hasExt) {
            $assets = new Assets($this->config);
            $file = $assets->locate($path) ?? $this->content->bundleFile($path);
            if ($file !== null) {
                return $assets->response($file, (string) ($server['HTTP_IF_MODIFIED_SINCE'] ?? ''));
            }
        }

        // 3. Generisani fajlovi.
        $feeds = new Feeds($this->view, $this->content);
        if ($path === '/robots.txt') {
            return $this->text($feeds->robots(), 'text/plain; charset=utf-8');
        }
        if ($path === '/sitemap.xml') {
            return $this->text($feeds->sitemap(), 'application/xml; charset=utf-8');
        }
        foreach (array_keys($this->config->languages()) as $lang) {
            if ($path === $this->config->prefix((string) $lang) . '/feed.xml') {
                if (!$this->content->hasBlog((string) $lang)) {
                    return $this->notFound();
                }
                return $this->text($feeds->rss((string) $lang), 'application/rss+xml; charset=utf-8');
            }
        }

        // 4. Preusmerenja.
        $redirect = (new Redirects($this->config->path('site/redirects.txt')))->match($path, $query);
        if ($redirect !== null) {
            if ($redirect['code'] === 410) {
                return $this->notFound(410);
            }
            return $this->redirect($redirect['to'], $redirect['code'], '');
        }

        // 5. Kanonska kosa crta na kraju.
        if (!$hasExt && !str_ends_with($path, '/')) {
            return $this->redirect($path . '/', 301, $queryString);
        }

        // 6. Sadržaj i aliasi.
        $page = $this->content->find($path);
        if ($page !== null) {
            if (!$this->content->isVisible($page)) {
                return $this->notFound();
            }
            if ($method === 'POST') {
                return $this->submit($page, $post, $server);
            }
            return $this->page($page, $query);
        }
        $target = $this->content->aliasTarget($path);
        if ($target !== null) {
            return $this->redirect($target, 301, $queryString);
        }

        // 7. Spiskovi: /blog/, /blog/page/N/, /tags/<oznaka>/, /tags/<oznaka>/page/N/ (po jeziku).
        $list = $this->listRoute($path);
        if ($list !== null) {
            return $list;
        }
        // 8. Stare WordPress adrese sa datumom: /YYYY/MM/DD/<slug>/ → 301 na sadašnju adresu vidljivog članka sa tim
        //    slug-om (jednim skokom); ako ga nema, 404.
        if (preg_match('#^/\d{4}/\d{2}/\d{2}/([a-z0-9][a-z0-9-]*)/$#', $path, $m)) {
            $post = $this->content->postBySlug($m[1]);
            if ($post !== null) {
                return $this->redirect($post->url, 301, '');
            }
        }
        return $this->notFound();
    }

    private function page(Page $page, array $query = [], ?array $formState = null, int $status = 200): Response
    {
        $v = $this->view;
        $v->currentPath = $page->url;
        $v->lang = $page->lang;
        foreach ($this->content->translations($page) as $l => $t) {
            $v->alternates[(string) $l] = $t->url;
        }
        $v->alternates[$page->lang] = $page->url;
        $markdown = new Markdown($v);
        $cache = new Cache($this->config);
        $key = implode('|', [$page->file, filemtime($this->config->path($page->file)), $this->codeVersion(), $v->url('/')]);
        $body = $cache->remember($key, fn() => $markdown->render($page->body, $page->file));
        if ($page->dir !== null) {
            // Relativne slike i linkovi u članku vode u folder članka.
            $body = (string) preg_replace('#\b(src|href)="(?![a-z][a-z0-9+.-]*:|/|\#)([^"]+)"#i', '$1="' . $page->url . '$2"', $body);
        }
        $tpl = $page->type === 'blog' ? 'post' : 'page';
        $content = $v->render($tpl, ['page' => $page, 'body' => $body, 'content' => $this->content]);
        $content = $this->images()->process($content);
        if (str_contains($content, '{{posts:latest:')) {
            // Blok posts: spisak se popunjava ovde (zavisi od drugih fajlova i datuma, pa nije deo keša tela strane).
            // {{posts:latest:N}} ili {{posts:latest:N:jezik}} (opcija bloka lang: članci drugog jezika, npr. engleski na srpskoj strani).
            $content = (string) preg_replace_callback('/\{\{posts:latest:([0-9]{1,2})(?::([A-Za-z-]{2,10}))?\}\}/', fn($m) => $v->render('partials/latest-posts',
                ['posts' => array_slice($this->content->posts(($m[2] ?? '') !== '' ? $m[2] : $page->lang), 0, (int) $m[1])]), $content);
        }
        if (str_contains($content, '{{form:')) {
            $forms = new Forms($this->config, null, $page->lang);
            $ref = Forms::cleanRef(is_string($query['ref'] ?? null) ? $query['ref'] : (string) ($formState['ref'] ?? ''));
            $content = $forms->fill($content, $forms->token($page->url), $ref, $formState ?? [], ($query['sent'] ?? '') === '1' && $formState === null);
        }

        $scheduled = $this->content->isScheduled($page);
        $noindex = !$this->content->isIndexable($page);
        $image = (string) ($page->meta['image'] ?? '');
        if ($image !== '' && $image[0] !== '/' && $page->dir !== null) {
            $image = $page->url . $image;
        } elseif ($image !== '' && $image[0] !== '/') {
            $image = '/assets/' . $image;
        }
        $home = $page->url === $this->config->prefix($page->lang) . '/';
        $crumbs = [[$this->homeLabel($page->lang), $this->config->prefix($page->lang) . '/']];
        if ($page->type === 'blog') {
            $crumbs[] = [$v->string('blog_title', 'Blog'), $this->config->prefix($page->lang) . '/blog/'];
        }
        if (!$home) {
            $crumbs[] = [$page->title(), $page->url];
        }
        $head = (new Seo($v, $this->content))->head([
            'title' => $page->title(),
            'description' => (string) ($page->meta['description'] ?? ''),
            'path' => $page->url,
            'type' => $page->type === 'blog' ? 'article' : 'website',
            'image' => $image,
            'robots' => $noindex ? 'noindex' : null,
            'page' => $page,
            'lang' => $page->lang,
            'home' => $home,
            'breadcrumbs' => $crumbs,
        ]);
        $banner = $page->status() === 'draft' ? 'DRAFT' : ($scheduled ? 'SCHEDULED ' . $page->date() : null);
        $html = $v->render('layout', [
            'page' => $page,
            'lang' => $page->lang,
            'template' => $page->template(),
            'head' => $head,
            'content' => $content,
            'banner' => $banner,
        ]);
        $response = $this->html($v->rebase($html), $status, $noindex);
        if (str_contains($html, 'name="_ts"')) {
            $response->headers['Cache-Control'] = 'no-store'; // strana sa formom ima potpisano vreme
        }
        return $response;
    }

    /** POST na stranu sa formom: PRG (303) posle uspeha ili tihog odbijanja spama, 422 sa porukama pri grešci. */
    private function submit(Page $page, array $post, array $server): Response
    {
        $form = Blocks::formDefinition($page->body, $page->file);
        if ($form === null) {
            $r = $this->notFound(405);
            $r->headers['Allow'] = 'GET, HEAD';
            return $r;
        }
        $ip = (new ClientIp((string) $this->config->get('trusted_proxies')))->resolve(
            (string) ($server['REMOTE_ADDR'] ?? '0.0.0.0'),
            isset($server['HTTP_X_FORWARDED_FOR']) ? (string) $server['HTTP_X_FORWARDED_FOR'] : null
        );
        $result = (new Forms($this->config, null, $page->lang))->handle($page, $form, $post, $ip, $this->view->absolute($page->url));
        if ($result['status'] === 'sent' || $result['status'] === 'spam') {
            $anchor = '#' . (($form['options']['id'] ?? '') !== '' ? $form['options']['id'] : 'form');
            return $this->redirect($page->url . '?sent=1' . $anchor, 303, '');
        }
        $state = $result + ['ref' => is_string($post['_ref'] ?? null) ? $post['_ref'] : ''];
        return $this->page($page, [], $state, $result['status'] === 'error' ? 503 : 422);
    }

    private function announce(string $method, array $query, array $server): ?Response
    {
        $ip = (new ClientIp((string) $this->config->get('trusted_proxies')))->resolve(
            (string) ($server['REMOTE_ADDR'] ?? '0.0.0.0'),
            isset($server['HTTP_X_FORWARDED_FOR']) ? (string) $server['HTTP_X_FORWARDED_FOR'] : null
        );
        // Provera vidljivosti članka kroz sam ruter (nova instanca, isti zahtev): strana i og:image moraju vratiti 200.
        $fetch = function (string $url) use ($server): array {
            $path = (string) parse_url($url, PHP_URL_PATH);
            $r = (new self($this->config->root, $this->config))->respond('GET', $path !== '' ? $path : '/', $server);
            return ['status' => $r->status, 'body' => $r->file !== null ? '' : $r->body];
        };
        $absolute = fn(string $path): string => $this->view->absolute($path);
        return (new AnnounceEndpoint($this->config, $this->content, \Closure::fromCallable($fetch), \Closure::fromCallable($absolute)))->handle($method, $query, $server, $ip);
    }

    private function listRoute(string $path): ?Response
    {
        foreach (array_keys($this->config->languages()) as $lang) {
            $lang = (string) $lang;
            $prefix = preg_quote($this->config->prefix($lang), '#');
            if (preg_match("#^$prefix/blog/(?:page/(\d+)/)?$#", $path, $m)) {
                if (($m[1] ?? '') === '1') {
                    return $this->redirect($this->config->prefix($lang) . '/blog/', 301, '');
                }
                // Spisak postoji samo kad jezik ima blog (objavljen članak ili blog.enabled), kao i feed.
                if (!$this->content->hasBlog($lang)) {
                    return null;
                }
                $posts = $this->content->posts($lang);
                return $this->listing($lang, $posts, (int) ($m[1] ?? 1), $this->config->prefix($lang) . '/blog/', null);
            }
            if (preg_match("#^$prefix/tags/([a-z0-9-]+)/(?:page/(\d+)/)?$#", $path, $m)) {
                $tags = $this->content->tags($lang);
                if (!isset($tags[$m[1]])) {
                    return null;
                }
                if (($m[2] ?? '') === '1') {
                    return $this->redirect($this->config->prefix($lang) . "/tags/{$m[1]}/", 301, '');
                }
                return $this->listing($lang, $tags[$m[1]]['posts'], (int) ($m[2] ?? 1), $this->config->prefix($lang) . "/tags/{$m[1]}/", $tags[$m[1]]['label']);
            }
        }
        return null;
    }

    /** @param list<Page> $posts */
    private function listing(string $lang, array $posts, int $n, string $base, ?string $tag): Response
    {
        $per = max(1, (int) $this->config->get('blog')['per_page']);
        $pages = max(1, (int) ceil(count($posts) / $per));
        if ($n < 1 || $n > $pages) {
            return $this->notFound();
        }
        $v = $this->view;
        $v->lang = $lang;
        $v->currentPath = $this->config->prefix($lang) . '/blog/';
        $path = $n === 1 ? $base : $base . "page/$n/";
        $v->alternates[$lang] = $path; // prekidač: trenutni jezik vodi na isti spisak
        $blogTitle = $v->string('blog_title', 'Blog');
        $title = $tag === null ? $blogTitle : str_replace('{tag}', $tag, $v->string('tag_title', 'Posts tagged “{tag}”'));
        if ($n > 1) {
            $title .= ' – ' . str_replace('{n}', (string) $n, $v->string('page_n', 'Page {n}'));
        }
        $min = (int) $this->config->get('blog')['tag_min_index'];
        $robots = ($n > 1 || ($tag !== null && count($posts) < $min)) ? 'noindex,follow' : null;
        $crumbs = [[$this->homeLabel($lang), $this->config->prefix($lang) . '/'], [$blogTitle, $this->config->prefix($lang) . '/blog/']];
        if ($tag !== null) {
            $crumbs[] = [$tag, $base];
        }
        $content = $v->render('list', [
            'title' => $title,
            'tag' => $tag,
            'posts' => array_slice($posts, ($n - 1) * $per, $per),
            'n' => $n,
            'pages' => $pages,
            'base' => $base,
            'lang' => $lang,
        ]);
        $content = $this->images()->process($content);
        $head = (new Seo($v, $this->content))->head([
            'title' => $title,
            'description' => $v->string('blog_description', (string) $this->config->get('description')),
            'path' => $path,
            'robots' => $robots,
            'lang' => $lang,
            'breadcrumbs' => $crumbs,
        ]);
        $html = $v->render('layout', ['page' => null, 'lang' => $lang, 'template' => 'default', 'head' => $head, 'content' => $content, 'banner' => null]);
        return $this->html($v->rebase($html), 200, $robots !== null);
    }

    private function notFound(int $code = 404): Response
    {
        $v = $this->view;
        $v->currentPath = '';
        // Jezik iz prefiksa adrese (/sr/… → sr), inače podrazumevani.
        $lang = (string) $this->config->get('default_lang');
        foreach ($this->config->languages() as $l => $info) {
            $prefix = (string) ($info['prefix'] ?? '');
            if ($prefix !== '' && ($this->requestPath === $prefix || str_starts_with($this->requestPath, $prefix . '/'))) {
                $lang = (string) $l;
            }
        }
        $v->lang = $lang;
        $title = $v->string('not_found_title', 'Page not found');
        $head = (new Seo($v, $this->content()))->head(['title' => $title, 'path' => null, 'robots' => 'noindex', 'lang' => $lang]);
        $html = $v->render('layout', [
            'page' => null,
            'lang' => $lang,
            'template' => 'default',
            'head' => $head,
            'content' => $v->render('404', ['code' => $code]),
            'banner' => null,
        ]);
        return $this->html($v->rebase($html), $code, true);
    }

    private function images(): Images
    {
        $assets = new Assets($this->config);
        $basePath = rtrim((string) parse_url($this->view->absolute('/'), PHP_URL_PATH), '/');
        return new Images(function (string $path) use ($assets, $basePath): ?string {
            if ($basePath !== '' && str_starts_with($path, $basePath)) {
                $path = substr($path, strlen($basePath));
            }
            return $assets->locate($path) ?? $this->content->bundleFile($path);
        });
    }

    private function homeLabel(string $lang): string
    {
        return $this->config->string('home_label', 'Home', $lang);
    }

    private function html(string $html, int $code, bool $noindex): Response
    {
        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'",
        ];
        if ($noindex) {
            $headers['X-Robots-Tag'] = 'noindex';
        }
        return new Response($code, $headers, $html);
    }

    private function text(string $body, string $type): Response
    {
        return new Response(200, ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff'], $body);
    }

    private function redirect(string $to, int $code, string $query): Response
    {
        if (!preg_match('#^https?://#', $to)) {
            $to = $this->view->url($to);
        }
        if ($query !== '' && !str_contains($to, '?')) {
            $to .= '?' . $query;
        }
        return new Response($code, ['Location' => $to, 'Cache-Control' => 'no-cache']);
    }

    /**
     * Kanonski host i HTTPS (canonical_host, force_https). Drugi host ili http → jedan skok (301; 308 za
     * POST) na https://kanonski-host + ista putanja i upit. Isključeno za ugrađeni server (php -S), bez
     * Host zaglavlja (alati, testovi bez $server) i za localhost/127.0.0.1/[::1].
     */
    private function canonicalHostRedirect(string $method, string $uri, array $server): ?Response
    {
        $canonicalHost = (string) $this->config->get('canonical_host');
        $forceHttps = $this->config->get('force_https') === '1';
        $allowed = (array) $this->config->get('allowed_hosts');
        if (($canonicalHost === '' && !$forceHttps && !$allowed) || PHP_SAPI === 'cli-server') {
            return null;
        }
        $hostHeader = strtolower(trim((string) ($server['HTTP_HOST'] ?? '')));
        if ($hostHeader === '') {
            return null;
        }
        $host = rtrim((string) preg_replace('/:\d+$/', '', $hostHeader), '.');
        if (in_array($host, ['localhost', '[::1]'], true) || str_starts_with($host, '127.')) {
            return null;
        }
        // Host van spiska (npr. alias hostinga): 404 bez sadržaja sajta i bez preusmerenja.
        if ($allowed && !in_array($host, $allowed, true)) {
            return new Response(404, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex',
                'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'], "Not Found\n");
        }
        if ($canonicalHost === '' && !$forceHttps) {
            return null;
        }
        $https = $this->isHttps($server);
        $wrongHost = $canonicalHost !== '' && $host !== $canonicalHost;
        if (!$wrongHost && (!$forceHttps || $https)) {
            return null;
        }
        $target = $canonicalHost !== '' ? $canonicalHost : $host;
        if (!preg_match('/^[a-z0-9.\-:\[\]]+$/', $target)) {
            return null; // neispravan Host: bez preusmerenja na nešto što ne kontrolišemo
        }
        // Putanja i upit tačno kako su stigli (bez šeme i hosta ako je zahtev u apsolutnom obliku).
        $requestUri = (string) preg_replace('/[\x00-\x20\x7F]/', '', $uri);
        if (preg_match('#^[a-z][a-z0-9+.-]*://[^/]*#i', $requestUri, $m)) {
            $requestUri = substr($requestUri, strlen($m[0]));
        }
        if ($requestUri === '' || $requestUri[0] !== '/') {
            $requestUri = '/' . $requestUri;
        }
        $scheme = ($forceHttps || $https) ? 'https' : 'http';
        $code = in_array($method, ['GET', 'HEAD'], true) ? 301 : 308;
        return new Response($code, ['Location' => "$scheme://$target$requestUri", 'Cache-Control' => 'no-cache']);
    }

    /** HTTPS zahtev: HTTPS/port servera; X-Forwarded-Proto samo od pouzdanog proksija (TRUSTED_PROXIES). */
    private function isHttps(array $server): bool
    {
        if (!empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off') {
            return true;
        }
        if ((string) ($server['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $proto = (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '');
        if ($proto !== '' && (new ClientIp((string) $this->config->get('trusted_proxies')))->isTrusted((string) ($server['REMOTE_ADDR'] ?? ''))) {
            $parts = explode(',', $proto);
            return strtolower(trim((string) end($parts))) === 'https'; // vrednost koju je dodao naš proksi
        }
        return false;
    }

    private function baseUrl(array $server): string
    {
        $base = (string) $this->config->get('base_url');
        if ($base !== '') {
            return rtrim($base, '/');
        }
        $https = $this->isHttps($server);
        $host = (string) ($server['HTTP_HOST'] ?? 'localhost');
        // Sa kanonskim hostom apsolutne adrese (canonical, og:url, RSS, sitemap) nikad ne zavise od zaglavlja Host.
        $canonical = (string) $this->config->get('canonical_host');
        $noHost = (string) ($server['HTTP_HOST'] ?? '') === ''; // alati i testovi (sitecheck, announce)
        if ($canonical !== '' && PHP_SAPI !== 'cli-server' && ($noHost || (!in_array(strtolower($host), ['localhost', '[::1]'], true) && !str_starts_with($host, '127.')))) {
            $host = $canonical;
            $https = $https || $this->config->get('force_https') === '1';
        }
        if (!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
            $host = 'localhost';
        }
        // Podfolder se izvodi iz SCRIPT_NAME (/podfolder/index.php). Ugrađeni server (php -S) za
        // nepostojeće fajlove upisuje traženu putanju u SCRIPT_NAME, pa se tada ne koristi.
        $script = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? ''));
        $dir = str_ends_with($script, '/index.php') ? rtrim(dirname($script), '/') : '';
        return ($https ? 'https' : 'http') . '://' . $host . $dir;
    }

    /** Menja se kad se menja kod jezgra, teme ili podešavanja (za ključ keša). */
    private function codeVersion(): string
    {
        $t = 0;
        foreach ([dirname(__DIR__) . '/lib', dirname(__DIR__) . '/templates', $this->config->path('theme/templates'), $this->config->path('site')] as $dir) {
            foreach (array_merge(glob("$dir/*.php") ?: [], glob("$dir/*/*.php") ?: []) as $f) {
                $t = max($t, (int) filemtime($f));
            }
        }
        return (string) $t;
    }

    /** Tekst za log: bez e-mail adresa i kontrolnih znakova, najviše 300 znakova (podaci iz formi se ne loguju). */
    public static function logSafe(string $msg): string
    {
        $msg = (string) preg_replace('/[^\s<>()"\',;:]+@[^\s<>()"\',;:]+/u', '<email>', $msg);
        return Utf8::substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', Utf8::scrub($msg))), 0, 300);
    }

    private function fail(\Throwable $e): Response
    {
        $log = $this->config->path('var/log');
        if (!is_dir($log)) {
            @mkdir($log, 0775, true);
        }
        if (is_dir($log) && is_writable($log)) {
            @error_log(date('c') . ' ' . get_class($e) . ': ' . self::logSafe($e->getMessage()) . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n", 3, $log . '/error.log');
        }
        $detail = $this->config->isDev() ? '<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES) . '</pre>' : '';
        return new Response(500, ['Content-Type' => 'text/html; charset=utf-8'],
            '<!doctype html><meta charset="utf-8"><title>Error</title><h1>Something went wrong</h1>' . $detail);
    }
}
