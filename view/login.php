<!DOCTYPE html>
<html lang="en">

<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
$titleValue = "Login";
include '../common/head.php';
?>

<body class="admin-page">
  <header>
    <?php include '../common/header.php'; ?>
  </header>
  
  <main>
    <section>
      <h1 class="acmeHeader">Comment Login</h1>
      <?php
      if (isset($_SESSION['message'])) {
        echo '<div class="message">' . $_SESSION['message'] . '</div>';
        unset($_SESSION['message']);
      }
      ?>
      <form action="<?php echo cp_url('accounts/'); ?>" method="post" class="admin-section">
        <p>* indicates required fields</p>
        <div class="form-block">
        <label>Email Address *</label>
        <input name="clientEmail" class="long" id="clientEmail" type="email" <?php echo htmlentities(isset($clientEmail) ? "value='$clientEmail'" : "") ?> required>
        </div>
        <div class="form-block">
        <label>Password *</label>
        <em class="hint">Passwords must be at least 8 characters and contain at least 1 number, 1 capital letter, and 1 special character.</em>
        <input type="password" name="clientPassword" id="clientPassword" pattern="(?=^.{8,}$)(?=.*\d)(?=.*\W+)(?![.\n])(?=.*[A-Z])(?=.*[a-z]).*$" <?php echo htmlentities(isset($clientPassword) ? "value='$clientPassword'" : "") ?> required>
        </div>
        <div class="form-actions">
        <input type="submit" class="btn red" name="submit" id="loginbtn" value="Login">
        <input type="hidden" name="action" value="login_user">
        <a href="<?php echo cp_url('accounts/?action=forgotPassword'); ?>" class="btn">Forgot Password</a>
        </div>
      </form>
      <?php
      // Render a "Sign in with …" button for every configured provider.
      $ssoEnabled = function_exists('ssoEnabledProviders') ? ssoEnabledProviders() : array();
      if (!empty($ssoEnabled)) {
          $labels = function_exists('sso_providers') ? sso_providers() : array();
          echo '<p><strong>Or sign in with:</strong></p>';
          foreach ($ssoEnabled as $providerId) {
              $label = isset($labels[$providerId]['label']) ? $labels[$providerId]['label'] : ucfirst($providerId);
              echo '<p><a href="' . cp_url('accounts/?action=oauth_start&provider=') . urlencode($providerId) . '" class="btn">Login with ' . htmlspecialchars($label) . '</a></p>';
          }
      }
      ?>
      <h2>Not a member?</h2>
      <a href="<?php echo cp_url('accounts/?action=registration'); ?>" class="btn red big">Create an Account</a>

      <br>
      <br>
      <hr>
    </section>
  </main>

  <footer class="text-center">
    <!-- Footer Text  -->
    <?php include '../common/footer.php'; ?>
  </footer>
</body>

</html>