<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/app.php';
require_once __DIR__ . '/lib/admissions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$raw = file_get_contents('php://input', false, null, 0, 65537);
if (!$raw || strlen($raw) > 65536 || post('payment_status') !== 'Completed') exit;
$number = post('invoice');
if (!preg_match('/^[a-f0-9]{32}$/D', $number)) exit;
$order = q('SELECT * FROM ticket_orders WHERE number = ?', [$number])->fetch();
if (!$order) exit;
$host = config('paypal_sandbox') ? 'ipnpb.sandbox.paypal.com' : 'ipnpb.paypal.com';
$ch = curl_init('https://' . $host . '/cgi-bin/webscr');
curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => 'cmd=_notify-validate&' . $raw,
    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'qr-ticket-ipn',
]);
$verified = curl_exec($ch);
if ($verified === false || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) { http_response_code(503); exit; }
if (trim($verified) !== 'VERIFIED' || post('txn_type') !== 'web_accept' ||
    post('mc_currency') !== 'EUR' || post('mc_gross') !== $order['price'] ||
    strcasecmp(post('receiver_email'), $order['recipient']) !== 0 ||
    !filter_var(post('payer_email'), FILTER_VALIDATE_EMAIL) || post('txn_id') === '') exit;

db()->beginTransaction();
$newPayment = q('UPDATE ticket_orders SET txn = ?, buyer = ?, paid_at = NOW() WHERE number = ? AND txn IS NULL',
    [post('txn_id'), post('payer_email'), $number])->rowCount();
if ($newPayment) {
    q('INSERT INTO ticket_invoices (order_number) SELECT order_number FROM ticket_sale_details
        WHERE order_number = ? AND invoice_to IS NOT NULL', [$number]);
}
db()->commit();
$code = ticket_code($number);
foreach (['buyer', 'seller'] as $role) {
    $flag = $role . '_sent';
    db()->beginTransaction();
    // The conditional update serializes repeated notifications for this recipient.
    $claimed = q("UPDATE ticket_orders SET $flag = 1 WHERE number = ? AND txn = ? AND $flag = 0",
        [$number, post('txn_id')])->rowCount();
    if ($claimed) {
        $address = $role === 'buyer' ? post('payer_email') :
            q('SELECT email FROM users WHERE id = ?', [$order['user_id']])->fetchColumn();
        $subject = ($role === 'buyer' ? t('Ticket purchase confirmed') : t('Ticket sold')) . ' · ' . $code;
        $body = $subject . "\n" . $order['title'] . "\n" . $order['price'] . ' EUR';
        $attachment = null;
        try {
            if ($role === 'buyer') {
                require_once __DIR__ . '/lib/ticket-exports.php';
                $attachment = ['filename' => $code . '.pdf', 'content' => archived_ticket_pdf(ticket_receipt_order($number), $code)];
                $body .= "\n\n" . t('Your ticket PDF is attached. Open your confirmation page to view or download it again.')
                    . "\n" . base_url() . '/ticket-receipt.php?n=' . $number;
            } else {
                $body .= "\n\n" . t('Orders') . "\n" . base_url() . '/app/orders.php';
            }
            $sent = send_mail($address, $subject, $body, $attachment) === null;
        } catch (Throwable $error) {
            error_log('Ticket confirmation failed: ' . $error->getMessage());
            $sent = false;
        }
        if (!$sent) {
            db()->rollBack();
            http_response_code(503);
            continue;
        }
    }
    db()->commit();
}
