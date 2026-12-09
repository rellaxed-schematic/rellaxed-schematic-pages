<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
$cfg = $v->config;
$lang = $v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang');
$f = (array) $cfg->forLang('footer', $lang, []);
$logo = $f['logo'] ?? $cfg->get('logo');
$company = $f['company'] ?? null;
?>
<footer class="site-footer">
  <div class="container site-footer__grid">
    <div class="site-footer__brand">
      <?php if ($logo): ?>
      <a class="site-footer__logo" href="<?= $v->e($v->url($cfg->prefix($lang) . '/')) ?>"><img src="<?= $v->e($v->asset($logo['src'])) ?>" alt="<?= $v->e($logo['alt'] ?? $cfg->get('name')) ?>"<?= isset($logo['width']) ? ' width="' . (int) $logo['width'] . '" height="' . (int) $logo['height'] . '"' : '' ?> loading="lazy"></a>
      <?php endif ?>
      <?php if ($company): ?>
      <?php if (!empty($company['title'])): ?><h2 class="site-footer__company-title"><?= $v->e($company['title']) ?></h2><?php endif ?>
      <dl class="site-footer__company">
        <?php foreach ((array) ($company['lines'] ?? []) as $line): ?>
        <div><?php if (!empty($line['label'])): ?><dt><?= $v->e($line['label']) ?>:</dt> <?php endif ?><dd<?= empty($line['label']) ? ' class="is-name"' : '' ?>><?php if (!empty($line['url'])): ?><a href="<?= $v->e($line['url']) ?>"><?= $v->e($line['value']) ?></a><?php else: ?><?= $v->e($line['value']) ?><?php endif ?></dd></div>
        <?php endforeach ?>
      </dl>
      <?php endif ?>
      <?php $hasFeed = in_array($v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang'), $v->feedLangs, true); ?>
      <?php if (!empty($f['social']) || $hasFeed): ?>
      <ul class="social">
        <?php foreach ((array) ($f['social'] ?? []) as $s): ?>
        <li><a href="<?= $v->e($s['url']) ?>" rel="noopener" target="_blank" aria-label="<?= $v->e($s['label']) ?>"><?= $v->icon($s['icon']) ?></a></li>
        <?php endforeach ?>
        <?php if ($hasFeed): /* RSS samo kad sajt ima blog (Content::hasBlog) */ ?>
        <li><a class="social__rss" href="<?= $v->e($v->url($cfg->prefix($v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang')) . '/feed.xml')) ?>" aria-label="<?= $v->e($v->string('rss_label', 'RSS feed')) ?>" title="<?= $v->e($v->string('rss_title', 'Subscribe via RSS')) ?>"><?= $v->icon('rss') ?></a></li>
        <?php endif ?>
      </ul>
      <?php endif ?>
    </div>
    <?php foreach ((array) ($f['columns'] ?? []) as $col): ?>
    <nav class="site-footer__col" aria-label="<?= $v->e($col['title']) ?>">
      <h2 class="site-footer__title"><?= $v->e($col['title']) ?></h2>
      <ul>
        <?php foreach ($col['links'] as $link): ?>
        <li><a href="<?= $v->e($v->url($link['url'])) ?>"><?= $v->e($link['label']) ?></a></li>
        <?php endforeach ?>
      </ul>
    </nav>
    <?php endforeach ?>
  </div>
  <?php if (!empty($f['bottom'])): ?>
  <div class="container site-footer__bottom"><?= $v->e(str_replace('{year}', date('Y'), (string) $f['bottom'])) ?></div>
  <?php endif ?>
</footer>
