<?php
declare(strict_types=1);

/*
 * Zero Foods hub commerce (zerofoods.id).
 *
 * One cart for ZERO, ZFIT and Jenang Gemi. A checkout is one Duitku payment and one Biteship
 * shipment, but it writes one website_orders row per brand platform (zero_website for ZERO and
 * ZFIT, jenang_gemi_website for Jenang Gemi) so per-brand sales, COGS and store-ops stay as they are.
 *
 * Product text, ingredients and photos for the hub live in zerofoods_products (SKU DB). Prices,
 * stock and visibility of each size still come from the existing store item tables, so the
 * dashboard's catalog editors keep working and the hub can never charge a different price.
 */

require_once __DIR__ . '/zero-commerce-bootstrap.php';
require_once __DIR__ . '/storefront-catalog-read.php';

const JG_ZF_STORES = [
    'zero' => 'zero_website',
    'jenanggemi' => 'jenang_gemi_website',
];
const JG_ZF_BRANDS = ['zero' => 'ZERO', 'zfit' => 'ZFIT', 'jenanggemi' => 'Jenang Gemi'];
const JG_ZF_TRACKING_GRACE_SECONDS = 86400;
const JG_ZF_RESELLER_STATUSES = ['new', 'contacted', 'approved', 'declined'];
const JG_ZF_CHECKOUT_LOCK_WAIT_SECONDS = 20;

/** The caller should slow down (HTTP 429). */
final class JGZfRateLimitException extends RuntimeException
{
}

/** No such order for this caller (HTTP 404). */
final class JGZfNotFoundException extends RuntimeException
{
}

/** The tracking page has closed (HTTP 410). */
final class JGZfClosedException extends RuntimeException
{
}

/* ---------------------------------------------------------------- config */

/**
 * The hub's own switch for taking new orders (rates, vouchers, checkout). Off until it is set, so
 * deploying this code opens nothing. Payment and courier callbacks and tracking keep working while
 * it is off, because orders that were already paid still have to be finished.
 */
function jg_zf_enabled(): bool
{
    return in_array(
        strtolower(jg_zero_commerce_config('JG_ZEROFOODS_COMMERCE_ENABLED', 'zerofoods_commerce_enabled', 'false')),
        ['1', 'true', 'yes', 'on'],
        true
    );
}

function jg_zf_require_enabled(): void
{
    if (!jg_zf_enabled()) {
        throw new RuntimeException('Online checkout is not open yet. Message us on WhatsApp and we will take your order.');
    }
}

function jg_zf_public_site_url(): string
{
    return rtrim(jg_zero_commerce_config('JG_ZEROFOODS_PUBLIC_SITE_URL', 'zerofoods_public_site_url', 'https://zerofoods.id'), '/');
}

function jg_zf_api_url(): string
{
    return rtrim(jg_zero_commerce_config('JG_ZEROFOODS_API_URL', 'zerofoods_api_url', 'https://admin.jenanggemi.com/api/zerofoods-commerce/'), '/');
}

function jg_zf_allowed_origin(string $origin): bool
{
    if ($origin === '') {
        return false;
    }
    if (preg_match('~^https://([a-z0-9-]+\.)*zerofoods\.id$~i', $origin) === 1) {
        return true;
    }
    if (in_array(strtolower($origin), ['https://jenanggemi.com', 'https://www.jenanggemi.com'], true)) {
        return true;
    }
    $extra = array_filter(array_map('trim', explode(',', jg_zero_commerce_config('JG_ZEROFOODS_EXTRA_ORIGINS', 'zerofoods_extra_origins'))));
    if (in_array($origin, $extra, true)) {
        return true;
    }
    return jg_zero_commerce_mode() === 'sandbox'
        && preg_match('~^http://(localhost|127\.0\.0\.1)(:\d+)?$~', $origin) === 1;
}

function jg_zf_platform_for_store(mixed $store): string
{
    $key = strtolower(trim((string) $store));
    if (!isset(JG_ZF_STORES[$key])) {
        throw new InvalidArgumentException('Unknown store in cart.');
    }
    return JG_ZF_STORES[$key];
}

function jg_zf_store_for_platform(string $platform): string
{
    $store = array_search($platform, JG_ZF_STORES, true);
    if ($store === false) {
        throw new InvalidArgumentException('Unknown website platform.');
    }
    return (string) $store;
}

function jg_zf_phone_digits(mixed $value): string
{
    $digits = preg_replace('/\D/', '', (string) $value) ?? '';
    if (str_starts_with($digits, '62')) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

function jg_zf_phones_match(string $a, string $b): bool
{
    $a = jg_zf_phone_digits($a);
    $b = jg_zf_phone_digits($b);
    if (strlen($a) < 8 || strlen($b) < 8) {
        return false;
    }
    return hash_equals(substr($a, -9), substr($b, -9));
}

function jg_zf_ip_hash(string $ip): string
{
    return hash_hmac('sha256', 'ip|' . trim($ip), jg_zero_commerce_secret());
}

function jg_zf_json(mixed $value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function jg_zf_utc_sql(?int $timestamp = null): string
{
    return gmdate('Y-m-d H:i:s', $timestamp ?? time());
}

function jg_zf_atom(?string $utcSql): ?string
{
    if ($utcSql === null || trim($utcSql) === '') {
        return null;
    }
    return (new DateTimeImmutable($utcSql, new DateTimeZone('UTC')))->format(DATE_ATOM);
}

/* ---------------------------------------------------------------- schema */

function jg_zf_ensure_schema(PDO $pdo): void
{
    jg_zero_commerce_ensure_schema($pdo);
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_checkouts (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            checkout_id VARCHAR(40) NOT NULL,
            idempotency_key VARCHAR(120) NOT NULL,
            public_token_hash CHAR(64) NOT NULL,
            customer_name VARCHAR(160) NOT NULL,
            customer_phone VARCHAR(50) NOT NULL,
            customer_email VARCHAR(160) NOT NULL,
            customer_address VARCHAR(1000) NOT NULL,
            destination_area_id VARCHAR(100) NOT NULL,
            destination_area_name VARCHAR(255) NOT NULL,
            destination_postal_code VARCHAR(12) NOT NULL,
            destination_note VARCHAR(500) NOT NULL DEFAULT "",
            total_weight_grams INT UNSIGNED NOT NULL,
            courier_company VARCHAR(50) NOT NULL,
            courier_type VARCHAR(80) NOT NULL,
            courier_name VARCHAR(120) NOT NULL,
            courier_service_name VARCHAR(160) NOT NULL,
            courier_duration VARCHAR(80) NOT NULL DEFAULT "",
            collection_method VARCHAR(30) NOT NULL DEFAULT "pickup",
            items_subtotal DECIMAL(16,2) NOT NULL,
            voucher_id BIGINT UNSIGNED NULL DEFAULT NULL,
            voucher_hint VARCHAR(80) NOT NULL DEFAULT "",
            voucher_discount DECIMAL(16,2) NOT NULL DEFAULT 0,
            shipping_price DECIMAL(14,2) NOT NULL,
            payment_total DECIMAL(16,2) NOT NULL,
            payment_status VARCHAR(30) NOT NULL DEFAULT "PENDING",
            duitku_reference VARCHAR(120) NOT NULL DEFAULT "",
            duitku_payment_url VARCHAR(500) NOT NULL DEFAULT "",
            duitku_payment_code VARCHAR(40) NOT NULL DEFAULT "",
            biteship_order_id VARCHAR(100) NOT NULL DEFAULT "",
            biteship_tracking_id VARCHAR(120) NOT NULL DEFAULT "",
            biteship_waybill_id VARCHAR(160) NOT NULL DEFAULT "",
            biteship_routing_code VARCHAR(120) NOT NULL DEFAULT "",
            biteship_status VARCHAR(60) NOT NULL DEFAULT "",
            biteship_actual_price DECIMAL(14,2) NOT NULL DEFAULT 0,
            biteship_history_json LONGTEXT NULL DEFAULT NULL,
            biteship_history_fetched_at DATETIME NULL DEFAULT NULL,
            shipment_error VARCHAR(500) NOT NULL DEFAULT "",
            provider_payload_json LONGTEXT NULL DEFAULT NULL,
            created_at DATETIME(6) NOT NULL,
            updated_at DATETIME(6) NOT NULL,
            paid_at DATETIME(6) NULL DEFAULT NULL,
            shipment_created_at DATETIME(6) NULL DEFAULT NULL,
            delivered_at DATETIME NULL DEFAULT NULL,
            UNIQUE KEY uniq_zf_checkout_id (checkout_id),
            UNIQUE KEY uniq_zf_checkout_idempotency (idempotency_key),
            UNIQUE KEY uniq_zf_checkout_token (public_token_hash),
            KEY idx_zf_checkout_biteship (biteship_order_id),
            KEY idx_zf_checkout_payment (payment_status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_checkout_orders (
            checkout_row_id BIGINT UNSIGNED NOT NULL,
            website_order_id BIGINT UNSIGNED NOT NULL,
            platform VARCHAR(40) NOT NULL,
            PRIMARY KEY (checkout_row_id, website_order_id),
            UNIQUE KEY uniq_zf_checkout_order (website_order_id),
            CONSTRAINT fk_zf_checkout_orders_checkout FOREIGN KEY (checkout_row_id) REFERENCES zerofoods_checkouts(id) ON DELETE CASCADE,
            CONSTRAINT fk_zf_checkout_orders_order FOREIGN KEY (website_order_id) REFERENCES website_orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_shipment_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            checkout_row_id BIGINT UNSIGNED NOT NULL,
            event_key CHAR(40) NOT NULL,
            status VARCHAR(60) NOT NULL DEFAULT "",
            note VARCHAR(500) NOT NULL,
            happened_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_zf_event (checkout_row_id, event_key),
            KEY idx_zf_event_time (checkout_row_id, happened_at),
            CONSTRAINT fk_zf_events_checkout FOREIGN KEY (checkout_row_id) REFERENCES zerofoods_checkouts(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_reseller_inquiries (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            business VARCHAR(160) NOT NULL DEFAULT "",
            phone VARCHAR(50) NOT NULL,
            email VARCHAR(160) NOT NULL DEFAULT "",
            city VARCHAR(120) NOT NULL,
            inquiry_type VARCHAR(30) NOT NULL,
            volume VARCHAR(80) NOT NULL DEFAULT "",
            brands VARCHAR(200) NOT NULL DEFAULT "",
            channels VARCHAR(300) NOT NULL DEFAULT "",
            message VARCHAR(2000) NOT NULL DEFAULT "",
            status VARCHAR(20) NOT NULL DEFAULT "new",
            staff_note VARCHAR(1000) NOT NULL DEFAULT "",
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_zf_reseller_status (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_rate_limits (
            bucket CHAR(64) NOT NULL,
            window_start DATETIME NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (bucket, window_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function jg_zf_ensure_sku_schema(PDO $skuPdo): void
{
    $skuPdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_products (
            id VARCHAR(80) NOT NULL PRIMARY KEY,
            brand VARCHAR(20) NOT NULL,
            store VARCHAR(20) NOT NULL,
            product_slug VARCHAR(80) NOT NULL,
            sort_order INT NOT NULL DEFAULT 100,
            is_visible TINYINT(1) NOT NULL DEFAULT 1,
            content_json LONGTEXT NOT NULL,
            updated_by VARCHAR(120) NOT NULL DEFAULT "",
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_zf_products_order (sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $skuPdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_vouchers (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code_hash CHAR(64) NOT NULL,
            code_hint VARCHAR(80) NOT NULL,
            label VARCHAR(160) NOT NULL DEFAULT "",
            discount_percent DECIMAL(5,2) NOT NULL,
            stacking_mode VARCHAR(20) NOT NULL DEFAULT "compound",
            store_scope VARCHAR(20) NOT NULL DEFAULT "all",
            min_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
            max_uses INT UNSIGNED NOT NULL DEFAULT 0,
            uses_count INT UNSIGNED NOT NULL DEFAULT 0,
            starts_at_utc DATETIME NOT NULL,
            ends_at_utc DATETIME NOT NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uniq_zf_voucher_code (code_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $skuPdo->exec(
        'CREATE TABLE IF NOT EXISTS zerofoods_voucher_redemptions (
            voucher_id BIGINT UNSIGNED NOT NULL,
            checkout_id VARCHAR(40) NOT NULL,
            discount_amount DECIMAL(16,2) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (checkout_id),
            KEY idx_zf_redemption_voucher (voucher_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function jg_zf_rate_limit(PDO $pdo, string $bucket, int $limit, int $windowSeconds): void
{
    $windowStart = jg_zf_utc_sql(intdiv(time(), $windowSeconds) * $windowSeconds);
    $key = hash('sha256', $bucket);
    $pdo->prepare(
        'INSERT INTO zerofoods_rate_limits (bucket, window_start, hits) VALUES (:bucket, :window_start, 1)
         ON DUPLICATE KEY UPDATE hits = hits + 1'
    )->execute([':bucket' => $key, ':window_start' => $windowStart]);
    $stmt = $pdo->prepare('SELECT hits FROM zerofoods_rate_limits WHERE bucket = :bucket AND window_start = :window_start');
    $stmt->execute([':bucket' => $key, ':window_start' => $windowStart]);
    if ((int) $stmt->fetchColumn() > $limit) {
        throw new JGZfRateLimitException('Too many attempts. Please wait a few minutes and try again.');
    }
    if (random_int(1, 50) === 1) {
        $pdo->prepare('DELETE FROM zerofoods_rate_limits WHERE window_start < :cutoff')
            ->execute([':cutoff' => jg_zf_utc_sql(time() - 86400)]);
    }
}

/* ---------------------------------------------------------------- product content */

function jg_zf_seed_data(): array
{
    static $seed = null;
    if (is_array($seed)) {
        return $seed;
    }
    $raw = @file_get_contents(__DIR__ . '/data/zerofoods-catalog-seed.json');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $seed = is_array($decoded) ? $decoded : ['brands' => [], 'labs' => [], 'products' => []];
    return $seed;
}

function jg_zf_clean_text(mixed $value, int $max, bool $multiline = false): string
{
    $text = (string) $value;
    $text = $multiline
        ? preg_replace("/[^\P{C}\n]/u", '', str_replace("\r", '', $text))
        : preg_replace('/\p{C}/u', '', $text);
    $text = trim(preg_replace($multiline ? '/[ \t]+/' : '/\s+/', ' ', (string) $text) ?? '');
    return mb_substr($text, 0, $max);
}

function jg_zf_clean_url(mixed $value): string
{
    $url = trim((string) $value);
    if ($url === '') {
        return '';
    }
    if (strlen($url) > 1000) {
        throw new InvalidArgumentException('An image link is too long.');
    }
    // A site path may not climb out of the site ("..") or name another host ("//host/...").
    $sitePath = !str_contains($url, '..') && !str_contains($url, '//')
        && (preg_match('~^(img|m)/[A-Za-z0-9._/-]+$~', $url) === 1 || preg_match('~^/[A-Za-z0-9._/-]+$~', $url) === 1);
    if ($sitePath || preg_match('~^https://[^\s/]+/\S*$~i', $url) === 1) {
        return $url;
    }
    throw new InvalidArgumentException('Use an HTTPS image link, or a site path such as img/photo.webp.');
}

/** Validates product content from the dashboard. Everything shown on the hub passes through here. */
function jg_zf_product_normalize(array $input, ?array $existing = null): array
{
    $id = strtolower(trim((string) ($input['id'] ?? $existing['id'] ?? '')));
    if (preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $id) !== 1) {
        throw new InvalidArgumentException('Product ID must use lowercase letters, numbers and dashes.');
    }
    $brand = strtolower(trim((string) ($input['brand'] ?? $existing['brand'] ?? '')));
    if (!isset(JG_ZF_BRANDS[$brand])) {
        throw new InvalidArgumentException('Choose ZERO, ZFIT or Jenang Gemi.');
    }
    $store = strtolower(trim((string) ($input['store'] ?? $existing['store'] ?? ($brand === 'jenanggemi' ? 'jenanggemi' : 'zero'))));
    jg_zf_platform_for_store($store);
    $slug = strtolower(trim((string) ($input['product_slug'] ?? $existing['product_slug'] ?? '')));
    if (preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug) !== 1) {
        throw new InvalidArgumentException('Link the product to its store items (product slug).');
    }
    $name = jg_zf_clean_text($input['name'] ?? '', 120);
    if (mb_strlen($name) < 2) {
        throw new InvalidArgumentException('Product name is required.');
    }
    $ingredients = $input['ingredients'] ?? null;
    if (is_string($ingredients)) {
        $ingredients = preg_split('/\r?\n/', $ingredients) ?: [];
    }
    $ingredients = is_array($ingredients)
        ? array_values(array_filter(array_map(static fn ($v): string => jg_zf_clean_text($v, 200), $ingredients), static fn ($v): bool => $v !== ''))
        : [];
    if (count($ingredients) > 40) {
        throw new InvalidArgumentException('Keep the ingredient list under 40 lines.');
    }
    $facts = [];
    foreach ((array) ($input['facts'] ?? []) as $fact) {
        if (!is_array($fact)) {
            continue;
        }
        $k = jg_zf_clean_text($fact[0] ?? $fact['label'] ?? '', 60);
        $v = jg_zf_clean_text($fact[1] ?? $fact['value'] ?? '', 200);
        if ($k !== '' && $v !== '') {
            $facts[] = [$k, $v];
        }
    }
    $images = [];
    foreach ((array) ($input['images'] ?? []) as $optionId => $url) {
        $optionId = strtolower(trim((string) $optionId));
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,99}$/', $optionId) === 1) {
            $clean = jg_zf_clean_url($url);
            if ($clean !== '') {
                $images[$optionId] = $clean;
            }
        }
    }
    $gallery = array_values(array_filter(array_map('jg_zf_clean_url', array_slice((array) ($input['gallery'] ?? []), 0, 12))));
    $nutrition = null;
    if (is_array($input['nutrition'] ?? null) && is_array($input['nutrition']['head'] ?? null) && is_array($input['nutrition']['rows'] ?? null)) {
        $head = array_map(static fn ($v): string => jg_zf_clean_text($v, 40), array_slice($input['nutrition']['head'], 0, 6));
        $rows = [];
        foreach (array_slice($input['nutrition']['rows'], 0, 20) as $row) {
            if (is_array($row)) {
                $rows[] = array_map(static fn ($v): string => jg_zf_clean_text($v, 60), array_slice($row, 0, count($head)));
            }
        }
        $nutrition = $rows !== [] ? ['head' => $head, 'rows' => $rows] : null;
    }
    $lab = trim((string) ($input['lab'] ?? ''));
    $labs = jg_zf_seed_data()['labs'] ?? [];
    $lab = isset($labs[$lab]) ? $lab : null;
    return [
        'id' => $id,
        'brand' => $brand,
        'store' => $store,
        'product_slug' => $slug,
        'sort_order' => max(0, min(10000, (int) ($input['sort_order'] ?? $existing['sort_order'] ?? 100))),
        'visible' => filter_var($input['visible'] ?? $existing['visible'] ?? true, FILTER_VALIDATE_BOOL),
        'name' => $name,
        'kind' => jg_zf_clean_text($input['kind'] ?? '', 60),
        'tagline' => jg_zf_clean_text($input['tagline'] ?? '', 160),
        'description' => jg_zf_clean_text($input['description'] ?? '', 1500, true),
        'lab' => $lab,
        'ingredients' => $ingredients === [] ? null : $ingredients,
        'ingredients_note' => jg_zf_clean_text($input['ingredients_note'] ?? '', 500),
        'colouring' => jg_zf_clean_text($input['colouring'] ?? '', 300),
        'facts' => array_slice($facts, 0, 12),
        'nutrition' => $nutrition,
        'option_label' => jg_zf_clean_text($input['option_label'] ?? '', 30),
        'size_label' => jg_zf_clean_text($input['size_label'] ?? '', 30),
        'images' => $images,
        'gallery' => $gallery,
        'fallback' => is_array($existing['fallback'] ?? null) ? $existing['fallback'] : (is_array($input['fallback'] ?? null) ? $input['fallback'] : null),
    ];
}

function jg_zf_products_seed(PDO $skuPdo): void
{
    $existing = array_flip(array_map('strval', $skuPdo->query('SELECT id FROM zerofoods_products')->fetchAll(PDO::FETCH_COLUMN)));
    $insert = $skuPdo->prepare(
        'INSERT INTO zerofoods_products (id, brand, store, product_slug, sort_order, is_visible, content_json, updated_by, created_at, updated_at)
         VALUES (:id, :brand, :store, :product_slug, :sort_order, 1, :content_json, "seed", :created_at, :updated_at)'
    );
    $now = jg_zf_utc_sql();
    foreach ((array) (jg_zf_seed_data()['products'] ?? []) as $product) {
        if (!is_array($product) || isset($existing[(string) ($product['id'] ?? '')])) {
            continue;
        }
        $clean = jg_zf_product_normalize($product);
        $clean['fallback'] = $product['fallback'] ?? null;
        $insert->execute([
            ':id' => $clean['id'],
            ':brand' => $clean['brand'],
            ':store' => $clean['store'],
            ':product_slug' => $clean['product_slug'],
            ':sort_order' => $clean['sort_order'],
            ':content_json' => jg_zf_json($clean),
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
    }
}

function jg_zf_products_load(PDO $skuPdo, bool $includeHidden = false): array
{
    jg_zf_ensure_sku_schema($skuPdo);
    jg_zf_products_seed($skuPdo);
    $rows = $skuPdo->query('SELECT * FROM zerofoods_products ORDER BY sort_order, id')->fetchAll();
    $products = [];
    foreach ($rows as $row) {
        $content = json_decode((string) $row['content_json'], true);
        if (!is_array($content)) {
            continue;
        }
        $content['id'] = (string) $row['id'];
        $content['brand'] = (string) $row['brand'];
        $content['store'] = (string) $row['store'];
        $content['product_slug'] = (string) $row['product_slug'];
        $content['sort_order'] = (int) $row['sort_order'];
        $content['visible'] = (int) $row['is_visible'] === 1;
        $content['updated_at'] = jg_zf_atom((string) $row['updated_at']);
        $content['updated_by'] = (string) $row['updated_by'];
        if ($includeHidden || $content['visible']) {
            $products[] = $content;
        }
    }
    return $products;
}

function jg_zf_product_save(PDO $skuPdo, array $input, string $actor): array
{
    jg_zf_ensure_sku_schema($skuPdo);
    $id = strtolower(trim((string) ($input['id'] ?? '')));
    $stmt = $skuPdo->prepare('SELECT content_json FROM zerofoods_products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $existingJson = $stmt->fetchColumn();
    $existing = is_string($existingJson) ? json_decode($existingJson, true) : null;
    $clean = jg_zf_product_normalize($input, is_array($existing) ? $existing : null);
    $now = jg_zf_utc_sql();
    if (is_array($existing)) {
        $skuPdo->prepare(
            'UPDATE zerofoods_products SET brand = :brand, store = :store, product_slug = :product_slug, sort_order = :sort_order,
                is_visible = :is_visible, content_json = :content_json, updated_by = :updated_by, updated_at = :updated_at WHERE id = :id'
        )->execute([
            ':brand' => $clean['brand'], ':store' => $clean['store'], ':product_slug' => $clean['product_slug'],
            ':sort_order' => $clean['sort_order'], ':is_visible' => $clean['visible'] ? 1 : 0, ':content_json' => jg_zf_json($clean),
            ':updated_by' => mb_substr($actor, 0, 120), ':updated_at' => $now, ':id' => $clean['id'],
        ]);
    } else {
        $skuPdo->prepare(
            'INSERT INTO zerofoods_products (id, brand, store, product_slug, sort_order, is_visible, content_json, updated_by, created_at, updated_at)
             VALUES (:id, :brand, :store, :product_slug, :sort_order, :is_visible, :content_json, :updated_by, :created_at, :updated_at)'
        )->execute([
            ':id' => $clean['id'], ':brand' => $clean['brand'], ':store' => $clean['store'], ':product_slug' => $clean['product_slug'],
            ':sort_order' => $clean['sort_order'], ':is_visible' => $clean['visible'] ? 1 : 0, ':content_json' => jg_zf_json($clean),
            ':updated_by' => mb_substr($actor, 0, 120), ':created_at' => $now, ':updated_at' => $now,
        ]);
    }
    return $clean;
}

/* ---------------------------------------------------------------- catalog */

function jg_zf_absolute_image(string $url, string $siteUrl): string
{
    if ($url === '' || preg_match('~^https://~i', $url) === 1) {
        return $url;
    }
    return rtrim($siteUrl, '/') . '/' . ltrim($url, '/');
}

function jg_zf_size_order(string $sizeId): float
{
    return preg_match('/(\d+(?:\.\d+)?)/', $sizeId, $m) === 1 ? (float) $m[1] : 1e9;
}

/** Rows of one product: exact product_slug first, then a slug that contains it. */
function jg_zf_rows_for_product(array $product, array $storeRows): array
{
    $rows = $storeRows[(string) ($product['store'] ?? '')] ?? [];
    $slug = (string) ($product['product_slug'] ?? '');
    $exact = array_values(array_filter($rows, static fn (array $r): bool => (string) ($r['product_slug'] ?? '') === $slug));
    if ($exact !== [] || $slug === '') {
        return $exact;
    }
    return array_values(array_filter($rows, static fn (array $r): bool => str_contains((string) ($r['product_slug'] ?? ''), $slug)));
}

/**
 * Pure: builds the hub catalog from product content plus each store's live catalog payload rows.
 * Only active, in-stock, priced sizes are sold. A product with nothing to sell is left out.
 */
function jg_zf_build_catalog(array $products, array $storeRows, string $siteUrl): array
{
    $out = [];
    foreach ($products as $product) {
        if (empty($product['visible'])) {
            continue;
        }
        $rows = jg_zf_rows_for_product($product, $storeRows);
        $options = [];
        $sizes = [];
        foreach ($rows as $row) {
            if (empty($row['available'])) {
                continue;
            }
            $optionId = (string) $row['option_id'];
            $sizeId = (string) $row['size_id'];
            $price = (int) round((float) ($row['sale_price'] ?? $row['price'] ?? 0));
            $was = (int) round((float) ($row['price'] ?? 0));
            if ($price <= 0 || $optionId === '' || $sizeId === '') {
                continue;
            }
            if (!isset($options[$optionId])) {
                $img = trim((string) ($row['image_url'] ?? ''));
                if ($img === '') {
                    $img = (string) ($product['images'][$optionId] ?? '');
                }
                if ($img === '' && !empty($product['images'])) {
                    $img = (string) reset($product['images']);
                }
                $options[$optionId] = [
                    'id' => $optionId,
                    'name' => (string) ($row['option_name'] ?? $optionId),
                    'img' => jg_zf_absolute_image($img, $siteUrl),
                    'sizes' => [],
                    'prices' => [],
                    'compare' => [],
                    'keys' => [],
                    'gallery' => array_map(static fn (string $g): string => jg_zf_absolute_image($g, $siteUrl), (array) ($product['gallery'] ?? [])),
                ];
            }
            $options[$optionId]['sizes'][] = $sizeId;
            $options[$optionId]['prices'][$sizeId] = $price;
            if ($was > $price) {
                $options[$optionId]['compare'][$sizeId] = $was;
            }
            $options[$optionId]['keys'][$sizeId] = (string) $row['item_key'];
            if (!isset($sizes[$sizeId]) || $price < $sizes[$sizeId]['price']) {
                $sizes[$sizeId] = ['id' => $sizeId, 'label' => (string) ($row['size_label'] ?? $sizeId), 'price' => $price];
            }
        }
        if ($options === []) {
            continue;
        }
        foreach ($options as &$option) {
            usort($option['sizes'], static fn (string $a, string $b): int => jg_zf_size_order($a) <=> jg_zf_size_order($b));
            $option['compare'] = (object) $option['compare'];
        }
        unset($option);
        $sizes = array_values($sizes);
        usort($sizes, static fn (array $a, array $b): int => jg_zf_size_order($a['id']) <=> jg_zf_size_order($b['id']));
        $out[] = [
            'id' => (string) $product['id'],
            'brand' => (string) $product['brand'],
            'store' => (string) $product['store'],
            'name' => (string) $product['name'],
            'kind' => (string) ($product['kind'] ?? ''),
            'tagline' => (string) ($product['tagline'] ?? ''),
            'description' => (string) ($product['description'] ?? ''),
            'lab' => $product['lab'] ?? null,
            'ingredients' => $product['ingredients'] ?? null,
            'ingredientsNote' => (string) ($product['ingredients_note'] ?? ''),
            'colouring' => ($product['colouring'] ?? '') !== '' ? $product['colouring'] : null,
            'facts' => $product['facts'] ?? [],
            'nutrition' => $product['nutrition'] ?? null,
            'optionLabel' => (string) ($product['option_label'] ?? '') ?: 'Option',
            'sizeLabel' => (string) ($product['size_label'] ?? '') ?: 'Size',
            'sizes' => $sizes,
            'options' => array_values($options),
        ];
    }
    return $out;
}

function jg_zf_store_rows(PDO $skuPdo): array
{
    $rows = ['zero' => [], 'jenanggemi' => []];
    try {
        $rows['zero'] = zero_store_catalog_payload(zero_store_load_read($skuPdo))['data'];
    } catch (Throwable $error) {
        error_log('Zero Foods catalog: ZERO store read failed: ' . $error->getMessage());
    }
    try {
        $rows['jenanggemi'] = jg_store_catalog_payload(jg_store_load_read($skuPdo))['data'];
    } catch (Throwable $error) {
        error_log('Zero Foods catalog: Jenang Gemi store read failed: ' . $error->getMessage());
    }
    return $rows;
}

function jg_zf_catalog(PDO $skuPdo): array
{
    $seed = jg_zf_seed_data();
    $siteUrl = jg_zf_public_site_url();
    $brands = $seed['brands'] ?? [];
    $labs = [];
    foreach ((array) ($seed['labs'] ?? []) as $key => $lab) {
        $lab['img'] = jg_zf_absolute_image((string) ($lab['img'] ?? ''), $siteUrl);
        $labs[$key] = $lab;
    }
    return [
        'brands' => $brands,
        'labs' => $labs,
        'products' => jg_zf_build_catalog(jg_zf_products_load($skuPdo), jg_zf_store_rows($skuPdo), $siteUrl),
        'mode' => jg_zero_commerce_mode(),
        'generated_at' => gmdate(DATE_ATOM),
    ];
}

/* ---------------------------------------------------------------- vouchers */

function jg_zf_voucher_row_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'code_hint' => (string) $row['code_hint'],
        'label' => (string) $row['label'],
        'discount_percent' => (float) $row['discount_percent'],
        'stacking_mode' => (string) $row['stacking_mode'],
        'store_scope' => (string) $row['store_scope'],
        'min_subtotal' => (int) round((float) $row['min_subtotal']),
        'max_uses' => (int) $row['max_uses'],
        'uses_count' => (int) $row['uses_count'],
        'starts_at' => jg_zf_atom((string) $row['starts_at_utc']),
        'ends_at' => jg_zf_atom((string) $row['ends_at_utc']),
        'starts_local' => zero_voucher_local_input((string) $row['starts_at_utc']),
        'ends_local' => zero_voucher_local_input((string) $row['ends_at_utc']),
        'is_enabled' => (int) $row['is_enabled'] === 1,
    ];
}

/** Pure: is this stored voucher usable right now? */
function jg_zf_voucher_usable(array $row, string $nowUtcSql): bool
{
    return (int) ($row['is_enabled'] ?? 0) === 1
        && (string) $row['starts_at_utc'] <= $nowUtcSql
        && (string) $row['ends_at_utc'] >= $nowUtcSql
        && ((int) ($row['max_uses'] ?? 0) === 0 || (int) ($row['uses_count'] ?? 0) < (int) $row['max_uses']);
}

function jg_zf_voucher_applies_to(array $voucher, string $store): bool
{
    $scope = (string) ($voucher['store_scope'] ?? 'all');
    return $scope === 'all' || $scope === $store;
}

function jg_zf_voucher_find(PDO $skuPdo, mixed $code, ?DateTimeImmutable $now = null): ?array
{
    $normalized = zero_voucher_normalize_code($code);
    if ($normalized === '') {
        return null;
    }
    jg_zf_ensure_sku_schema($skuPdo);
    $nowSql = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $stmt = $skuPdo->prepare('SELECT * FROM zerofoods_vouchers WHERE code_hash = :code_hash LIMIT 1');
    $stmt->execute([':code_hash' => zero_voucher_code_hash($normalized)]);
    $row = $stmt->fetch();
    if (is_array($row)) {
        return jg_zf_voucher_usable($row, $nowSql) ? array_merge($row, ['source' => 'hub']) : null;
    }
    // The older single ZERO event voucher keeps working, for ZERO items only.
    try {
        zero_voucher_ensure_schema($skuPdo);
        $legacy = zero_voucher_match_active($skuPdo, $normalized, $now);
    } catch (Throwable) {
        $legacy = null;
    }
    if (!$legacy) {
        return null;
    }
    return [
        'id' => null,
        'source' => 'legacy',
        'code_hint' => (string) ($legacy['code_hint'] ?? zero_voucher_code_hint($normalized)),
        'label' => 'ZERO event voucher',
        'discount_percent' => (float) $legacy['discount_percent'],
        'stacking_mode' => (string) $legacy['stacking_mode'],
        'store_scope' => 'zero',
        'min_subtotal' => 0,
        'max_uses' => 0,
        'uses_count' => 0,
    ];
}

function jg_zf_voucher_save(PDO $skuPdo, array $input): array
{
    jg_zf_ensure_sku_schema($skuPdo);
    $id = (int) ($input['id'] ?? 0);
    $existing = null;
    if ($id > 0) {
        $stmt = $skuPdo->prepare('SELECT * FROM zerofoods_vouchers WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $existing = $stmt->fetch() ?: null;
        if (!$existing) {
            throw new InvalidArgumentException('Voucher was not found.');
        }
    }
    $code = zero_voucher_normalize_code($input['code'] ?? '');
    if ($existing === null && $code === '') {
        throw new InvalidArgumentException('Enter a voucher code.');
    }
    if ($code !== '' && preg_match('/^[A-Z0-9_-]{3,40}$/', $code) !== 1) {
        throw new InvalidArgumentException('Voucher codes use 3 to 40 letters, numbers, dashes or underscores.');
    }
    $percent = round((float) ($input['discount_percent'] ?? 0), 2);
    if ($percent <= 0 || $percent > 90) {
        throw new InvalidArgumentException('Discount must be between 0.01% and 90%.');
    }
    $mode = (string) ($input['stacking_mode'] ?? 'compound');
    if (!in_array($mode, ['compound', 'override'], true)) {
        throw new InvalidArgumentException('Choose how the voucher combines with running discounts.');
    }
    $scope = (string) ($input['store_scope'] ?? 'all');
    if (!in_array($scope, ['all', 'zero', 'jenanggemi'], true)) {
        throw new InvalidArgumentException('Choose which products the voucher covers.');
    }
    $starts = zero_voucher_parse_local_datetime($input['starts_at'] ?? '', 'Start');
    $ends = zero_voucher_parse_local_datetime($input['ends_at'] ?? '', 'End');
    if ($ends <= $starts) {
        throw new InvalidArgumentException('End must be after the start.');
    }
    $now = jg_zf_utc_sql();
    $params = [
        ':label' => jg_zf_clean_text($input['label'] ?? '', 160),
        ':discount_percent' => number_format($percent, 2, '.', ''),
        ':stacking_mode' => $mode,
        ':store_scope' => $scope,
        ':min_subtotal' => number_format(max(0, (float) ($input['min_subtotal'] ?? 0)), 2, '.', ''),
        ':max_uses' => max(0, min(1000000, (int) ($input['max_uses'] ?? 0))),
        ':starts_at_utc' => zero_voucher_utc_sql($starts),
        ':ends_at_utc' => zero_voucher_utc_sql($ends),
        ':is_enabled' => filter_var($input['is_enabled'] ?? true, FILTER_VALIDATE_BOOL) ? 1 : 0,
        ':updated_at' => $now,
    ];
    try {
        if ($existing) {
            $sql = 'UPDATE zerofoods_vouchers SET label = :label, discount_percent = :discount_percent, stacking_mode = :stacking_mode,
                    store_scope = :store_scope, min_subtotal = :min_subtotal, max_uses = :max_uses, starts_at_utc = :starts_at_utc,
                    ends_at_utc = :ends_at_utc, is_enabled = :is_enabled, updated_at = :updated_at'
                . ($code !== '' ? ', code_hash = :code_hash, code_hint = :code_hint' : '') . ' WHERE id = :id';
            $params[':id'] = $id;
        } else {
            $sql = 'INSERT INTO zerofoods_vouchers (code_hash, code_hint, label, discount_percent, stacking_mode, store_scope, min_subtotal,
                    max_uses, uses_count, starts_at_utc, ends_at_utc, is_enabled, created_at, updated_at)
                    VALUES (:code_hash, :code_hint, :label, :discount_percent, :stacking_mode, :store_scope, :min_subtotal,
                    :max_uses, 0, :starts_at_utc, :ends_at_utc, :is_enabled, :created_at, :updated_at)';
            $params[':created_at'] = $now;
        }
        if ($code !== '') {
            $params[':code_hash'] = zero_voucher_code_hash($code);
            $params[':code_hint'] = zero_voucher_code_hint($code);
        }
        $skuPdo->prepare($sql)->execute($params);
    } catch (PDOException $error) {
        if ((string) $error->getCode() === '23000') {
            throw new InvalidArgumentException('Another voucher already uses that code.');
        }
        throw $error;
    }
    $id = $existing ? $id : (int) $skuPdo->lastInsertId();
    $stmt = $skuPdo->prepare('SELECT * FROM zerofoods_vouchers WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return jg_zf_voucher_row_public((array) $stmt->fetch());
}

function jg_zf_vouchers_list(PDO $skuPdo): array
{
    jg_zf_ensure_sku_schema($skuPdo);
    return array_map('jg_zf_voucher_row_public', $skuPdo->query('SELECT * FROM zerofoods_vouchers ORDER BY is_enabled DESC, ends_at_utc DESC, id DESC')->fetchAll());
}

function jg_zf_voucher_record_redemption(PDO $skuPdo, ?int $voucherId, string $checkoutId, float $discount): void
{
    if (!$voucherId) {
        return;
    }
    jg_zf_ensure_sku_schema($skuPdo);
    $insert = $skuPdo->prepare(
        'INSERT IGNORE INTO zerofoods_voucher_redemptions (voucher_id, checkout_id, discount_amount, created_at)
         VALUES (:voucher_id, :checkout_id, :discount_amount, :created_at)'
    );
    $insert->execute([
        ':voucher_id' => $voucherId,
        ':checkout_id' => $checkoutId,
        ':discount_amount' => number_format($discount, 2, '.', ''),
        ':created_at' => jg_zf_utc_sql(),
    ]);
    if ($insert->rowCount() === 1) {
        $skuPdo->prepare('UPDATE zerofoods_vouchers SET uses_count = uses_count + 1 WHERE id = :id')->execute([':id' => $voucherId]);
    }
}

/* ---------------------------------------------------------------- cart */

function jg_zf_requested_items(array $payload): array
{
    $merged = [];
    foreach ((array) ($payload['items'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $store = strtolower(trim((string) ($item['store'] ?? '')));
        jg_zf_platform_for_store($store);
        $key = strtolower(trim((string) ($item['item_key'] ?? '')));
        if ($key === '' || strlen($key) > 160) {
            throw new InvalidArgumentException('A cart item is no longer for sale. Please remove it and add it again.');
        }
        $id = $store . '|' . $key;
        $merged[$id] = [
            'store' => $store,
            'item_key' => $key,
            'quantity' => min(100, max(1, (int) ($merged[$id]['quantity'] ?? 0) + max(1, (int) ($item['quantity'] ?? 1)))),
        ];
    }
    if ($merged === [] || count($merged) > 50) {
        throw new InvalidArgumentException('Your cart must hold between 1 and 50 different products.');
    }
    return array_values($merged);
}

function jg_zf_line_total(array $item): int
{
    return (int) round((float) $item['unit_net_price'] * (int) $item['quantity']);
}

function jg_zf_items_total(array $items): int
{
    return array_reduce($items, static fn (int $sum, array $item): int => $sum + jg_zf_line_total($item), 0);
}

/**
 * Prices the cart on the server. Returns items tagged with store and platform, the voucher (if any)
 * and the discount it gives. Minimum spend is checked on the voucher's own products, before the voucher.
 */
function jg_zf_cart(PDO $skuPdo, array $payload): array
{
    $requested = jg_zf_requested_items($payload);
    $priceAll = static function (?array $voucher) use ($skuPdo, $requested): array {
        return array_map(static function (array $req) use ($skuPdo, $voucher): array {
            $platform = jg_zf_platform_for_store($req['store']);
            $applied = $voucher && jg_zf_voucher_applies_to($voucher, $req['store']) ? $voucher : null;
            $item = jg_website_catalog_item($skuPdo, $platform, ['item_key' => $req['item_key'], 'quantity' => $req['quantity']], $applied);
            return $item + ['store' => $req['store'], 'platform' => $platform, 'voucher_applied' => $applied !== null];
        }, $requested);
    };
    $before = $priceAll(null);
    $voucher = null;
    $code = zero_voucher_normalize_code($payload['voucher_code'] ?? '');
    if ($code !== '') {
        $voucher = jg_zf_voucher_find($skuPdo, $code);
        if (!$voucher) {
            throw new InvalidArgumentException('That voucher code is not valid right now.');
        }
        $inScope = array_values(array_filter($before, static fn (array $i): bool => jg_zf_voucher_applies_to($voucher, $i['store'])));
        if ($inScope === []) {
            $label = $voucher['store_scope'] === 'jenanggemi' ? 'Jenang Gemi' : 'ZERO and ZFIT';
            throw new InvalidArgumentException('This voucher is for ' . $label . ' products only.');
        }
        $min = (int) round((float) ($voucher['min_subtotal'] ?? 0));
        if ($min > 0 && jg_zf_items_total($inScope) < $min) {
            throw new InvalidArgumentException('This voucher needs a minimum spend of Rp' . number_format($min, 0, ',', '.') . ' on the products it covers.');
        }
    }
    $items = $voucher ? $priceAll($voucher) : $before;
    $subtotalBefore = jg_zf_items_total($before);
    $subtotal = jg_zf_items_total($items);
    return [
        'items' => $items,
        'voucher' => $voucher,
        'subtotal_before_voucher' => $subtotalBefore,
        'discount' => max(0, $subtotalBefore - $subtotal),
        'subtotal' => $subtotal,
    ];
}

function jg_zf_voucher_preview(PDO $skuPdo, array $payload): array
{
    $cart = jg_zf_cart($skuPdo, $payload);
    if (!$cart['voucher']) {
        throw new InvalidArgumentException('Enter a voucher code.');
    }
    $percent = rtrim(rtrim(number_format((float) $cart['voucher']['discount_percent'], 2, '.', ''), '0'), '.');
    $label = trim((string) ($cart['voucher']['label'] ?? '')) ?: ('Voucher ' . $percent . '% off');
    return [
        'discount' => $cart['discount'],
        'subtotal' => $cart['subtotal'],
        'label' => $label . ' applied',
    ];
}

/* ---------------------------------------------------------------- shipping */

function jg_zf_weight_map(): array
{
    $configured = jg_zero_commerce_config('JG_ZEROFOODS_SHIPPING_WEIGHTS_JSON', 'zerofoods_shipping_weights_json');
    $decoded = $configured !== '' ? json_decode($configured, true) : null;
    return is_array($decoded) ? array_change_key_case(array_map('intval', $decoded), CASE_LOWER) : [];
}

/** Packed weight in grams. Configured per store:item_key, item_key or size label; ZERO sizes fall back to the ZERO table. */
function jg_zf_shipping_weight(array $item, bool $allowSandboxEstimate = true): int
{
    $map = jg_zf_weight_map();
    $size = strtolower(str_replace(' ', '', trim((string) ($item['size_label'] ?? ''))));
    foreach ([
        strtolower(($item['store'] ?? '') . ':' . ($item['item_key'] ?? '')),
        strtolower((string) ($item['item_key'] ?? '')),
        $size,
    ] as $key) {
        if ($key !== '' && (int) ($map[$key] ?? 0) > 0) {
            return (int) $map[$key];
        }
    }
    if (($item['store'] ?? 'zero') === 'zero') {
        try {
            return jg_zero_shipping_weight($item);
        } catch (RuntimeException $error) {
            // "550 ml" and "550ml" are the same size; the ZERO table is usually keyed without the space.
            if ($size === '' || $size === strtolower(trim((string) ($item['size_label'] ?? '')))) {
                throw $error;
            }
            return jg_zero_shipping_weight(['size_label' => $size] + $item);
        }
    }
    if ($allowSandboxEstimate && jg_zero_commerce_mode() !== 'production' && preg_match('/(\d+)/', $size, $m) === 1) {
        return 150 + (int) $m[1] * 25; // sandbox estimate for sachet boxes
    }
    throw new RuntimeException('Shipping weight is missing for ' . ($item['product_name'] ?? 'an item') . ' ' . ($item['size_label'] ?? '') . '.');
}

function jg_zf_items_weight(array $items): int
{
    return array_reduce($items, static fn (int $sum, array $item): int => $sum + jg_zf_shipping_weight($item) * (int) $item['quantity'], 0);
}

function jg_zf_biteship_items(array $items): array
{
    return array_map(static fn (array $item): array => [
        'name' => mb_substr(trim($item['product_name'] . ' ' . $item['option_name'] . ' ' . $item['size_label']), 0, 100),
        'description' => mb_substr((string) $item['option_name'], 0, 255),
        'category' => 'food_and_drink',
        'sku' => (string) $item['sku'],
        'value' => (int) round((float) $item['unit_net_price']),
        'quantity' => (int) $item['quantity'],
        'weight' => jg_zf_shipping_weight($item),
    ], $items);
}

function jg_zf_cart_fingerprint(array $items, ?array $voucher): string
{
    $rows = array_map(static fn (array $item): string => implode(':', [
        $item['store'],
        $item['item_key'],
        $item['sku'],
        $item['quantity'],
        number_format((float) $item['unit_net_price'], 2, '.', ''),
        jg_zf_shipping_weight($item),
    ]), $items);
    sort($rows);
    $rows[] = 'voucher:' . ($voucher ? (($voucher['source'] ?? '') . ':' . ($voucher['id'] ?? '') . ':' . ($voucher['discount_percent'] ?? '')) : '');
    return hash('sha256', implode('|', $rows));
}

function jg_zf_shipping_rates(PDO $skuPdo, array $payload): array
{
    $areaId = trim((string) ($payload['destination_area_id'] ?? ''));
    $areaName = jg_zf_clean_text($payload['destination_area_name'] ?? '', 255);
    $postalCode = preg_replace('/\D/', '', (string) ($payload['destination_postal_code'] ?? '')) ?? '';
    if ($areaId === '' || $areaName === '') {
        throw new InvalidArgumentException('Choose your delivery area from the list.');
    }
    $originAreaId = jg_zero_commerce_config('JG_BITESHIP_ORIGIN_AREA_ID', 'biteship_origin_area_id');
    if ($originAreaId === '') {
        throw new RuntimeException('Biteship origin area is not configured.');
    }
    $cart = jg_zf_cart($skuPdo, $payload);
    $items = $cart['items'];
    $response = jg_zero_biteship_request('POST', 'v1/rates/couriers', [
        'origin_area_id' => $originAreaId,
        'destination_area_id' => $areaId,
        'couriers' => jg_zero_commerce_config('JG_BITESHIP_COURIERS', 'biteship_couriers', 'jne,sicepat,anteraja,jnt,tiki'),
        'items' => jg_zf_biteship_items($items),
    ]);
    $weight = jg_zf_items_weight($items);
    $fingerprint = jg_zf_cart_fingerprint($items, $cart['voucher']);
    $rates = [];
    foreach (array_filter($response['pricing'] ?? [], 'is_array') as $i => $pricing) {
        $price = (int) round((float) ($pricing['price'] ?? 0));
        $company = trim((string) ($pricing['courier_code'] ?? $pricing['company'] ?? ''));
        $type = trim((string) ($pricing['courier_service_code'] ?? $pricing['type'] ?? ''));
        if ($price <= 0 || $company === '' || $type === '') {
            continue;
        }
        $collection = is_array($pricing['available_collection_method'] ?? null) ? (string) ($pricing['available_collection_method'][0] ?? 'pickup') : 'pickup';
        $quote = [
            'version' => 2,
            'kind' => 'zerofoods',
            'expires_at' => time() + 900,
            'cart_fingerprint' => $fingerprint,
            'items_subtotal' => $cart['subtotal'],
            'voucher_discount' => $cart['discount'],
            'total_weight_grams' => $weight,
            'destination_area_id' => $areaId,
            'destination_area_name' => $areaName,
            'destination_postal_code' => $postalCode,
            'courier_company' => $company,
            'courier_type' => $type,
            'courier_name' => (string) ($pricing['courier_name'] ?? strtoupper($company)),
            'courier_service_name' => (string) ($pricing['courier_service_name'] ?? strtoupper($type)),
            'courier_duration' => (string) ($pricing['duration'] ?? ''),
            'collection_method' => in_array($collection, ['pickup', 'drop_off'], true) ? $collection : 'pickup',
            'shipping_price' => $price,
            'payment_total' => $cart['subtotal'] + $price,
        ];
        $rates[] = [
            'id' => $company . '-' . $type,
            'courier_name' => $quote['courier_name'],
            'courier_service_name' => $quote['courier_service_name'],
            'duration' => $quote['courier_duration'],
            'price' => $price,
            'payment_total' => $quote['payment_total'],
            'quote_token' => jg_zero_quote_token($quote),
        ];
    }
    usort($rates, static fn (array $a, array $b): int => $a['price'] <=> $b['price']);
    if ($rates === []) {
        throw new RuntimeException('No courier can deliver to this area right now.');
    }
    return ['rates' => $rates, 'items_subtotal' => $cart['subtotal'], 'voucher_discount' => $cart['discount'], 'total_weight_grams' => $weight];
}

/* ---------------------------------------------------------------- checkout */

function jg_zf_generate_checkout_id(PDO $pdo): string
{
    $prefix = 'ZF-' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ymd') . '-';
    $exists = $pdo->prepare('SELECT COUNT(*) FROM zerofoods_checkouts WHERE checkout_id = :id');
    for ($i = 0; $i < 12; $i++) {
        $id = $prefix . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $exists->execute([':id' => $id]);
        if ((int) $exists->fetchColumn() === 0) {
            return $id;
        }
    }
    throw new RuntimeException('Unable to allocate a checkout number.');
}

function jg_zf_view_token(string $checkoutId): string
{
    return substr(hash_hmac('sha256', 'view|' . $checkoutId, jg_zero_commerce_secret()), 0, 40);
}

function jg_zf_checkout_row(PDO $pdo, string $checkoutId, bool $forUpdate = false): array
{
    $stmt = $pdo->prepare('SELECT * FROM zerofoods_checkouts WHERE checkout_id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : ''));
    $stmt->execute([':id' => strtoupper(trim($checkoutId))]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        throw new JGZfNotFoundException('We could not find that order.');
    }
    return $row;
}

/**
 * Runs $work while this request is the only one working on the order. Duitku repeats a payment
 * notice until it is answered, and staff can press "book the courier again" at the same moment;
 * without this two requests could both find the order unpaid, or both book a courier.
 * A request that cannot get its turn within a few seconds is told to try again (Duitku does).
 */
function jg_zf_with_checkout_lock(PDO $pdo, int $checkoutRowId, callable $work): mixed
{
    static $held = [];
    if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || isset($held[$checkoutRowId])) {
        return $work();
    }
    // Lock names are shared by every database on the server, so the database's own name is part of it.
    $name = 'zf-checkout:' . substr(sha1((string) $pdo->query('SELECT DATABASE()')->fetchColumn()), 0, 16) . ':' . $checkoutRowId;
    $get = $pdo->prepare('SELECT GET_LOCK(:name, ' . JG_ZF_CHECKOUT_LOCK_WAIT_SECONDS . ')');
    $get->execute([':name' => $name]);
    if ((int) $get->fetchColumn() !== 1) {
        throw new RuntimeException('This order is being updated right now. Please try again in a moment.');
    }
    $held[$checkoutRowId] = true;
    try {
        return $work();
    } finally {
        unset($held[$checkoutRowId]);
        try {
            $pdo->prepare('SELECT RELEASE_LOCK(:name)')->execute([':name' => $name]);
        } catch (Throwable $error) {
            // The lock also ends with the database connection, when this request finishes.
            error_log('Zero Foods checkout lock was not released: ' . $error->getMessage());
        }
    }
}

function jg_zf_checkout_orders(PDO $pdo, int $checkoutRowId): array
{
    $stmt = $pdo->prepare('SELECT website_order_id FROM zerofoods_checkout_orders WHERE checkout_row_id = :id ORDER BY website_order_id');
    $stmt->execute([':id' => $checkoutRowId]);
    return array_map(static fn ($id): array => jg_website_order_by_id($pdo, (int) $id), $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Pure: Duitku line items that add up exactly to the payment amount. */
function jg_zf_duitku_item_details(array $items, int $paymentTotal, string $shippingName): array
{
    $lines = array_map(static fn (array $item): array => [
        'name' => mb_substr(trim($item['product_name'] . ' ' . $item['option_name'] . ' ' . $item['size_label']), 0, 50),
        'price' => jg_zf_line_total($item),
        'quantity' => (int) $item['quantity'],
    ], $items);
    $sum = array_reduce($lines, static fn (int $s, array $l): int => $s + $l['price'], 0);
    $shipping = $paymentTotal - $sum;
    if ($shipping <= 0) {
        throw new RuntimeException('Payment totals do not add up.');
    }
    $lines[] = ['name' => mb_substr('Shipping - ' . $shippingName, 0, 50), 'price' => $shipping, 'quantity' => 1];
    return $lines;
}

function jg_zf_checkout(PDO $pdo, PDO $skuPdo, array $payload): array
{
    jg_zf_ensure_schema($pdo);
    $quote = jg_zero_verify_quote((string) ($payload['quote_token'] ?? ''));
    if (($quote['kind'] ?? '') !== 'zerofoods') {
        throw new InvalidArgumentException('Shipping quote is invalid. Please refresh the rates.');
    }
    $cart = jg_zf_cart($skuPdo, $payload);
    if (!hash_equals((string) $quote['cart_fingerprint'], jg_zf_cart_fingerprint($cart['items'], $cart['voucher']))
        || (int) $quote['items_subtotal'] !== $cart['subtotal']) {
        throw new InvalidArgumentException('Your cart or its prices changed after shipping was quoted. Please refresh the rates.');
    }
    $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
    $name = jg_zf_clean_text($customer['name'] ?? '', 160);
    $phone = jg_zf_phone_digits($customer['phone'] ?? '');
    $email = strtolower(trim((string) ($customer['email'] ?? '')));
    $address = jg_zf_clean_text($customer['address'] ?? '', 700, true);
    if (mb_strlen($name) < 2 || strlen($phone) < 9 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($address) < 5) {
        throw new InvalidArgumentException('Please fill in your name, WhatsApp number, email and full street address.');
    }
    $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
    if ($idempotencyKey === '' || strlen($idempotencyKey) > 100) {
        throw new InvalidArgumentException('Checkout attempt is missing. Please reload the cart.');
    }
    $publicToken = trim((string) ($payload['public_token'] ?? ''));
    if (strlen($publicToken) < 24 || strlen($publicToken) > 150) {
        throw new InvalidArgumentException('Checkout status token is invalid. Please reload the cart.');
    }
    $tokenHash = jg_zero_public_token_hash($publicToken);

    $existing = $pdo->prepare('SELECT * FROM zerofoods_checkouts WHERE idempotency_key = :k LIMIT 1');
    $existing->execute([':k' => $idempotencyKey]);
    $row = $existing->fetch();
    if (!is_array($row)) {
        $fullAddress = $address . ', ' . $quote['destination_area_name'] . ($quote['destination_postal_code'] !== '' ? ' ' . $quote['destination_postal_code'] : '');
        $byPlatform = [];
        foreach ($cart['items'] as $item) {
            $byPlatform[$item['platform']][] = $item;
        }
        $orders = [];
        foreach ($byPlatform as $platform => $items) {
            $store = jg_zf_store_for_platform($platform);
            $voucher = $cart['voucher'] && jg_zf_voucher_applies_to($cart['voucher'], $store) ? $cart['voucher'] : null;
            $orders[] = jg_website_create_order($pdo, $skuPdo, [
                'platform' => $platform,
                'customer' => ['name' => $name, 'address' => $fullAddress, 'phone' => $phone],
                'items' => array_map(static fn (array $i): array => ['item_key' => $i['item_key'], 'quantity' => $i['quantity']], $items),
                'idempotency_key' => 'zf:' . $idempotencyKey . ':' . $platform,
            ], $voucher);
        }
        $pdo->beginTransaction();
        try {
            $now = jg_website_now();
            $checkoutId = jg_zf_generate_checkout_id($pdo);
            $pdo->prepare(
                'INSERT INTO zerofoods_checkouts
                    (checkout_id, idempotency_key, public_token_hash, customer_name, customer_phone, customer_email, customer_address,
                     destination_area_id, destination_area_name, destination_postal_code, destination_note, total_weight_grams,
                     courier_company, courier_type, courier_name, courier_service_name, courier_duration, collection_method,
                     items_subtotal, voucher_id, voucher_hint, voucher_discount, shipping_price, payment_total, created_at, updated_at)
                 VALUES
                    (:checkout_id, :idempotency_key, :public_token_hash, :customer_name, :customer_phone, :customer_email, :customer_address,
                     :destination_area_id, :destination_area_name, :destination_postal_code, :destination_note, :total_weight_grams,
                     :courier_company, :courier_type, :courier_name, :courier_service_name, :courier_duration, :collection_method,
                     :items_subtotal, :voucher_id, :voucher_hint, :voucher_discount, :shipping_price, :payment_total, :created_at, :updated_at)'
            )->execute([
                ':checkout_id' => $checkoutId,
                ':idempotency_key' => $idempotencyKey,
                ':public_token_hash' => $tokenHash,
                ':customer_name' => $name,
                ':customer_phone' => $phone,
                ':customer_email' => mb_substr($email, 0, 160),
                ':customer_address' => mb_substr($fullAddress, 0, 1000),
                ':destination_area_id' => $quote['destination_area_id'],
                ':destination_area_name' => mb_substr((string) $quote['destination_area_name'], 0, 255),
                ':destination_postal_code' => mb_substr((string) $quote['destination_postal_code'], 0, 12),
                ':destination_note' => jg_zf_clean_text($customer['note'] ?? '', 500),
                ':total_weight_grams' => (int) $quote['total_weight_grams'],
                ':courier_company' => $quote['courier_company'],
                ':courier_type' => $quote['courier_type'],
                ':courier_name' => mb_substr((string) $quote['courier_name'], 0, 120),
                ':courier_service_name' => mb_substr((string) $quote['courier_service_name'], 0, 160),
                ':courier_duration' => mb_substr((string) $quote['courier_duration'], 0, 80),
                ':collection_method' => $quote['collection_method'],
                ':items_subtotal' => number_format($cart['subtotal'], 2, '.', ''),
                ':voucher_id' => $cart['voucher']['id'] ?? null,
                ':voucher_hint' => (string) ($cart['voucher']['code_hint'] ?? ''),
                ':voucher_discount' => number_format($cart['discount'], 2, '.', ''),
                ':shipping_price' => number_format((float) $quote['shipping_price'], 2, '.', ''),
                ':payment_total' => number_format((float) $quote['payment_total'], 2, '.', ''),
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
            $rowId = (int) $pdo->lastInsertId();
            $map = $pdo->prepare('INSERT INTO zerofoods_checkout_orders (checkout_row_id, website_order_id, platform) VALUES (:c, :o, :p)');
            foreach ($orders as $order) {
                $map->execute([':c' => $rowId, ':o' => $order['id'], ':p' => $order['platform']]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($error instanceof PDOException && (string) $error->getCode() === '23000') {
                $existing->execute([':k' => $idempotencyKey]);
                if (!is_array($existing->fetch())) {
                    throw new RuntimeException('Those products are already in another checkout. Please start a new checkout.');
                }
            } else {
                throw $error;
            }
        }
        $existing->execute([':k' => $idempotencyKey]);
        $row = $existing->fetch();
    }
    if (!is_array($row) || !hash_equals((string) $row['public_token_hash'], $tokenHash)) {
        throw new RuntimeException('This checkout already exists. Please start a new checkout.');
    }
    if ((string) $row['duitku_payment_url'] === '') {
        $orders = jg_zf_checkout_orders($pdo, (int) $row['id']);
        $items = array_merge(...array_map(static fn (array $o): array => $o['items'], $orders));
        $total = (int) round((float) $row['payment_total']);
        $credentials = jg_zero_duitku_credentials();
        $timestamp = (string) round(microtime(true) * 1000);
        $invoice = jg_zero_http_json(
            'POST',
            jg_zero_commerce_mode() === 'production' ? JG_ZERO_DUITKU_PRODUCTION_URL : JG_ZERO_DUITKU_SANDBOX_URL,
            [
                'paymentAmount' => $total,
                'merchantOrderId' => (string) $row['checkout_id'],
                'productDetails' => 'Zero Foods order ' . $row['checkout_id'],
                'additionalParam' => '',
                'merchantUserInfo' => (string) $row['customer_email'],
                'paymentMethod' => '',
                'customerVaName' => mb_substr((string) $row['customer_name'], 0, 20),
                'email' => (string) $row['customer_email'],
                'phoneNumber' => (string) $row['customer_phone'],
                'itemDetails' => jg_zf_duitku_item_details($items, $total, $row['courier_name'] . ' ' . $row['courier_service_name']),
                'callbackUrl' => jg_zf_api_url() . '/?action=duitku_callback',
                'returnUrl' => jg_zf_public_site_url() . '/track.html?order=' . rawurlencode((string) $row['checkout_id']) . '&token=' . rawurlencode($publicToken),
                'expiryPeriod' => max(5, min(1440, (int) jg_zero_commerce_config('JG_ZEROFOODS_PAYMENT_EXPIRY_MINUTES', 'zerofoods_payment_expiry_minutes', '60'))),
            ],
            [
                'Content-Type: application/json',
                'x-duitku-timestamp: ' . $timestamp,
                'x-duitku-signature: ' . hash_hmac('sha256', $credentials['merchant_code'] . $timestamp, $credentials['merchant_key']),
                'x-duitku-merchantcode: ' . $credentials['merchant_code'],
            ]
        );
        if ((string) ($invoice['statusCode'] ?? '') !== '00' || trim((string) ($invoice['paymentUrl'] ?? '')) === '') {
            // Duitku's own wording (for example "Merchant is not active") is for the server log, not the shopper.
            throw new JGZeroProviderException('Duitku did not create a payment page: ' . mb_substr((string) ($invoice['statusMessage'] ?? 'no reason given'), 0, 200), 502, ['duitku_invoice' => $invoice]);
        }
        $pdo->prepare(
            'UPDATE zerofoods_checkouts SET duitku_reference = :r, duitku_payment_url = :u, provider_payload_json = :p, updated_at = :t WHERE id = :id'
        )->execute([
            ':r' => mb_substr((string) ($invoice['reference'] ?? ''), 0, 120),
            ':u' => mb_substr((string) $invoice['paymentUrl'], 0, 500),
            ':p' => jg_zf_json(['duitku_invoice' => $invoice]),
            ':t' => jg_website_now(),
            ':id' => $row['id'],
        ]);
        $row['duitku_payment_url'] = (string) $invoice['paymentUrl'];
    }
    return [
        'order_id' => (string) $row['checkout_id'],
        'public_token' => $publicToken,
        'payment_url' => (string) $row['duitku_payment_url'],
        'payment_total' => (int) round((float) $row['payment_total']),
        'mode' => jg_zero_commerce_mode(),
    ];
}

/* ---------------------------------------------------------------- payment + shipment */

function jg_zf_add_event(PDO $pdo, int $checkoutRowId, string $status, string $note, ?string $happenedAtUtc = null): void
{
    $happened = $happenedAtUtc ?? jg_zf_utc_sql();
    $pdo->prepare(
        'INSERT IGNORE INTO zerofoods_shipment_events (checkout_row_id, event_key, status, note, happened_at, created_at)
         VALUES (:c, :k, :s, :n, :h, :t)'
    )->execute([
        ':c' => $checkoutRowId,
        ':k' => sha1($status . '|' . $note . '|' . substr($happened, 0, 16)),
        ':s' => mb_substr($status, 0, 60),
        ':n' => mb_substr($note, 0, 500),
        ':h' => $happened,
        ':t' => jg_zf_utc_sql(),
    ]);
}

function jg_zf_status_note(string $status): string
{
    return [
        'confirmed' => 'Courier booked. We are packing your order.',
        'scheduled' => 'Pickup scheduled with the courier.',
        'allocated' => 'A courier has been assigned.',
        'picking_up' => 'The courier is on the way to collect your parcel.',
        'picked' => 'Picked up from Zero Foods.',
        'dropping_off' => 'With the courier for delivery in your area.',
        'in_transit' => 'On the way.',
        'on_hold' => 'Delivery is on hold. The courier will contact you.',
        'delivered' => 'Delivered.',
        'returned' => 'Returned to Zero Foods.',
        'rejected' => 'The delivery was rejected.',
        'courier_not_found' => 'Finding a courier.',
        'cancelled' => 'Shipment cancelled.',
        'disposed' => 'Shipment disposed by the courier.',
    ][strtolower($status)] ?? ('Status: ' . str_replace('_', ' ', $status));
}

function jg_zf_duitku_callback(PDO $pdo, PDO $skuPdo, array $callback): array
{
    $credentials = jg_zero_duitku_credentials();
    $merchantCode = trim((string) ($callback['merchantCode'] ?? ''));
    $amount = trim((string) ($callback['amount'] ?? ''));
    $checkoutId = trim((string) ($callback['merchantOrderId'] ?? ''));
    $signature = trim((string) ($callback['signature'] ?? ''));
    $expected = hash_hmac('sha256', $merchantCode . $amount . $checkoutId, $credentials['merchant_key']);
    if ($merchantCode !== $credentials['merchant_code'] || $signature === '' || !hash_equals($expected, $signature)) {
        throw new InvalidArgumentException('Duitku callback signature is invalid.');
    }
    $row = jg_zf_checkout_row($pdo, $checkoutId);
    if ((int) round((float) $row['payment_total']) !== (int) $amount) {
        throw new InvalidArgumentException('Duitku callback amount does not match the order.');
    }
    return jg_zf_with_checkout_lock($pdo, (int) $row['id'], static fn (): array => jg_zf_duitku_callback_apply($pdo, $skuPdo, $callback, $checkoutId));
}

/** The checked payment notice, applied while holding the order's lock. */
function jg_zf_duitku_callback_apply(PDO $pdo, PDO $skuPdo, array $callback, string $checkoutId): array
{
    $row = jg_zf_checkout_row($pdo, $checkoutId); // read again: another request may just have finished
    if (trim((string) ($callback['resultCode'] ?? '')) !== '00') {
        if ((string) $row['payment_status'] !== 'PAID') {
            $pdo->prepare('UPDATE zerofoods_checkouts SET payment_status = "FAILED", updated_at = :t WHERE id = :id')
                ->execute([':t' => jg_website_now(), ':id' => $row['id']]);
        }
        return ['paid' => false, 'order_id' => $checkoutId];
    }
    if ((string) $row['payment_status'] !== 'PAID') {
        foreach (jg_zf_checkout_orders($pdo, (int) $row['id']) as $order) {
            jg_website_order_mark_paid($pdo, (string) $order['order_id']);
        }
        $now = jg_website_now();
        $pdo->prepare(
            'UPDATE zerofoods_checkouts SET payment_status = "PAID", duitku_reference = :r, duitku_payment_code = :c, paid_at = :p, updated_at = :t WHERE id = :id'
        )->execute([
            ':r' => mb_substr((string) ($callback['reference'] ?? ''), 0, 120),
            ':c' => mb_substr((string) ($callback['paymentCode'] ?? ''), 0, 40),
            ':p' => $now,
            ':t' => $now,
            ':id' => $row['id'],
        ]);
        jg_zf_add_event($pdo, (int) $row['id'], 'paid', 'Payment confirmed.');
        try {
            jg_zf_voucher_record_redemption($skuPdo, $row['voucher_id'] !== null ? (int) $row['voucher_id'] : null, $checkoutId, (float) $row['voucher_discount']);
        } catch (Throwable $error) {
            error_log('Zero Foods voucher redemption not recorded for ' . $checkoutId . ': ' . $error->getMessage());
        }
    }
    try {
        $shipment = jg_zf_create_shipment($pdo, $checkoutId);
        return ['paid' => true, 'shipment_created' => (string) $shipment['biteship_order_id'] !== '', 'order_id' => $checkoutId];
    } catch (Throwable $error) {
        error_log('Paid Zero Foods order needs Biteship retry: ' . $checkoutId . ' - ' . $error->getMessage());
        return ['paid' => true, 'shipment_created' => false, 'order_id' => $checkoutId];
    }
}

function jg_zf_create_shipment(PDO $pdo, string $checkoutId): array
{
    $row = jg_zf_checkout_row($pdo, $checkoutId);
    if ((string) $row['biteship_order_id'] !== '') {
        return $row;
    }
    return jg_zf_with_checkout_lock($pdo, (int) $row['id'], static fn (): array => jg_zf_create_shipment_apply($pdo, $checkoutId));
}

/** Books the courier while holding the order's lock, unless a booking is already stored. */
function jg_zf_create_shipment_apply(PDO $pdo, string $checkoutId): array
{
    $row = jg_zf_checkout_row($pdo, $checkoutId); // read again: another request may just have booked it
    if ((string) $row['biteship_order_id'] !== '') {
        return $row;
    }
    if ((string) $row['payment_status'] !== 'PAID') {
        throw new RuntimeException('Only paid orders can be shipped.');
    }
    $originName = jg_zero_commerce_config('JG_BITESHIP_ORIGIN_CONTACT_NAME', 'biteship_origin_contact_name');
    $originPhone = jg_zero_commerce_config('JG_BITESHIP_ORIGIN_CONTACT_PHONE', 'biteship_origin_contact_phone');
    $originAddress = jg_zero_commerce_config('JG_BITESHIP_ORIGIN_ADDRESS', 'biteship_origin_address');
    $originArea = jg_zero_commerce_config('JG_BITESHIP_ORIGIN_AREA_ID', 'biteship_origin_area_id');
    if ($originName === '' || $originPhone === '' || $originAddress === '' || $originArea === '') {
        throw new RuntimeException('Biteship pickup details are incomplete.');
    }
    $items = [];
    foreach (jg_zf_checkout_orders($pdo, (int) $row['id']) as $order) {
        $store = jg_zf_store_for_platform((string) $order['platform']);
        foreach ($order['items'] as $item) {
            $items[] = $item + ['store' => $store];
        }
    }
    $saveError = static function (string $message) use ($pdo, $row): void {
        $pdo->prepare('UPDATE zerofoods_checkouts SET shipment_error = :e, updated_at = :t WHERE id = :id')
            ->execute([':e' => mb_substr($message, 0, 500), ':t' => jg_website_now(), ':id' => $row['id']]);
    };
    try {
        $response = jg_zero_biteship_request('POST', 'v1/orders', [
            'shipper_contact_name' => $originName,
            'shipper_contact_phone' => $originPhone,
            'shipper_organization' => 'Zero Foods Indonesia',
            'origin_contact_name' => $originName,
            'origin_contact_phone' => $originPhone,
            'origin_address' => $originAddress,
            'origin_area_id' => $originArea,
            'origin_collection_method' => (string) $row['collection_method'],
            'destination_contact_name' => (string) $row['customer_name'],
            'destination_contact_phone' => (string) $row['customer_phone'],
            'destination_contact_email' => (string) $row['customer_email'],
            'destination_address' => (string) $row['customer_address'],
            'destination_note' => (string) $row['destination_note'],
            'destination_area_id' => (string) $row['destination_area_id'],
            'courier_company' => (string) $row['courier_company'],
            'courier_type' => (string) $row['courier_type'],
            'delivery_type' => 'now',
            'reference_id' => (string) $row['checkout_id'],
            'metadata' => ['zerofoods_checkout_id' => $row['checkout_id'], 'payment_provider' => 'duitku'],
            'tags' => ['zerofoods-hub', jg_zero_commerce_mode()],
            'items' => jg_zf_biteship_items($items),
        ]);
    } catch (JGZeroProviderException $error) {
        $details = is_array($error->providerPayload['details'] ?? null) ? $error->providerPayload['details'] : [];
        if ((int) ($error->providerPayload['code'] ?? 0) === 40002060 && trim((string) ($details['order_id'] ?? '')) !== '') {
            $response = [
                'id' => (string) $details['order_id'],
                'status' => (string) ($details['status'] ?? 'confirmed'),
                'courier' => [
                    'tracking_id' => (string) ($details['tracking_id'] ?? ''),
                    'waybill_id' => (string) ($details['waybill_id'] ?? ''),
                    'routing_code' => (string) ($details['routing_code'] ?? ''),
                ],
            ];
        } else {
            $saveError($error->getMessage());
            throw $error;
        }
    } catch (RuntimeException $error) {
        $saveError($error->getMessage());
        throw $error;
    }
    $courier = is_array($response['courier'] ?? null) ? $response['courier'] : [];
    $now = jg_website_now();
    $status = mb_substr((string) ($response['status'] ?? 'confirmed'), 0, 60);
    $pdo->prepare(
        'UPDATE zerofoods_checkouts SET biteship_order_id = :o, biteship_tracking_id = :tr, biteship_waybill_id = :w,
            biteship_routing_code = :rc, biteship_status = :s, shipment_error = "", shipment_created_at = :c, updated_at = :t WHERE id = :id'
    )->execute([
        ':o' => mb_substr((string) ($response['id'] ?? ''), 0, 100),
        ':tr' => mb_substr((string) ($courier['tracking_id'] ?? ''), 0, 120),
        ':w' => mb_substr((string) ($courier['waybill_id'] ?? ''), 0, 160),
        ':rc' => mb_substr((string) ($courier['routing_code'] ?? ''), 0, 120),
        ':s' => $status,
        ':c' => $now,
        ':t' => $now,
        ':id' => $row['id'],
    ]);
    jg_zf_add_event($pdo, (int) $row['id'], $status, jg_zf_status_note($status));
    return jg_zf_checkout_row($pdo, $checkoutId);
}

/** Returns null when the Biteship order is not a hub checkout, so the ZERO handler can take it. */
function jg_zf_biteship_webhook(PDO $pdo, array $payload): ?array
{
    $event = trim((string) ($payload['event'] ?? ''));
    $biteshipId = trim((string) ($payload['order_id'] ?? ''));
    if (!in_array($event, ['order.status', 'order.price', 'order.waybill_id'], true) || $biteshipId === '') {
        throw new InvalidArgumentException('Biteship webhook payload is invalid.');
    }
    jg_zf_ensure_schema($pdo);
    $stmt = $pdo->prepare('SELECT * FROM zerofoods_checkouts WHERE biteship_order_id = :b LIMIT 1');
    $stmt->execute([':b' => $biteshipId]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        return null;
    }
    $status = mb_substr(strtolower(trim((string) ($payload['status'] ?? ''))), 0, 60);
    $deliveredNow = $status === 'delivered' && empty($row['delivered_at']);
    $pdo->prepare(
        'UPDATE zerofoods_checkouts
         SET biteship_tracking_id = COALESCE(NULLIF(:tr, ""), biteship_tracking_id),
             biteship_waybill_id = COALESCE(NULLIF(:w, ""), biteship_waybill_id),
             biteship_status = COALESCE(NULLIF(:s, ""), biteship_status),
             biteship_actual_price = COALESCE(NULLIF(:p, 0), biteship_actual_price),
             biteship_history_fetched_at = NULL,
             delivered_at = ' . ($deliveredNow ? ':d' : 'delivered_at') . ',
             updated_at = :t
         WHERE id = :id'
    )->execute(array_merge([
        ':tr' => mb_substr(trim((string) ($payload['courier_tracking_id'] ?? '')), 0, 120),
        ':w' => mb_substr(trim((string) ($payload['courier_waybill_id'] ?? '')), 0, 160),
        ':s' => $status,
        ':p' => max(0, (int) round((float) ($payload['price'] ?? $payload['order_price'] ?? 0))),
        ':t' => jg_website_now(),
        ':id' => $row['id'],
    ], $deliveredNow ? [':d' => jg_zf_utc_sql()] : []));
    if ($event === 'order.status' && $status !== '') {
        jg_zf_add_event($pdo, (int) $row['id'], $status, jg_zf_status_note($status));
    }
    return ['received' => true, 'event' => $event, 'order_id' => $biteshipId, 'checkout_id' => (string) $row['checkout_id']];
}

/**
 * Biteship sends every shipment update to one webhook address. This takes updates for hub checkouts
 * and passes the rest to the older ZERO site checkout, so either API address can be the webhook.
 */
function jg_zf_biteship_webhook_any(PDO $pdo, array $payload): array
{
    return jg_zf_biteship_webhook($pdo, $payload) ?? jg_zero_biteship_webhook($pdo, $payload);
}

/* ---------------------------------------------------------------- tracking */

/** Pure: when the public page closes, as a unix time, or null while not delivered. */
function jg_zf_tracking_closes_at(?string $deliveredAtUtc): ?int
{
    if ($deliveredAtUtc === null || trim($deliveredAtUtc) === '') {
        return null;
    }
    return (new DateTimeImmutable($deliveredAtUtc, new DateTimeZone('UTC')))->getTimestamp() + JG_ZF_TRACKING_GRACE_SECONDS;
}

function jg_zf_refresh_history(PDO $pdo, array $row): array
{
    $trackingId = trim((string) $row['biteship_tracking_id']);
    if ($trackingId === '') {
        return [];
    }
    $fetched = (string) ($row['biteship_history_fetched_at'] ?? '');
    $cached = json_decode((string) ($row['biteship_history_json'] ?? ''), true);
    if ($fetched !== '' && strtotime($fetched . ' UTC') > time() - 600 && is_array($cached)) {
        return $cached;
    }
    try {
        $response = jg_zero_biteship_request('GET', 'v1/trackings/' . rawurlencode($trackingId));
        $history = [];
        foreach ((array) ($response['history'] ?? []) as $h) {
            if (is_array($h) && trim((string) ($h['note'] ?? '')) !== '') {
                $history[] = [
                    'at' => (string) ($h['updated_at'] ?? $h['eventDate'] ?? ''),
                    'note' => mb_substr(trim((string) $h['note']), 0, 300),
                    'status' => (string) ($h['status'] ?? ''),
                ];
            }
        }
        $pdo->prepare('UPDATE zerofoods_checkouts SET biteship_history_json = :h, biteship_history_fetched_at = :f WHERE id = :id')
            ->execute([':h' => jg_zf_json($history), ':f' => jg_zf_utc_sql(), ':id' => $row['id']]);
        return $history;
    } catch (Throwable $error) {
        error_log('Zero Foods tracking history unavailable for ' . $row['checkout_id'] . ': ' . $error->getMessage());
        return is_array($cached) ? $cached : [];
    }
}

function jg_zf_track(PDO $pdo, string $checkoutId, string $token, string $phone, string $ipHash): array
{
    jg_zf_ensure_schema($pdo);
    if ($phone !== '') {
        jg_zf_rate_limit($pdo, 'track|' . $ipHash, 12, 900);
    }
    $checkoutId = strtoupper(trim($checkoutId));
    try {
        $row = jg_zf_checkout_row($pdo, $checkoutId);
    } catch (JGZfNotFoundException) {
        throw new JGZfNotFoundException('We could not find an order with that number and phone.');
    }
    $authorized = ($token !== '' && (hash_equals((string) $row['public_token_hash'], jg_zero_public_token_hash($token)) || hash_equals(jg_zf_view_token($checkoutId), $token)))
        || ($phone !== '' && jg_zf_phones_match($phone, (string) $row['customer_phone']));
    if (!$authorized) {
        throw new JGZfNotFoundException('We could not find an order with that number and phone.');
    }
    $closesAt = jg_zf_tracking_closes_at($row['delivered_at'] ?? null);
    if ($closesAt !== null && time() > $closesAt) {
        throw new JGZfClosedException('This tracking page closed 24 hours after delivery. Message us on WhatsApp if you need help with this order.');
    }
    $events = [];
    foreach (jg_zf_refresh_history($pdo, $row) as $h) {
        $events[] = ['at' => $h['at'], 'note' => $h['note']];
    }
    $stmt = $pdo->prepare('SELECT note, happened_at FROM zerofoods_shipment_events WHERE checkout_row_id = :id ORDER BY happened_at DESC, id DESC LIMIT 60');
    $stmt->execute([':id' => $row['id']]);
    foreach ($stmt->fetchAll() as $e) {
        $events[] = ['at' => jg_zf_atom((string) $e['happened_at']), 'note' => (string) $e['note']];
    }
    usort($events, static fn (array $a, array $b): int => strtotime((string) $b['at']) <=> strtotime((string) $a['at']));
    $seen = [];
    $events = array_values(array_filter($events, static function (array $e) use (&$seen): bool {
        $key = strtolower($e['note']) . '|' . substr((string) $e['at'], 0, 16);
        if (isset($seen[$key])) {
            return false;
        }
        $seen[$key] = true;
        return true;
    }));
    $items = [];
    foreach (jg_zf_checkout_orders($pdo, (int) $row['id']) as $order) {
        foreach ($order['items'] as $item) {
            $items[] = [
                'name' => trim($item['product_name'] . ' ' . $item['option_name']),
                'detail' => (string) $item['size_label'],
                'quantity' => (int) $item['quantity'],
            ];
        }
    }
    return [
        'order_id' => (string) $row['checkout_id'],
        'view_token' => jg_zf_view_token((string) $row['checkout_id']),
        'payment_status' => (string) $row['payment_status'],
        'shipment_status' => (string) $row['biteship_status'],
        'courier' => trim($row['courier_name'] . ' ' . $row['courier_service_name']),
        'waybill_id' => (string) $row['biteship_waybill_id'],
        'destination' => (string) $row['destination_area_name'],
        'payment_total' => (int) round((float) $row['payment_total']),
        'items' => $items,
        'events' => array_slice($events, 0, 40),
        'delivered_at' => jg_zf_atom($row['delivered_at'] ?? null),
        'closes_at' => $closesAt !== null ? gmdate(DATE_ATOM, $closesAt) : null,
        'closed' => false,
        'payment_url' => (string) $row['payment_status'] === 'PAID' ? '' : (string) $row['duitku_payment_url'],
    ];
}

/* ---------------------------------------------------------------- resellers */

function jg_zf_reseller_submit(PDO $pdo, array $body, string $ipHash): array
{
    jg_zf_ensure_schema($pdo);
    if (trim((string) ($body['website'] ?? '')) !== '') {
        return ['received' => true]; // honeypot filled in: quietly accept and drop
    }
    jg_zf_rate_limit($pdo, 'reseller|' . $ipHash, 5, 3600);
    $name = jg_zf_clean_text($body['name'] ?? '', 160);
    $phone = jg_zf_phone_digits($body['phone'] ?? '');
    $city = jg_zf_clean_text($body['city'] ?? '', 120);
    $type = (string) ($body['type'] ?? '');
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    if (mb_strlen($name) < 2 || strlen($phone) < 9 || mb_strlen($city) < 2 || !in_array($type, ['reseller', 'dropshipper', 'cafe', 'distributor'], true)) {
        throw new InvalidArgumentException('Please fill in your name, WhatsApp number, city and what you would like to do.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Please check the email address.');
    }
    $list = static fn (mixed $v, array $allowed): string => implode(', ', array_values(array_intersect($allowed, array_map('strval', (array) $v))));
    $now = jg_zf_utc_sql();
    $pdo->prepare(
        'INSERT INTO zerofoods_reseller_inquiries (name, business, phone, email, city, inquiry_type, volume, brands, channels, message, status, created_at, updated_at)
         VALUES (:name, :business, :phone, :email, :city, :type, :volume, :brands, :channels, :message, "new", :c, :u)'
    )->execute([
        ':name' => $name,
        ':business' => jg_zf_clean_text($body['business'] ?? '', 160),
        ':phone' => $phone,
        ':email' => mb_substr($email, 0, 160),
        ':city' => $city,
        ':type' => $type,
        ':volume' => jg_zf_clean_text($body['volume'] ?? '', 80),
        ':brands' => $list($body['brands'] ?? [], ['ZERO', 'ZFIT', 'Jenang Gemi']),
        ':channels' => $list($body['channels'] ?? [], ['Shop', 'Cafe', 'Marketplace', 'Social', 'Gym']),
        ':message' => jg_zf_clean_text($body['message'] ?? '', 2000, true),
        ':c' => $now,
        ':u' => $now,
    ]);
    analyticsTouchLiveState('zerofoods_reseller_inquiry');
    return ['received' => true];
}

function jg_zf_resellers_list(PDO $pdo, string $status = ''): array
{
    jg_zf_ensure_schema($pdo);
    $sql = 'SELECT * FROM zerofoods_reseller_inquiries' . (in_array($status, JG_ZF_RESELLER_STATUSES, true) ? ' WHERE status = :s' : '') . ' ORDER BY created_at DESC LIMIT 300';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(in_array($status, JG_ZF_RESELLER_STATUSES, true) ? [':s' => $status] : []);
    return array_map(static fn (array $r): array => [
        'id' => (int) $r['id'],
        'name' => (string) $r['name'],
        'business' => (string) $r['business'],
        'phone' => (string) $r['phone'],
        'email' => (string) $r['email'],
        'city' => (string) $r['city'],
        'type' => (string) $r['inquiry_type'],
        'volume' => (string) $r['volume'],
        'brands' => (string) $r['brands'],
        'channels' => (string) $r['channels'],
        'message' => (string) $r['message'],
        'status' => (string) $r['status'],
        'staff_note' => (string) $r['staff_note'],
        'created_at' => jg_zf_atom((string) $r['created_at']),
    ], $stmt->fetchAll());
}

function jg_zf_reseller_update(PDO $pdo, array $body): array
{
    $status = (string) ($body['status'] ?? '');
    if (!in_array($status, JG_ZF_RESELLER_STATUSES, true)) {
        throw new InvalidArgumentException('Unknown reseller status.');
    }
    $pdo->prepare('UPDATE zerofoods_reseller_inquiries SET status = :s, staff_note = :n, updated_at = :u WHERE id = :id')->execute([
        ':s' => $status,
        ':n' => jg_zf_clean_text($body['staff_note'] ?? '', 1000, true),
        ':u' => jg_zf_utc_sql(),
        ':id' => (int) ($body['id'] ?? 0),
    ]);
    return ['updated' => true];
}

/* ---------------------------------------------------------------- dashboard */

function jg_zf_admin_checkouts(PDO $pdo, string $filter = '', int $limit = 50): array
{
    jg_zf_ensure_schema($pdo);
    $where = [
        'unpaid' => 'payment_status <> "PAID"',
        'to_ship' => 'payment_status = "PAID" AND biteship_order_id = ""',
        'in_transit' => 'payment_status = "PAID" AND biteship_order_id <> "" AND delivered_at IS NULL',
        'delivered' => 'delivered_at IS NOT NULL',
    ][$filter] ?? '1 = 1';
    $rows = $pdo->query('SELECT * FROM zerofoods_checkouts WHERE ' . $where . ' ORDER BY created_at DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll();
    return array_map(static function (array $r) use ($pdo): array {
        $stmt = $pdo->prepare('SELECT o.order_id, o.platform, o.net_revenue FROM zerofoods_checkout_orders m INNER JOIN website_orders o ON o.id = m.website_order_id WHERE m.checkout_row_id = :id');
        $stmt->execute([':id' => $r['id']]);
        return [
            'checkout_id' => (string) $r['checkout_id'],
            'customer' => (string) $r['customer_name'],
            'phone' => (string) $r['customer_phone'],
            'destination' => (string) $r['destination_area_name'],
            'courier' => trim($r['courier_name'] . ' ' . $r['courier_service_name']),
            'payment_status' => (string) $r['payment_status'],
            'shipment_status' => (string) $r['biteship_status'],
            'waybill_id' => (string) $r['biteship_waybill_id'],
            'shipment_error' => (string) $r['shipment_error'],
            'items_subtotal' => (int) round((float) $r['items_subtotal']),
            'voucher' => (string) $r['voucher_hint'],
            'voucher_discount' => (int) round((float) $r['voucher_discount']),
            'shipping_price' => (int) round((float) $r['shipping_price']),
            'payment_total' => (int) round((float) $r['payment_total']),
            'brand_orders' => array_map(static fn (array $o): array => [
                'order_id' => (string) $o['order_id'],
                'platform' => (string) $o['platform'],
                'net_revenue' => (int) round((float) $o['net_revenue']),
            ], $stmt->fetchAll()),
            'created_at' => jg_zf_atom((string) $r['created_at']),
            'paid_at' => jg_zf_atom($r['paid_at'] ?? null),
            'delivered_at' => jg_zf_atom($r['delivered_at'] ?? null),
            'tracking_url' => jg_zf_public_site_url() . '/track.html?order=' . rawurlencode((string) $r['checkout_id']) . '&token=' . jg_zf_view_token((string) $r['checkout_id']),
        ];
    }, $rows);
}

/**
 * What still has to be in place before checkout can take real orders. It says which setting is
 * missing, never what a secret is.
 */
function jg_zf_readiness(array $liveCatalog): array
{
    $set = static fn (string ...$pairs): bool => !in_array('', array_map(
        static fn (array $pair): string => jg_zero_commerce_config($pair[0], $pair[1]),
        array_chunk($pairs, 2)
    ), true);
    $noWeight = [];
    foreach ($liveCatalog as $product) {
        $labels = array_column((array) ($product['sizes'] ?? []), 'label', 'id');
        foreach ((array) ($product['options'] ?? []) as $option) {
            foreach ((array) ($option['keys'] ?? []) as $sizeId => $itemKey) {
                $label = (string) ($labels[$sizeId] ?? $sizeId);
                try {
                    jg_zf_shipping_weight(['store' => $product['store'], 'item_key' => $itemKey, 'size_label' => $label], false);
                } catch (RuntimeException) {
                    $noWeight[] = trim($product['name'] . ' ' . ($option['name'] ?? '') . ' ' . $label);
                }
            }
        }
    }
    $steps = [
        ['id' => 'signing_secret', 'label' => 'A signing secret of 32 or more characters (zero_commerce_signing_secret)',
            'ok' => strlen(jg_zero_commerce_config('JG_ZERO_COMMERCE_SIGNING_SECRET', 'zero_commerce_signing_secret')) >= 32],
        ['id' => 'duitku', 'label' => 'Duitku merchant code and key (duitku_merchant_code, duitku_merchant_key)',
            'ok' => $set('JG_DUITKU_MERCHANT_CODE', 'duitku_merchant_code', 'JG_DUITKU_MERCHANT_KEY', 'duitku_merchant_key')],
        ['id' => 'biteship_token', 'label' => 'Biteship API token (biteship_api_token)',
            'ok' => $set('JG_BITESHIP_API_TOKEN', 'biteship_api_token')],
        ['id' => 'biteship_origin', 'label' => 'Pickup address, area, contact name and phone for the courier (biteship_origin_...)',
            'ok' => $set('JG_BITESHIP_ORIGIN_ADDRESS', 'biteship_origin_address', 'JG_BITESHIP_ORIGIN_AREA_ID', 'biteship_origin_area_id', 'JG_BITESHIP_ORIGIN_CONTACT_NAME', 'biteship_origin_contact_name', 'JG_BITESHIP_ORIGIN_CONTACT_PHONE', 'biteship_origin_contact_phone')],
        ['id' => 'biteship_webhook', 'label' => 'Biteship webhook secret (biteship_webhook_secret), with the webhook pointed at this API',
            'ok' => $set('JG_BITESHIP_WEBHOOK_SECRET', 'biteship_webhook_secret')],
        ['id' => 'weights', 'label' => 'A packed weight for every product size on sale (zero_shipping_weights_json, zerofoods_shipping_weights_json)',
            'ok' => $noWeight === [], 'missing' => array_slice($noWeight, 0, 80)],
    ];
    return [
        'ready' => !in_array(false, array_column($steps, 'ok'), true),
        'live' => jg_zero_commerce_mode() === 'production',
        'steps' => $steps,
    ];
}

function jg_zf_admin_overview(PDO $pdo, PDO $skuPdo): array
{
    jg_zf_ensure_schema($pdo);
    $count = static fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();
    $since = jg_zf_utc_sql(time() - 7 * 86400);
    $products = jg_zf_products_load($skuPdo, true);
    $live = jg_zf_build_catalog($products, jg_zf_store_rows($skuPdo), jg_zf_public_site_url());
    $liveIds = array_flip(array_column($live, 'id'));
    $sites = [
        ['id' => 'zerofoods', 'name' => 'Zero Foods', 'url' => jg_zf_public_site_url(), 'role' => 'Hub, shared cart and checkout'],
        ['id' => 'zero', 'name' => 'ZERO', 'url' => (string) (jg_zf_seed_data()['brands']['zero']['url'] ?? 'https://zero.zerofoods.id'), 'role' => 'Brand site'],
        ['id' => 'zfit', 'name' => 'ZFIT', 'url' => (string) (jg_zf_seed_data()['brands']['zfit']['url'] ?? 'https://zfit.zerofoods.id'), 'role' => 'Brand site'],
        ['id' => 'jenanggemi', 'name' => 'Jenang Gemi', 'url' => (string) (jg_zf_seed_data()['brands']['jenanggemi']['url'] ?? 'https://jenanggemi.com'), 'role' => 'Brand site'],
    ];
    foreach ($sites as &$site) {
        $own = $site['id'] === 'zerofoods' ? $products : array_values(array_filter($products, static fn (array $p): bool => $p['brand'] === $site['id']));
        $site['products_total'] = count($own);
        $site['products_live'] = count(array_filter($own, static fn (array $p): bool => isset($liveIds[$p['id']])));
    }
    unset($site);
    return [
        'mode' => jg_zero_commerce_mode(),
        'enabled' => jg_zf_enabled(),
        'readiness' => jg_zf_readiness($live),
        'sites' => $sites,
        'counts' => [
            'paid_7d' => $count('SELECT COUNT(*) FROM zerofoods_checkouts WHERE payment_status = "PAID" AND paid_at >= "' . $since . '"'),
            'revenue_7d' => $count('SELECT COALESCE(ROUND(SUM(items_subtotal)), 0) FROM zerofoods_checkouts WHERE payment_status = "PAID" AND paid_at >= "' . $since . '"'),
            'to_ship' => $count('SELECT COUNT(*) FROM zerofoods_checkouts WHERE payment_status = "PAID" AND biteship_order_id = ""'),
            'in_transit' => $count('SELECT COUNT(*) FROM zerofoods_checkouts WHERE payment_status = "PAID" AND biteship_order_id <> "" AND delivered_at IS NULL'),
            'resellers_new' => $count('SELECT COUNT(*) FROM zerofoods_reseller_inquiries WHERE status = "new"'),
        ],
        'products' => array_map(static fn (array $p): array => $p + ['live' => isset($liveIds[$p['id']])], $products),
        'store_products' => array_map(static function (array $rows): array {
            $slugs = [];
            foreach ($rows as $r) {
                $slugs[(string) $r['product_slug']] = (string) $r['product_name'];
            }
            ksort($slugs);
            return array_map(static fn ($slug, $name): array => ['slug' => (string) $slug, 'name' => $name], array_keys($slugs), $slugs);
        }, jg_zf_store_rows($skuPdo)),
        'labs' => array_keys((array) (jg_zf_seed_data()['labs'] ?? [])),
        // The same reports with words a person can pick from.
        'lab_reports' => array_map(static fn ($id, $lab): array => [
            'id' => (string) $id,
            'product' => (string) (is_array($lab) ? ($lab['product'] ?? '') : ''),
            'tested' => (string) (is_array($lab) ? ($lab['tested'] ?? '') : ''),
        ], array_keys((array) (jg_zf_seed_data()['labs'] ?? [])), array_values((array) (jg_zf_seed_data()['labs'] ?? []))),
    ];
}

/** A5 shipping label for one hub checkout: every brand's items in the parcel, one waybill barcode. */
function jg_zf_shipping_label_html(PDO $pdo, string $checkoutId): string
{
    jg_zf_ensure_schema($pdo);
    $row = jg_zf_checkout_row($pdo, $checkoutId);
    if ((string) $row['biteship_order_id'] === '') {
        throw new RuntimeException('The courier has not been booked for this order yet.');
    }
    $e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $waybill = (string) ($row['biteship_waybill_id'] ?: $row['biteship_tracking_id']);
    $lines = '';
    foreach (jg_zf_checkout_orders($pdo, (int) $row['id']) as $order) {
        $brand = (string) $order['platform'] === 'jenang_gemi_website' ? 'Jenang Gemi' : 'ZERO / ZFIT';
        foreach ($order['items'] as $item) {
            $lines .= '<li><b>' . $e($brand) . '</b> · ' . $e($item['sku']) . ' · '
                . $e(trim($item['product_name'] . ' ' . $item['option_name'] . ' ' . $item['size_label']))
                . ' × ' . (int) $item['quantity'] . '</li>';
        }
    }
    $mode = strtoupper(jg_zero_commerce_mode());
    $route = trim((string) $row['courier_service_name'] . ((string) $row['biteship_routing_code'] !== '' ? ' · ' . $row['biteship_routing_code'] : ''));
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Label ' . $e($row['checkout_id']) . '</title><style>
        @page{size:A5 portrait;margin:7mm}*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif;color:#050505}
        .label{width:100%;min-height:190mm;border:2px solid #000;padding:5mm;display:grid;grid-template-rows:auto auto auto 1fr auto;gap:4mm}
        .top{display:flex;justify-content:space-between;align-items:start;border-bottom:2px solid #000;padding-bottom:3mm}
        h1{margin:0;font-size:22pt;letter-spacing:-.5px}.courier{text-align:right;font-size:15pt;font-weight:800}.route{font-size:12pt}
        .barcode{height:30mm}.barcode svg{width:100%;height:100%}.grid{display:grid;grid-template-columns:1fr 1.7fr;gap:4mm}
        .box{border:1.5px solid #000;padding:3mm}.box h2{font-size:9pt;text-transform:uppercase;margin:0 0 2mm}.box p{font-size:11pt;line-height:1.35;margin:0}
        .recipient strong{font-size:16pt;display:block;margin-bottom:2mm}.items{font-size:9pt;margin:2mm 0 0;padding-left:5mm}
        .foot{display:flex;justify-content:space-between;border-top:1.5px solid #000;padding-top:3mm;font-size:9pt}.test{color:#a00;font-weight:800}
        @media screen{body{background:#ddd;padding:20px}.label{background:#fff;max-width:148mm;margin:auto}}
    </style></head><body><main class="label">
        <section class="top"><div><h1>ZERO FOODS</h1><div>' . $e($row['checkout_id']) . '</div></div><div class="courier">'
            . $e($row['courier_name']) . '<br><span class="route">' . $e($route) . '</span></div></section>
        <div class="barcode">' . ($waybill !== '' ? jg_zero_code128_svg($waybill) : '') . '</div>
        <section class="grid"><div class="box"><h2>From</h2><p><strong>Zero Foods Indonesia</strong><br>'
            . $e(jg_zero_commerce_config('JG_BITESHIP_ORIGIN_ADDRESS', 'biteship_origin_address')) . '</p></div>
        <div class="box recipient"><h2>Deliver to</h2><p><strong>' . $e($row['customer_name']) . '</strong>'
            . $e($row['customer_phone']) . '<br>' . nl2br($e($row['customer_address']))
            . ((string) $row['destination_note'] !== '' ? '<br><em>' . $e($row['destination_note']) . '</em>' : '') . '</p></div></section>
        <section class="box"><h2>Package · ' . $e($row['total_weight_grams']) . ' g</h2><ul class="items">' . $lines . '</ul></section>
        <footer class="foot"><span>Waybill: ' . $e($waybill !== '' ? $waybill : 'not issued yet') . '</span><span class="' . ($mode === 'SANDBOX' ? 'test' : '') . '">' . $e($mode) . '</span></footer>
    </main></body></html>';
}
