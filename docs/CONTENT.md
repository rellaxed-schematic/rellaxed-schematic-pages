# Content

Every page, legal text, article and product is one `.md` file: **front matter** (data about the page between two `---` lines) + markdown + blocks. There is no database. Commands are run from the root of the site repository.

The starters (`starters/*/content/`) contain working examples of everything on this page; `/components/` (`content/pages/en/components.md`) shows every block with every option, with comments.

## Where the file goes

| What | File | URL |
|---|---|---|
| Page | `content/pages/<lang>/<slug>.md` | `{prefix}/<slug>/`; `home.md` -> `{prefix}/` |
| Legal text | `content/legal/<lang>/<slug>.md` | `{prefix}/<slug>/` (e.g. `/privacy/`) |
| Article | `content/blog/<slug>/index.md` (images next to it) | `{prefix}/blog/<slug>/` |
| Product | `content/products/<slug>.md` | `/products/<slug>/` |

`{prefix}` is `languages.<lang>.prefix` from `site/config.php` (the default language has an empty prefix; another language has one such as `/sr`). The file name (or the article folder name) is the slug: lowercase letters, digits, hyphens. An article folder starting with `_` gives a slug without the `_`.

A new file with front matter and `status: draft`:

```sh
php engine/tools/new.php post "Article title"          # content/blog/<slug>/index.md
php engine/tools/new.php page "Page title" --lang sr
```

Local preview: `php engine/tools/serve.php` -> http://127.0.0.1:8080/ (drafts and scheduled articles are visible, content errors are shown on the page).

## Front matter

```
---
title: About
description: Short description for search engines (1-2 sentences).
lang: en
translation_key: about
status: published
---
```

Allowed value forms (a limited subset of YAML, nothing else):

- `key: text` - quotes are not required (use them if the text starts with `[`);
- `key: 2026-12-02` - a date (ISO 8601, `YYYY-MM-DD`);
- `key: [a, b, c]` - a single-line list.

No nested maps, multi-line values, anchors or types. **An unknown field is an error**, as are a duplicate key, a list where one is not expected, and an invalid date: the file is rejected, and the message names the file, line and field (with `SITE_ENV=dev` it is shown on the page; `sitecheck` reports it as an error).

### All fields

| Field | Type | Required | Meaning | Example |
|---|---|---|---|---|
| `title` | text | **yes** | title (in `<title>` and in the page header of pages without a hero) | `title: About` |
| `status` | `draft` \| `unlisted` \| `published` | **yes** | see [Statuses](#statuses) | `status: published` |
| `date` | date | **yes** for articles | publication date; in the future = scheduled | `date: 2026-12-08` |
| `updated` | date | | modification date; on a regular page "Last updated" is shown | `updated: 2026-12-03` |
| `description` | text | | meta description (recommended 50-160 characters); without it, the site description | `description: ...` |
| `slug` | text | | replaces the file name in the URL | `slug: about-us` |
| `url` | path | | exact URL, starts and ends with `/`, lowercase | `url: /old-url/` |
| `aliases` | list | | old URLs that permanently (301) lead to this page | `aliases: [/old/, /even-older/]` |
| `tags` | list | | article tags | `tags: [linux, vpn]` |
| `lang` | text | | language; for pages it must match the folder | `lang: en` |
| `translation_key` | text | | the same key on versions in different languages (hreflang, language switching) | `translation_key: about` |
| `image` | path | | image for sharing (`og:image`), `enclosure` in RSS; in an article, the name of a file next to `index.md` | `image: cover.png` |
| `template` | `default` \| `landing` | | `landing` = header with only the logo and one button, no menu, shortened footer | `template: landing` |
| `noindex` | `true` \| `false` | | `true` = `<meta name="robots" content="noindex">`, not in the sitemap | `noindex: true` |
| `name`, `tagline`, `logo`, `accent`, `buy_url` | text | products only | product page data | |
| `prices` | list | products only | prices | |
| `release` | `X.Y.Z` | published product | release version | `release: 1.2.0` |

## Statuses

| Status | Behavior |
|---|---|
| `draft` | does not exist on the server (404); visible only locally (`serve.php`, i.e. `SHOW_DRAFTS=1`) with a "DRAFT" banner |
| `unlisted` | opens via its URL, but has `noindex` and is not in listings, RSS or the sitemap |
| `published` | published |

### Scheduled publishing

`status: published` + `date` in the future = the page is not visible (404; not in listings, the `posts` block, RSS or the sitemap) until that day. The day is computed according to `timezone` from `site/config.php`. Visibility is computed on every request, so no new deployment is needed: the article appears by itself when the date arrives. Locally it is visible with a "SCHEDULED" banner.

### `{{TODO: ...}}`

A marker for text that still needs to be completed. It is allowed only in a draft: if the file is `published` or `unlisted` (including scheduled) and contains `{{TODO` anywhere, `sitecheck` reports an error.

## url and aliases

- Without `url`, the URL is derived from the type, language and slug. `url` is used for old URLs that must be preserved (e.g. articles migrated from WordPress: `url: /setting-up-openvpn-server-for-a-multi-user-scenario/`).
- `aliases`: additional old URLs -> 301 to the page's URL. For rules with a wildcard or 410, use `site/redirects.txt` ([Redirects](REDIRECTS.md)).
- Two pages with the same URL are an error (`sitecheck`).

## template: landing

For standalone pages (campaigns, products): header with the logo and one button (`header_cta`), no menu, shortened footer. The `form` block works here too.

## noindex

`noindex: true` (or status `unlisted`) -> `<meta name="robots" content="noindex">` and the page is not in the sitemap. The page still opens (e.g. a "thank you" page).

## Text

Plain markdown: `##` headings, lists, **bold**, *italic*, `code`, links, images. Text outside blocks is a readable column.

- **Links** within the site: paths from the root, `[Services](/services/)`. The subfolder prefix is added automatically.
- **Buttons:** `[[Text|/url]]`, variant as the third part: `[[Text|/url|secondary]]`. Variants: `primary` (default), `secondary`, `outline`, `light`. Several buttons on the same line = one row of buttons.
- **Icons:** `{{icon name}}`. In the core: `arrow-right`, `chart-column`, `chevron-down`, `circle-check`, `hash`, `linkedin`, `mail`, `map-pin`, `menu`, `phone`, `rss`, `square-chevron-down`, `sticky-note`, `user`, `x`; the site adds its own in `theme/icons/`. A line must not start with an icon (markdown would then treat it as an HTML block).
- **Code:** a code block with a language (```` ```bash ````, ```` ```c ````, ```` ```text ````...) is highlighted automatically; Prism is loaded only on pages with code.
- **Comments** `<!-- ... -->` are not shown, not even in the HTML source.
- **Images:** see [Images](#images).

## Menus, footer, company details

These are not in the content but in `site/config.php`: `menus`, `header_cta`, `footer`, `organization`, `contact_email`. The company details line in the footer can have a `url` (e.g. `mailto:`), so it becomes a link.

## Blocks

A block is a part of a page with its own layout. It starts with the line `::: type options` and ends with the line `:::`. Blocks are not nested. Code: `app/lib/Blocks.php`, templates `app/templates/blocks/`, appearance in the theme's CSS.

- Options: `name=value` or `name="value with spaces"`.
- **An unknown block, unknown option or disallowed value = error** (file and line in the message).
- All blocks have `id` (anchor, e.g. `id=contact` -> `/page/#contact`) and `eyebrow` (small uppercase caption above the heading).
- `### Heading` starts an **item** in the `hero`, `cards` and `faq` blocks; everything before the first item is the intro.
- The item's first line `![description](/assets/img/...)` is the item image, `{{icon name}}` the item icon.
- `::aside` (in `faq` and `section`) separates side content (right column).
- In the tables below, the first value is the default.

### hero - page header section

| Option | Values |
|---|---|
| `bg` | one image or several separated by commas (they rotate, 5 s per image) |
| `overlay` | darkness of the layer over the image, 0-1 (default 0.55) |
| `size` | `page` (low strip), `full` (full height, home page) |
| `align` | `left`, `center` |
| `divider` | `none`, `peaks` (transparent triangles at the top and bottom) |

```
::: hero bg="/assets/img/photo.jpg" overlay=0.6
# Services

Short intro below the heading.
:::
```

Home page usually: `size=full align=center`, buttons after the text, and `###` items with an image become a strip at the bottom of the hero.

### section - regular section

| Option | Values |
|---|---|
| `bg` | `white`, `light`, `dark` |
| `align` | `left`, `center` |
| `width` | `normal`, `narrow` |

The content is free markdown; `::aside` creates a side column.

```
::: section bg=light align=center
## Heading

Section text.
:::
```

### cards - card grid

| Option | Values |
|---|---|
| `cols` | `3`, `2`, `4` |
| `style` | `plain` (icon + text, line above), `boxed` (light box, illustration), `photo` (photo with a colored caption), `circle` (icon in a circle, for contact) |
| `align` | `left`, `center` (card alignment) |
| `intro` | `left` (the button in the intro goes to the right), `center` |
| `level` | `3`, `2`, `4` - card heading level (`<h3>`...); `2` when the block has no `##` heading of its own |
| `bg` | `white`, `light` |

```
::: cards style=boxed align=center intro=center eyebrow="what we do"
## Section heading

### First service
![Service illustration](/assets/img/service-1.png)

Short description of the service.
:::
```

### split - text + image

| Option | Values |
|---|---|
| `image` | one image; two = two images in a slanted layout; four = mosaic (separated by commas) |
| `alt` | image descriptions separated by `\|` |
| `side` | `left` (image on the left), `right` |
| `bg` | `white`, `light` |

```
::: split image="/assets/img/team.jpg" alt="Team at a table" side=right
## About us

Text next to the image.

[[More|/about/]]
:::
```

### cta - call to action

| Option | Values |
|---|---|
| `bg` | background image |
| `overlay` | 0-1 (default 0.7) |
| `icon` | icon on the left |

Text goes on the left, buttons on the right. A block without text and buttons becomes just a strip with an image.

```
::: cta icon=circle-check bg="/assets/img/photo.jpg"
### Call to action

One sentence.

[[Get started|/contact/|secondary]]
:::
```

### faq - questions and answers

Questions are `<details>`/`<summary>` and open without JavaScript.

| Option | Values |
|---|---|
| `image`, `alt` | image on the left and its description |
| `open` | `none`, `first` (first question open) |
| `style` | `plain` (lines), `boxed` (frame, open question in the brand color) |
| `bg` | `white`, `light` |
| `width` | `normal`, `narrow` (narrower column, as when `::aside` is present) |

```
::: faq width=narrow
## FAQ

### First question

Answer...

::aside
##### have a question?

Text in the side card.

[[Get help|/contact/|secondary]]
:::
```

### form - contact form

| Option | Values |
|---|---|
| `submit` | button text |
| `source` | source label in the message (default: the page path) |
| `id` | anchor (default `form`) |
| `bg` | `white`, `light` |

After the intro comes the list of fields, one per line: `- Label | type | name [| half|full] [| options]`.

```
::: form submit="Send message"
## Write to us

- First Name* | text | first_name | half
- Email* | email | email | half
- Project Type | select | project_type | half | Design / Development / Other
- Message* | textarea | message
:::
```

Everything about fields, recipients and protection: [Forms and email](FORMS.md).

### posts - latest articles

| Option | Values |
|---|---|
| `count` | `3`, `1`, `2`, `4`, `6` |
| `lang` | language of the articles (default: the page's language), e.g. `lang=en` on a Serbian page |
| `bg` | `white`, `light` |

The block's content is the intro. It shows the latest published articles in the page's language (date, title with link, `description`, "Read more"); drafts and scheduled articles are not shown. The list is filled on every request (it is not in the page body cache), so a scheduled article appears by itself when its date arrives.

```
::: posts count=3 eyebrow="Blog"
## Latest articles
:::
```

### New block

A new block type is added to the core (`app/lib/Blocks.php` - list of options, `app/templates/blocks/<type>.php` - template), with a test in `tools/test.php`, a description here and an example on the starters' `/components/` page. A site can change the appearance of an existing block with the template `theme/templates/blocks/<type>.php`.

## Images

### Where

| Image | File | In the text |
|---|---|---|
| page images, illustrations, block backgrounds | `theme/assets/img/...` | `![description](/assets/img/name.jpg)` |
| article images | next to `content/blog/<slug>/index.md` | `![description](name.png)` (relative) |
| favicon | `theme/public/favicon.ico` and `theme/assets/img/favicon-*.png` | `site/config.php` -> `favicons` |
| logo | `theme/assets/img/...` (starters: `theme/assets/img/logo.svg`) | `site/config.php` -> `logo` (`src`, `alt`, `width`, `height`) |

### What the core adds automatically

The renderer (`app/lib/Images.php`, `app/lib/Markdown.php`):

- `width` and `height` for every image (`getimagesize`; for SVG from `viewBox`), so the page does not shift while loading;
- `srcset` when `name@2x.ext` exists next to the image (e.g. `map.webp` and `map@2x.webp`) - for higher-density screens;
- `loading="lazy"` for all images except the first image in the page's first block.

### Sizes and format

- Photos: JPG or WebP, width up to ~1600 px (the `wp2md` tool scales down to `--max-width` during migration, default 1600).
- Image up to 300 KB; `sitecheck` warns about larger ones. Total page size (HTML+CSS+JS) up to 100 KB.
- The `@2x` version has exactly double the dimensions of the base one.
- Logos, diagrams and illustrations: SVG whenever possible.

### alt

**A description (alt) is required** for every image - `sitecheck` reports an error for an image without one and for an image that does not exist (including block background images). The description says what is in the image and why it is there ("Diagram: VPN server and remote LAN"), not "image" or the file name. In the `split` and `faq` blocks, descriptions go into the `alt` option (several descriptions separated by `|`).

### SVG illustrations

- Hand-written SVG with `viewBox`, `<title>` (description for screen readers) and colors from the theme's design tokens.
- No embedded fonts, raster images or scripts; text uses the system font stack.
- Network diagrams in articles: SVG next to `index.md`, in the text `![description](network.svg)`.

### Licenses

- **Only images the site is allowed to use:** own photos and illustrations, or images with a license that permits it. Record the license next to the file or in the site's own notes.
- Do not copy other people's images from the internet, images from stock kits without a license, or other companies' logos without permission.
- Core icons: Lucide (ISC) and LinkedIn from Tabler (MIT); the license text is in `app/icons/`.
- Fonts: only local, with a license that permits it (e.g. OFL), license next to the font.
- Static maps: OpenStreetMap data ((c) OpenStreetMap contributors, ODbL) with the source credited.
