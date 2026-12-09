<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php
/** @var Core\View $v */
/** @var list<Core\Page> $posts */
?>
<?php if (!$posts): ?>
<p class="latest-posts__empty"><?= $v->e($v->string('no_posts', 'No posts yet.')) ?></p>
<?php else: ?>
<div class="cards cols-<?= count($posts) >= 3 ? 3 : count($posts) ?> latest-posts">
  <?php foreach ($posts as $p): ?>
  <article class="card latest-post">
    <p class="latest-post__date"><time datetime="<?= $v->e($p->date()) ?>"><?= $v->e($v->date($p->date())) ?></time></p>
    <h3 class="card__title"><a href="<?= $v->e($v->url($p->url)) ?>"><?= $v->e($p->title()) ?></a></h3>
    <?php if (!empty($p->meta['description'])): ?><p class="card__text"><?= $v->e($p->meta['description']) ?></p><?php endif ?>
    <p class="latest-post__more"><a href="<?= $v->e($v->url($p->url)) ?>"><?= $v->e($v->string('read_more', 'Read more »')) ?><span class="sr-only">: <?= $v->e($p->title()) ?></span></a></p>
  </article>
  <?php endforeach ?>
</div>
<?php endif ?>