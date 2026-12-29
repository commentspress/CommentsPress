<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../library/paths.php';
?>
<head>
  <!-- this will be broken if there are any echos before the head -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="ie=edge">
  <link rel="apple-touch-icon" sizes="180x180" href="<?php echo cp_url('images/site/apple-touch-icon.png'); ?>">
  <link rel="icon" type="image/svg+xml" href="<?php echo cp_url('images/site/logo.svg'); ?>">
  <link rel="icon" type="image/png" sizes="32x32" href="<?php echo cp_url('images/site/favicon-32x32.png'); ?>">
  <link rel="icon" type="image/png" sizes="16x16" href="<?php echo cp_url('images/site/favicon-16x16.png'); ?>">
  <link rel="manifest" href="<?php echo cp_url('images/site/site.webmanifest'); ?>">
  <link rel="mask-icon" href="<?php echo cp_url('images/site/safari-pinned-tab.svg'); ?>" color="#de2226">
  <meta name="msapplication-TileColor" content="#ffffff">
  <meta name="theme-color" content="#ffffff">
  <title>
    <?php
    if (isset($titleValue)) {
      echo $titleValue;
    } else
      echo 'CommentsPress'
    ?>
  </title>
  <link rel="stylesheet" href="<?php echo cp_url('css/style.css'); ?>">
  <link rel="stylesheet" href="<?php echo cp_url('css/admin.css'); ?>">
  <link rel="stylesheet" href="<?php echo cp_url('css/mobile.css'); ?>" media="screen and (max-width: 585px)">
  <link rel="stylesheet" href="<?php echo cp_url('css/app.css'); ?>">
</head>