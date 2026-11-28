<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/app.php';
header('Cache-Control: no-store');
$order = q('SELECT number,title,paid_at FROM ticket_orders WHERE number = ?', [(string)($_GET['n'] ?? '')])->fetch();
if (!$order) { http_response_code(404); exit; }
public_head(t('Order confirmation'));
?>
<section class="hero">
  <h1><?= $order['paid_at'] ? te('Ticket purchase confirmed') : te('Waiting for PayPal confirmation') ?></h1>
  <p><?= e($order['title']) ?> · <?= te('Order number') ?> <strong><?= e($order['number']) ?></strong></p>
  <?php if (!$order['paid_at']): ?><p><?= te('We will email your confirmation once PayPal confirms payment.') ?></p><?php endif; ?>
</section>
<?php public_foot();
