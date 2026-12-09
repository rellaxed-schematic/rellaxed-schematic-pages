---
title: Components
description: Every content block with all of its options - a reference page to copy from.
lang: en
status: published
---

<!--
This page shows every block and every option. Copy what you need into your own pages.
A block starts with "::: type option=value" and ends with ":::". Blocks are not nested.
Options common to all blocks: id (anchor, e.g. id=services -> /components/#services) and eyebrow (small caption above the heading).
Unknown blocks, options or values are an error: sitecheck reports them with file and line.
-->

<!-- hero: page header with an image.
     bg       one image, or several separated by commas (they rotate, 5 s each)
     overlay  darkness of the layer over the image, 0-1 (default 0.55)
     size     page (default, low strip) | full (full height, for a home page)
     align    left (default) | center
     divider  none (default) | peaks -->
::: hero bg="/assets/img/illustration-1.svg" overlay=0.4 size=page align=left divider=none eyebrow="reference"
# Components

Every block with every option. The page heading (#) belongs in the first block; a page has exactly one.

[[Primary button|/contact/]] [[Secondary|/contact/|secondary]] [[Outline|/contact/|outline]] [[Light|/contact/|light]]
:::

<!-- section: free text.
     bg     white (default) | light | dark
     align  left (default) | center
     width  normal (default) | narrow
     ::aside starts a side column. -->
::: section bg=light align=left width=normal id=section eyebrow="section"
## A section with an aside

Plain markdown: **bold**, *italic*, `code`, [links](/about/), lists and images.

- first item
- second item

::aside
### Side note

The aside is a box next to the main text.
:::

<!-- cards: a grid of items. Each "### Heading" starts a card; text before the first card is the intro.
     cols   3 (default) | 2 | 4
     style  plain (default, icon + line) | boxed (light box, image) | photo (image with caption) | circle (icon in a circle)
     align  left (default) | center       intro  left (default) | center
     level  3 (default) | 2 | 4 - heading level of the cards (2 when the block has no ## heading)
     bg     white (default) | light
     A card's first line can be an image ![alt](...) or an icon {{icon name}}. -->
::: cards cols=3 style=plain align=left intro=left level=3 bg=white eyebrow="cards: plain"
## Plain cards with icons

### Fast
{{icon circle-check}}

No database, no plugins, pages render in milliseconds.

### Simple
{{icon sticky-note}}

Content is Markdown in git.

### Safe
{{icon hash}}

Only the site's own files are served.
:::

::: cards cols=2 style=boxed align=center intro=center bg=light eyebrow="cards: boxed"
## Boxed cards with images

### First service
![Abstract illustration with connected blocks](/assets/img/illustration-1.svg)

Short description of the first service.

### Second service
![Abstract illustration with circles](/assets/img/illustration-2.svg)

Short description of the second service.
:::

::: cards cols=4 style=photo eyebrow="cards: photo"
## Photo cards

### One
![Abstract illustration with connected blocks](/assets/img/illustration-1.svg)

### Two
![Abstract illustration with circles](/assets/img/illustration-2.svg)

### Three
![Abstract illustration with connected blocks](/assets/img/illustration-1.svg)

### Four
![Abstract illustration with circles](/assets/img/illustration-2.svg)
:::

::: cards cols=3 style=circle align=center level=2 bg=light eyebrow="cards: circle"
### Address
{{icon map-pin}}

Street 1, City

### Phone
{{icon phone}}

+00 000 000 000

### Email
{{icon mail}}

[office@example.com](mailto:office@example.com)
:::

<!-- split: text next to an image.
     image  one image; two = two images; four = a mosaic (separated by commas)
     alt    descriptions of the images, separated by |
     side   left (default, image on the left) | right
     bg     white (default) | light -->
::: split image="/assets/img/illustration-2.svg" alt="Abstract illustration with circles" side=right bg=white eyebrow="split"
## Text next to an image

A heading, a few paragraphs and a button.

[[Learn more|/about/|outline]]
:::

::: split image="/assets/img/illustration-1.svg, /assets/img/illustration-2.svg" alt="Abstract illustration with connected blocks|Abstract illustration with circles" side=left bg=light
## Two images

The same block with two images.
:::

<!-- faq: questions and answers (details/summary, works without JavaScript).
     image, alt  image on the left and its description
     open   none (default) | first (first question open)
     style  plain (default) | boxed
     bg     white (default) | light
     width  normal (default) | narrow
     ::aside starts a side box. -->
::: faq style=boxed open=first width=narrow bg=white eyebrow="faq"
## Questions and answers

### Do I need a database?

No. Every page is a Markdown file.

### Can I use my own design?

Yes. Change theme/assets/css/site.css or override any template in theme/templates/.

::aside
### Have a question?

Write to us.

[[Contact|/contact/|secondary]]
:::

::: faq image="/assets/img/illustration-2.svg" alt="Abstract illustration with circles" style=plain open=none bg=light
## FAQ with an image

### What does "plain" look like?

Lines between questions.
:::

<!-- cta: a strip with a call to action.
     bg       background image      overlay  0-1 (default 0.7)      icon  icon on the left -->
::: cta icon=circle-check bg="/assets/img/illustration-1.svg" overlay=0.6 eyebrow="cta"
### Ready to start?

One sentence that invites the visitor to act.

[[Get in touch|/contact/|secondary]]
:::

<!-- form: contact form (works without JavaScript; spam protection without external services).
     submit  button text      source  label in the message (default: page path)      bg  white (default) | light
     Fields, one per line:  - Label* | type | name [| half|full] [| options]
       * = required; types: text, email, tel, textarea, select (options separated by " / ").
     The message goes to contact_email in site/config.php. -->
::: form submit="Send" source=components bg=light id=form eyebrow="form"
## A form with every field type

- Name* | text | name | half
- Email* | email | email | half
- Phone | tel | phone | half
- Topic | select | topic | half | Question / Offer / Other
- Message* | textarea | message
:::

<!-- posts: latest articles of the page's language (filled on every request, so scheduled articles appear by themselves).
     count  3 (default) | 1 | 2 | 4 | 6      bg  white (default) | light      lang  language of the articles (default: the page's language) -->
::: posts count=3 bg=light eyebrow="blog"
## Latest articles
:::

