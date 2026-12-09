---
title: Welcome to the blog
date: 2026-01-15
description: The first article - how articles, cover images, tags and the LinkedIn text work on this website.
tags: [news, example]
lang: en
status: published
image: cover.png
---

<!-- image: cover.png = cover image at the top of the article, on the card in /blog/, og:image and the RSS enclosure.
     cover.svg next to it is the source. linkedin.md next to this file is never published (see below). -->

Every article is a folder in `content/blog/` with an `index.md` and its images. The folder name is the address: `/blog/welcome/`.

## Images

Put images next to `index.md` and reference them by name, always with a description:

![Abstract illustration with circles](cover.svg)

## Code

```php
<?php
echo "Hello";
```

## LinkedIn text

A `linkedin.md` file next to `index.md` holds the text for a LinkedIn post. It is never served by the website; on the publication day `app/cli/announce.php` emails it together with the link.
