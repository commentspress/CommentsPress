<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
?>
<!DOCTYPE html>
<html lang="en">

<?php include '../common/head.php'; ?>

<body class="admin-page">
  <header>
    <?php include '../common/header.php'; ?>
  </header>

  <main>
    <section class="admin-section">
      <h1>Comment Registration</h1>
      <p>* indicates required fields</p>
      <?php
      if (isset($_SESSION['message'])) {
        echo '<div class="message">' . $_SESSION['message'] . '</div>';
      }
      ?>
      <form action="<?php echo cp_url('accounts/?action=registration'); ?>" method="post">
        <div class="form-block">
        <label>Display Name *</label>
        <input name="clientDisplayName" id="clientFirstname" type="text" <?php echo htmlentities(isset($clientDisplayName) ? "value='$clientDisplayName'" : "") ?> required>
        </div>
        <div class="form-block">
        <label>Email Address *</label>
        <input name="clientEmail" id="clientEmail" <?php echo htmlentities(isset($clientEmail) ? "value='$clientEmail'" : "") ?> type="email" required>
        </div>
        <div class="form-block">
        <label>Password *</label>
        <em class="hint">Passwords must be at least 8 characters and contain at least 1 number, 1 capital letter, and 1 special character.</em>
        <input type="password" name="clientPassword" id="clientPassword" <?php echo htmlentities(isset($clientPassword) ? "value='$clientPassword'" : "") ?> pattern="(?=^.{8,}$)(?=.*\d)(?=.*\W+)(?![.\n])(?=.*[A-Z])(?=.*[a-z]).*$" required>
        </div>
        <div class="form-actions">
        <input type="submit" class="btn red" name="submit" id="regbtn" value="Register">
        <input type="hidden" name="action" value="register_user">
        </div>
      </form>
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