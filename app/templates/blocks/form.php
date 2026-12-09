<?php
if (!defined('SITE_CORE') && PHP_SAPI !== 'cli') { http_response_code(404); exit; } // samo preko index.php
/** @var Core\View $v */
// Forma. Oznake {{form:…}} popunjava Core\Forms pri svakom zahtevu (telo strane se kešira bez njih).
$submit = $o['submit'] !== '' ? $o['submit'] : $v->string('form_submit', 'Send');
$privacyUrl = (string) $v->config->forLang('privacy_url', $v->lang !== '' ? $v->lang : null, '');
$privacy = $v->e($v->string('form_privacy', 'We use your data only to reply to your inquiry.'));
if ($privacyUrl !== '') {
    $privacy .= ' <a href="' . $v->e($v->url($privacyUrl)) . '">' . $v->e($v->string('form_privacy_link', 'Privacy policy')) . '</a>';
}
$source = $o['source'] !== '' ? $o['source'] : trim($v->currentPath, '/');
?>
<section class="block block--form bg--<?= $v->e($o['bg']) ?>" id="<?= $o['id'] !== '' ? $v->e($o['id']) : 'form' ?>">
  <div class="container">
    <div class="block__intro">
      <?php include $v->find('blocks/_eyebrow') ?>
      <?= $intro ?>
    </div>
    <!--form:start-->
    <form class="form" method="post" action="<?= $v->e($v->url($v->currentPath)) ?>#<?= $o['id'] !== '' ? $v->e($o['id']) : 'form' ?>" novalidate>
      {{form:status}}
      <div class="form__grid">
        <?php foreach ($fields as $f): $id = 'f-' . $f['name']; $max = \Core\Forms::LIMITS[$f['type']] ?? 200; ?>
        <div class="form__field<?= $f['half'] ? ' form__field--half' : '' ?>">
          <label for="<?= $v->e($id) ?>"><?= $v->e($f['label']) ?><?= $f['required'] ? ' <span aria-hidden="true">*</span>' : '' ?></label>
          <?php if ($f['type'] === 'textarea'): ?>
          <textarea id="<?= $v->e($id) ?>" name="<?= $v->e($f['name']) ?>" rows="4" maxlength="<?= $max ?>" placeholder="<?= $v->e($f['label']) ?>"<?= $f['required'] ? ' required' : '' ?>{{form:invalid:<?= $v->e($f['name']) ?>}}>{{form:value:<?= $v->e($f['name']) ?>}}</textarea>
          <?php elseif ($f['type'] === 'select'): ?>
          <select id="<?= $v->e($id) ?>" name="<?= $v->e($f['name']) ?>"<?= $f['required'] ? ' required' : '' ?>{{form:invalid:<?= $v->e($f['name']) ?>}}>
            <option value=""><?= $v->e($f['label']) ?></option>
            <?php foreach ((array) ($f['options'] ?? []) as $opt): ?>
            <option value="<?= $v->e($opt) ?>"{{form:selected:<?= $v->e($f['name']) ?>:<?= bin2hex($opt) ?>}}><?= $v->e($opt) ?></option>
            <?php endforeach ?>
          </select>
          <?php else: ?>
          <input id="<?= $v->e($id) ?>" type="<?= $v->e($f['type']) ?>" name="<?= $v->e($f['name']) ?>" maxlength="<?= $max ?>" value="{{form:value:<?= $v->e($f['name']) ?>}}" placeholder="<?= $v->e($f['label']) ?>"<?= $f['required'] ? ' required' : '' ?><?= $f['type'] === 'email' ? ' autocomplete="email"' : '' ?><?= $f['type'] === 'tel' ? ' autocomplete="tel"' : '' ?>{{form:invalid:<?= $v->e($f['name']) ?>}}>
          <?php endif ?>
          {{form:error:<?= $v->e($f['name']) ?>}}
        </div>
        <?php endforeach ?>
      </div>
      <div class="form__hp" aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
        <label for="f-<?= \Core\Forms::HONEYPOT ?>">Website</label>
        <input id="f-<?= \Core\Forms::HONEYPOT ?>" type="text" name="<?= \Core\Forms::HONEYPOT ?>" value="" tabindex="-1" autocomplete="off">
      </div>
      <input type="hidden" name="_ts" value="{{form:token}}">
      <input type="hidden" name="_src" value="<?= $v->e($source) ?>">
      <input type="hidden" name="_ref" value="{{form:ref}}">
      <p class="form__notice"><?= $privacy ?></p>
      <button class="btn btn--secondary" type="submit"><?= $v->e($submit) ?></button>
    </form>
    <!--form:end-->
  </div>
</section>
