<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
http_response_code(404);
page_start('Page not found', '', true);
?>
<p>There is nothing at this address. Check it for a typing mistake, or <a href="<?php echo cp_url(); ?>">go to the start page</a>.</p>
<?php page_end();
