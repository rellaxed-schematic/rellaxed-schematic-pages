# Deployment

From a new site to automatic deployment, and how to update the core in an existing site. Commands are run from the root of the site repository unless stated otherwise.

## New site

### Starters

`starters/` in the core repository contains four complete example sites:

| Variant | Languages | Blog |
|---|---|---|
| `en-blog` | one (English) | yes |
| `en` | one (English) | no |
| `en-sr-blog` | English + Serbian | yes (in English) |
| `en-sr` | English + Serbian | no |

Each starter has:

- a `/components/` page with every block and every option, commented (`content/pages/en/components.md`);
- example front matter: draft, scheduled, unlisted, `noindex`, `aliases`, `landing` template, cover image, and `linkedin.md` (blog variants);
- legal templates (`/privacy/`, `/terms/`) for a site without cookies or analytics - **templates only, not legal advice**;
- a neutral theme: brand colours in `:root` of `theme/assets/css/site.css`, logo `theme/assets/img/logo.svg`;
- `config.local.php.example` (server-side secrets template) and `.github/workflows/ci.yml` (CI, see [CI](#ci)).

Preview a starter directly from the core repository, without copying anything:

```sh
php tools/serve.php --site starters/en-blog      # http://127.0.0.1:8080/
```

### Create a site: new-site.php

From the core repository:

```sh
php tools/new-site.php
```

It asks for the variant, domain, company name, contact email and brand colour (`#rrggbb`), or takes them as flags:

```sh
php tools/new-site.php --variant=en-blog --domain=example.com --company="Example Company" \
    --email=office@example.com --color=#2457a6 --dir=../example-site
```

What it does:

1. copies the starter into the target folder and replaces the example values (domain, company name, email, colour, package name);
2. copies the core into `engine/` (without `.git`, `.github`, `.gitea`, `starters/`, `dist/`, `var/`);
3. adds `public/index.php` and `public/.htaccess` from the core.

The target folder must not exist or must be empty. Nothing outside the target folder is written and nothing is ever deleted.

Then:

```sh
cd <dir> && php engine/tools/publish.php -q && php engine/tools/serve.php
```

Next steps: edit `site/config.php` (address, legal data, menus), the `[bracketed]` values in `content/legal/`, replace `theme/assets/img/logo.svg`, then `git init`, commit and push to your own repository.

### Alternative: core as a git subtree

Instead of a copy, `engine/` can be a **git subtree** of the core (not a submodule): the core code is still an ordinary part of the site repo, so the site's CI does not need access to the core repository, and updates are pulled with one command ([Updating the core](#updating-the-core)).

```sh
git init -b main mysite && cd mysite
git commit --allow-empty -m "Start"
git subtree add --prefix=engine https://github.com/rellaxed-schematic/rellaxed-schematic-pages.git main --squash
```

`git subtree add` requires at least one commit and a clean working tree. Then copy a starter (`cp -r engine/starters/en-blog/. .`) or the bare template (`cp -r engine/templates/site/. .`, plus `touch site/redirects.txt`), and copy `engine/public/index.php` and `engine/public/.htaccess` into `public/`.

Site settings: `site/config.php`; anything not yet known stays `TODO`. The most important keys: `name`, `languages`, `default_lang`, `description`, `timezone`, `canonical_host`, `allowed_hosts`, `force_https`, `package.name`, `organization`, `logo`, `favicons`, `menus`, `header_cta`, `footer`, `contact_email`, `privacy_url`, `strings`. Meaning and default values: `engine/app/lib/Config.php`.

Theme: `theme/assets/css/site.css` is required (the layout always loads it). Fonts (only with a license that allows self-hosting, e.g. OFL) in `theme/assets/fonts/`, images in `theme/assets/img/`, `theme/public/favicon.ico`. If needed, templates in `theme/templates/` (same name and path as in `engine/app/templates/`). Content: at minimum `content/pages/<lang>/home.md`; see [Content](CONTENT.md).

### Local check

```sh
php engine/tools/serve.php                 # http://127.0.0.1:8080/ (drafts are visible)
php engine/tools/extcheck.php -v
php engine/tools/test.php
php engine/tools/sitecheck.php
php engine/tools/install-hooks.php         # pre-commit hook with sitecheck -q
```

The first push starts CI (checks and package); deployment does not run until `DEPLOY_ENABLED` is `true`.

## Hosting (cPanel)

1. **Domain and folder:** the domain's docroot is a single folder, e.g. `public_html/<domain>/`. Everything the site writes is inside it.
2. **FTP account restricted to the folder:** cPanel -> *FTP Accounts* -> new account with *Directory* = the domain's docroot. That account sees only that folder, so deployment cannot touch anything else. The main cPanel account is not used for deployment.
3. **MultiPHP Manager:** assign PHP 8.1+ to the domain. CloudLinux stores that choice outside `.htaccess`.
4. **SSL:** the domain must have a valid certificate (e.g. AutoSSL) before `force_https` is enabled.

### First setup (manual)

1. Package: locally `php engine/tools/package.php` -> `dist/<package.name>-<date>-<commit>.zip`, or the zip from the CI run's artifacts (`site-package` in the starters' workflow, `site-paket` in the Gitea template).
2. cPanel *File Manager* -> the domain's docroot (*Settings -> Show Hidden Files*) -> *Upload* the zip -> right-click -> *Extract* -> delete the zip.
3. Create `config.local.php` next to `index.php`, permissions **600** (template: `config.local.php.example`):

```php
<?php return [
    'mail_transport' => 'smtp',
    'smtp_host' => 'mail.example.com',
    'smtp_port' => '587',
    'smtp_secure' => 'tls',
    'smtp_user' => 'website@example.com',
    'smtp_pass' => '...',                 // entered only on the server
    'mail_from' => 'website@example.com', // same account as smtp_user (SPF/DKIM)
    'form_secret' => '...',               // openssl rand -hex 32
];
```

4. Check: `php engine/tools/deploycheck.php https://example.com --full --form=/contact/` and one real message through the form.

Without `config.local.php` the site works, and the form tells the visitor to write directly to the contact address.

## Package

The site is deployed as a **package**: a zip whose root is the domain's docroot.

```sh
php engine/tools/package.php            # -> dist/<package.name>-<date>-<commit>.zip
php engine/tools/package.php --out dist/pre
```

- Before packaging, `extcheck`, `test` and `sitecheck -q` must pass; if anything fails, the package is not built.
- `--out` must be a relative path under the site root (no `..`, no absolute path); the package is never written outside the site.
- Uncommitted changes in the core's `app/`, `site`, `theme`, `content`, `public` -> a `-dirty` marker in the name and a warning.
- Contents: `index.php`, any other `*.php` files from the site's own `public/` folder (site-specific endpoints), `.htaccess` (with the canonical host rules added), `favicon.ico` and other `theme/public/` files, `assets/`; `private/` (`app/` from the core, `site/`, `theme/`, `content/`); `MANIFEST.txt` (sha256 of every file) and `UPUTSTVO.txt` (short deployment instructions, in Serbian).
- **Never in the package** (packaging aborts): `config.local.php`, `var/`, `.well-known`, `cgi-bin`, `tools/`, `migration/`, `engine/`, `.git`, `.env`, folders from `external_dirs`.

## CI

Two workflow templates for sites, doing the same job:

| Template | Platform | Branch | Artifact |
|---|---|---|---|
| starters' `.github/workflows/ci.yml` | GitHub Actions (Gitea Actions also reads `.github/workflows/`) | `main` | `site-package` |
| `templates/site/.gitea/workflows/ci.yml` | Gitea Actions | `master` | `site-paket` |

### Starters' workflow (GitHub Actions)

| Job | Runs on | Steps |
|---|---|---|
| `check` | containers `php:8.1-cli` and `php:8.4-cli` (matrix) | extensions (`extcheck -v`) -> tests (`test.php`) -> `sitecheck` |
| `package` | `php:8.4-cli`, after `check` | `package.php` -> artifact `site-package` |
| `deploy` | `ubuntu-latest`; only if `vars.DEPLOY_ENABLED == 'true'`; `concurrency: deploy-production` | settings check ("present" / "MISSING") -> artifact -> lftp -> unpacking + `sha256sum -c` from `MANIFEST.txt` -> FTP server certificate -> FTPS deployment -> `deploycheck --quick` |

The `env` block (the only site-specific part): `SITE_HOST` (canonical host), `FORM_PATH` (page with the form, or `''`).

### Gitea template

| Job | Runner | Steps |
|---|---|---|
| `check` | `ubuntu-latest`, PHP from apt (only `php-cli`) | extensions -> tests -> `sitecheck` -> package -> artifact `site-paket` |
| `check-php81` | container `php:8.1-cli` | code as a commit archive (Gitea API, job token) -> extensions -> tests -> `sitecheck` |
| `deploy` | `ubuntu-latest`; only if `vars.DEPLOY_ENABLED == 'true'` and both jobs pass; `concurrency: deploy-production` | settings check -> artifact -> lftp -> unpacking + `sha256sum -c` -> FTP server certificate -> FTPS deployment -> address from authoritative DNS -> `deploycheck --quick --resolve=<IP>` |

The `env` block: `SITE_HOST`, `FORM_PATH`, `DNS_SERVERS` (the zone's authoritative DNS servers, e.g. `ns1.example.net ns2.example.net`). Step names in this template are in Serbian (e.g. "Provera podešavanja" - settings check, "Objava (FTPS)" - deployment). The optional `announce.yml` next to it previews the article announcement email ([Blog](BLOG.md#announceyml-gitea-actions)).

In both: if a check fails, `deploy` does not run and **the site stays unchanged**.

### Variables and Secrets

At the **repository** level (GitHub: Settings -> Secrets and variables -> Actions; Gitea: Settings -> Actions -> Variables / Secrets; not the organization or user level):

| Name | Type | Meaning |
|---|---|---|
| `DEPLOY_ENABLED` | Variable | `true` enables the `deploy` job |
| `FTP_HOST` | Variable | the name **on the FTP server's certificate** (e.g. `cpNN.example-hosting.net`), not `ftp.<domain>` |
| `FTP_ROOT` | Variable, optional | default `/` (FTP account root = docroot) |
| `FTP_USER` | Secret | FTP account restricted to the domain's docroot |
| `FTP_PASS` | Secret | that account's password |

The name on the certificate can be seen like this (without logging in):

```sh
echo QUIT | openssl s_client -starttls ftp -connect <server>:21 2>/dev/null | openssl x509 -noout -subject -ext subjectAltName
```

The first step of `deploy` prints only whether each value is present - "present / MISSING" in the starters' workflow, "postoji / NEDOSTAJE" in the Gitea template - never the value itself, and stops before any connection if something is missing.

### Enabling deployment

1. Enter `FTP_HOST`, `FTP_USER`, `FTP_PASS`.
2. Set `DEPLOY_ENABLED` = `true`.
3. Next push: checks -> package -> `deploy` (FTPS) -> `deploycheck --quick`.

## FTPS and certificate verification

- Port 21, explicit TLS for both commands and data (`ftp:ssl-force`, `ssl-protect-data`, `ssl-protect-list`), passive mode.
- Certificate and name verification is **always on**. Many cPanel FTP servers do not send intermediate certificates: `engine/deploy/ftp-ca.sh` downloads them from the URL in the certificate (AIA) and uses them only after the whole chain has been verified up to the system root and against the host name.
- `engine/deploy/ftps-deploy.sh` (lftp):
  1. `private/` (without `private/var/`) and `assets/` are synchronized with the package (`mirror -R --delete`: stale files are deleted);
  2. then the files from the package root, **`index.php` last**;
  3. no backup copies on the server (`xfer:make-backup off`).
- **Never touched:** `config.local.php`, `.well-known/`, folders from `external_dirs`, `private/var/`, anything else in the root that is not from the package.
- **Never outside the FTP account root:** `FTP_ROOT` must be `/` or an absolute path below it without `..`; a symbolic link, `..` in a name, or a folder outside `assets/`/`private/` in the package -> abort (exit 3) before any connection. If `FTP_ROOT` is not `/`, it is first checked that the site's `index.php` and `private/` exist there.

## Post-deployment check

CI runs `deploycheck --quick` against the canonical host. The Gitea template takes the site's address directly from the authoritative DNS servers (`DNS_SERVERS`), not from the runner's cache:

```sh
php engine/tools/deploycheck.php https://<host> --quick --form=/contact/ --resolve=<IP>
```

Exit 2 (`BLOKIRANO` - blocked by the hosting's anti-bot protection) is a warning, not a job failure.

## deploycheck

| Mode | Requests | Interval | Checks |
|---|---|---|---|
| `--quick` (default) | ~12 | 1 s | http -> https, www -> apex, home page (200, canonical), no `X-Powered-By` and PHP errors, `/private/` and `/config.local.php` inaccessible, one article, the page with the form (`no-store`, without submitting), `robots.txt`, `sitemap.xml`, one 301 and one 410 rule |
| `--full` (manually, after larger changes) | ~70 | 0.8 s | everything: drafts, 404, feed (or 404 without a blog), home page of every other language, all public pages, all forbidden paths (`private/`, `config.local.php`, `MANIFEST.txt`, `*.md`, `.git*`, backup copies...), the form with the bot trap (the message is not sent); suspicious paths mixed with ordinary ones |

Other options: `--delay=S`, `--www=www.host`, `--form=/path/`, `--listdir=/folder/` (a folder with directory listing, e.g. from `external_dirs`), `--resolve=IP` (all requests to that address, Host and SNI stay the same), `-k` (no certificate check).

Exit: 0 = everything passed, 1 = some check failed, 2 = `BLOKIRANO` (incomplete check, not a site error).

## Manual deployment

When CI cannot do it (e.g. the hosting blocks the runner's IP - [Troubleshooting](TROUBLESHOOTING.md#anti-bot-protection-blocks-the-runners-ip)):

1. Package: the zip from the CI run's artifacts or locally `php engine/tools/package.php`.
2. **File Manager** (cPanel): the domain's docroot, *Show Hidden Files* -> delete `private/` and `assets/` (`config.local.php`, `.well-known/`, folders from `external_dirs` stay) -> *Upload* the zip -> *Extract* -> delete the zip.
   **Or an FTP client** from your own computer (FTPS, account restricted to the docroot): unpack the zip locally, replace `private/` (without `private/var/`) and `assets/`, then copy the files from the root, `index.php` last.
3. *MultiPHP Manager*: the domain still has the right PHP version.
4. `deploycheck --quick` from your own computer.

**Rolling back to the previous version:** the same, with the previous zip (the artifact of an earlier run or `dist/`).

There is no local deploy tool: the package is built locally and uploaded manually as above.

## Docker and nginx

The same code also runs in Docker or on any server with PHP-FPM:

- The web server's root is the site's `public/` folder; run `php engine/tools/publish.php` first (static files into `public/`).
- `deploy/nginx.conf` is a `server` block snippet with the same behavior as `.htaccess`: existing files are served, everything else goes to `index.php`; 404 for `/private/`, `config.local.php`, `MANIFEST.txt`, `UPUTSTVO.txt`, `*.md`, `*.bak`, `*.log`, `*.swp`, `*.orig`, `*~` and dotfiles except `.well-known`. It executes only `index.php`; a site-specific PHP endpoint in `public/` needs its own `location` block.
- Behind a reverse proxy that handles the host and HTTPS itself (e.g. Traefik): `CANONICAL_HOST=off`, `FORCE_HTTPS=false`, and `TRUSTED_PROXIES` set to the proxy's network.
- Secrets in env variables or an `.env` file (permissions 600, never in the repo).

## Updating the core

The core is **changed only in the core repository** (https://github.com/rellaxed-schematic/rellaxed-schematic-pages), then pulled into the sites. Nothing is changed by hand in a site's `engine/` (the next update would undo it or mix it up).

### Order

1. **Core:** change + test in `tools/test.php` + description in `docs/` -> `php tools/extcheck.php -v && php tools/test.php` -> commit -> push. The core CI must pass.
2. **Sites, one at a time:** the first site is fully checked (including on the live site, if it has deployment) before the core is pulled into the next one.
3. In each site: package before -> update `engine/` -> checks -> package after -> comparison -> commit -> push.

### In the site

```sh
git status                                       # working tree must be clean; otherwise commit or git stash
php engine/tools/package.php --out dist/pre      # package BEFORE (for comparison)

git subtree pull --prefix=engine https://github.com/rellaxed-schematic/rellaxed-schematic-pages.git main --squash

php engine/tools/extcheck.php -v && php engine/tools/test.php && php engine/tools/sitecheck.php
php engine/tools/package.php --out dist/post     # package AFTER
```

`--out` is a path relative to the site root; `dist/` is not in git. A package from a working tree with uncommitted changes gets the `-dirty` marker.

**Site created with `new-site.php`:** `engine/` is a plain copy, not a subtree, so `git subtree pull` does not apply. Either replace the contents of `engine/` with the new core version (the same files `new-site.php` copies: everything except `.git`, `.github`, `.gitea`, `starters/`, `dist/`, `var/`), or switch to a subtree once: `git rm -r -q engine && git commit -m "Remove copied core"`, then `git subtree add` as in [Alternative: core as a git subtree](#alternative-core-as-a-git-subtree). Then run the same checks and package comparison.

After updating, check:

- If `engine/public/index.php` changed -> copy it into the site's `public/` (`test.php` reports the difference).
- If the site's workflow template changed (`engine/templates/site/.gitea/workflows/ci.yml`, or the starters' `.github/workflows/ci.yml` in the core repository) -> carry the change over into the site's workflow; the `env` block stays the site's own.
- New keys in `site/config.php` or new texts (`strings`) - see `docs/` and `app/lib/Config.php`.

### Package comparison

Both zips have `MANIFEST.txt` (sha256 of every file). The comparison shows exactly which files on the server will change:

```sh
diff <(unzip -p dist/pre/*.zip MANIFEST.txt | grep -E '^[0-9a-f]{64}  ') \
     <(unzip -p dist/post/*.zip MANIFEST.txt | grep -E '^[0-9a-f]{64}  ')
```

Only files in `private/app/` (the core) and possibly in `assets/` (files from `app/assets/`) or `index.php` are expected to change. A change in `private/content/`, `private/site/` or `private/theme/` means the update touched something outside `engine/` - stop and check.

### Push

A push to the site's main branch starts CI; with `DEPLOY_ENABLED = true` also deployment. After deployment `deploycheck --quick` (CI runs it itself), and after larger changes (`.htaccess`, router, redirects) `--full` manually.

### Core version in a subtree site

```sh
git log --format=%s --grep="Squashed 'engine/'" -1
# Squashed 'engine/' changes from <old>..<new>
```
