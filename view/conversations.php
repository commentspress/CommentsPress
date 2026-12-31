<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
page_start('Chats', 'conversations');
if (!count($threadList)) { ?>
  <p>No chats yet. They start when a visitor writes in the chat widget, or when you reply to a message.</p>
<?php }
if ($activeThreadId) { ?>
  <div class="card" id="chat">
    <?php foreach ($threadMessages as $m) { ?>
      <p class="meta"><strong><?php echo !empty($m['userId']) ? 'You or another moderator' : 'Visitor or bot'; ?></strong>, <?php echo cp_date($m['created_at']); ?></p>
      <p class="said"><?php echo cp_e($m['message']); ?></p>
    <?php } ?>
    <form action="<?php echo cp_url('cp-manage/'); ?>" method="post">
      <input type="hidden" name="action" value="replyThread">
      <input type="hidden" name="threadId" value="<?php echo cp_e($activeThreadId); ?>">
      <div class="form-block">
        <label for="chat-reply">Your reply</label>
        <textarea id="chat-reply" name="message" required></textarea>
      </div>
      <button type="submit" class="btn">Send reply</button>
    </form>
  </div>
<?php }
foreach ($threadList as $t) { ?>
  <div class="card">
    <p class="meta"><strong><?php echo cp_e(!empty($t['email']) ? $t['email'] : 'Visitor'); ?></strong>, <?php echo cp_date($t['created_at']); ?>, <?php echo (int) $t['messageCount']; ?> message<?php echo (int) $t['messageCount'] === 1 ? '' : 's'; ?></p>
    <?php if ($t['id'] === $activeThreadId) { ?>
      <p>Open above</p>
    <?php } else { ?>
      <a class="btn plain" href="<?php echo cp_url('cp-manage/?action=conversations&threadId=' . urlencode($t['id'])); ?>">Open chat</a>
    <?php } ?>
  </div>
<?php }
page_end();
