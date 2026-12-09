<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php /** @var Core\View $v */ ?>
<section class="block block--posts bg--<?= $v->e($o['bg']) ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <div class="container">
    <?php if ($o['eyebrow'] !== '' || trim(strip_tags($body)) !== ''): ?>
    <div class="block__intro">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $body ?>
    </div>
    <?php endif ?>
    {{posts:latest:<?= (int) $o['count'] ?><?= ($o['lang'] ?? '') !== '' ? ':' . $v->e($o['lang']) : '' ?>}}
  </div>
</section>