<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/rellaxed-schematic-logo-dark.png">
    <img src="docs/assets/rellaxed-schematic-logo.png" alt="Rellaxed Schematic" width="360">
  </picture>
</p>

# Rellaxed Schematic Pages

Rellaxed Schematic Pages is a small PHP core for company websites and blogs without a database: content in Markdown, ordinary shared hosting, and deployment from CI.

Read the story behind it: [Rellaxed Schematic Pages - our website engine is now open source](https://rellaxed.com/blog/rellaxed-schematic-pages-open-source/) - [rellaxed.com](https://rellaxed.com)

Repository: [github.com/rellaxed-schematic/rellaxed-schematic-pages](https://github.com/rellaxed-schematic/rellaxed-schematic-pages)

## Features

- **No database, no admin panel.** Every page and article is a Markdown file with a short front matter; git is the history and a commit is the publishing action.
- **Content blocks** for company pages: hero, section, cards, split, call to action, FAQ, contact form and latest articles - with options instead of a page builder.
- **Blog** with tags, pagination, scheduled publishing, cover images, RSS (full content) and a sitemap. A site without articles has no blog, feed or RSS icon.
- **Contact form** without external services: honeypot, signed time stamp, rate limit, header-injection protection, SMTP via PHPMailer.
- **SEO built in:** canonical URLs, titles and descriptions, Open Graph, JSON-LD (Organization, BlogPosting, BreadcrumbList), hreflang, sitemap with language alternates, robots.txt, redirects and 410s.
- **Multiple languages:** pages per language under a prefix (`/sr/`), a language switcher, menus, footer and texts per language. Single-language sites are unaffected.
- **No external requests:** no CDN, analytics, cookies or embeds; Content-Security-Policy limited to the site itself.
- **Deployment to hosting without SSH:** a self-checking zip package, FTPS deployment from CI with certificate verification, and a post-deployment check.

## Requirements

- PHP 8.1 or newer with only the extensions every PHP installation has (`Core`, `standard`, `pcre`, `date`, `SPL`, `json`, `hash`, `random`, `filter`; `openssl` for SMTP over TLS). No Composer dependencies, no `mbstring`, `intl`, `gd` or `curl`.
- Any web server that can send all requests to `index.php` (Apache with `.htaccess`, nginx, the PHP built-in server).

## Quick start

Get the code:

```sh
git clone https://github.com/rellaxed-schematic/rellaxed-schematic-pages.git
cd rellaxed-schematic-pages
```

Look at a starter (from the root of this repository):

```sh
php tools/serve.php --site starters/en-blog     # http://127.0.0.1:8080/
```

Four starters are included: `en-blog`, `en` (no blog), `en-sr-blog` and `en-sr` (English and Serbian). Each has a `/components/` page with every block and option, examples of all front matter features, legal page templates and a neutral theme.

Create your own site from a starter:

```sh
php tools/new-site.php
```

It asks for the variant, domain, company name, email and brand colour, and creates a complete site with the core in `engine/`.

## Local preview

From the root of a site:

```sh
php engine/tools/publish.php -q && php engine/tools/serve.php
```

The preview shows drafts and scheduled articles with a banner. To test the contact form without sending email, start it with `MAIL_TRANSPORT=file` - messages are written to `var/mail/`.

## Deployment

- `php engine/tools/package.php` builds `dist/<name>-<date>-<commit>.zip` after running all checks. The zip is the document root: public entry points and `assets/`, and everything else in `private/`, which is never served.
- The CI workflow in the starters (`.github/workflows/ci.yml`) tests on PHP 8.1 and 8.4, builds the package and, when enabled, deploys it over FTPS with certificate and host name verification, using an FTP account limited to the site's folder.
- `php engine/tools/deploycheck.php https://example.com --quick` checks the live site afterwards.

Details: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Tools

| Tool | Purpose |
|---|---|
| `tools/test.php` | core tests; in a site also the site itself and `tests/site.php` |
| `tools/sitecheck.php` | content check: front matter, blocks, links, images and alt text, headings, redirects |
| `tools/extcheck.php` | proves that only the allowed PHP extensions are used |
| `tools/deploycheck.php` | checks a live site (`--quick` after every deployment, `--full` after larger changes) |
| `app/cli/announce.php` | emails the link and LinkedIn text on an article's publication day (cron) |
| `tools/wp2md.php` | migrates WordPress articles to Markdown |
| `tools/elementor2md.php` | extracts the text of Elementor pages for manual migration |
| `tools/new.php`, `tools/new-site.php`, `tools/serve.php`, `tools/publish.php`, `tools/package.php`, `tools/urlcheck.php` | new page or article, new site, local preview, static files, package, old URL check |

All tools are plain PHP and run from the command line only. Details: [docs/TOOLS.md](docs/TOOLS.md).

## Multiple languages

Add a language to `languages` in `site/config.php`, put its pages in `content/pages/<lang>/` and link translations with the same `translation_key`. Menus, header button, footer, form messages and other texts can be set per language. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md#multiple-languages) and the `en-sr` starters.

## Documentation

[docs/](docs/README.md) - architecture, content and blocks, blog, SEO, forms, redirects, deployment, tools, principles and troubleshooting.

## License

Rellaxed Schematic Pages is released under the [MIT License](LICENSE). Third-party components and their licenses are listed in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).

### Trademarks

The name "Rellaxed Schematic" and the Rellaxed Schematic logo are trademarks of Rellaxed Schematic DOO and are not covered by the MIT License. You may use the name to refer to this project, but not as the name or logo of your own product or website. The code never adds the name or logo to the websites you build.

## Security

Please report vulnerabilities privately - see [SECURITY.md](SECURITY.md).

---

Made by Rellaxed Schematic DOO, Belgrade, Serbia.
