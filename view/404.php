<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
?>
<!DOCTYPE html>
<html lang="en">

<?php include $GLOBALS['root'] . 'common/head.php'; ?>

<body>
  <header>
    <div id="topNav">
      <figure>
      <?php include $GLOBALS['root'] . 'common/brand.php'; ?>
      </figure>
      <div class="toplinks">
        <span><a href="<?php echo cp_url('accounts/'); ?>">Welcome test</a> |</span> <a href="<?php echo cp_url('accounts/?action=login'); ?>" id="folder"><img src="<?php echo cp_url('images/site/account.gif'); ?>" title="folder" alt="Image of red folder"> My account </a> </div>
    </div>
    <nav id="bottomNav">
      <div>
        <ul>
          <li><a class="" href="<?php echo cp_url('index.php'); ?>" title="View the Comment home page">Home</a></li>
        </ul>
      </div>
    </nav>
    <?php //include '../common/header.php'; ?>
  </header>

  <main>
    <section>
      <h1>Page Not Found</h1>
      <p>Requested page not found.</p>
      <?php
      if (isset($error) && $error != null) {
        echo '<p>' . $error . '</p>';
      }
      ?>
      <hr>
    </section>
  </main>

  <footer class="text-center">
    <!-- Footer Text  -->
    <?php include $GLOBALS['root'] . 'common/footer.php'; ?>
  </footer>
</body>

</html>