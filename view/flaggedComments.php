<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
page_start('Flagged comments', 'flagged');
if (!count($flaggedComments)) { ?>
  <p>Readers have not flagged anything.</p>
<?php }
foreach ($flaggedComments as $row) {
    $reviewed = (int) $row['approved'] === 1 ? 'Approved' : 'Rejected';
    $state = $row['approved'] === null || $row['approved'] === '' ? 'Not reviewed' : $reviewed; ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="moderateComment">
    <input type="hidden" name="from" value="flagged">
    <input type="hidden" name="id" value="<?php echo cp_e($row['id']); ?>">
    <p class="meta">Flagged as <strong><?php echo cp_e($row['type']); ?></strong> on <strong><?php echo cp_e($row['slug']); ?></strong>, <?php echo cp_date($row['flaggedAt']); ?> <span class="pill"><?php echo $state; ?></span></p>
    <p class="said"><?php echo cp_e($row['commentText']); ?></p>
    <?php if (!empty($row['flagMessage'])) { ?>
      <p class="said quote"><?php echo cp_e($row['flagMessage']); ?></p>
    <?php } ?>
    <div class="actions">
      <button type="submit" name="approve" value="1" class="btn">Approve</button>
      <button type="submit" name="reject" value="1" class="btn plain">Reject</button>
      <button type="submit" name="delete" value="1" class="btn danger">Delete</button>
    </div>
  </form>
<?php }
page_end();
