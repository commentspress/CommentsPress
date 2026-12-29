<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
$cpBrandBase = isset($GLOBALS['documentRoot']) ? $GLOBALS['documentRoot'] : '/';
?>
<a class="cp-brand" href="<?php echo $cpBrandBase; ?>"><img src="<?php echo $cpBrandBase; ?>images/site/logo.svg" width="40" height="40" alt=""><span>CommentsPress</span></a>
