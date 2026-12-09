<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
/** @var Core\Page $page */
/** @var string $body */
$author = (array) $v->config->get('author');
// Naslovna slika (image iz zaglavlja): na vrhu teksta, dekorativna (naslov je odmah iznad); width/height dodaje Images.
$cover = (string) ($page->meta['image'] ?? '');
if ($cover !== '' && $cover[0] !== '/') {
    $cover = ($page->dir !== null ? $page->url : '/assets/') . $cover;
}
$prefix = $v->config->prefix($page->lang);
?>
<article class="post">
  <header class="page-header post__header">
    <div class="container">
      <p class="post__crumb"><a href="<?= $v->e($v->url($prefix . '/blog/')) ?>"><?= $v->e($v->string('blog_title', 'Blog')) ?></a></p>
      <h1><?= $v->e($page->title()) ?></h1>
      <p class="post__meta">
        <?php if (!empty($author['name'])): ?>
        <?= $v->e($v->string('by', 'By')) ?>
        <?php if (!empty($author['url'])): ?><a href="<?= $v->e($v->url((string) $author['url'])) ?>" rel="author"><?= $v->e($author['name']) ?></a><?php else: ?><?= $v->e($author['name']) ?><?php endif ?>
        ·
        <?php endif ?>
        <time datetime="<?= $v->e($page->date()) ?>"><?= $v->e($v->date($page->date())) ?></time>
        <?php if (!empty($page->meta['updated']) && $page->meta['updated'] !== $page->date()): ?>
        · <?= $v->e($v->string('updated', 'Updated')) ?> <time datetime="<?= $v->e($page->meta['updated']) ?>"><?= $v->e($v->date((string) $page->meta['updated'])) ?></time>
        <?php endif ?>
      </p>
    </div>
  </header>
  <div class="container prose post__body line-numbers">
    <?php if ($cover !== ''): ?><img class="post__cover" src="<?= $v->e($v->url($cover)) ?>" alt="" aria-hidden="true"><?php endif ?>
    <?= $body ?>
  </div>
  <?php if ($page->tags()): ?>
  <footer class="container post__tags">
    <span><?= $v->e($v->string('tags_label', 'Tags')) ?>:</span>
    <?php foreach ($page->tags() as $tag): ?>
    <a class="tag" href="<?= $v->e($v->url($prefix . '/tags/' . \Core\Content::slugify($tag) . '/')) ?>"><?= $v->e($tag) ?></a>
    <?php endforeach ?>
  </footer>
  <?php endif ?>
</article>
