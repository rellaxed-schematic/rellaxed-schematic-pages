<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
/** @var ?Core\Page $page */
/** @var string $lang */
/** @var string $template  default | landing */
/** @var string $head      oznake iz Core\Seo */
/** @var string $content */
/** @var ?string $banner   DRAFT / SCHEDULED … (samo uz SHOW_DRAFTS) */
$cfg = $v->config;
$languages = $cfg->languages();
$hasCode = str_contains($content, 'class="language-');
?>
<!doctype html>
<html lang="<?= $v->e($languages[$lang]['locale'] ?? $lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?= $head ?>
<?php foreach ((array) $cfg->get('favicons') as $icon): ?>
<link rel="<?= $v->e($icon['rel'] ?? 'icon') ?>" href="<?= $v->e($v->asset($icon['src'])) ?>"<?= isset($icon['sizes']) ? ' sizes="' . $v->e($icon['sizes']) . '"' : '' ?><?= isset($icon['type']) ? ' type="' . $v->e($icon['type']) . '"' : '' ?>>
<?php endforeach ?>
<?php foreach ((array) $cfg->get('preload_fonts', []) as $font): ?>
<link rel="preload" href="<?= $v->e($v->asset($font)) ?>" as="font" type="font/woff2" crossorigin>
<?php endforeach ?>
<?php foreach ($cfg->languages() as $l => $info): ?>
<?php if ($l === $lang && in_array((string) $l, $v->feedLangs, true)): ?><link rel="alternate" type="application/rss+xml" title="<?= $v->e($cfg->get('name')) ?>" href="<?= $v->e($v->url(($info['prefix'] ?? '') . '/feed.xml')) ?>"><?php endif ?>
<?php endforeach ?>
<link rel="stylesheet" href="<?= $v->e($v->asset('css/site.css')) ?>">
<?php if ($hasCode): ?>
<link rel="stylesheet" href="<?= $v->e($v->asset('vendor/prism/prism.css')) ?>">
<script src="<?= $v->e($v->asset('vendor/prism/prism.js')) ?>" defer></script>
<?php endif ?>
<script src="<?= $v->e($v->asset('js/nav.js')) ?>"></script>
</head>
<body class="<?= $page !== null ? 'page-' . $v->e(trim(str_replace('/', '-', $page->url), '-') ?: 'home') : 'page-other' ?> template-<?= $v->e($template) ?>">
<a class="skip-link" href="#main"><?= $v->e($v->string('skip_to_content', 'Skip to content')) ?></a>
<?php if (!empty($banner)): ?>
<div class="draft-banner" role="status"><?= $v->e($banner) ?></div>
<?php endif ?>
<?= $v->render($template === 'landing' ? 'partials/header-landing' : 'partials/header', ['page' => $page]) ?>
<main id="main">
<?= $content ?>
</main>
<?= $v->render($template === 'landing' ? 'partials/footer-landing' : 'partials/footer', ['page' => $page]) ?>
</body>
</html>
