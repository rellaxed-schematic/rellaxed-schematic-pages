<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
// Landing: skraćeno podnožje – naziv firme i linkovi poslednje kolone podnožja (npr. pravne strane).
$cfg = $v->config;
$f = (array) $cfg->forLang('footer', $v->lang !== '' ? $v->lang : (string) $cfg->get('default_lang'), []);
$lines = (array) ($f['company']['lines'] ?? []);
$name = $lines[0]['value'] ?? $cfg->get('name');
$cols = (array) ($f['columns'] ?? []);
$links = $cols ? (array) end($cols)['links'] : [];
?>
<footer class="site-footer site-footer--landing">
  <div class="container site-footer__short">
    <span><?= $v->e($name) ?></span>
    <?php foreach ($links as $link): ?>
    <a href="<?= $v->e($v->url($link['url'])) ?>"><?= $v->e($link['label']) ?></a>
    <?php endforeach ?>
  </div>
</footer>
