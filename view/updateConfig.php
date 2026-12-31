<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
require_once __DIR__ . '/../library/installer.php';
$rows = getConfig();
$saved = array();
foreach ($rows as $row) {
    $saved[$row['name']] = (string) $row['data'];
}
$mail = function ($key) use ($saved) {
    return isset($saved[$key]) ? $saved[$key] : '';
};
page_start('Settings', 'updateConfig');
?>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="saveMail">
  <h2>Email</h2>
  <?php
  cp_field('contactFormEmails', 'Send contact messages and new comments to', $mail('contactFormEmails'), array('hint' => 'One or more addresses, separated by commas.'));
  cp_select('app_mail_method', 'Send email through', installer_mail_methods(), $mail('app_mail_method'), 'cp-mail-method');
  ?>
  <div data-cp-mail="smtp">
    <?php
    cp_field('mail_host', 'SMTP server', $mail('mail_host'), array('placeholder' => 'smtp.example.com'));
    cp_field('mail_port', 'Port', $mail('mail_port'), array('placeholder' => '587', 'inputmode' => 'numeric'));
    cp_select('mail_encryption', 'Encryption', array('tls' => 'STARTTLS', 'ssl' => 'SSL', 'none' => 'None'), $mail('mail_encryption'));
    cp_field('mail_username', 'Username', $mail('mail_username'), array('autocomplete' => 'off'));
    cp_secret_field('mail_password', 'Password', $mail('mail_password'));
    ?>
  </div>
  <div data-cp-mail="sendgrid">
    <?php cp_secret_field('mail_sendgrid_key', 'SendGrid API key', $mail('mail_sendgrid_key')); ?>
  </div>
  <div data-cp-mail="mail smtp sendgrid">
    <?php
    cp_field('mail_from', 'From address', $mail('mail_from'), array('type' => 'email', 'placeholder' => 'noreply@example.com'));
    cp_field('mail_reply_to', 'Reply-To address', $mail('mail_reply_to'), array('type' => 'email'));
    ?>
  </div>
  <?php cp_field('site_url', 'Address of this site', $mail('site_url') !== '' ? $mail('site_url') : cp_request_site(), array('type' => 'url', 'hint' => 'Used for the link in password reset emails. Resets are off while it is empty.')); ?>
  <div class="actions">
    <button type="submit" class="btn">Save</button>
    <button type="submit" name="test" value="1" class="btn plain">Save and send a test</button>
  </div>
</form>
<div class="card">
  <h2>Sign-in providers</h2>
  <p>Let people sign in with Google, Facebook, GitHub, Microsoft or your own OpenID Connect server.</p>
  <a class="btn plain" href="<?php echo cp_url('cp-manage/?action=sso'); ?>">Set up providers</a>
</div>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="saveAllowedOrigins">
  <h2>Allowed websites</h2>
  <p>The websites that may show comments and chat or call the API, for all sites together. Each site can have a shorter list of its own under <a href="<?php echo cp_url('cp-manage/?action=clients'); ?>">Sites</a>.</p>
  <?php cp_field('allowedOrigins', 'Websites', allowedWebsites(), array('id' => 'allowed-websites', 'hint' => 'Addresses such as https://example.com, separated by commas. * allows any website.')); ?>
  <div class="actions"><button type="submit" class="btn">Save</button></div>
</form>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="saveApiDocs">
  <h2>API documentation</h2>
  <p>A page at <a href="<?php echo cp_url('docs/'); ?>"><?php echo cp_e(cp_url('docs/')); ?></a> where people with an account can read about the API and try it. The API itself works either way.</p>
  <?php cp_check('apiDocs', 'Show the API documentation', apiDocsOn()); ?>
  <div class="actions"><button type="submit" class="btn">Save</button></div>
</form>
<details class="card">
  <summary>All stored settings</summary>
  <p>Every setting as it is stored. Change one here only when the documentation asks for it.</p>
  <?php foreach ($rows as $row) {
      if (isSsoCredential($row['name'])) {
          continue;
      } ?>
    <form class="inline form-block" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
      <input type="hidden" name="action" value="updateConfigData">
      <input type="hidden" name="id" value="<?php echo cp_e($row['id']); ?>">
      <input type="hidden" name="name" value="<?php echo cp_e($row['name']); ?>">
      <?php if (isSecretConfig($row['name'])) {
          cp_secret_field('data', $row['name'], $row['data'], array('id' => 'config-' . $row['id']));
      } else {
          cp_field('data', $row['name'], $row['data'], array('id' => 'config-' . $row['id']));
      } ?>
      <button type="submit" class="btn plain">Save</button>
    </form>
  <?php } ?>
  <form class="inline" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="addConfigData">
    <?php cp_field('name', 'New setting', '', array('id' => 'config-new-name', 'required' => true)); cp_field('data', 'Value', '', array('id' => 'config-new-data')); ?>
    <button type="submit" class="btn plain">Add</button>
  </form>
</details>
<script>
(function () {
  var method = document.getElementById('cp-mail-method');
  function sync() {
    document.querySelectorAll('[data-cp-mail]').forEach(function (el) {
      el.hidden = el.getAttribute('data-cp-mail').split(' ').indexOf(method.value) === -1;
    });
  }
  method.addEventListener('change', sync);
  sync();
})();
</script>
<?php page_end();
