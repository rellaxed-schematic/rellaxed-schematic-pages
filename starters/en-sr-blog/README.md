# Starter: English and Serbian with a blog (blog in English)

A starting point for a website built with Rellaxed Schematic Pages.

- Preview it from the root of the Rellaxed Schematic Pages repository: `php tools/serve.php --site starters/en-sr-blog` and open http://127.0.0.1:8080/
- Create your own site from it: `php tools/new-site.php` (asks for the variant, domain, company name, email and brand colour).

What it shows:

- `/components/` - every content block with every option, with comments in `content/pages/en/components.md`.
- `/contact/` - the contact form; `/landing/` - the landing template; `/thank-you/` - noindex; `/hidden/` - unlisted; `/about/` - aliases (`/about-us/`).
- `/privacy/`, `/terms/` - legal templates for a site without cookies or analytics (not legal advice).
- `/blog/` - a published article with a cover image and `linkedin.md`, a scheduled, a draft and an unlisted article.
- `/sr/` - Serbian pages with the language switcher; translations are linked by `translation_key`.

Brand colours: `theme/assets/css/site.css` (`:root`). Logo: `theme/assets/img/logo.svg`. Settings: `site/config.php`.
