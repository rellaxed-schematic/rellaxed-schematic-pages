<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php /** @var Core\View $v */ ?>
<section class="not-found">
  <div class="container">
    <p class="eyebrow">404</p>
    <h1><?= $v->e($v->string('not_found_title', 'Page not found')) ?></h1>
    <p><?= $v->e($v->string('not_found_text', 'The page you are looking for does not exist or has been moved.')) ?></p>
    <p class="buttons"><a class="btn btn--primary" href="<?= $v->e($v->url($v->config->prefix($v->lang !== '' ? $v->lang : (string) $v->config->get('default_lang')) . '/')) ?>"><?= $v->e($v->string('not_found_home', 'Back to home page')) ?></a></p>
  </div>
</section>
