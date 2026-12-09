<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
/** @var string $title */
/** @var ?string $tag */
/** @var list<Core\Page> $posts */
/** @var int $n */
/** @var int $pages */
/** @var string $base */
$prefix = $v->config->prefix($lang);
?>
<header class="page-header list-header">
  <div class="container">
    <h1><?= $v->e($title) ?></h1>
  </div>
</header>
<section class="block post-list">
  <div class="container">
    <?php if (in_array((string) $lang, $v->feedLangs, true)): ?>
    <p class="post-list__rss"><a href="<?= $v->e($v->url($prefix . '/feed.xml')) ?>"><?= $v->icon('rss') ?> <?= $v->e($v->string('rss_subscribe', 'Subscribe via RSS')) ?></a></p>
    <?php endif ?>
    <?php if (!$posts): ?>
    <p class="post-list__empty"><?= $v->e($v->string('no_posts', 'No posts yet.')) ?></p>
    <?php endif ?>
    <div class="cards cols-3">
      <?php foreach ($posts as $p):
        $img = (string) ($p->meta['image'] ?? '');
        if ($img !== '' && $img[0] !== '/') {
            $img = ($p->dir !== null ? $p->url : '/assets/') . $img;
        } ?>
      <article class="card post-card">
        <?php if ($img !== ''): ?><a href="<?= $v->e($v->url($p->url)) ?>" tabindex="-1" aria-hidden="true"><img class="post-card__img" src="<?= $v->e($v->url($img)) ?>" alt="" aria-hidden="true"></a><?php endif ?>
        <p class="post-card__date"><time datetime="<?= $v->e($p->date()) ?>"><?= $v->e($v->date($p->date())) ?></time></p>
        <h2 class="card__title"><a href="<?= $v->e($v->url($p->url)) ?>"><?= $v->e($p->title()) ?></a></h2>
        <?php if (!empty($p->meta['description'])): ?><p class="card__text"><?= $v->e($p->meta['description']) ?></p><?php endif ?>
        <p class="post-card__more"><a href="<?= $v->e($v->url($p->url)) ?>"><?= $v->e($v->string('read_more', 'Read more »')) ?><span class="sr-only">: <?= $v->e($p->title()) ?></span></a></p>
        <?php if ($p->tags()): ?>
        <p class="post-card__tags">
          <?php foreach ($p->tags() as $t): ?><a class="tag" href="<?= $v->e($v->url($prefix . '/tags/' . \Core\Content::slugify($t) . '/')) ?>"><?= $v->e($t) ?></a> <?php endforeach ?>
        </p>
        <?php endif ?>
      </article>
      <?php endforeach ?>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="<?= $v->e($v->string('pagination', 'Pagination')) ?>">
      <?php if ($n > 1): ?><a rel="prev" href="<?= $v->e($v->url($n === 2 ? $base : $base . 'page/' . ($n - 1) . '/')) ?>">← <?= $v->e($v->string('newer', 'Newer')) ?></a><?php endif ?>
      <span><?= $n ?> / <?= $pages ?></span>
      <?php if ($n < $pages): ?><a rel="next" href="<?= $v->e($v->url($base . 'page/' . ($n + 1) . '/')) ?>"><?= $v->e($v->string('older', 'Older')) ?> →</a><?php endif ?>
    </nav>
    <?php endif ?>
  </div>
</section>
