<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$img = $images['image'];
?>
<section class="block block--faq faq--<?= $v->e($o['style']) ?> bg--<?= $v->e($o['bg']) ?> width--<?= $v->e($o['width']) ?><?= $img ? ' has-media' : '' ?><?= $aside !== '' ? ' has-aside' : '' ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <div class="container faq">
    <?php if ($img): ?>
    <div class="faq__media"><img src="<?= $v->e($v->url($img[0])) ?>" alt="<?= $v->e($o['alt']) ?>" loading="lazy"></div>
    <?php endif ?>
    <div class="faq__main">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $intro ?>
      <div class="faq__list">
        <?php foreach ($items as $i => $item): ?>
        <details class="faq__item"<?= ($i === 0 && $o['open'] === 'first') ? ' open' : '' ?>>
          <summary><span><?= $item['title'] ?></span><?= $v->icon($o['style'] === 'boxed' ? 'square-chevron-down' : 'chevron-down', 'icon faq__chevron') ?></summary>
          <div class="faq__answer"><?= $item['html'] ?></div>
        </details>
        <?php endforeach ?>
      </div>
    </div>
    <?php if ($aside !== ''): ?><aside class="faq__aside"><?= $aside ?></aside><?php elseif ($o['width'] === 'narrow'): ?><div class="faq__aside faq__aside--empty" aria-hidden="true"></div><?php endif ?>
  </div>
</section>
