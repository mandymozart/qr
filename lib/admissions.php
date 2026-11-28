<?php
declare(strict_types=1);

function ticket_receipt_order(string $number): array|false
{
    return q('SELECT o.*, d.holder,d.service_date,d.profile,d.invoice_to,i.id AS invoice_id,r.recorded_at AS refunded_at
        FROM ticket_orders o LEFT JOIN ticket_sale_details d ON d.order_number=o.number
        LEFT JOIN ticket_refunds r ON r.order_number=o.number
        LEFT JOIN ticket_invoices i ON i.order_number=o.number WHERE o.number = ?', [$number])->fetch();
}

function ticket_code(string $number, ?int $linkId = null): string
{
    $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $existing = q('SELECT code FROM ticket_admissions WHERE order_number = ?', [$number])->fetchColumn();
        if ($existing !== false) return $existing;
        $suffix = '';
        for ($i = 0; $i < 8; $i++) $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $code = 'TKT-' . substr($suffix, 0, 4) . '-' . substr($suffix, 4);
        try {
            q('INSERT INTO ticket_admissions (order_number, code, link_id, source_code)
               VALUES (?, ?, ?, (SELECT code FROM links WHERE id = ?))', [$number, $code, $linkId, $linkId]);
            return $code;
        } catch (PDOException $e) {
            if (!in_array((int)($e->errorInfo[1] ?? 0), [19, 1062], true)) throw $e;
            // Another request assigned this order, or the random code collided.
        }
    }
    throw new RuntimeException('Unable to assign ticket code');
}

function check_in_ticket(int $seller, string $input, int $linkId = 0, int $campaignId = 0): array
{
    $key = strtoupper(str_replace(['-', ' '], '', trim($input)));
    if (preg_match('/^(?:TKT)?([2-9A-HJKMNP-Z]{4})([2-9A-HJKMNP-Z]{4})$/D', $key, $parts)) {
        $key = 'TKT-' . $parts[1] . '-' . $parts[2];
        $condition = 'a.code = ?';
    } elseif (preg_match('/^[0-9A-F]{32}$/D', $key)) {
        $key = strtolower($key);
        $condition = 'o.number = ?';
    } else {
        return ['err', t('No paid ticket found.')];
    }
    $order = q("SELECT o.number, o.title, o.buyer, d.holder, a.code FROM ticket_orders o
        LEFT JOIN ticket_sale_details d ON d.order_number = o.number
        LEFT JOIN ticket_admissions a ON a.order_number = o.number
        LEFT JOIN links l ON l.id = a.link_id AND l.user_id = o.user_id
        WHERE o.user_id = ? AND o.paid_at IS NOT NULL AND $condition
          AND (? = '0' OR l.id = ?) AND (? = '0' OR l.campaign_id = ?)",
        [$seller, $key, $linkId, $linkId, $campaignId, $campaignId])->fetch();
    if (!$order) return ['err', t('No paid ticket found.')];
    $code = $order['code'] ?? ticket_code($order['number']);
    db()->beginTransaction();
    // Both admission and refund take the same order lock before checking its state.
    q('UPDATE ticket_orders SET number = number WHERE number = ?', [$order['number']]);
    if (q('SELECT 1 FROM ticket_refunds WHERE order_number = ?', [$order['number']])->fetchColumn()) {
        db()->rollBack();
        return ['err', t('Refunded ticket') . ' · ' . $code];
    }
    $changed = q('UPDATE ticket_admissions SET checked_in_at = NOW() WHERE order_number = ? AND checked_in_at IS NULL',
        [$order['number']])->rowCount();
    db()->commit();
    if ($changed) return ['ok', t('Checked in') . ' · ' . $code . ' · ' . ($order['holder'] ?: $order['buyer']) . ' · ' . $order['title'],
        ['code'=>$code, 'event'=>$order['title'], 'holder'=>$order['holder'] ?: '', 'buyer'=>$order['buyer']]];
    $time = q('SELECT checked_in_at FROM ticket_admissions WHERE order_number = ?', [$order['number']])->fetchColumn();
    return ['err', t('Already checked in') . ' · ' . $time . ' · ' . $code];
}

function record_ticket_refund(int $seller, string $number): bool
{
    db()->beginTransaction();
    q('UPDATE ticket_orders SET number = number WHERE number = ? AND user_id = ?', [$number, $seller]);
    $saved = q('INSERT INTO ticket_refunds (order_number)
        SELECT number FROM ticket_orders WHERE number = ? AND user_id = ? AND paid_at IS NOT NULL
        AND NOT EXISTS (SELECT 1 FROM ticket_refunds WHERE order_number = ?)', [$number, $seller, $number])->rowCount();
    db()->commit();
    return $saved === 1;
}
