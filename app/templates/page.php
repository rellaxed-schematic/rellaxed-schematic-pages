<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
/** @var Core\Page $page */
/** @var string $body */
// Strana koja ne počinje herojem dobija jednostavno zaglavlje sa naslovom.
$startsWithHero = str_starts_with(ltrim($body), '<section class="block block--hero');
?>
<?php if (!$startsWithHero): ?>
<header class="page-header">
  <div class="container">
    <h1><?= $v->e($page->title()) ?></h1>
<?php if (!empty($page->meta['updated'])): ?>
    <p class="page-header__meta"><?= $v->e($v->string('last_updated', 'Last updated')) ?>: <time datetime="<?= $v->e((string) $page->meta['updated']) ?>"><?= $v->e($v->date((string) $page->meta['updated'])) ?></time></p>
<?php endif ?>
  </div>
</header>
<?php endif ?>
<?= $body ?>
