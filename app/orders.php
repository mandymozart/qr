<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/app.php';
$user = require_user();
$orders = q('SELECT number,title,price,buyer,paid_at FROM ticket_orders WHERE user_id = ? AND paid_at IS NOT NULL ORDER BY paid_at DESC, number', [$user['id']]);
page_head(t('Orders'), 'orders');
?>
<h1><?= te('Orders') ?></h1>
<?php if ($order = $orders->fetch()): ?>
<div class="table-wrap"><table>
  <thead><tr><?php foreach (['Order number','Ticket','Buyer','Price (EUR)','Paid'] as $heading): ?><th><?= te($heading) ?></th><?php endforeach; ?></tr></thead>
  <tbody><?php do { ?><tr><?php foreach ($order as $value): ?><td><?= e($value) ?></td><?php endforeach; ?></tr><?php } while ($order = $orders->fetch()); ?></tbody>
</table></div>
<?php else: ?><p><?= te('No paid ticket orders yet.') ?></p><?php endif; ?>
<?php page_foot();
