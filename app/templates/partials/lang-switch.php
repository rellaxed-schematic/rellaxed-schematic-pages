<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
// Prekidač jezika (samo kad sajt ima više jezika): ista strana na drugom jeziku (translation_key), inače početna tog jezika.
// Oznaka: languages.<jezik>.short, inače kod jezika velikim slovima. Bez preusmeravanja po pregledaču i bez kolačića.
$cfg = $v->config;
$current = $v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang');
?>
<ul class="lang-switch" aria-label="<?= $v->e($v->string('lang_switch', 'Language')) ?>">
  <?php foreach ($cfg->languages() as $l => $info): $l = (string) $l; $locale = (string) ($info['locale'] ?? $l); ?>
  <li><a href="<?= $v->e($v->url($v->alternates[$l] ?? ($cfg->prefix($l) . '/'))) ?>" hreflang="<?= $v->e($locale) ?>" lang="<?= $v->e($locale) ?>"<?= $l === $current ? ' class="is-active" aria-current="true"' : '' ?><?= !empty($info['label']) ? ' title="' . $v->e((string) $info['label']) . '"' : '' ?>><?= $v->e((string) ($info['short'] ?? strtoupper($l))) ?></a></li>
  <?php endforeach ?>
</ul>
