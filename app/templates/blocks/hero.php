<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$bgs = $images['bg'];
$overlay = $o['overlay'] !== '' ? (float) $o['overlay'] : 0.55;
?>
<section class="block block--hero hero--<?= $v->e($o['size']) ?> hero--<?= $v->e($o['align']) ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <?php if ($bgs): ?>
  <div class="hero__bg<?= count($bgs) > 1 ? ' hero__bg--slides hero__bg--n' . count($bgs) : '' ?>" aria-hidden="true">
    <?php foreach ($bgs as $i => $src): ?>
    <div class="hero__slide" style="background-image:url('<?= $v->e($v->url($src)) ?>');--i:<?= $i ?>"></div>
    <?php endforeach ?>
  </div>
  <?php endif ?>
  <div class="hero__overlay" style="opacity:<?= $overlay ?>" aria-hidden="true"></div>
  <?php if ($o['divider'] === 'peaks'): ?>
  <svg class="hero__divider hero__divider--top" viewBox="0 0 1440 400" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 0H1440V120L1280 40L0 380Z"/></svg>
  <svg class="hero__divider hero__divider--bottom" viewBox="0 0 1440 400" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 400V170L620 400Z"/><path d="M1440 400V260L1060 400Z"/></svg>
  <?php endif ?>
  <div class="container hero__inner">
    <?php include $v->find('blocks/_eyebrow') ?>
    <?= $intro ?>
  </div>
  <?php if ($items): ?>
  <div class="container hero__features">
    <ul>
      <?php foreach ($items as $item): ?>
      <li>
        <?php if ($item['image']): ?><img src="<?= $v->e($v->url($item['image']['src'])) ?>" alt="<?= $v->e($item['image']['alt']) ?>" width="48" height="48" loading="lazy"><?php endif ?>
        <?php if ($item['icon']): ?><?= $v->icon($item['icon']) ?><?php endif ?>
        <span><?= $item['title'] ?></span>
      </li>
      <?php endforeach ?>
    </ul>
  </div>
  <?php endif ?>
</section>
