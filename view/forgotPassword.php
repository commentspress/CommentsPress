<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
?>
<!DOCTYPE html>
<html lang="en">

<?php include '../common/head.php'; ?>

<body>
  <header>
    <?php include '../common/header.php'; ?>
  </header>

  <main>
    <section>
      <h1>Forgot Password</h1>
      <p>* indicates required fields</p>
      <?php
      if (isset($_SESSION['message'])) {
        echo $_SESSION['message'];
      }
      ?>
      <form action="<?php echo cp_url('accounts/?action=forgotPassword'); ?>" method="post">
        <label>Email Address *</label>
        <br>
        <input name="clientEmail" id="clientEmail" value="<?php echo htmlspecialchars(isset($clientEmail) ? (string) $clientEmail : '') ?>" type="email" required>
        <br />
        <input type="submit" class="btn red" name="submit" id="regbtn" value="Forgot Password">
        <!-- Add the action name - value pair -->
        <input type="hidden" name="action" value="forgot_password">
        <br />

        <a href="<?php echo cp_url('accounts/?action=resetPassword'); ?>" class="btn">Reset Password</a>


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