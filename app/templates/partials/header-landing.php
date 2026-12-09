<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
// Landing: logo i jedno dugme (header_cta), bez menija.
$cfg = $v->config;
$logo = $cfg->get('logo');
$lang = $v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang');
$cta = $cfg->forLang('header_cta', $lang);
?>
<header class="site-header site-header--landing">
  <div class="container site-header__inner">
    <a class="site-logo" href="<?= $v->e($v->url($cfg->prefix($lang) . '/')) ?>">
      <?php if ($logo): ?>
      <img src="<?= $v->e($v->asset($logo['src'])) ?>" alt="<?= $v->e($logo['alt'] ?? $cfg->get('name')) ?>"<?= isset($logo['width']) ? ' width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '"' : '' ?>>
      <?php else: ?>
      <?= $v->e($cfg->get('name')) ?>
      <?php endif ?>
    </a>
    <?php if ($cta): ?>
    <a class="btn btn--outline site-nav__cta" href="<?= $v->e($v->url($cta['url'])) ?>"><?= $v->e($cta['label']) ?></a>
    <?php endif ?>
  </div>
</header>
