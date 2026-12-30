<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
if (!headers_sent()) {
    http_response_code(500);
}
page_start('Something went wrong', '', true);
?>
<p>The server could not finish this. Try again in a minute. If it keeps happening, tell the person who runs this site.</p>
<?php page_end();
