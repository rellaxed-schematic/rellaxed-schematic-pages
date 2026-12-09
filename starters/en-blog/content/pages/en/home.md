---
title: Home
description: Example Company - a short description of what the company does, between 50 and 160 characters.
lang: en
translation_key: home
status: published
---

::: hero size=full align=center bg="/assets/img/illustration-1.svg" overlay=0.5 eyebrow="Welcome"
# Example Company

One sentence about what you do and for whom.

[[Our services|/components/|secondary]] [[Contact us|/contact/|light]]
:::

::: cards style=plain eyebrow="what we do"
## Three things we do well

### First
{{icon circle-check}}

A short sentence about the first service.

### Second
{{icon chart-column}}

A short sentence about the second service.

### Third
{{icon user}}

A short sentence about the third service.
:::

<!-- posts: latest articles of the page's language (filled on every request, so scheduled articles appear by themselves).
     count  3 (default) | 1 | 2 | 4 | 6      bg  white (default) | light      lang  language of the articles (default: the page's language) -->
::: posts count=3 bg=light eyebrow="blog"
## Latest articles
:::

::: cta icon=circle-check bg="/assets/img/illustration-1.svg"
### Let's talk about your project

Tell us what you need and we will reply by email.

[[Contact|/contact/|secondary]]
:::
