<?php
declare(strict_types=1);

function send_ticket_confirmation(array $order, string $code, string $role): bool
{
    $number = $order['number'];
    $address = $role === 'buyer' ? $order['buyer'] :
        q('SELECT email FROM users WHERE id = ?', [$order['user_id']])->fetchColumn();
    $subject = ($role === 'buyer' ? t('Ticket purchase confirmed') : t('Ticket sold')) . ' · ' . $code;
    $body = $subject . "\n" . $order['title'] . "\n" . $order['price'] . ' EUR';
    $attachment = null;
    try {
        if ($role === 'buyer') {
            require_once __DIR__ . '/ticket-exports.php';
            $attachment = ['filename' => $code . '.pdf', 'content' => archived_ticket_pdf($order, $code)];
            $body .= "\n\n" . t('Your ticket PDF is attached. Open your confirmation page to view or download it again.')
                . "\n" . base_url() . '/ticket-receipt.php?n=' . $number;
        } else {
            $body .= "\n\n" . t('Orders') . "\n" . base_url() . '/app/orders.php';
        }
        return send_mail($address, $subject, $body, $attachment) === null;
    } catch (Throwable $error) {
        error_log('Ticket confirmation failed: ' . $error->getMessage());
        return false;
    }
}
