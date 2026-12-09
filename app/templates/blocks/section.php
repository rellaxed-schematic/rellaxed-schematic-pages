<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php /** @var Core\View $v */ ?>
<section class="block block--section bg--<?= $v->e($o['bg']) ?> align--<?= $v->e($o['align']) ?> width--<?= $v->e($o['width']) ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <div class="container<?= $aside !== '' ? ' has-aside' : '' ?>">
    <div class="block__main">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $body ?>
    </div>
    <?php if ($aside !== ''): ?><aside class="block__aside"><?= $aside ?></aside><?php endif ?>
  </div>
</section>
