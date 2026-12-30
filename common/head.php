<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/paths.php';
?>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars(isset($titleValue) ? $titleValue : 'CommentsPress'); ?></title>
  <link rel="icon" type="image/svg+xml" href="<?php echo cp_url('images/site/logo.svg'); ?>">
  <link rel="icon" type="image/png" sizes="32x32" href="<?php echo cp_url('images/site/favicon-32x32.png'); ?>">
  <link rel="apple-touch-icon" sizes="180x180" href="<?php echo cp_url('images/site/apple-touch-icon.png'); ?>">
  <link rel="mask-icon" href="<?php echo cp_url('images/site/safari-pinned-tab.svg'); ?>" color="#de2226">
  <link rel="manifest" href="<?php echo cp_url('images/site/site.webmanifest'); ?>">
  <link rel="stylesheet" href="<?php echo cp_url('css/app.css'); ?>">
</head>
