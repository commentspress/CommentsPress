<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../model/roles-model.php';
$sees_version = isset($_SESSION['loggedin'], $_SESSION['clientData']) && defined('APP_VERSION') && userSeesVersion($_SESSION['clientData']);
?>
<footer class="cp-footer"><div class="wrap"><p>CommentsPress<?php echo $sees_version ? ' ' . htmlspecialchars(APP_VERSION) : ''; ?></p></div></footer>
