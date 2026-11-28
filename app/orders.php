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
    if (post('action') === 'legacy-source') {
        $numbers = array_unique((array)($_POST['legacy'] ?? []));
        $title = post('source_title');
        if (!$numbers || count($numbers) > 50 || !$title || mb_strlen($title) > 160) {
            flash(t('Choose tickets and enter a QR name.'), 'err');
            redirect('/app/orders.php');
        }
        sort($numbers, SORT_STRING);
        db()->beginTransaction();
        $short = unique_code();
        q("INSERT INTO links (user_id,code,title,target_url) VALUES (?,?,?,'')", [$uid,$short,$title]);
        $newLink = (int)db()->lastInsertId();
        foreach ($numbers as $number) {
            if (!is_string($number) || !q('SELECT 1 FROM ticket_orders WHERE number=? AND user_id=? AND paid_at IS NOT NULL', [$number,$uid])->fetchColumn()) {
                db()->rollBack(); http_response_code(404); exit;
            }
            ticket_code($number);
            if (q('UPDATE ticket_admissions SET link_id=?, source_code=? WHERE order_number=? AND link_id IS NULL AND source_code IS NULL',
                [$newLink,$short,$number])->rowCount() !== 1) {
                db()->rollBack(); flash(t('A selected ticket already has a source QR.'), 'err'); redirect('/app/orders.php');
            }
        }
        step_save($newLink, ['type'=>'page','title'=>$title,'intro'=>'','config'=>['links'=>[]],'required'=>0,'active'=>1]);
        db()->commit();
        redirect('/app/orders.php?link=' . $newLink);
    } elseif (post('action') === 'refund') {
        $saved = post('refunded_in_paypal') === '1' && record_ticket_refund($uid, post('number'));
        $type = $saved ? 'ok' : 'err';
        $message = $saved ? t('Refund recorded. This ticket is void.') : t('Refund could not be recorded.');
    } elseif (isset($_POST['resend'])) {
        require_once __DIR__ . '/../lib/ticket-mail.php';
        $role = post('resend');
        $order = ticket_receipt_order(post('number'));
        if (!in_array($role, ['buyer', 'seller'], true) || !$order || (int)$order['user_id'] !== $uid || !$order['paid_at'] || $order['refunded_at']) {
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
$orders = q("SELECT o.*, r.recorded_at AS refunded_at,d.holder, a.code, a.checked_in_at, l.id AS source_id, a.source_code,
                    l.title AS source_title, c.name AS campaign_name FROM ticket_orders o
             LEFT JOIN ticket_admissions a ON a.order_number = o.number
             LEFT JOIN ticket_refunds r ON r.order_number = o.number
             LEFT JOIN ticket_sale_details d ON d.order_number = o.number
             LEFT JOIN links l ON l.id = a.link_id AND l.user_id = o.user_id
             LEFT JOIN campaigns c ON c.id = l.campaign_id AND c.user_id = o.user_id
             WHERE $where ORDER BY o.paid_at DESC,o.number", $params);
page_head(t('Orders'), 'orders');
$unassigned = [];
?>
<div class="page-head"><h1><?= te('Orders') ?></h1>
  <a class="button" href="/app/ticket-scan.php?<?= e(http_build_query(array_filter(['link'=>$linkId, 'campaign'=>$campaignId]))) ?>"><?= te('Check-in') ?></a>
</div>
<section class="orders-grid">
<form method="get" class="orders-filters">
  <div class="field"><label for="order-query"><?= te('Name or ticket number') ?></label>
    <input type="search" id="order-query" name="q" maxlength="160" value="<?= e((string)($_GET['q'] ?? '')) ?>" autocomplete="off"></div>
  <div class="field"><label for="orders-link"><?= te('QR code') ?></label><select id="orders-link" name="link"><option value=""><?= te('All codes') ?></option>
    <?php foreach ($links as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $linkId === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['title'] . ' · ' . $l['code']) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="orders-campaign"><?= te('Campaign') ?></label><select id="orders-campaign" name="campaign"><option value=""><?= te('All campaigns') ?></option>
    <?php foreach ($campaigns as $c): ?><option value="<?= (int)$c['id'] ?>"<?= $campaignId === (int)$c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <button class="button small ghost"><?= te('Filter') ?></button>
</form>
<?php if ($order = $orders->fetch()): ?>
<div class="table-wrap"><table class="data">
  <thead><tr><?php foreach (['Order number','Ticket','Source QR code','Campaign','Buyer','Price (EUR)','Paid','Check-in'] as $heading): ?><th><?= te($heading) ?></th><?php endforeach; ?></tr></thead>
  <tbody><?php do { $code = $order['code'] ?? ticket_code($order['number']);
    if (!$order['source_code'] && !$order['source_id']) $unassigned[$order['number']] = $code . ' · ' . $order['title'];
    ?><tr data-search="<?= e(implode(' ', [$code,$order['number'],$order['holder'],$order['buyer'],$order['title']])) ?>">
    <td><a href="/ticket-receipt.php?n=<?= e($order['number']) ?>"><?= e($code) ?></a></td><td><?= e($order['title']) ?><?php if ($order['holder']): ?><br><?= te('Ticket holder') ?> · <?= e($order['holder']) ?><?php endif; ?></td>
    <td><?php if ($order['source_id']): ?><a href="/app/code.php?id=<?= (int)$order['source_id'] ?>"><?= e($order['source_title'] . ' · ' . $order['source_code']) ?></a><?php else: ?><?= e($order['source_code'] ?? t('Unknown')) ?><?php endif; ?></td>
    <td><?= e($order['campaign_name'] ?? '—') ?></td><td><?= e($order['buyer']) ?>
      <?php if (!$order['refunded_at']): ?><details><summary><?= te('Confirmation emails') ?></summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="number" value="<?= e($order['number']) ?>">
          <?php foreach (['buyer' => $order['buyer'], 'seller' => $user['email']] as $role => $address): ?>
            <p><?= e($address) ?> · <?= $order[$role . '_sent'] ? te('Accepted for sending') : te('No successful send recorded') ?><br>
            <button class="button small ghost" name="resend" value="<?= $role ?>"><?= $role === 'buyer' ? te('Resend buyer ticket') : te('Resend seller notice') ?></button></p>
          <?php endforeach; ?>
        </form>
      </details><?php endif; ?></td><td><?= e($order['price']) ?></td><td><?= e($order['paid_at']) ?>
      <?php if ($order['refunded_at']): ?><p><?= te('Refunded') ?> · <?= e($order['refunded_at']) ?></p>
      <?php else: ?><button type="button" class="button small ghost" data-refund-number="<?= e($order['number']) ?>" data-code="<?= e($code) ?>" data-txn="<?= e($order['txn']) ?>" data-amount="<?= e($order['price']) ?> EUR"><?= te('Refund') ?></button><?php endif; ?></td>
    <td><?php if ($order['refunded_at']): ?><?= te('Refunded ticket') ?><?php if ($order['checked_in_at']): ?><br><?= te('Checked in') ?> · <?= e($order['checked_in_at']) ?><?php endif; ?>
    <?php elseif ($order['checked_in_at']): ?><?= te('Checked in') ?> · <?= e($order['checked_in_at']) ?>
    <?php else: ?><form method="post"><?= csrf_field() ?><button class="button small ghost" name="ticket" value="<?= e($code) ?>"><?= te('Check in') ?></button></form><?php endif; ?></td>
  </tr><?php } while ($order = $orders->fetch()); ?></tbody>
</table></div>
<p id="no-order-match" role="status" hidden><?= te('No matching tickets.') ?></p>
<?php else: ?><p><?= te('No paid ticket orders yet.') ?></p><?php endif; ?>
</section>
<?php if ($unassigned): ?><details class="block"><summary><?= te('Assign a source QR to older tickets') ?></summary>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="legacy-source">
    <div class="field"><label for="source-title"><?= te('New QR code name') ?></label><input id="source-title" name="source_title" maxlength="160" required></div>
    <?php foreach ($unassigned as $number=>$description): ?><div><label><input type="checkbox" name="legacy[]" value="<?= e($number) ?>"> <?= e($description) ?></label></div><?php endforeach; ?>
    <button class="button small"><?= te('Create and assign QR code') ?></button>
  </form>
</details><?php endif; ?>
<dialog id="refund-dialog" aria-labelledby="refund-title" style="max-width:min(30rem,90vw)">
  <h2 id="refund-title"><?= te('Refund') ?> <span id="refund-code"></span></h2>
  <p><?= te('Open PayPal Activity in the receiving account, select this transaction and choose Issue a refund.') ?></p>
  <p>PayPal · <strong id="refund-txn"></strong> · <span id="refund-amount"></span></p>
  <p><a class="button ghost" href="https://www.paypal.com/myaccount/activities/" target="_blank" rel="noopener noreferrer"><?= te('Open PayPal Activity') ?> ↗</a></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="refund"><input type="hidden" name="number">
    <label><input required type="checkbox" name="refunded_in_paypal" value="1"> <?= te('I issued the full refund in PayPal. Void this ticket for check-in.') ?></label>
    <p><button class="button"><?= te('Mark as refunded') ?></button> <button type="button" id="refund-cancel" class="button ghost"><?= te('Cancel') ?></button></p>
  </form>
</dialog>
<script>
const orderQuery = document.getElementById('order-query');
const normalizeOrder = text => text.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
const orderRows = Array.from(document.querySelectorAll('tr[data-search]'), row => [row, normalizeOrder(row.dataset.search)]);
function searchOrders() {
  const query = normalizeOrder(orderQuery.value);
  let matches = 0;
  for (const [row, text] of orderRows) {
    row.hidden = !text.includes(query);
    if (!row.hidden) matches++;
  }
  const empty = document.getElementById('no-order-match');
  if (empty) empty.hidden = matches !== 0;
}
orderQuery.addEventListener('input', searchOrders);
searchOrders();
const refundDialog = document.getElementById('refund-dialog');
document.querySelectorAll('[data-refund-number]').forEach(button => button.addEventListener('click', () => {
  refundDialog.querySelector('form').reset();
  refundDialog.querySelector('[name=number]').value = button.dataset.refundNumber;
  for (const key of ['code','txn','amount']) document.getElementById('refund-' + key).textContent = button.dataset[key];
  refundDialog.showModal();
}));
document.getElementById('refund-cancel').addEventListener('click', () => refundDialog.close());
</script>
<?php page_foot();
