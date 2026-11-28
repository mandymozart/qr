<?php
declare(strict_types=1);

function archived_ticket_pdf(array $order, string $code): string
{
    if (empty($order['paid_at']) || !preg_match('/^[a-f0-9]{32}$/D', $order['number'])) {
        throw new RuntimeException('A paid order is required');
    }
    $dir = config('ticket_archive_dir', __DIR__ . '/content/tickets') . '/' . substr($order['number'], 0, 2);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Ticket storage unavailable');
    $path = $dir . '/' . $order['number'] . '.pdf';
    $lock = fopen($path . '.lock', 'c');
    if (!$lock) throw new RuntimeException('Ticket storage unavailable');
    $temp = null;
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Unable to lock ticket file');
        if (is_file($path)) {
            $bytes = file_get_contents($path);
            if ($bytes === false || !str_starts_with($bytes, '%PDF-')) throw new RuntimeException('Unreadable ticket archive');
            return $bytes;
        }
        $bytes = ticket_pdf($order, $code);
        $temp = $path . '.' . bin2hex(random_bytes(8)) . '.tmp';
        if (file_put_contents($temp, $bytes) !== strlen($bytes) || !rename($temp, $path)) {
            throw new RuntimeException('Unable to archive ticket');
        }
        return $bytes;
    } finally {
        if ($temp !== null && is_file($temp)) unlink($temp);
        fclose($lock);
    }
}

function ticket_pdf(array $order, string $code): string
{
    $pdf = new Dompdf\Dompdf();
    $pdf->setPaper('A5');
    $seller = json_decode((string)$order['profile'], true) ?: [];
    $to = json_decode((string)$order['invoice_to'], true);
    $invoice = $to && $order['invoice_id'];
    $money = fn(int $cents) => number_format($cents / 100, 2, lang() === 'de' ? ',' : '.', '') . ' EUR';
    $gross = (int)round((float)$order['price'] * 100);
    $line = fn(string $label, string $value) => '<tr><td>' . te($label) . '</td><td>' . nl2br(e($value)) . '</td></tr>';
    $rows = $line('Ticket holder', $order['holder'] ?: (string)$order['buyer']);
    if ($invoice) $rows .= $line('Invoice number', 'QR-' . str_pad((string)$order['invoice_id'], 6, '0', STR_PAD_LEFT));
    $rows .= $line($invoice ? 'Invoice date' : 'Paid', substr($order['paid_at'], 0, 10));
    if ($order['service_date']) $rows .= $line('Event date', $order['service_date']);
    if ($seller) {
        $rows .= $line('Seller', implode("\n", [$seller['seller_name'], $seller['seller_address'], $seller['seller_email']]));
    } else {
        $rows .= $line('PayPal recipient', $order['recipient']);
    }
    if ($invoice) $rows .= $line('Bill to', trim(implode("\n", [$to['name'], $to['address'], $to['uid'] ?? ''])));
    if (($seller['vat_mode'] ?? '') === 'taxable') {
        $bps = (int)round((float)$seller['vat_rate'] * 100);
        $net = intdiv($gross * 10000 + intdiv(10000 + $bps, 2), 10000 + $bps);
        $rows .= $line('Seller VAT ID', $seller['vat_id']) . $line('Net amount', $money($net))
            . $line('VAT', $seller['vat_rate'] . '% · ' . $money($gross - $net));
    } elseif (($seller['vat_mode'] ?? '') === 'exempt') {
        $rows .= $line('VAT exemption', $seller['exemption']);
    }
    $rows .= $line('Total paid', $money($gross));
    $image = 'data:image/png;base64,' . base64_encode(qr_png($code));
    $pdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:24pt}body{font:10pt DejaVu Sans,sans-serif;color:#201033}
        .ticket-head{text-align:center}h1{font-size:16pt;margin:5pt 0}p{margin:4pt 0}img{width:104pt;height:104pt}
        table{margin-top:12pt;width:100%;border-collapse:collapse}td{padding:4pt 0;border-bottom:0.5pt solid #ddd;vertical-align:top}
        td:first-child{width:36%;padding-right:8pt;color:#514957}tr:last-child{font-weight:bold}</style></head><body>
        <div class="ticket-head"><img src="' . $image . '"><p>' . e($code) . '</p><h1>' . e($order['title']) . '</h1><p>'
        . te($invoice ? 'Ticket and invoice' : 'Ticket and payment receipt') . ' · 1 × ' . te('Admission') . '</p></div>
        <table>' . $rows . '</table></body></html>', 'UTF-8');
    $pdf->render();
    return $pdf->output();
}

function ticket_google_wallet(string $title, string $code, string $holder = ''): string
{
    $account = json_decode((string)config('wallet_google_service_account'), true);
    $issuer = config('wallet_google_issuer');
    $class = $issuer . '.qr_ticket';
    $localized = fn(string $value) => ['defaultValue' => ['language' => lang(), 'value' => $value]];
    $payload = ['iss' => $account['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(),
        'payload' => ['genericClasses' => [['id' => $class]], 'genericObjects' => [[
            'id' => $issuer . '.' . $code, 'classId' => $class, 'state' => 'ACTIVE',
            'textModulesData' => [['id'=>'holder', 'header'=>t('Ticket holder'), 'body'=>$holder]],
            'cardTitle' => $localized('QR'), 'header' => $localized($title),
            'barcode' => ['type' => 'QR_CODE', 'value' => $code, 'alternateText' => $code],
        ]]]];
    $encode = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $jwt = $encode('{"alg":"RS256","typ":"JWT"}') . '.' . $encode(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    if (!openssl_sign($jwt, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) throw new RuntimeException('Wallet signing failed');
    return 'https://pay.google.com/gp/v/save/' . $jwt . '.' . $encode($signature);
}

function ticket_apple_wallet(string $title, string $code, string $holder = ''): string
{
    $settings = json_decode((string)config('wallet_apple'), true, 512, JSON_THROW_ON_ERROR);
    if (!openssl_pkcs12_read(base64_decode($settings['p12']), $keys, $settings['password'])) throw new RuntimeException('Wallet certificate unavailable');
    $pass = ['formatVersion' => 1, 'passTypeIdentifier' => $settings['pass_type'], 'teamIdentifier' => $settings['team_id'],
        'organizationName' => 'QR', 'description' => $title, 'serialNumber' => $code,
        'eventTicket' => ['secondaryFields'=>[['key'=>'holder','label'=>t('Ticket holder'),'value'=>$holder]], 'primaryFields' => [['key' => 'event', 'label' => t('Ticket'), 'value' => $title]]],
        'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => $code, 'messageEncoding' => 'iso-8859-1', 'altText' => $code]]];
    $files = ['pass.json' => json_encode($pass, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
    $icon = imagecreatefrompng(__DIR__ . '/../app/assets/qr-badge.png');
    foreach ([1 => 'icon.png', 2 => 'icon@2x.png'] as $scale => $name) {
        $resized = imagescale($icon, 29 * $scale, 29 * $scale);
        imagesavealpha($resized, true);
        ob_start(); imagepng($resized); $files[$name] = ob_get_clean();
    }
    $manifest = array_map('sha1', $files);
    $dir = sys_get_temp_dir() . '/qr-wallet-' . bin2hex(random_bytes(16));
    if (!mkdir($dir, 0700)) throw new RuntimeException('Wallet export unavailable');
    try {
        $files['manifest.json'] = json_encode($manifest, JSON_THROW_ON_ERROR);
        file_put_contents($dir . '/manifest', $files['manifest.json']);
        file_put_contents($dir . '/chain', $settings['wwdr_pem']);
        if (!openssl_cms_sign($dir . '/manifest', $dir . '/signature', $keys['cert'], $keys['pkey'], null,
            OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, OPENSSL_ENCODING_DER, $dir . '/chain')) throw new RuntimeException('Wallet signing failed');
        $files['signature'] = file_get_contents($dir . '/signature');
        $zip = new ZipArchive();
        if ($zip->open($dir . '/pass', ZipArchive::CREATE) !== true) throw new RuntimeException('Wallet export unavailable');
        foreach ($files as $name => $data) $zip->addFromString($name, $data);
        if (!$zip->close()) throw new RuntimeException('Wallet export unavailable');
        return file_get_contents($dir . '/pass');
    } finally {
        foreach (glob($dir . '/*') as $file) unlink($file);
        rmdir($dir);
    }
}
