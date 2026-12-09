<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php /** @var Core\View $v */ ?>
<section class="block block--cards cards--<?= $v->e($o['style']) ?> bg--<?= $v->e($o['bg']) ?> align--<?= $v->e($o['align']) ?> intro--<?= $v->e($o['intro']) ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <div class="container">
    <?php if ($o['eyebrow'] !== '' || $intro !== ''): ?>
    <div class="block__intro">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $intro ?>
    </div>
    <?php endif ?>
    <div class="cards cols-<?= $v->e($o['cols']) ?>">
      <?php foreach ($items as $i => $item): ?>
      <article class="card card--<?= $i % 3 + 1 ?>">
        <?php if ($item['image'] && $o['style'] === 'photo'): ?>
        <figure class="card__figure"><img class="card__photo" src="<?= $v->e($v->url($item['image']['src'])) ?>" alt="<?= $v->e($item['image']['alt']) ?>" loading="lazy"></figure>
        <?php elseif ($item['image']): ?>
        <img class="card__img" src="<?= $v->e($v->url($item['image']['src'])) ?>" alt="<?= $v->e($item['image']['alt']) ?>" loading="lazy">
        <?php endif ?>
        <?php if ($item['icon']): ?><span class="card__icon"><?= $v->icon($item['icon']) ?></span><?php endif ?>
        <h<?= (int) $o['level'] ?> class="card__title"><?= $item['title'] ?></h<?= (int) $o['level'] ?>>
        <?php if ($item['html'] !== ''): ?><div class="card__text"><?= $item['html'] ?></div><?php endif ?>
      </article>
      <?php endforeach ?>
    </div>
  </div>
</section>
