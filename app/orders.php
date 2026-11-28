<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/app.php';
require_once __DIR__ . '/../lib/admissions.php';
$user = require_user();
$uid = (int)$user['id'];
$linkId = max(0, int_param('link'));
$campaignId = max(0, int_param('campaign'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (isset($_POST['resend'])) {
        require_once __DIR__ . '/../lib/ticket-mail.php';
        $role = post('resend');
        $order = ticket_receipt_order(post('number'));
        if (!in_array($role, ['buyer', 'seller'], true) || !$order || (int)$order['user_id'] !== $uid || !$order['paid_at']) {
            http_response_code(404);
            exit;
        }
        $sent = send_ticket_confirmation($order, ticket_code($order['number']), $role);
        if ($sent) q("UPDATE ticket_orders SET {$role}_sent = 1 WHERE number = ?", [$order['number']]);
        $type = $sent ? 'ok' : 'err';
        $message = $sent ? t('Email accepted for sending.') : t('Email could not be sent.');
    } else {
        [$type, $message] = check_in_ticket($uid, post('ticket'), $linkId, $campaignId);
    }
    flash($message, $type);
    redirect('/app/orders.php?' . http_build_query(array_filter(['link' => $linkId, 'campaign' => $campaignId])));
}
$links = q('SELECT id,title,code FROM links WHERE user_id = ? ORDER BY title,code', [$uid])->fetchAll();
$campaigns = user_campaigns($user);
$where = 'o.user_id = ? AND o.paid_at IS NOT NULL';
$params = [$uid];
if ($linkId) { $where .= ' AND l.id = ?'; $params[] = $linkId; }
if ($campaignId) { $where .= ' AND c.id = ?'; $params[] = $campaignId; }
$orders = q("SELECT o.*, d.holder, a.code, a.checked_in_at, l.id AS source_id, a.source_code,
                    l.title AS source_title, c.name AS campaign_name FROM ticket_orders o
             LEFT JOIN ticket_admissions a ON a.order_number = o.number
             LEFT JOIN ticket_sale_details d ON d.order_number = o.number
             LEFT JOIN links l ON l.id = a.link_id AND l.user_id = o.user_id
             LEFT JOIN campaigns c ON c.id = l.campaign_id AND c.user_id = o.user_id
             WHERE $where ORDER BY o.paid_at DESC,o.number", $params);
page_head(t('Orders'), 'orders');
?>
<h1><?= te('Orders') ?></h1>
<form method="get" class="form-grid">
  <label><?= te('QR code') ?><select name="link"><option value=""><?= te('All codes') ?></option>
    <?php foreach ($links as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $linkId === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['title'] . ' · ' . $l['code']) ?></option><?php endforeach; ?></select></label>
  <label><?= te('Campaign') ?><select name="campaign"><option value=""><?= te('All campaigns') ?></option>
    <?php foreach ($campaigns as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $campaignId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
  <button class="button small ghost"><?= te('Filter') ?></button>
</form>
<section class="block">
  <button type="button" class="button" id="scan-tickets" aria-expanded="false" aria-controls="ticket-camera"><?= te('Scan Tickets') ?></button>
  <div id="ticket-camera" hidden>
    <video muted playsinline style="width:100%;max-width:28rem"></video>
    <button type="button" class="button small ghost" id="stop-camera"><?= te('Close') ?></button>
  </div>
  <p id="camera-message" role="status" data-found="<?= te('Ticket scanned. Confirm check-in below.') ?>" data-error="<?= te('Camera unavailable. Enter the ticket number below.') ?>"></p>
  <form method="post" id="ticket-entry"><?= csrf_field() ?>
    <label><?= te('Ticket number') ?> <input name="ticket" required maxlength="40" placeholder="TKT-7K4M-P9RX" autocomplete="off"></label>
    <button class="button small ghost"><?= te('Confirm check-in') ?></button>
  </form>
</section>
<?php if ($order = $orders->fetch()): ?>
<div class="table-wrap"><table class="data">
  <thead><tr><?php foreach (['Order number','Ticket','Source QR code','Campaign','Buyer','Price (EUR)','Paid','Check-in'] as $heading): ?><th><?= te($heading) ?></th><?php endforeach; ?></tr></thead>
  <tbody><?php do { $code = $order['code'] ?? ticket_code($order['number']); ?><tr>
    <td><a href="/ticket-receipt.php?n=<?= e($order['number']) ?>"><?= e($code) ?></a></td><td><?= e($order['title']) ?><?php if ($order['holder']): ?><br><?= te('Ticket holder') ?> · <?= e($order['holder']) ?><?php endif; ?></td>
    <td><?php if ($order['source_id']): ?><a href="/app/code.php?id=<?= (int)$order['source_id'] ?>"><?= e($order['source_title'] . ' · ' . $order['source_code']) ?></a><?php else: ?><?= e($order['source_code'] ?? t('Unknown')) ?><?php endif; ?></td>
    <td><?= e($order['campaign_name'] ?? '—') ?></td><td><?= e($order['buyer']) ?>
      <details><summary><?= te('Confirmation emails') ?></summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="number" value="<?= e($order['number']) ?>">
          <?php foreach (['buyer' => $order['buyer'], 'seller' => $user['email']] as $role => $address): ?>
            <p><?= e($address) ?> · <?= $order[$role . '_sent'] ? te('Accepted for sending') : te('No successful send recorded') ?><br>
            <button class="button small ghost" name="resend" value="<?= $role ?>"><?= $role === 'buyer' ? te('Resend buyer ticket') : te('Resend seller notice') ?></button></p>
          <?php endforeach; ?>
        </form>
      </details></td><td><?= e($order['price']) ?></td><td><?= e($order['paid_at']) ?></td>
    <td><?php if ($order['checked_in_at']): ?><?= te('Checked in') ?> · <?= e($order['checked_in_at']) ?>
    <?php else: ?><form method="post"><?= csrf_field() ?><button class="button small ghost" name="ticket" value="<?= e($code) ?>"><?= te('Check in') ?></button></form><?php endif; ?></td>
  </tr><?php } while ($order = $orders->fetch()); ?></tbody>
</table></div>
<?php else: ?><p><?= te('No paid ticket orders yet.') ?></p><?php endif; ?>
<script src="/app/assets/ticket-scan.js" defer></script>
<?php page_foot();
