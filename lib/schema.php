<?php
declare(strict_types=1);

/**
 * Creates tables on first run and seeds the bootstrap admin (ADMIN_USER).
 * Cheap check on every request: one query against a 1-row table.
 */
const SCHEMA_VERSION = 13;

function migrate(PDO $pdo): void
{
    try {
        $v = (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn();
        if ($v >= SCHEMA_VERSION) return;
    } catch (PDOException) {
        $v = 0; // table missing → fresh install
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_version (version INT NOT NULL) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        name VARCHAR(120) NOT NULL DEFAULT '',
        role ENUM('admin','user') NOT NULL DEFAULT 'user',
        status ENUM('active','blocked') NOT NULL DEFAULT 'active',
        password_hash VARCHAR(255) NULL,
        token_hash CHAR(64) NULL,
        token_expires_at DATETIME NULL,
        token_created_at DATETIME NULL,
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS sessions (
        token_hash CHAR(64) PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $pdo->exec("CREATE TABLE IF NOT EXISTS campaigns (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        name VARCHAR(160) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS links (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        campaign_id INT UNSIGNED NULL,
        code VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
        title VARCHAR(160) NOT NULL,
        target_url TEXT NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS hits (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        link_id INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        device VARCHAR(16) NOT NULL DEFAULT 'other',
        os VARCHAR(16) NOT NULL DEFAULT '',
        referer VARCHAR(190) NOT NULL DEFAULT '',
        KEY link_time (link_id, created_at),
        FOREIGN KEY (link_id) REFERENCES links(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Bootstrap admin from ADMIN_USER
    if (!(int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()) {
        $email = (string) config('admin_user', 'admin');
        $stepTables();
    $apiTables();
    $st = $pdo->prepare("INSERT INTO users (email, name, role) VALUES (?, 'Admin', 'admin')");
        $st->execute([$email]);
    }

    // v2: consent-free analytics (placement, UTM passthrough, daily unique visitors, geo, language, browser)
    if ($v < 2) {
        $pdo->exec("ALTER TABLE links
            ADD COLUMN IF NOT EXISTS placement VARCHAR(190) NOT NULL DEFAULT '' AFTER title,
            ADD COLUMN IF NOT EXISTS utm TINYINT(1) NOT NULL DEFAULT 1 AFTER active");
        $pdo->exec("ALTER TABLE hits
            ADD COLUMN IF NOT EXISTS visitor CHAR(16) NOT NULL DEFAULT '',
            ADD COLUMN IF NOT EXISTS country CHAR(2) NOT NULL DEFAULT '',
            ADD COLUMN IF NOT EXISTS city VARCHAR(80) NOT NULL DEFAULT '',
            ADD COLUMN IF NOT EXISTS lang VARCHAR(8) NOT NULL DEFAULT '',
            ADD COLUMN IF NOT EXISTS browser VARCHAR(24) NOT NULL DEFAULT ''");
        $pdo->exec("CREATE TABLE IF NOT EXISTS salts (day DATE PRIMARY KEY, salt CHAR(64) NOT NULL) ENGINE=InnoDB");
    }

    // v3: admins can log in as a user (session remembers which admin did it)
    if ($v < 3) {
        $pdo->exec("ALTER TABLE sessions ADD COLUMN IF NOT EXISTS impersonator_id INT UNSIGNED NULL");
    }

    // v4: guest codes without an account (owned by a browser token and/or a secret edit key)
    if ($v < 4) {
        $pdo->exec("ALTER TABLE links MODIFY user_id INT UNSIGNED NULL,
            ADD COLUMN IF NOT EXISTS guest_hash CHAR(64) NULL,
            ADD COLUMN IF NOT EXISTS edit_key_hash CHAR(64) NULL,
            ADD COLUMN IF NOT EXISTS creator CHAR(16) NOT NULL DEFAULT '',
            ADD INDEX IF NOT EXISTS guest (guest_hash),
            ADD INDEX IF NOT EXISTS edit_key (edit_key_hash)");
    }

    // v5: QR styles (shape, colors, logo) as JSON
    if ($v < 5) {
        $pdo->exec("ALTER TABLE links ADD COLUMN IF NOT EXISTS style VARCHAR(255) NULL");
    }

    // v6: mini-apps between scan and target (form, poll, info + button, page) and their responses; free/pro plans
    if ($v < 6) {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS plan VARCHAR(8) NOT NULL DEFAULT 'free',
            ADD COLUMN IF NOT EXISTS pro_requested_at DATETIME NULL");
        $pdo->exec("CREATE TABLE IF NOT EXISTS steps (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            link_id INT UNSIGNED NOT NULL UNIQUE,
            type VARCHAR(16) NOT NULL,
            title VARCHAR(190) NOT NULL DEFAULT '',
            intro TEXT NULL,
            config TEXT NULL,
            required TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (link_id) REFERENCES links(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS responses (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            step_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            visitor CHAR(16) NOT NULL DEFAULT '',
            data TEXT NOT NULL,
            KEY step_time (step_id, created_at),
            FOREIGN KEY (step_id) REFERENCES steps(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // v7: API keys and an API call log (rate limits per plan; anonymous calls are keyed by the daily visitor hash)
    if ($v < 7) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            name VARCHAR(80) NOT NULL DEFAULT '',
            prefix CHAR(12) NOT NULL,
            key_hash CHAR(64) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_used_at DATETIME NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_calls (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            visitor CHAR(16) NOT NULL DEFAULT '',
            action VARCHAR(32) NOT NULL,
            units INT UNSIGNED NOT NULL DEFAULT 0,
            via VARCHAR(8) NOT NULL DEFAULT 'rest',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY user_time (user_id, created_at),
            KEY visitor_time (visitor, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS paypal_email VARCHAR(254) NULL");
    migrate_ticket_orders($pdo);
    if ($v === 12) attribute_legacy_ticket_pair($pdo);
    $pdo->exec('DELETE FROM schema_version');
    $pdo->exec('INSERT INTO schema_version (version) VALUES (' . SCHEMA_VERSION . ')');
}

/** One-time owner-confirmed correction. Receipt tokens are stored here only as hashes. */
function attribute_legacy_ticket_pair(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $orders = $pdo->query("SELECT a.order_number, l.id, l.code
            FROM ticket_orders o JOIN ticket_admissions a ON a.order_number = o.number
            JOIN links l ON l.id = 12 AND l.user_id = o.user_id
            JOIN steps s ON s.link_id = l.id AND s.type = 'ticket'
            WHERE o.paid_at IS NOT NULL AND SHA2(o.number, 256) IN (
                '9acc66698fc8ca6abb14775e0014fe69835840dc6da72323e9ed6755ea795a92',
                '3967b64a67565bbe39af31befa57750e6ab88affd7c2472ad4ea3c4b40eb0c33')
            ORDER BY a.order_number" . $lock)->fetchAll(PDO::FETCH_ASSOC);
        if (count($orders) === 2) {
            $assign = $pdo->prepare('UPDATE ticket_admissions SET link_id=?, source_code=? WHERE order_number=?');
            $mark = $pdo->prepare('INSERT INTO ticket_manual_attributions (order_number)
                SELECT ? WHERE NOT EXISTS (SELECT 1 FROM ticket_manual_attributions WHERE order_number=?)');
            foreach ($orders as $order) {
                $assign->execute([$order['id'], $order['code'], $order['order_number']]);
                $mark->execute([$order['order_number'], $order['order_number']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
}

/** Local-dev schema for SQLite (same tables, SQLite types). */
function migrate_sqlite(PDO $pdo): void
{
    migrate_ticket_orders($pdo);
    $apiTables = function () use ($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name TEXT NOT NULL DEFAULT '', prefix TEXT NOT NULL, key_hash TEXT NOT NULL UNIQUE, created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')), last_used_at TEXT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS api_calls (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NULL, visitor TEXT NOT NULL DEFAULT '',
            action TEXT NOT NULL, units INTEGER NOT NULL DEFAULT 0, via TEXT NOT NULL DEFAULT 'rest', created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
    };
    $stepTables = function () use ($pdo) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS steps (id INTEGER PRIMARY KEY AUTOINCREMENT, link_id INTEGER NOT NULL UNIQUE REFERENCES links(id) ON DELETE CASCADE,
            type TEXT NOT NULL, title TEXT NOT NULL DEFAULT '', intro TEXT NULL, config TEXT NULL, required INTEGER NOT NULL DEFAULT 0,
            active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')))");
        $pdo->exec("CREATE TABLE IF NOT EXISTS responses (id INTEGER PRIMARY KEY AUTOINCREMENT, step_id INTEGER NOT NULL REFERENCES steps(id) ON DELETE CASCADE,
            created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')), visitor TEXT NOT NULL DEFAULT '', data TEXT NOT NULL)");
    };
    if ($pdo->query("SELECT 1 FROM sqlite_master WHERE name = 'users'")->fetchColumn()) {
        try { $pdo->exec('ALTER TABLE links ADD COLUMN style TEXT NULL'); } catch (PDOException) {} // dev DBs from before v5
        $stepTables();
        $apiTables();
        foreach (["ALTER TABLE users ADD COLUMN paypal_email TEXT NULL", "ALTER TABLE users ADD COLUMN plan TEXT NOT NULL DEFAULT 'free'", 'ALTER TABLE users ADD COLUMN pro_requested_at TEXT NULL'] as $sql) {
            try { $pdo->exec($sql); } catch (PDOException) {}
        }
        return;
    }
    $now = "DEFAULT (datetime('now','localtime'))";
    $pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL UNIQUE COLLATE NOCASE,
        paypal_email TEXT NULL, name TEXT NOT NULL DEFAULT '', role TEXT NOT NULL DEFAULT 'user', status TEXT NOT NULL DEFAULT 'active',
        password_hash TEXT NULL, token_hash TEXT NULL, token_expires_at TEXT NULL, token_created_at TEXT NULL,
        last_login_at TEXT NULL, created_at TEXT NOT NULL $now, plan TEXT NOT NULL DEFAULT 'free', pro_requested_at TEXT NULL)");
    $pdo->exec("CREATE TABLE sessions (token_hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, expires_at TEXT NOT NULL, impersonator_id INTEGER NULL)");
    $pdo->exec("CREATE TABLE campaigns (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        name TEXT NOT NULL, created_at TEXT NOT NULL $now)");
    $pdo->exec("CREATE TABLE links (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NULL REFERENCES users(id) ON DELETE CASCADE,
        guest_hash TEXT NULL, edit_key_hash TEXT NULL, style TEXT NULL, creator TEXT NOT NULL DEFAULT '',
        campaign_id INTEGER NULL REFERENCES campaigns(id) ON DELETE SET NULL, code TEXT NOT NULL UNIQUE, title TEXT NOT NULL, placement TEXT NOT NULL DEFAULT '',
        target_url TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, utm INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL $now, updated_at TEXT NOT NULL $now)");
    $pdo->exec("CREATE TABLE hits (id INTEGER PRIMARY KEY AUTOINCREMENT, link_id INTEGER NOT NULL REFERENCES links(id) ON DELETE CASCADE,
        created_at TEXT NOT NULL $now, device TEXT NOT NULL DEFAULT 'other', os TEXT NOT NULL DEFAULT '', referer TEXT NOT NULL DEFAULT '',
        visitor TEXT NOT NULL DEFAULT '', country TEXT NOT NULL DEFAULT '', city TEXT NOT NULL DEFAULT '',
        lang TEXT NOT NULL DEFAULT '', browser TEXT NOT NULL DEFAULT '')");
    $pdo->exec("CREATE TABLE salts (day TEXT PRIMARY KEY, salt TEXT NOT NULL)");
    $pdo->exec("CREATE INDEX link_time ON hits (link_id, created_at)");
    $st = $pdo->prepare("INSERT INTO users (email, name, role) VALUES (?, 'Admin', 'admin')");
    $st->execute([(string) config('admin_user', 'admin')]);
}

function migrate_ticket_orders(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS seller_billing (
        user_id INT UNSIGNED PRIMARY KEY, profile TEXT NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_orders (
        number CHAR(32) PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
        title VARCHAR(190) NOT NULL, price VARCHAR(10) NOT NULL,
        recipient VARCHAR(254) NOT NULL, buyer VARCHAR(254),
        txn VARCHAR(64) UNIQUE, paid_at DATETIME,
        buyer_sent INT NOT NULL DEFAULT 0, seller_sent INT NOT NULL DEFAULT 0,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_admissions (
        order_number CHAR(32) PRIMARY KEY,
        code CHAR(13) NOT NULL UNIQUE,
        link_id INT UNSIGNED NULL,
        source_code VARCHAR(40) NULL,
        checked_in_at DATETIME NULL,
        FOREIGN KEY (link_id) REFERENCES links(id) ON DELETE SET NULL,
        FOREIGN KEY (order_number) REFERENCES ticket_orders(number) ON DELETE CASCADE
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_manual_attributions (
        order_number CHAR(32) PRIMARY KEY, attributed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_number) REFERENCES ticket_orders(number) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_sale_details (
        order_number CHAR(32) PRIMARY KEY, holder VARCHAR(160) NOT NULL,
        service_date DATE NULL, profile TEXT NOT NULL, invoice_to TEXT NULL,
        FOREIGN KEY (order_number) REFERENCES ticket_orders(number) ON DELETE CASCADE)");
    $invoiceId = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_invoices (
        id $invoiceId, order_number CHAR(32) NOT NULL UNIQUE,
        FOREIGN KEY (order_number) REFERENCES ticket_orders(number) ON DELETE CASCADE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_refunds (
        order_number CHAR(32) PRIMARY KEY, recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (order_number) REFERENCES ticket_orders(number) ON DELETE CASCADE)");
}
