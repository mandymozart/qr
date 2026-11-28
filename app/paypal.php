<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/app.php';
require_user();
redirect('/app/account.php#paypal');
