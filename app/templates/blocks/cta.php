<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$bgs = $images['bg'];
$overlay = $o['overlay'] !== '' ? (float) $o['overlay'] : 0.7;
// Dugmad idu desno, ostatak teksta levo.
$buttons = '';
$text = preg_replace_callback('#<p class="buttons">.*?</p>#s', function ($m) use (&$buttons) { $buttons .= $m[0]; return ''; }, $body);
?>
<?php $empty = trim(strip_tags($text)) === "" && $buttons === "" && $o["eyebrow"] === "" && $o["icon"] === ""; ?>
<section class="block block--cta<?= $empty ? " cta--empty" : "" ?>"<?= $o['id'] !== '' ? ' id="' . $v->e($o['id']) . '"' : '' ?>>
  <?php if ($bgs): ?><div class="cta__bg" style="background-image:url('<?= $v->e($v->url($bgs[0])) ?>')" aria-hidden="true"></div><?php endif ?>
  <div class="cta__overlay" style="opacity:<?= $overlay ?>" aria-hidden="true"></div>
  <div class="container cta">
    <?php if ($o['icon'] !== ''): ?><span class="cta__icon"><?= $v->icon($o['icon']) ?></span><?php endif ?>
    <div class="cta__text">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $text ?>
    </div>
    <?php if ($buttons !== ''): ?><div class="cta__actions"><?= $buttons ?></div><?php endif ?>
  </div>
</section>
