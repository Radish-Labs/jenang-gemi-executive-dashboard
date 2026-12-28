<?php
declare(strict_types=1);

// Tables of the online payments of the ZERO website, shared by the DOKU connection (zero-doku-bootstrap.php) and by the
// money side (zero-payments-bootstrap.php). Nothing here refers to website_orders with a foreign key: an unpaid order can be
// removed while its payment page is still open, and money that arrives afterwards must not disappear with it.

require_once __DIR__ . '/zero-commerce-bootstrap.php';

/** Every table and column of online payments. Safe to call on every request: the check is cached per request. */
function jg_zero_payments_ensure_schema(PDO $pdo): void
{
    static $ready = [];
    $connection = spl_object_id($pdo);
    if (isset($ready[$connection])) return;

    jg_zero_commerce_ensure_schema($pdo);
    foreach ([
        // Who took the payment, and whether it was a test. '' means an order from before these columns.
        ['payment_provider', 'VARCHAR(20) NOT NULL DEFAULT "" AFTER `payment_status`'],
        ['payment_mode', 'VARCHAR(12) NOT NULL DEFAULT "" AFTER `payment_provider`'],
        // Who holds the money until it is in our bank, for example "EZkart". '' = it was never in the hands of others.
        ['payment_held_by', 'VARCHAR(80) NOT NULL DEFAULT "" AFTER `payment_mode`'],
        ['payment_channel', 'VARCHAR(80) NOT NULL DEFAULT "" AFTER `payment_held_by`'],
        // What taking this payment cost. NULL = not known yet, never 0.
        ['payment_fee', 'DECIMAL(14,2) NULL DEFAULT NULL AFTER `payment_channel`'],
        ['payment_expires_at', 'DATETIME(6) NULL DEFAULT NULL AFTER `payment_fee`'],
        // The transfer to our bank that brought this money. NULL = it is still with payment_held_by.
        ['payment_transfer_id', 'BIGINT UNSIGNED NULL DEFAULT NULL AFTER `payment_expires_at`'],
    ] as [$column, $definition]) {
        analyticsEnsureTableColumn($pdo, 'zero_commerce_orders', $column, $definition);
    }

    // One row per payment page. An order gets a second one when the first page ran out.
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zero_payment_attempts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id VARCHAR(80) NOT NULL,
            attempt_no SMALLINT UNSIGNED NOT NULL,
            provider VARCHAR(20) NOT NULL,
            mode VARCHAR(12) NOT NULL,
            invoice_number VARCHAR(64) NOT NULL,
            request_id VARCHAR(128) NOT NULL,
            amount DECIMAL(16,2) NOT NULL,
            held_by VARCHAR(80) NOT NULL DEFAULT "",
            state VARCHAR(20) NOT NULL DEFAULT "creating",
            channel VARCHAR(80) NOT NULL DEFAULT "",
            payment_url VARCHAR(500) NOT NULL DEFAULT "",
            token_id VARCHAR(160) NOT NULL DEFAULT "",
            error VARCHAR(300) NOT NULL DEFAULT "",
            expires_at DATETIME(6) NULL DEFAULT NULL,
            last_checked_at DATETIME(6) NULL DEFAULT NULL,
            paid_at DATETIME(6) NULL DEFAULT NULL,
            created_at DATETIME(6) NOT NULL,
            updated_at DATETIME(6) NOT NULL,
            UNIQUE KEY uniq_zero_payment_invoice (provider, invoice_number),
            UNIQUE KEY uniq_zero_payment_attempt (order_id, attempt_no),
            KEY idx_zero_payment_state (state, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Everything the payment company told us, once each. outcome says what we did with it.
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zero_payment_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            event_key CHAR(64) NOT NULL,
            provider VARCHAR(20) NOT NULL,
            source VARCHAR(20) NOT NULL,
            invoice_number VARCHAR(64) NOT NULL,
            order_id VARCHAR(80) NOT NULL DEFAULT "",
            status VARCHAR(40) NOT NULL,
            channel VARCHAR(80) NOT NULL DEFAULT "",
            amount DECIMAL(16,2) NULL DEFAULT NULL,
            outcome VARCHAR(30) NOT NULL,
            needs_attention TINYINT(1) NOT NULL DEFAULT 0,
            payload_json TEXT NULL DEFAULT NULL,
            received_at DATETIME(6) NOT NULL,
            resolved_at DATETIME(6) NULL DEFAULT NULL,
            resolved_note VARCHAR(300) NOT NULL DEFAULT "",
            UNIQUE KEY uniq_zero_payment_event (event_key),
            KEY idx_zero_payment_event_invoice (invoice_number),
            KEY idx_zero_payment_event_attention (needs_attention, resolved_at, received_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Money that reached our bank from whoever held it. gross - provider_fee - other_deduction = amount_received.
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zero_payment_transfers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            transfer_key VARCHAR(80) NOT NULL,
            held_by VARCHAR(80) NOT NULL,
            received_on DATE NOT NULL,
            bank_account_key VARCHAR(80) NOT NULL,
            gross DECIMAL(16,2) NOT NULL,
            provider_fee DECIMAL(16,2) NOT NULL,
            other_deduction DECIMAL(16,2) NOT NULL DEFAULT 0,
            other_reason VARCHAR(200) NOT NULL DEFAULT "",
            amount_received DECIMAL(16,2) NOT NULL,
            reference VARCHAR(120) NOT NULL DEFAULT "",
            note VARCHAR(300) NOT NULL DEFAULT "",
            orders_json LONGTEXT NOT NULL,
            fee_transaction_id BIGINT UNSIGNED NULL DEFAULT NULL,
            state VARCHAR(12) NOT NULL DEFAULT "posted",
            created_at DATETIME(6) NOT NULL,
            voided_at DATETIME(6) NULL DEFAULT NULL,
            void_reason VARCHAR(200) NOT NULL DEFAULT "",
            UNIQUE KEY uniq_zero_payment_transfer (transfer_key),
            KEY idx_zero_payment_transfer_day (state, received_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $ready[$connection] = true;
}
