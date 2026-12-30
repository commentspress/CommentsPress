<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$contactForms = getContactForms($adminClientId);
page_start('Messages', 'contactForms');
if (!count($contactForms)) { ?>
  <p>No messages yet. What visitors send through your contact form shows up here.</p>
<?php }
foreach ($contactForms as $row) { ?>
  <div class="card">
    <p class="meta"><strong><?php echo cp_e($row['email']); ?></strong>, <?php echo cp_date($row['created_at']); ?></p>
    <h2><?php echo cp_e($row['subject']); ?></h2>
    <p class="said"><?php echo cp_e($row['message']); ?></p>
    <details>
      <summary>Reply</summary>
      <form action="<?php echo cp_url('admin/'); ?>" method="post">
        <input type="hidden" name="action" value="replyContact">
        <input type="hidden" name="email" value="<?php echo cp_e($row['email']); ?>">
        <input type="hidden" name="subject" value="<?php echo cp_e($row['subject']); ?>">
        <div class="form-block">
          <label for="reply-<?php echo (int) $row['id']; ?>">Your reply</label>
          <textarea id="reply-<?php echo (int) $row['id']; ?>" name="message" required aria-describedby="reply-<?php echo (int) $row['id']; ?>-hint"></textarea>
          <p class="hint" id="reply-<?php echo (int) $row['id']; ?>-hint">Sent by email when email is on, and kept under Chats.</p>
        </div>
        <button type="submit" class="btn">Send reply</button>
      </form>
    </details>
  </div>
<?php }
page_end();
