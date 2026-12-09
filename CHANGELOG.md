# Changelog

## 1.0.0

First public release of Rellaxed Schematic Pages.

- Markdown pages, legal texts and blog articles with front matter; statuses draft, unlisted and published; scheduled publishing.
- Content blocks: hero, section, cards, split, cta, faq, form, posts.
- Blog with tags, pagination, cover images, RSS with full content, sitemap; the blog, feed and RSS icon exist only when there are articles.
- Contact form without external services (honeypot, signed time stamp, rate limit, header-injection protection), SMTP via PHPMailer; messages per language.
- SEO: canonical URLs, Open Graph, JSON-LD, hreflang, sitemap with language alternates, robots.txt, redirects and 410s.
- Multiple languages: prefixes, language switcher, menus, footer, texts and 404 per language.
- Deployment: self-checking zip package, FTPS deployment with certificate verification, post-deployment check, nginx snippet.
- Article announcement by email with LinkedIn text: from cron (`app/cli/announce.php`) or, on hosting without cron, from a key-protected web address called by an external scheduler (`announce_path`, `announce_key`); private dated reminders (`content/reminders/YYYY-MM-DD.md`) sent the same way.
- Tools: test, sitecheck, extcheck, deploycheck, announce, wp2md, elementor2md, urlcheck, new, new-site, serve, publish, package.
- Four starters (one language or English and Serbian, with or without a blog) and `tools/new-site.php`.
