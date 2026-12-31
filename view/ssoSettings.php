<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$labels = array(
    'app_id' => 'App ID', 'app_secret' => 'App secret', 'client_id' => 'Client ID', 'client_secret' => 'Client secret',
    'redirect_uri' => 'Redirect address', 'scopes' => 'Scopes', 'auth_url' => 'Authorization URL', 'token_url' => 'Token URL', 'userinfo_url' => 'User info URL',
);
$saved = function ($name) {
    $row = getConfigData($name);
    return $row && isset($row['data']) ? $row['data'] : '';
};
$redirect = 'https://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'YOURHOST') . cp_url('accounts/?action=oauth_callback');
page_start('Sign-in providers', 'updateConfig');
?>
<p>Register CommentsPress with the provider first, then copy the ID and secret here. They are not shown again after you save them. A provider without an ID is not offered. Give the provider this redirect address:</p>
<pre tabindex="0"><?php echo cp_e($redirect); ?></pre>
<form action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="saveSsoSettings">
  <?php foreach (sso_providers() as $providerId => $def) {
      $keys = ssoStoredKeys($providerId);
      $on = $saved('sso_' . $providerId . '_' . $keys[0]) !== ''; ?>
    <details class="card"<?php echo $on ? ' open' : ''; ?>>
      <summary><?php echo cp_e($def['label']); ?> <?php echo $on ? '<span class="pill">On</span>' : ''; ?></summary>
      <?php
      if ($providerId === 'microsoft') {
          echo '<p>In the app registration, add the optional claims <code>email</code> and <code>xms_edov</code> to the ID token. Without them nobody can sign in with Microsoft.</p>';
      }
      foreach ($keys as $key) {
          $name = 'sso_' . $providerId . '_' . $key;
          $label = isset($labels[$key]) ? $labels[$key] : $key;
          if (!isSsoCredential($name)) {
              cp_field($name, $label, $saved($name), $key === 'redirect_uri' ? array('placeholder' => $redirect) : array());
          } elseif ($saved($name) === '') {
              cp_field($name, $label, '', $key === $def['configKeys']['client_secret'] ? array('type' => 'password', 'autocomplete' => 'new-password') : array('autocomplete' => 'off'));
          } else {
              $ending = $key === $def['configKeys']['client_id'] ? ssoIdEnding($saved($name)) : '';
              echo '<p>' . cp_e($label) . ': saved' . ($ending !== '' ? ', ends in <code>' . cp_e($ending) . '</code>' : '') . '</p>';
          }
      }
      if ($on) {
          cp_check('remove_' . $providerId, 'Remove the ID and secret, to turn this off or enter others', false);
      } ?>
    </details>
  <?php } ?>
  <button type="submit" class="btn">Save providers</button>
</form>
<?php if (ssoEnabledProviders()) { ?>
<h2>Connection</h2>
<form action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="checkSso">
  <p>Some hosts, mostly free plans, block connections to other servers. Then a provider's button is there but signing in fails.</p>
  <button type="submit" class="btn plain">Check the connection</button>
</form>
<?php } ?>
<?php page_end();
