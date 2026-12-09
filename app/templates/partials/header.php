<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$cfg = $v->config;
$logo = $cfg->get('logo');
$lang = $v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang');
$menu = (array) (((array) $cfg->forLang('menus', $lang, []))['main'] ?? []);
$cta = $cfg->forLang('header_cta', $lang);
$home = $cfg->prefix($lang) . '/';
?>
<header class="site-header">
  <div class="container site-header__inner">
    <a class="site-logo" href="<?= $v->e($v->url($home)) ?>">
      <?php if ($logo): ?>
      <img src="<?= $v->e($v->asset($logo['src'])) ?>" alt="<?= $v->e($logo['alt'] ?? $cfg->get('name')) ?>"<?= isset($logo['width']) ? ' width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '"' : '' ?>>
      <?php else: ?>
      <?= $v->e($cfg->get('name')) ?>
      <?php endif ?>
    </a>
    <?php if ($menu || $cta): ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">
      <span class="sr-only"><?= $v->e($v->string('menu', 'Menu')) ?></span>
      <?= $v->icon('menu', 'icon nav-toggle__open') ?><?= $v->icon('x', 'icon nav-toggle__close') ?>
    </button>
    <nav id="site-nav" class="site-nav" aria-label="<?= $v->e($v->string('main_menu', 'Main menu')) ?>">
      <ul class="site-nav__list">
        <?php foreach ($menu as $item): $active = $v->isActive($item['url']); ?>
        <li><a href="<?= $v->e($v->url($item['url'])) ?>"<?= $active ? ' class="is-active" aria-current="page"' : '' ?>><?= $v->e($item['label']) ?></a></li>
        <?php endforeach ?>
      </ul>
      <?php if ($cta): ?>
      <a class="btn btn--outline site-nav__cta" href="<?= $v->e($v->url($cta['url'])) ?>"><?= $v->e($cta['label']) ?></a>
      <?php endif ?><?php if (count($cfg->languages()) > 1) { include $v->find('partials/lang-switch'); } /* prekidač jezika: samo kad sajt ima više jezika */ ?>
    </nav>
    <?php endif ?>
  </div>
</header>
