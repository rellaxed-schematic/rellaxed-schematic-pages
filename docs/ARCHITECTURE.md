# Architecture

## Core, site and theme

| Part | Where | Contains |
|---|---|---|
| **Core** | this repository; in a site, the `engine/` folder | router, front matter reader, markdown + blocks, cache, default templates (`app/templates/`), icons (`app/icons/`), mobile menu JS and Prism (`app/assets/`), the article announcement CLI (`app/cli/`), tools (`tools/`), entry point (`public/`), FTPS deployment (`deploy/`), starters (`starters/`), site repo template (`templates/site/`). **Not a single piece of data belonging to one site.** |
| **Site** | `site/config.php`, `site/redirects.txt` | name, base URL, languages, menus, footer, company details, form recipients, logo and favicons, core texts (`strings`), redirects, `external_dirs` |
| **Theme** | `theme/` | `theme/templates/` (templates that override core templates), `theme/assets/` (CSS, fonts, images), `theme/public/` (files in the site root, e.g. `favicon.ico`), optionally `theme/icons/` |
| **Content** | `content/` | markdown files for pages, legal texts and articles |

- A template from `theme/templates/` with the same name and path (e.g. `404.php`, `blocks/hero.php`) takes precedence over the core template.
- `app/assets/` and `theme/assets/` are published to `public/assets/` (the theme overrides the core), `theme/public/` to `public/` (`php engine/tools/publish.php`). Until they are published, the router serves them directly from the source, so a local `php -S` works without the publish step. `package.php` takes them directly from the source.
- Blocks (`hero`, `cards`, ...) are part of the core (`app/lib/Blocks.php`, `app/templates/blocks/`); their appearance is in the theme's CSS.
- Core texts (e.g. "Page not found", form messages) have English defaults and are overridden in `site/config.php` -> `strings`.
- **Boundary:** `php engine/tools/test.php` in a site repo checks that the core code in `engine/` does not contain the site's `canonical_host`, `package.name` or domain name.
- **Rule:** the core is changed only in the core repository and then pulled into the sites ([Updating the core](DEPLOYMENT.md#updating-the-core)).

## Repository layout

### Core repository

```
app/
  bootstrap.php
  lib/               Config, FrontMatter, Content, Markdown, Blocks, View, Cache, Assets, Images, Seo, Feeds,
                     Forms, Mailer, Announce, Redirects, ClientIp, Utf8, Response, App
  lib/vendor/        Parsedown (MIT), PHPMailer (LGPL-2.1)
  cli/announce.php   article announcement email (CLI only, run by cron)
  templates/         layout, page, post, list, 404, partials/ (header, footer...), blocks/ (hero, cards...)
  icons/             Lucide (ISC) + LinkedIn from Tabler (MIT), licenses alongside them
  assets/            js/nav.js (mobile menu), vendor/prism (MIT, code highlighting)
tools/               PHP tools; lib/Package.php, lib/TempDir.php; go/ (separate Go module: urls, shots)
public/              index.php (copied into the site), default .htaccess
deploy/              ftp-ca.sh, ftps-deploy.sh (FTPS deployment), nginx.conf (snippet)
starters/            en-blog, en, en-sr-blog, en-sr: complete example sites (see DEPLOYMENT.md)
templates/site/      site repo template: .gitea/workflows/ci.yml and announce.yml, .gitignore,
                     site/config.php, tests/site.php
docs/                this documentation
.gitea/workflows/    CI of the core itself (not run in a site)
```

### Site repository

```
engine/              CORE - a copy (tools/new-site.php) or a git subtree; nothing is changed here by hand
site/
  config.php         site settings
  redirects.txt      redirects and 410
theme/
  templates/         templates that override core templates (optional)
  assets/            css/site.css (required), fonts/, img/
  public/            files in the site root (favicon.ico...)
  icons/             additional icons (optional)
content/
  pages/<lang>/      pages (home.md = home page)
  legal/<lang>/      legal texts (privacy.md, terms.md...)
  blog/<slug>/       articles: index.md + images next to it (+ optional linkedin.md)
  reminders/         private dated reminders YYYY-MM-DD.md (sent by the announcement, never public)
  products/, docs/   products and their documentation (only with a release)
public/              DocumentRoot: index.php, .htaccess (+ any site-specific *.php endpoints)
tests/site.php       site tests (optional); loaded by engine/tools/test.php
migration/           migration results; migration/mirror/ and migration/private/ are not in git
.github/workflows/ci.yml   site CI (starters; GitHub Actions, also read by Gitea Actions)
.gitea/workflows/ci.yml    or: site CI from engine/templates/site/ (Gitea Actions)
config.local.php.example   template for the server-side secrets file
var/                 cache, logs; not in git
dist/                packages (package.php); not in git
```

#### `public/`

- `index.php` is a copy of `engine/public/index.php`; `test.php` checks that it is identical.
- `.htaccess` starts from `engine/public/.htaccess`, and the site may adapt it.
- A site may add its own small PHP endpoints as `public/*.php`; `package.php` includes them in the package root. Add them to `.gitignore` as exceptions (`!/public/name.php`), because only `index.php` and `.htaccess` are kept there by default. The nginx snippet runs only `index.php`; another endpoint needs its own `location` block.
- `public/assets/` and `public/favicon.ico` are created by `php engine/tools/publish.php` and are not in git.

`public/index.php` finds the site root (env `SITE_ROOT`, then `private/` next to itself in a package, then the folder above `public/`) and `bootstrap.php` in `<root>/app` (package), `<root>/engine/app` (site repo) or the core it lives in (e.g. a starter run from the core repository).

#### `tests/site.php`

Optional site tests. `engine/tools/test.php` loads them at the end, in a separate scope (a static closure that receives only `$real` - the instance of the real site - and `$lists`; it writes checks with the `check()` function), so they cannot change the core test's variables. A fixture, if needed, is created only via `TempDir` (see [Principles](PRINCIPLES.md#deletion-only-in-temp)).

#### What is never in git

`var/`, `config.local.php`, `.env`, `dist/`, `migration/mirror/`, `migration/private/`, published files in `public/` (see the `.gitignore` of the starters and the template).

## Settings

Order (later overrides earlier): core defaults (`app/lib/Config.php`) -> `site/config.php` -> `config.local.php` -> env variables.

Env variables: `SITE_ROOT`, `BASE_URL`, `SITE_ENV` (`prod`|`dev`), `SHOW_DRAFTS`, `MAIL_TRANSPORT`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`, `MAIL_FROM`, `ANNOUNCE_TO`, `FORM_SECRET`, `TRUSTED_PROXIES`, `CONTACT_EMAIL`, `CANONICAL_HOST`, `FORCE_HTTPS`, `ALLOWED_HOSTS`. On hosting without env: `config.local.php` next to `index.php` (permissions 600, never in git; the starters include `config.local.php.example`).

The meaning and default value of every key is in `app/lib/Config.php`.

## Request flow

The entry point is `public/index.php`: it sets the constants `SITE_CORE` and `SITE_LOCAL_CONFIG`, finds `bootstrap.php` and calls `App::run()`. `.htaccess` (or `deploy/nginx.conf`) sends everything that is not an existing file to `index.php`.

Order in `App::handle()`:

1. **Canonical host and HTTPS:** a request to a different host or over http -> a single 301 hop (308 for POST) to `https://canonical_host` + the same path and query. Host outside `allowed_hosts` -> 404 with no content.
2. **Immediate 404:** a path segment starting with a dot (except `/.well-known/`) and Apache ErrorDocument (`REDIRECT_STATUS` >= 400) - before any normalization.
3. **One URL form:** no double slashes, lowercase (except files) -> 301.
4. **Static files** of the core and theme (until published) and files attached to articles.
5. **Generated files:** `/robots.txt`, `/sitemap.xml`, `{prefix}/feed.xml` (404 if the language has no blog, see [Blog](BLOG.md#the-blog-exists-only-with-articles)).
6. **Redirects** from `site/redirects.txt` ([Redirects](REDIRECTS.md)).
7. **Trailing slash:** `/about` -> 301 `/about/`.
8. **Content and aliases:** page by URL; a URL from `aliases` -> 301 to the page.
9. **Listings:** `/blog/`, `/blog/page/N/`, `/tags/<tag>/`, `/tags/<tag>/page/N/` (per language). `{prefix}/blog/` is 404 when the language has no blog (same rule as `feed.xml`).
10. None of the above -> 404 (template `404.php`).

POST to a page with a form: success -> 303 to `?sent=1`, error -> the same page with code 422 ([Forms and email](FORMS.md#flow)).

## Multiple languages

Everything below works only when `languages` has more than one language; a single-language site produces the same HTML as it would without this feature (checked in `tools/test.php`).

- **Pages per language:** `content/pages/<lang>/` and `content/legal/<lang>/`. The default language is at the root, the others under `languages.<lang>.prefix` (e.g. `/sr`), with their own slugs. Translations of the same page share the same `translation_key` (and the same type: page or legal text).
- **Language switcher** (`partials/lang-switch.php`): in the header and in the mobile menu. Label `languages.<lang>.short` (otherwise the code in uppercase), `title` = `label`, `hreflang` and `lang` = `locale`; the current language has `class="is-active" aria-current="true"`. It leads to the translation of the same page, and without a translation to that language's home page. No redirect by browser language and no cookies. Group label: `strings.lang_switch`.
- **Settings per language** (`Config::forLang`): `languages.<lang>.menus`, `.header_cta`, `.footer` (the whole footer structure), `.privacy_url` and `.strings`. Anything missing falls back to the shared value. The logo links to the home page of the page's language.
- **Form:** all messages (`form_*`: errors, `form_failed`, `form_sent`, `form_subject`) in the language of the page with the form.
- **404:** language from the URL prefix (`/sr/...` -> Serbian text, `<html lang>` and the button to `/sr/`).
- **`posts` block:** option `lang` (e.g. English articles on the Serbian home page).
- **SEO:** `<html lang>` = `locale`, hreflang for every translation and `x-default` (default language), `og:locale` per language; in `/sitemap.xml` every page with translations gets `xhtml:link rel="alternate"` (the `xhtml` namespace only then).
- **Dates:** `languages.<lang>.strings.date_format` (e.g. `j. n. Y.`); month names are always English, so other languages use a numeric format.
- **sitecheck** warns about a `translation_key` without a pair; **deploycheck --full** checks the home page of every other language (200, `<html lang>`, hreflang, switcher).
- A page without a translation (e.g. a blog only in English) works normally; the switcher on it leads to the other language's home page, and `/sr/blog/` is 404 while there are no Serbian articles.

The starters `en-sr` and `en-sr-blog` are working examples.

```php
'languages' => [
    'en' => ['prefix' => '', 'label' => 'English', 'short' => 'EN', 'locale' => 'en'],
    'sr' => ['prefix' => '/sr', 'label' => 'Srpski', 'short' => 'SR', 'locale' => 'sr-Latn',
        'menus' => ['main' => [['label' => 'Početna', 'url' => '/sr/'], ['label' => 'Blog', 'url' => '/blog/']]],
        'header_cta' => ['label' => 'Zatražite ponudu', 'url' => '/sr/kontakt/'],
        'footer' => [/* same structure as footer */],
        'privacy_url' => '/sr/privatnost/',
        'strings' => ['form_required' => 'Ovo polje je obavezno.', 'date_format' => 'j. n. Y.'],
    ],
],
```

## Cache

- The cache is in `var/cache/` and stores only **page body HTML**. Key: file + file modification time + code version (the latest modification time of PHP files in `app/lib`, `app/templates`, `theme/templates` and `site/`).
- Visibility (status, scheduled publishing), menus and the list of latest articles (block `posts`) are computed on every request, so the cache does not bypass them.
- If `var/` is not writable, the site works without the cache.
- Writing is allowed only in `var/` (cache, logs, form secret, form submission rate limit, `var/mail/` in development).

## private/ (package)

On hosting without SSH, the package root is the domain's docroot:

```
index.php  .htaccess  favicon.ico  assets/  (+ site *.php endpoints)   public
private/   app/ (core), site/, theme/, content/, var/                  not accessible from outside
config.local.php                                                       created manually, not in the package
MANIFEST.txt  UPUTSTVO.txt                                             from the package, not accessible from outside
```

`UPUTSTVO.txt` ("instructions") is a short Serbian-language deployment note generated into every package; `MANIFEST.txt` lists the sha256 of every file.

`private/` has its own `.htaccess` with "Require all denied", and the default `.htaccess` also returns 404 for `private/`, `config.local.php`, `MANIFEST.txt`, `UPUTSTVO.txt`, `*.md`, backup copies and hidden files. Every PHP file in `app/`, `site/`, `theme/` starts with a guard: without `SITE_CORE` (and outside CLI) it returns an empty 404.

Core and site root: `core_engine_root()` is the folder containing `app/` and `tools/` (in the site repo `engine/`, in the package `private/`); `core_site_root()` is the env `SITE_ROOT`, otherwise the folder above `app/` (in the site repo: the folder above `engine/`).

## Statuses

| Status | Behavior |
|---|---|
| `draft` | 404 on the server; visible only with `SHOW_DRAFTS=1` (locally, `serve.php`), with a "DRAFT" banner |
| `unlisted` | opens via its URL, has `noindex`, not in listings, RSS or the sitemap |
| `published` | published |

**Scheduled publishing:** `published` + `date` in the future = invisible (404, not in listings, RSS or the sitemap) until that day, according to the time zone from `site/config.php` -> `timezone` (core default `UTC`). With `SHOW_DRAFTS=1` it is visible with a "SCHEDULED" banner. Details: [Content](CONTENT.md#scheduled-publishing).

## Canonical host

- `canonical_host` / `CANONICAL_HOST` and `force_https` / `FORCE_HTTPS`: a different host (e.g. `www.`) or http -> **a single** 301 hop (308 for POST). A request that is already canonical is not redirected.
- `allowed_hosts` / `ALLOWED_HOSTS`: any other host gets a 404 with no content and no redirect.
- **Absolute URLs** (canonical, `og:url`, RSS, sitemap): `base_url` if set; otherwise, when `canonical_host` is set, always the canonical host - never the request's `Host` header. With neither set, absolute URLs come from the `Host` header and `sitecheck` warns (`nije podešen ni base_url ni canonical_host` - neither base_url nor canonical_host is set).
- HTTPS is detected by `HTTPS` / port 443; `X-Forwarded-Proto` only from a trusted proxy (`TRUSTED_PROXIES`).
- Disabled automatically: `php -S`, a request without a `Host` header (tools, tests), `localhost`/`127.*`/`[::1]`. Manually: `CANONICAL_HOST=off`, `FORCE_HTTPS=false` (e.g. behind a reverse proxy such as Traefik, which does this itself).
- The package adds the same rules to `.htaccess` as well (host outside `allowed_hosts` -> 404, www/http -> a single 301), and `.well-known/` always passes through.

## Client IP behind a trusted proxy

`app/lib/ClientIp.php` determines the client IP address. `X-Forwarded-For` is taken into account only if `REMOTE_ADDR` is in `TRUSTED_PROXIES` (CIDR list, IPv4 and IPv6); otherwise `REMOTE_ADDR` is used. It is used for the form rate limit ([Forms](FORMS.md#spam-protection-no-external-services)) and to decide whether `X-Forwarded-Proto` may be trusted for HTTPS detection. It is not a public endpoint.

## Logs

- Core and form errors: `var/log/error.log` - only the error type and message, without email addresses and control characters, at most 300 characters (`App::logSafe`). Nothing from the form is logged.
- PHP errors: `var/log/php-error.log`. In production `display_errors` is off; `SITE_ENV=dev` shows content errors on the page.
- In a package these are `private/var/log/...`.
