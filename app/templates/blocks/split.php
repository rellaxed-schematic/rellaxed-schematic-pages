<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$imgs = $images['image'];
$alts = $o['alt'] !== '' ? array_map('trim', explode('|', $o['alt'])) : [];
?>
<section class="block block--split split--<?= $v->e($o['side']) ?> bg--<?= $v->e($o['bg']) ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <div class="container split">
    <?php if ($imgs): ?>
    <div class="split__media split__media--n<?= count($imgs) ?>">
      <?php foreach ($imgs as $i => $src): ?>
      <img src="<?= $v->e($v->url($src)) ?>" alt="<?= $v->e($alts[$i] ?? '') ?>" loading="lazy">
      <?php endforeach ?>
    </div>
    <?php endif ?>
    <div class="split__body">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $body ?>
    </div>
  </div>
</section>
