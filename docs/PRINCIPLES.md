# Principles

Rules that apply to the core and to every site. A change to a rule is first written here, and only then implemented in the code.

## Only basic PHP extensions

PHP 8.1+ and only extensions that exist in every usual installation (including Debian/Ubuntu `php-cli` without additional packages): `Core`, `standard`, `pcre`, `date`, `SPL`, `json`, `hash`, `random`, `filter`, `Reflection` (only `extcheck`), `openssl` (indirectly: SMTP with TLS, `deploycheck` over https).

- Not used: `mbstring` (instead of it `Core\Utf8`), `iconv`, `intl`, `gd`, `curl`, `fileinfo`, `dom`/`xml`, `ctype`, `session`.
- Optional, with a fallback path (line marked with `// ext-optional: ...`): `iconv` in `Content::slugify`, `zlib` in `tools/lib/Package.php`.
- Exception: `tools/wp2md.php` (local migration tool) uses `dom` and `libxml`.
- `php tools/extcheck.php` checks this statically; CI fails if it finds anything else. CI intentionally runs on minimal PHP builds (`php-cli` without additional packages, `php:8.1-cli`).
- No Composer dependencies; Parsedown and PHPMailer are in `app/lib/vendor/`.

## private/ and protections

- Code, settings and content are in `private/` with "Require all denied"; the default `.htaccess` (and `deploy/nginx.conf`) returns 404 for `private/`, `config.local.php`, `MANIFEST.txt`, `UPUTSTVO.txt`, `*.md`, `*.bak`, `*.log`, `*~`, `*.swp`, `*.orig` and every segment starting with a dot (except `.well-known/`).
- The only public entry points are `public/index.php` and `public/.htaccess`, plus any `*.php` endpoints a site deliberately adds to its own `public/`.
- Every PHP file in `app/`, `site/`, `theme/` without `SITE_CORE` (outside CLI) returns an empty 404 - a test checks every file. `app/cli/announce.php` additionally does nothing outside the command line.
- The router rejects hidden paths before any normalization.
- With `canonical_host` set, absolute URLs never depend on the request's `Host` header ([Architecture](ARCHITECTURE.md#canonical-host)).
- `Content-Security-Policy` allows only the site's own domain (inline scripts are not allowed).
- No `X-Powered-By`; in production errors are not displayed.
- Writing only in `var/`; `package.php --out` only under the site root.
- Secrets (SMTP password, form secret, FTP credentials) are never in the repo: on the server in `config.local.php` (permissions 600) or env, in CI in Secrets. CI prints only whether a value is present ("present / MISSING", or "postoji / NEDOSTAJE" in the Gitea template).
- Form data is not stored and not logged; the log has no email addresses.

## Deletion only in temp

**No test or tool deletes anything recursively outside its own temporary folder.**

- PHP: the only recursive deletion is `tools/lib/TempDir.php`. `TempDir::create('purpose')` creates `sitecore-<purpose>-<8 hex characters>` directly under `sys_get_temp_dir()`; `TempDir::remove()` deletes only such a folder after `realpath` (directly under temp, matching name, not a symbolic link). Anything else throws an exception **without deleting**.
- Bash (`deploy/*.sh`): temporary folder `mktemp -d "${TMPDIR:-/tmp}/sitecore-..."`, deleted only by `safe_rm_tmp` (same checks).
- `tools/new-site.php` never deletes anything: the target folder must not exist or must be empty.
- `tools/test.php` proves this: rejection of the site root, temp, `/`, paths with `..`, someone else's folder under temp and links, plus a static check that there is no other recursive deletion in `app/`, `tools/`, `deploy/`, `templates/`, `public/`.

## No external services

The core loads nothing from outside: no CDN, analytics, embeds, external fonts or captcha services. Fonts and images are served from the site's own server. Form protection works without external services.

## Products only with a release

**A product does not appear on a site until it is released.** A product page is `draft` until there is a release; a release is a single commit: documentation from the tag `vX.Y.Z` (`content/docs/<product>/`, with `.release`) + the page `published` with `release: X.Y.Z` + updated legal pages. `sitecheck` rejects a published product without documentation for its `release`, documentation without a published page, and a mismatch between `release` and the tag.

## external_dirs

Folders in the docroot that are not part of the code (download files and the like), e.g.:

```php
'external_dirs' => ['downloads'],
```

The package never contains them (packaging aborts if they appear), FTPS deployment does not touch them, `sitecheck` does not check links to them, `robots.txt` does not mention them, and the router does not touch them (existing files are served by the web server). If such a folder needs files that `.htaccess` blocks (e.g. `*.md`), add an exception above those rules: `RewriteCond %{REQUEST_URI} !^/downloads/`.

## Core boundary

The core contains nothing specific to a single site. In a site repo, `engine/tools/test.php` checks that the core code in `engine/` does not contain the site's `canonical_host`, `package.name` or domain name. The core is changed only in the core repository ([Updating the core](DEPLOYMENT.md#updating-the-core)).

## What never goes into the repo

- WordPress/Elementor CSS and JS and anything from backups except public content. Backups are kept outside the repo, read-only.
- From backups, never copy `wp-config.php`, `.env`, database dumps, passwords, hashes, keys/salts, users' email addresses, newsletter sign-ups or form messages. Personal data, if needed, goes only into `migration/private/` (not in git), by default only as counts.
- `var/`, `config.local.php`, `.env`, `dist/`, `migration/mirror/`, `migration/private/`.

## Live site

Tools that read the live site go slowly (`deploycheck` 1 s / 0.8 s between requests, `urls` 600 ms) and only read. In the check, the form is submitted only with the bot trap, so no message is sent.
