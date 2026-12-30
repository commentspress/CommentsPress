<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$reviewArray = getUnapprovedReviews($adminClientId);
page_start('Comments to review', 'moderate');
if (!count($reviewArray)) { ?>
  <p>Nothing is waiting. New comments show up here until someone approves them.</p>
<?php }
foreach ($reviewArray as $review) {
    $rejected = $review['approved'] !== null && $review['approved'] !== ''; ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="moderateComment">
    <input type="hidden" name="id" value="<?php echo cp_e($review['id']); ?>">
    <p class="meta"><strong><?php echo cp_e($review['displayName'] !== null ? $review['displayName'] : 'Deleted account'); ?></strong><?php echo $review['guestEmail'] !== null ? ' (guest, ' . cp_e($review['guestEmail']) . ')' : ''; ?> on <strong><?php echo cp_e($review['slug']); ?></strong>, <?php echo cp_date($review['created_at']); ?>
      <?php echo $rejected ? '<span class="pill">Rejected</span>' : ''; ?></p>
    <?php if ((string) $review['parentText'] !== '') { ?>
      <p class="said quote"><?php echo cp_e($review['parentText']); ?></p>
    <?php } ?>
    <p class="said"><?php echo cp_e($review['commentText']); ?></p>
    <div class="actions">
      <button type="submit" name="approve" value="1" class="btn">Approve</button>
      <?php if (!$rejected) { ?><button type="submit" name="reject" value="1" class="btn plain">Reject</button><?php } ?>
      <button type="submit" name="delete" value="1" class="btn danger">Delete</button>
    </div>
  </form>
<?php }
page_end();
