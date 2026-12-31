<?php
if (!defined('APP_INIT')) {
    require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/../common/page.php';
$rows = getPages($adminClientId);
page_start('Pages', 'managePages');
?>
<p>A page is added by itself when it gets its first comment. Add one here to lock it before that.</p>
<form class="card inline" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
  <input type="hidden" name="action" value="addPage">
  <?php cp_field('slug', 'New page', '', array('required' => true, 'placeholder' => 'my-article', 'id' => 'new-page')); cp_check('lockedComments', 'Lock comments', false); ?>
  <button type="submit" class="btn">Add page</button>
</form>
<?php foreach ($rows as $i => $row) {
    $locked = (int) (isset($row['lockedComments']) ? $row['lockedComments'] : 0) === 1; ?>
  <form class="card" action="<?php echo cp_url('cp-manage/'); ?>" method="post">
    <input type="hidden" name="action" value="deleteUpdatePage">
    <input type="hidden" name="id" value="<?php echo cp_e($row['id']); ?>">
    <p class="meta"><?php echo (int) $row['TotalComments']; ?> comment<?php echo (int) $row['TotalComments'] === 1 ? '' : 's'; ?>, added <?php echo cp_date($row['created_at']); ?>
      <?php echo !empty($row['deleted_at']) ? '<span class="pill">Deleted ' . cp_date($row['deleted_at']) . '</span>' : ''; ?></p>
    <div class="inline">
      <?php cp_field('slug', 'Page', $row['slug'], array('required' => true, 'id' => 'page-' . $i)); cp_check('lockedComments', 'Lock comments', $locked); ?>
      <div class="actions">
        <button type="submit" name="update" value="1" class="btn plain"><?php echo !empty($row['deleted_at']) ? 'Restore' : 'Save'; ?></button>
        <?php if (empty($row['deleted_at'])) { ?><button type="submit" name="delete" value="1" class="btn danger">Delete</button><?php } ?>
      </div>
    </div>
  </form>
<?php }
page_end();
