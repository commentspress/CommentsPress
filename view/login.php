<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
page_start('Sign in', '', true);
$ssoEnabled = function_exists('ssoEnabledProviders') ? ssoEnabledProviders() : array();
?>
<form class="card" action="<?php echo cp_url('accounts/'); ?>" method="post">
  <input type="hidden" name="action" value="login_user">
  <?php if ($popup) { ?><input type="hidden" name="popup" value="1"><?php } ?>
  <?php
  cp_field('clientEmail', 'Email', isset($clientEmail) ? $clientEmail : '', array('type' => 'email', 'autocomplete' => 'username', 'required' => true));
  cp_field('clientPassword', 'Password', '', array('type' => 'password', 'autocomplete' => 'current-password', 'required' => true));
  ?>
  <button type="submit" class="btn">Sign in</button>
</form>
<?php if (!empty($ssoEnabled)) {
    $labels = sso_providers();
    echo '<p class="actions">';
    foreach ($ssoEnabled as $providerId) {
        if ($popup && !ssoRedirectIsHere(ssoConfigValue('sso_' . $providerId . '_redirect_uri'))) {
            continue;
        }
        $label = isset($labels[$providerId]['label']) ? $labels[$providerId]['label'] : ucfirst($providerId);
        echo '<a class="btn plain" href="' . cp_url('accounts/?action=oauth_start&provider=' . urlencode($providerId) . ($popup ? '&mode=popup' : '')) . '">Sign in with ' . cp_e($label) . '</a>';
    }
    echo '</p>';
} ?>
<?php if (password_reset_available()) { ?>
<p><a href="<?php echo cp_url('accounts/?action=forgotPassword'); ?>">Forgot your password?</a></p>
<?php } ?>
<p>No account yet? <a href="<?php echo cp_url('accounts/?action=registration' . ($popup ? '&popup=1' : '')); ?>">Create one</a></p>
<?php page_end();
