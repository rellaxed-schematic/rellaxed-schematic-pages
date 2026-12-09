# Documentation

Documentation of the core: a PHP website engine without a database. Content is markdown, sites are deployed as a zip package to ordinary shared hosting (no SSH needed) or run behind nginx/Docker.

| File | Contents |
|---|---|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Core vs site vs theme, repository layout, settings, request flow, multiple languages, cache, `private/` package layout, statuses, canonical host, logs |
| [CONTENT.md](CONTENT.md) | Content files, front matter fields, statuses, scheduled publishing, `url`/`aliases`, landing pages, text features, every block with its options, images |
| [BLOG.md](BLOG.md) | Articles, listings and tags, when a blog exists, RSS, sitemap, the `posts` block, `linkedin.md` and the article announcement tool |
| [SEO.md](SEO.md) | Canonical URLs, titles, descriptions, sharing tags, JSON-LD, hreflang, robots, performance |
| [FORMS.md](FORMS.md) | Contact form fields, flow, recipients, spam protection, mail transport, `config.local.php` keys |
| [REDIRECTS.md](REDIRECTS.md) | `site/redirects.txt`, 301 vs 410, automatic redirects, checking old URLs |
| [DEPLOYMENT.md](DEPLOYMENT.md) | New site from a starter, hosting setup, package, CI, FTPS, manual deployment, `deploycheck`, Docker/nginx, updating the core in a site |
| [TOOLS.md](TOOLS.md) | All command-line tools, `sitecheck` errors and warnings, migration tools |
| [PRINCIPLES.md](PRINCIPLES.md) | Rules for the core and every site: PHP extensions, `private/` protections, deletion only in temp, no external services, `external_dirs`, core boundary |
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | Blocked CI runner, DNS cache, FTP login and certificate errors, PHP version, form not sending, `sitecheck` messages |

Quick start (from the core repository):

```sh
php tools/serve.php --site starters/en-blog     # preview a starter at http://127.0.0.1:8080/
php tools/new-site.php                          # create your own site from a starter
```

Details: [DEPLOYMENT.md](DEPLOYMENT.md#new-site).
