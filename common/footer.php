<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
?>
<footer class="cp-footer"><div class="wrap"><p>CommentsPress<?php echo isset($_SESSION['loggedin']) && defined('APP_VERSION') ? ' ' . htmlspecialchars(APP_VERSION) : ''; ?></p></div></footer>
