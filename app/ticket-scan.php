<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/app.php';
require_once __DIR__ . '/../lib/admissions.php';
$user = require_user();
header('Cache-Control: private, no-store');
$linkId = max(0, int_param('link'));
$campaignId = max(0, int_param('campaign'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $result = check_in_ticket((int)$user['id'], post('ticket'), $linkId, $campaignId);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>$result[0] === 'ok', 'message'=>$result[1], 'ticket'=>$result[2] ?? null], JSON_THROW_ON_ERROR);
    exit;
}
$back = '/app/orders.php?' . http_build_query(array_filter(['link'=>$linkId, 'campaign'=>$campaignId]));
?>
<!doctype html><html lang="<?= lang() ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= te('Check-in') ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#141219;color:white;font:600 1.05rem/1.45 system-ui,sans-serif}
main,video{position:fixed;inset:0;width:100%;height:100%}video{object-fit:cover}
.back,button{border:0;border-radius:2rem;padding:.75rem 1.2rem;background:white;color:#211831;font:inherit;text-decoration:none}
.back{position:absolute;top:max(1rem,env(safe-area-inset-top));left:max(1rem,env(safe-area-inset-left))}
.guide{position:absolute;inset:50% auto auto 50%;transform:translate(-50%,-50%);width:min(66vw,48vh,23rem);aspect-ratio:1;border:2px solid white;border-radius:1rem;box-shadow:0 0 0 100vmax #0004;pointer-events:none}
.hint{position:absolute;left:50%;bottom:max(2rem,env(safe-area-inset-bottom));transform:translateX(-50%);margin:0;background:#18151ce8;border-radius:1rem;padding:.6rem 1rem;text-align:center;width:max-content;max-width:90%}
dialog{width:min(26rem,90vw);border:0;border-top:8px solid #a91731;border-radius:1rem;padding:1.5rem;color:#211831;overflow-wrap:anywhere}
dialog[data-ok="true"]{border-color:#168349}dialog::backdrop{background:#0008}h1{font-size:1.55rem;margin:0}
dialog button{background:#211831;color:white;width:100%}#details{white-space:pre-line}
.manual{position:absolute;bottom:max(4.8rem,env(safe-area-inset-bottom));left:50%;transform:translateX(-50%);width:min(25rem,92vw);text-align:center}
.manual summary{display:inline-block;cursor:pointer;background:white;color:#211831;border-radius:2rem;padding:.5rem 1rem}
.manual form{background:#fff1e3;color:#211831;border:4px solid #211831;border-radius:1rem;padding:.8rem;text-align:left}
.manual label{display:block;font-weight:800;font-size:.85rem}.manual input{width:100%;box-sizing:border-box;border:3px solid #211831;border-radius:.8rem;background:white;color:#211831;font:inherit;padding:.65rem;margin:.3rem 0 .65rem}
.manual button{background:#ffca40;border:3px solid #211831}.manual[open] summary{margin-bottom:.3rem}
</style></head><body>
<main id="scanner" data-csrf="<?= e(csrf_token()) ?>" data-success="<?= te('Checked in') ?>" data-invalid="<?= te('Invalid ticket') ?>"
 data-unavailable="<?= te('Camera unavailable. Enter a ticket number to check in.') ?>" data-unknown="<?= te('Check-in could not be verified. Check Orders before admitting this person.') ?>"
 data-instructions="<?= te('Point the camera at a ticket QR code.') ?>" data-holder="<?= te('Ticket holder') ?>" data-buyer="<?= te('Buyer') ?>">
  <video muted autoplay playsinline aria-label="<?= te('Check-in') ?>"></video><div class="guide"></div>
  <a class="back" href="<?= e($back) ?>">← <?= te('Back') ?></a>
  <p class="hint" role="status"><?= te('Point the camera at a ticket QR code.') ?></p>
  <details class="manual"><summary><?= te('Enter ticket number') ?></summary>
    <form id="manual-entry"><label for="ticket-number"><?= te('Ticket number') ?></label><input id="ticket-number" name="ticket" required maxlength="40" placeholder="TKT-7K4M-P9RX" autocomplete="off" autocapitalize="characters">
    <button><?= te('Check in') ?></button></form></details>
  <dialog aria-labelledby="result-title"><h1 id="result-title"></h1><p id="details"></p>
    <form method="dialog"><button autofocus>Okay</button></form></dialog>
</main><script src="/app/assets/jsqr/jsQR.js" defer></script><script src="/app/assets/ticket-scan.js?v=2" defer></script>
</body></html>
