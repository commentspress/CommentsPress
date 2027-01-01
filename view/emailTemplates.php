<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
/** A text area with its label. */
function email_area($id, $name, $label, $value, $hint, $rows)
{ ?>
  <div class="form-block">
    <label for="<?php echo $id; ?>"><?php echo cp_e($label); ?></label>
    <textarea id="<?php echo $id; ?>" name="<?php echo $name; ?>" rows="<?php echo $rows; ?>" aria-describedby="<?php echo $id; ?>-hint"><?php echo cp_e($value); ?></textarea>
    <p class="hint" id="<?php echo $id; ?>-hint"><?php echo cp_e($hint); ?></p>
  </div>
<?php }
function email_buttons()
{ ?>
  <div class="actions">
    <button type="submit" class="btn">Save</button>
    <button type="submit" name="preview" value="1" class="btn plain" formtarget="_blank">Preview</button>
    <button type="submit" name="test" value="1" class="btn plain">Save and send me a test</button>
  </div>
<?php }
$look = email_look_defaults();
page_start('Emails', 'updateConfig');
?>
<p>Change what the emails say and how they look. Empty a field and save it to get the original back.</p>
<form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="saveEmailLook">
  <h2>Look of all emails</h2>
  <?php
  email_area('mail-layout', 'layout', 'HTML around the text', email_text('layout', $look['layout']), 'The text of each email goes where {content} is. Add a logo above it or a footer below it. Pictures need their full address.', 5);
  email_area('mail-css', 'css', 'CSS', email_text('css', $look['css']), 'Some mail readers leave out part of it.', 5);
  email_buttons();
  ?>
</form>
<?php foreach (email_templates() as $id => $template) {
    $changed = email_text($id . '_subject', '') !== '' || email_text($id . '_body', '') !== ''; ?>
  <details class="card">
    <summary><?php echo cp_e($template['label']); ?> <?php echo $changed ? '<span class="pill">Changed</span>' : ''; ?></summary>
    <form action="<?php echo cp_url('cp-manage/'); ?>" method="post">
      <input type="hidden" name="action" value="saveEmailTemplate">
      <input type="hidden" name="id" value="<?php echo $id; ?>">
      <?php
      cp_field('subject', 'Subject', email_text($id . '_subject', $template['subject']), array('id' => "mail-$id-subject", 'maxlength' => '200'));
      email_area("mail-$id-body", 'body', 'Text', email_text($id . '_body', $template['body']), 'Plain text or HTML. These are filled in: {' . implode('}, {', array_keys($template['values'])) . '}.', 9);
      email_buttons();
      ?>
    </form>
  </details>
<?php } ?>
<p><a href="<?php echo cp_url('cp-manage/?action=updateConfig'); ?>">Back to settings</a></p>
<?php page_end();
