<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/app.php';
require_once __DIR__ . '/lib/admissions.php';
header('Cache-Control: no-store');
$order = ticket_receipt_order((string)($_GET['n'] ?? ''));
if (!$order) { http_response_code(404); exit; }
$code = ticket_code($order['number']);
$holder = $order['holder'] ?: (string)$order['buyer'];
$format = (string)($_GET['save'] ?? '');
$apple = (bool)config('wallet_apple');
$google = config('wallet_google_issuer') && config('wallet_google_service_account');
if ($format !== '') {
    if (!$order['paid_at']) { http_response_code(404); exit; }
    if ($order['refunded_at'] && $format !== 'pdf') { http_response_code(410); exit; }
    require_once __DIR__ . '/lib/ticket-exports.php';
    if ($format === 'pdf') {
        $body = archived_ticket_pdf($order, $code);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $code . '.pdf"');
    } elseif ($format === 'apple' && $apple) {
        $body = ticket_apple_wallet($order['title'], $code, $holder);
        header('Content-Type: application/vnd.apple.pkpass');
        header('Content-Disposition: attachment; filename="' . $code . '.pkpass"');
    } elseif ($format === 'google' && $google) {
        redirect(ticket_google_wallet($order['title'], $code, $holder));
    } else { http_response_code(404); exit; }
    echo $body;
    exit;
}
$download = '/ticket-receipt.php?n=' . rawurlencode($order['number']) . '&save=';
public_head(t('Order confirmation'), 'minisite');
?>
<section class="admission">
  <?php if ($order['paid_at'] && !$order['refunded_at']): ?><img class="admission-qr" width="240" height="240" alt="<?= te('Ticket QR code') ?>" src="data:image/svg+xml;base64,<?= base64_encode(qr_svg($code)) ?>"><?php endif; ?>
  <p class="admission-code"><?= e($code) ?></p>
  <h1><?= e($order['title']) ?></h1>
  <?php if ($holder): ?><p><?= te('Ticket holder') ?> · <?= e($holder) ?></p><?php endif; ?>
  <p><?= $order['refunded_at'] ? te('Refunded ticket') : ($order['paid_at'] ? te('Ticket purchase confirmed') : te('Waiting for PayPal confirmation')) ?></p>
  <?php if ($order['paid_at']): ?>
    <div class="admission-actions">
      <a class="btn" href="<?= e($download) ?>pdf"><?= te('Save as PDF') ?></a>
      <?php if ($apple && !$order['refunded_at']): ?><a class="btn" href="<?= e($download) ?>apple"><?= te('Add to Apple Wallet') ?></a><?php endif; ?>
      <?php if ($google && !$order['refunded_at']): ?><a class="btn" href="<?= e($download) ?>google"><?= te('Add to Google Wallet') ?></a><?php endif; ?>
    </div>
  <?php endif; ?>
  <?php if (!$order['paid_at']): ?><p><?= te('We will email your confirmation once PayPal confirms payment.') ?></p>
    <a class="btn" href="/ticket-receipt.php?n=<?= e($order['number']) ?>"><?= te('Check payment status') ?></a>
  <?php endif; ?>
</section>
<?php public_foot(true);
