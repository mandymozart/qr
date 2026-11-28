<?php
// Copy to lib/config.php for local dev. On deploy, the GitHub Action writes it from the
// "production" environment secrets/variables.
return [
    'base_url'       => 'http://localhost:8088',   // public origin, no trailing slash
    'db_host'        => '127.0.0.1',
    'db_port'        => 3306,
    'db_name'        => 'qr',
    'db_user'        => 'qr',
    'db_pass'        => 'qr',
    'admin_user'     => 'you@example.com',          // master admin email
    'admin_password' => 'change-me',                // master admin password
    'mail_from'      => '',                         // default noreply@<host>
    'smtp_host'      => '',                         // empty = PHP mail()
    'smtp_port'      => 587,
    'smtp_user'      => '',
    'smtp_pass'      => '',
    // Optional production wallet settings. Use secrets for the JSON credential values.
    'wallet_google_issuer' => '', // Google Wallet issuer ID
    'wallet_google_service_account' => '', // JSON key for a service account authorized by the issuer
    'wallet_apple' => '', // JSON: pass_type, team_id, p12 (base64), password, wwdr_pem (intermediate certificate)
];
