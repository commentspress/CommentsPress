<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
/** The fields a new and an existing site share. */
function site_fields(array $settings, $origins, $prefix)
{
    $on = function ($key) use ($settings) {
        return !empty($settings[$key]) && $settings[$key] !== 'false';
    };
    $theme = function ($key) use ($settings) {
        return isset($settings['theme_' . $key]) ? $settings['theme_' . $key] : '';
    };
    cp_field('allowedOrigins', 'Websites that may use it', $origins, array('id' => $prefix . 'origins', 'hint' => 'Addresses such as https://example.com, separated by commas. * allows any website.'));
    cp_check('anonymousComments', 'Let visitors comment without an account', $on('anonymousComments'));
    cp_check('registeredEmailsSignIn', 'Visitors who type the email address of an account have to sign in', $on('registeredEmailsSignIn'));
    cp_check('confirmEmail', 'People with a new account confirm their email address before they can comment', $on('confirmEmail'));
    if (!password_reset_available()) { ?>
      <p class="hint">Confirming an address needs email. Until you turn it on and enter the address of this site under <a href="<?php echo cp_url('cp-manage/?action=updateConfig'); ?>">Settings</a>, nobody is asked.</p>
    <?php }
    cp_check('moderateComments', 'Hide new comments until someone approves them', $on('moderateComments'));
    cp_check('unlimitedReplies', 'Allow replies to replies', $on('unlimitedReplies')); ?>
    <details>
      <summary>Look of the comments</summary>
      <?php
      cp_field('theme_colorAccent', 'Button colour', $theme('colorAccent'), array('id' => $prefix . 'accent', 'placeholder' => '#2563eb'));
      cp_field('theme_colorBg', 'Background colour', $theme('colorBg'), array('id' => $prefix . 'bg', 'placeholder' => '#ffffff'));
      cp_field('theme_colorText', 'Text colour', $theme('colorText'), array('id' => $prefix . 'text', 'placeholder' => '#1a1a1a'));
      cp_select('theme_mode', 'Light or dark', array('' => 'Light', 'dark' => 'Dark', 'auto' => "Follow the visitor's device"), $theme('mode') === 'light' ? '' : $theme('mode'), $prefix . 'mode');
      cp_select('theme_avatarShape', 'Profile pictures', array('' => 'Round', 'square' => 'Square'), $theme('avatarShape') === 'circle' ? '' : $theme('avatarShape'), $prefix . 'avatar');
      ?>
      <div class="form-block">
        <label for="<?php echo $prefix; ?>css">Your own CSS</label>
        <textarea id="<?php echo $prefix; ?>css" name="customCss" placeholder=".cp-comment { ... }"><?php echo cp_e(isset($settings['customCss']) ? $settings['customCss'] : ''); ?></textarea>
      </div>
    </details>
<?php }

$clientRows = array();
try {
    $clientRows = listClients();
} catch (\Throwable $th) {
    $_SESSION['message'] = '<p class="error">The sites could not be loaded. Open the dashboard and update the database.</p>';
}
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = ($https ? 'https://' : 'http://') . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'YOURHOST') . cp_url();
page_start('Sites', 'clients');
?>
<p>Each website you put comments on can have its own settings, pages and moderators.</p>
<?php if (allowedWebsites() !== '*') { ?>
  <p>Only these websites may use any of the sites: <?php echo cp_e(allowedWebsites()); ?>. Change that under <a href="<?php echo cp_url('cp-manage/?action=updateConfig'); ?>">Settings</a>.</p>
<?php } ?>
<?php foreach ($clientRows as $i => $row) { ?>
  <section class="card">
    <h2><?php echo cp_e($row['name']); ?></h2>
    <p>Paste this where the comments belong. Give every page its own <code>data-slug</code>, or leave it out to use the page's address.</p>
    <pre tabindex="0"><?php echo cp_e('<div id="commentspress"></div>' . "\n" . '<script src="' . $host . 'public/embed.js" data-client="' . $row['slug'] . '" data-slug="my-article"></script>'); ?></pre>
    <details>
      <summary>Settings</summary>
      <form action="<?php echo cp_url('cp-manage/'); ?>" method="post">
        <input type="hidden" name="action" value="saveClient">
        <input type="hidden" name="id" value="<?php echo cp_e($row['id']); ?>">
        <?php
        cp_field('name', 'Name', $row['name'], array('id' => "site$i-name", 'required' => true));
        site_fields(clientDecodeSettings($row), $row['allowedOrigins'], "site$i-");
        ?>
        <p class="actions">
          <button type="submit" class="btn">Save</button>
          <a class="btn plain" href="<?php echo cp_url('embed/comments.php?client=' . urlencode($row['slug']) . '&slug=preview'); ?>">Preview</a>
        </p>
        <p class="hint">Short name <code><?php echo cp_e($row['slug']); ?></code>, API key <code><?php echo cp_e($row['apiKey']); ?></code></p>
      </form>
    </details>
  </section>
<?php } ?>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="createClient">
  <h2>Add a site</h2>
  <?php
  cp_field('name', 'Name', '', array('id' => 'new-name', 'required' => true));
  cp_field('slug', 'Short name', '', array('id' => 'new-slug', 'required' => true, 'pattern' => '[A-Za-z0-9_\-]+', 'placeholder' => 'blog', 'hint' => 'Letters, numbers, - and _. It goes into the code you paste, so it cannot be changed later.'));
  site_fields(array(), '*', 'new-');
  ?>
  <button type="submit" class="btn">Add site</button>
</form>
<?php page_end();
