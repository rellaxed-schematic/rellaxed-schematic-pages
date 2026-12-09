# Tools

All tools that read content are written in PHP and use the same code from `app/` as the site. Invocation from the site repo root: `php engine/tools/<tool>.php`; in the core repository itself `php tools/<tool>.php`. No Python or Node; Go only for the migration tools in `tools/go/`. No tool writes to the server. Tool messages are partly in Serbian; the important ones are explained below and in [Troubleshooting](TROUBLESHOOTING.md#sitecheck-errors-and-warnings).

| Tool | Purpose | Example |
|---|---|---|
| `new-site.php` | new site from a starter (run in the core repository; see [Deployment](DEPLOYMENT.md#create-a-site-new-sitephp)) | `php tools/new-site.php --variant=en-blog --domain=example.com --company="Example Company" --email=office@example.com --color=#2457a6 --dir=../example-site` |
| `new.php` | new page or article (`status: draft`, today's date, slug from the title) | `php engine/tools/new.php post "Article title"` - `php engine/tools/new.php page "Title" --lang sr` |
| `serve.php` | local server (`php -S`) with `SHOW_DRAFTS=1` and `SITE_ENV=dev`; `--site <folder>` serves another site folder (e.g. a starter) with this core | `php engine/tools/serve.php --port 8080 --host 127.0.0.1` - `php tools/serve.php --site starters/en-blog` |
| `publish.php` | publishes the core's and theme's static files to `public/` | `php engine/tools/publish.php -q` |
| `extcheck.php` | static check that only allowed PHP extensions are used | `php engine/tools/extcheck.php -v` |
| `test.php` | core tests (fixture in sys temp); in a site also a check of the real site + `tests/site.php` | `php engine/tools/test.php` |
| `sitecheck.php` | content check: errors fail the check, warnings do not | `php engine/tools/sitecheck.php` - `-q` (errors only) |
| `announce.php` (in `app/cli/`) | email on an article's publication day: link and LinkedIn text from `linkedin.md`, after checking that the article is visible on the site; on the hosting it is run by cron ([Blog](BLOG.md#article-announcement-and-linkedin-text)) | `php engine/app/cli/announce.php --date=2026-12-08 --dry-run` |
| `install-hooks.php` | git `pre-commit` hook with `sitecheck -q` | `php engine/tools/install-hooks.php` |
| `package.php` | package for hosting without SSH; `--out` is a relative path under the site | `php engine/tools/package.php [--out dist]` |
| `deploycheck.php` | live site check | `php engine/tools/deploycheck.php https://example.com --quick --form=/contact/ [--resolve=<IP>]` |
| `urlcheck.php` | old URLs through the router: 200, 301->200 in a single hop, or 410 | `php engine/tools/urlcheck.php --tsv migration/urls.tsv --out migration/url-check.md` |
| `wp2md.php` | migration of WordPress articles to `content/blog/<slug>/` (local, uses `dom`) | `php engine/tools/wp2md.php --posts migration/wp-posts.json --uploads <wp-content/uploads> --domain example.com [--alt migration/wp2md-alt.tsv] [--out content/blog] [--max-width 1600]` |
| `elementor2md.php` | text of Elementor pages (and headers/footers) by section -> markdown for manual migration | `php engine/tools/elementor2md.php --in <pages.json> --domain example.com [--out migration/wp-pages]` |

## sitecheck

**Errors** (exit != 0, CI fails, deployment does not run):

- invalid front matter or block (message with file and line), a page that does not render;
- two pages with the same URL;
- number of `<h1>` != 1;
- internal link to a 404/410;
- an image that does not exist or has no `alt` (including a block background image that does not exist);
- `{{TODO` in a file that is not a draft;
- invalid `site/redirects.txt` or a rule whose target does not exist;
- product release rules (`release`, documentation).

**Warnings** (do not fail the check):

- neither `base_url` nor `canonical_host` is set (absolute URLs would depend on the request's `Host` header);
- `<title>` longer than 60 characters;
- `description` missing or outside 50-160 characters;
- skipped heading level (e.g. h2 -> h4);
- a link to a redirect, to a draft (404 on the server), or a link that exists only while drafts are visible (e.g. a tag page whose only article is still scheduled);
- a redirect rule whose target is a draft;
- a `translation_key` without a pair in another language (only when the site has several languages);
- an image larger than 300 KB; a page (HTML+CSS+JS) larger than 100 KB.

## deploycheck

Modes and checks: [Deployment](DEPLOYMENT.md#deploycheck). Exit: 0 = everything passed, 1 = some check failed, 2 = `BLOKIRANO` (blocked; the hosting's anti-bot page; the check is incomplete, not a site error). Check lines start with `OK` or `GREŠKA` (error).

## Go tools (migration only)

A separate Go module `tools/go/`; run them from `engine/tools/go/`, default paths point to the site's `migration/`.

```sh
cd engine/tools/go
go run ./urls -site https://example.com/ [-out ../../../migration/urls.tsv] [-delay 600ms] [-max 2000] [-known ...]
go run ./shots -base http://127.0.0.1:8080 -paths /,/about/ -out ../../../review/shots \
    -host-rules "MAP example.com 127.0.0.1"
```

- `urls`: list of the existing site's URLs (sitemap + links) -> `migration/urls.tsv`.
- `shots`: full-page screenshots, 1440 and 390 px (chromedp, local Chromium: `-browser` or `CHROME_PATH`). Input `urls.tsv` or `-base` + `-paths`; `-only` filters URLs; `-host-rules` sends requests to the local server so that none goes to the live site; `-freeze` (on by default) stops animations.

## Local preview without drafts

`serve.php` always shows drafts and scheduled articles. For a preview as it will be on the server:

```sh
php engine/tools/publish.php -q
SHOW_DRAFTS=0 php -S 127.0.0.1:8080 -t public public/index.php
```

(`php -S` serves the already published files from `public/assets/`, so run `publish.php` after every change to CSS or images.)
