<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/app.php';
$user = require_user();
if ($user['impersonator_id'] || !config('paypal_client_id') || !config('paypal_client_secret')) {
    http_response_code(403);
    exit;
}
session_start(['cookie_httponly' => true, 'cookie_secure' => is_https(), 'cookie_samesite' => 'Lax']);
$callback = base_url() . '/app/paypal.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $state = bin2hex(random_bytes(32));
    $_SESSION['paypal_link'] = [$state, $user['id'], time()];
    redirect('https://www.paypal.com/connect?' . http_build_query([
        'flowEntry' => 'static', 'client_id' => config('paypal_client_id'), 'response_type' => 'code',
        'scope' => 'openid email', 'redirect_uri' => $callback, 'state' => $state,
    ]));
}
[$state, $owner, $started] = $_SESSION['paypal_link'] ?? ['', null, 0];
unset($_SESSION['paypal_link']);
if (!$state || $owner !== $user['id'] || $started < time() - 600 ||
    !hash_equals($state, (string)($_GET['state'] ?? '')) || empty($_GET['code'])) {
    flash(t('PayPal connection was not completed.'), 'err');
    redirect('/app/account.php#paypal');
}

function paypal_identity_request(string $path, array $options): array
{
    $ch = curl_init('https://api-m.paypal.com' . $path);
    curl_setopt_array($ch, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($ch);
    return curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 ? (json_decode((string)$body, true) ?: []) : [];
}
$token = paypal_identity_request('/v1/oauth2/token', [
    CURLOPT_USERPWD => config('paypal_client_id') . ':' . config('paypal_client_secret'),
    CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'authorization_code', 'code' => $_GET['code'], 'redirect_uri' => $callback]),
]);
$profile = empty($token['access_token']) ? [] : paypal_identity_request('/v1/identity/oauth2/userinfo?schema=paypalv1.1', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
$email = $profile['email'] ?? '';
foreach ($profile['emails'] ?? [] as $address) {
    if (!empty($address['primary'])) $email = $address['value'] ?? '';
}
if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
    q('UPDATE users SET paypal_email = ? WHERE id = ?', [$email, $user['id']]);
    flash(t('PayPal account connected.'));
} else {
    flash(t('PayPal connection was not completed.'), 'err');
}
redirect('/app/account.php#paypal');
