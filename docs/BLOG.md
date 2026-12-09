# Blog and RSS

## Article

- Folder `content/blog/<slug>/index.md`; images and other files next to it (relative in the text: `![description](image.png)`).
- `date` is required. The URL is `{prefix}/blog/<slug>/`, unless the front matter has `url` (e.g. articles migrated from WordPress keep their old URL).
- `description` is used in listings, the `posts` block, the meta description and RSS.
- `image` (name of a file next to `index.md`) is the sharing image and the `enclosure` in RSS.
- Author: one default author from `site/config.php` -> `author` (`name`, `url` of the about-the-author page). The byline is on every article.
- Scheduling: `status: published` + `date` in the future ([Content](CONTENT.md#scheduled-publishing)).

```
---
title: One VPS, many services
date: 2026-12-29
description: Short article description (50-160 characters).
tags: [self-hosting, docker]
lang: en
status: published
image: cover.png
---
```

The blog starters (`en-blog`, `en-sr-blog`) contain a published article with a cover image and `linkedin.md`, plus a scheduled, a draft and an unlisted article.

## Listings and tags

- `{prefix}/blog/` and `{prefix}/blog/page/N/` (`/blog/page/1/` -> 301 to `/blog/`).
- Tags: `{prefix}/tags/<tag>/` and `/tags/<tag>/page/N/`.
- `site/config.php` -> `blog`: `per_page` (default 6), `tag_min_index` (default 3: a tag page with fewer articles has `noindex,follow`), `enabled` (see below).
- Pagination pages after the first have `noindex,follow`.
- A listing for a language exists only once that language has a blog (see below).

## The blog exists only with articles

`Content::hasBlog(lang)` is true if the language has **at least one published (visible) article** or if `site/config.php` contains `'blog' => ['enabled' => true]`. It is computed on every request (scheduled articles are not counted until their date arrives).

| | With a blog | Without a blog |
|---|---|---|
| `{prefix}/blog/`, `{prefix}/blog/page/N/` | 200 | **404** |
| `{prefix}/feed.xml` | 200, `application/rss+xml` | **404** |
| `<link rel="alternate" type="application/rss+xml">` in `<head>` | yes | no |
| RSS icon in the footer (next to the other icons, `aria-label="RSS feed"`, `title="Subscribe via RSS"`) | yes | no |
| "Subscribe via RSS" link at the top of `/blog/` | yes | - |

The texts are changed in `strings`: `rss_label`, `rss_title`, `rss_subscribe`.

The old WordPress `/feed/` -> 301 `/feed.xml` is added to `site/redirects.txt` only on a site with a blog.

## RSS feed

`{prefix}/feed.xml` per language, RSS 2.0 with the `atom`, `content` and `dc` namespaces. The last 20 published articles, without drafts, `unlisted` and scheduled ones.

**Channel:** `title`, `link` (`/blog/`), `description`, `language`, `lastBuildDate` (the latest `updated`/`date`), `image` (logo from `logo.src`), `atom:link rel="self"`.

**Item:**

| Element | Source |
|---|---|
| `title` | `title` |
| `link`, `guid isPermaLink="true"` | absolute URL of the article |
| `pubDate` | `date`, RFC 822, site time zone |
| `dc:creator` | `author.name` |
| `category` | one for each tag |
| `description` | `description` |
| `content:encoded` | the full article HTML in CDATA; all URLs absolute; `script`, `style`, `iframe`, `object`, `embed`, `on*` attributes and `javascript:` links removed |
| `enclosure` | `image`: URL, size in bytes, MIME type |

Absolute URLs use `base_url` or the canonical host, never the request's `Host` header ([Architecture](ARCHITECTURE.md#canonical-host)). Code: `app/lib/Feeds.php`. The feed is valid according to the W3C Feed Validation Service (checked by URL: `https://validator.w3.org/feed/check.cgi?url=...`).

## Sitemap

`/sitemap.xml`: only pages that are indexed (without drafts, `unlisted`, `noindex`, scheduled and tag pages below the threshold), `lastmod` from `updated`, otherwise `date`. `/robots.txt` allows everything and points to the sitemap.

## "Latest articles" (the `posts` block)

The latest published articles on any page, e.g. on the home page:

```
::: posts count=3 eyebrow="our blog"
## Latest articles
:::
```

Options and behavior: [Content](CONTENT.md#posts---latest-articles).

## Article announcement and LinkedIn text

On the publication day of an article, at 08:00 in the site's time zone, the server sends an email with the link and ready-made LinkedIn text. It runs as a cron job on the hosting (the same server as the site, SMTP settings from `config.local.php`), on sites with a blog only.

### linkedin.md

Optional, next to `index.md`: `content/blog/<slug>/linkedin.md`. The text is split into sections at each `## ` heading; the usual two are a company post and a personal comment (the starters use the headings `## Firma` - company - and `## Lični komentar` - personal comment):

```
## Firma

Post from the company page: short paragraphs, a question for readers, link, hashtags.

## Lični komentar

Comment for "Repost with your thoughts" (first person, @Page name mention inside a sentence).
```

The file is **not public**: the router does not serve any `.md` from the article folder (404); on the server it is only under `private/` (`private/content/blog/<slug>/linkedin.md`), which is forbidden from outside, and `.htaccess` also blocks `*.md`; it is not a page (not in listings, the sitemap, the feed or sitecheck).

### announce.php

In the site repo `engine/app/cli/announce.php`, in the package `private/app/cli/announce.php`. It runs only from the command line; from a browser it does nothing.

```sh
php engine/app/cli/announce.php [--date=YYYY-MM-DD] [--dry-run] [--only-at=H] [--to=address] [--resolve=IP] [--tries=3] [--delay=60]
```

1. Selects articles with `status: published` whose `date` equals `--date` (default: today in the `timezone` from `site/config.php`). `--only-at=8`: runs only if it is now 8 o'clock in that time zone.
2. For each, checks on the site (`https://canonical_host`) that the page and its `og:image` return 200: up to 3 attempts, 60 s apart.
3. Sends an email via `Core\Mailer` with the settings from `config.local.php` (`mail_transport`, `smtp_*`, `mail_from`) to `announce_to` (if missing: `mail_from`). Subject: `Novi članak: <title>` ("New article"). Body: the link, then the sections from `linkedin.md` verbatim, each preceded by a blank line and the line `----------------------------------------`; above the second section (personal comment) there is a separate note line from `strings.announce_note`. Without `linkedin.md`: the link and a note that there is no text.
4. `--dry-run`: everything the same (including the check on the site), but the email is only printed.

**Output** (cron sends an email for any output): nothing when there is no article that day or it is not the given hour; one line per email sent; on error a message and exit 1 (article not visible, recipient not set, SMTP rejected the message).

Add to `config.local.php` (next to `index.php`, permissions 600):

```php
'announce_to' => 'recipient@example.com',
```

### Cron job on the hosting

```
0 6,7,8 * * * /path/to/php <docroot>/private/app/cli/announce.php --only-at=8
```

`<docroot>` is the absolute path of the domain's folder (on cPanel typically `public_html/<domain>` inside the account's home folder).

- Three runs (6, 7 and 8 o'clock server time) and `--only-at=8`: it runs exactly once a day, at 08:00 in the site's time zone, as long as the server clock is at most two hours behind it (e.g. a UTC server and a Central European site, summer and winter time). The other runs do nothing and print nothing.
- PHP: use the binary of the same PHP version the domain uses (on cPanel e.g. `/opt/cpanel/ea-phpNN/root/usr/bin/php`); the server's default `php` may be a different version.
- cPanel sends cron output to the *Cron Email* address: an email arrives only when the announcement was sent (one line) or when something fails.
- Test run: a temporary cron job for the next minute with `--date=<date of a published article>` (without `--only-at`), then delete it.

### Web address for an external cron (hosting without cron)

When the hosting has no cron, the same announcement can be triggered by a web address that an external scheduler calls once a day (a cron service or a small cron container on another server). It is off until both settings exist:

```php
// site/config.php
'announce_path' => '/announce',
// config.local.php on the server (never in git): at least 32 random characters, e.g. openssl rand -hex 32
'announce_key' => '<key>',
```

- Call: `GET https://example.com/announce` with the header `X-Announce-Key: <key>` (preferred: the key does not end up in access logs) or `?key=<key>`. The key is compared in constant time.
- Without a valid key, when the feature is off, or after 10 wrong keys per IP address in an hour, the address behaves exactly like a page that does not exist (301 to the trailing slash, then 404). Failed attempts are stored in `var/announce/` as an HMAC of the address, never the address itself.
- The date is never taken from the request: always today in the site's `timezone`.
- Each article is announced once: after a successful send its slug and time are written to `var/announce-sent.json`; a repeated call returns `already sent: <slug>`.
- Response (`text/plain`, `Cache-Control: no-store`, `X-Robots-Tag: noindex`): `nothing today`, `sent: <slug>`, `already sent: <slug>` or `error: ...` with status 500, so the scheduler reports the failure. No addresses, passwords or paths; details go to `var/log/announce.log`.
- Same checks and message as `announce.php` (the article page and its `og:image` must return 200, text from `linkedin.md`, SMTP from `config.local.php`); the check goes through the router itself, without an HTTP request to the site.
- The address is not a page: it is never in the sitemap, and `robots.txt` does not mention it.
### Dated reminders

`content/reminders/YYYY-MM-DD.md` is a private note for one day (a checklist for a release, a reminder to renew something). The first line is the title, `# Title`. When the announcement runs for that date (`announce.php` from cron or the web address), the reminder is sent as a separate email, subject `Podsetnik: <Title>`, body = the rest of the file as plain text (without the title line). Each reminder is sent once (`reminder:<date>` in `var/announce-sent.json`); the web address answers `reminder sent: <date>` or `reminder already sent: <date>`. `announce.php --date=<date> --dry-run` prints it without sending.

Like `linkedin.md`, reminders are never public: they are not pages, the router never serves them, they are not in the sitemap or feeds, and in the package they are only under `private/content/reminders/`.
### announce.yml (Gitea Actions)

`templates/site/.gitea/workflows/announce.yml` is an optional preview workflow: Actions -> announce -> Run workflow, input `date`. It runs `announce.php --dry-run` and prints the email as it would be sent; it sends nothing and needs no SMTP settings. Empty output = no article that day. Red = the article is not visible (not published, or the hosting's anti-bot protection blocks the runner).

## Code in articles

Prism (MIT) from `app/assets/vendor/prism/` highlights code blocks with a language and is loaded only on pages that have them. For a block without highlighting, use ```` ```text ````.
