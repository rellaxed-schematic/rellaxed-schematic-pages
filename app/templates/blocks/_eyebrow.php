<?php if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php ?>
<?php if (($o['eyebrow'] ?? '') !== ''): ?><p class="eyebrow"><?= $v->e($o['eyebrow']) ?></p><?php endif ?>
