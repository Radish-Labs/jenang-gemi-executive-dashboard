<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/sku-db-bootstrap.php';
require_once dirname(__DIR__, 2) . '/astra-stock-bootstrap.php';
require_once dirname(__DIR__, 2) . '/partner-db-bootstrap.php';
require_once dirname(__DIR__, 2) . '/partner-pricing.php';
require_once dirname(__DIR__, 2) . '/partner-billing-bootstrap.php';

jg_admin_require_auth_json();

header('Content-Type: application/json; charset=utf-8');

function jg_partner_fail(string $message, int $status = 422): void
{
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function jg_partner_store_path(): string
{
    $runtimePath = dirname(__DIR__, 2) . '/data/partners.runtime.json';
    if (is_file($runtimePath)) {
        return $runtimePath;
    }

    return $runtimePath;
}

function jg_partner_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function jg_partner_request_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function jg_partner_consume_password_unlock_token(mixed $value): bool
{
    if (jg_god_is_request()) {
        // GOD calls carry no session, so there is no unlock token to consume.
        return true;
    }
    $token = is_string($value) ? trim($value) : '';
    jg_admin_start_session();
    $storedHash = is_string($_SESSION['jg_partner_password_unlock_hash'] ?? null)
        ? (string) $_SESSION['jg_partner_password_unlock_hash']
        : '';
    $expiresAt = (int) ($_SESSION['jg_partner_password_unlock_expires_at'] ?? 0);
    unset(
        $_SESSION['jg_partner_password_unlock_hash'],
        $_SESSION['jg_partner_password_unlock_expires_at']
    );

    if ($token === '' || $storedHash === '' || $expiresAt < time()) {
        return false;
    }

    return hash_equals($storedHash, hash('sha256', $token));
}

function jg_partner_read_database(): array
{
    $pdo = jg_partner_db();
    if ($pdo instanceof PDO) {
        $stmt = $pdo->query(
            'SELECT code, name, partner_slug, notes, selected_skus_json, pricing_json, partner_class, contact_email, contact_phone, contact_address, billing_period_type, discount_enabled, discount_percent, password_hash, password_updated_at,
                    password_reset_key_hash, password_reset_key_created_at, password_reset_token_hash, password_reset_token_expires_at,
                    created_at, updated_at
             FROM partner_profiles
             ORDER BY updated_at DESC, code ASC'
        );

        $partners = [];
        $updatedAt = '';
        foreach ($stmt->fetchAll() as $row) {
            $selectedSkus = json_decode((string) ($row['selected_skus_json'] ?? ''), true);
            $pricing = json_decode((string) ($row['pricing_json'] ?? ''), true);
            $updatedAt = max($updatedAt, (string) ($row['updated_at'] ?? ''));
            $partners[] = [
                'code' => (string) ($row['code'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'partner_slug' => (string) ($row['partner_slug'] ?? ''),
                'store_path' => '/' . trim((string) ($row['partner_slug'] ?? ''), '/') . '/',
                'notes' => (string) ($row['notes'] ?? ''),
                'selected_skus' => is_array($selectedSkus) ? array_values(array_filter(array_map('strval', $selectedSkus))) : [],
                'pricing' => is_array($pricing) ? $pricing : [],
                'partner_class' => strtoupper((string) ($row['partner_class'] ?? 'B')) === 'A' ? 'A' : 'B',
                'contact_email' => (string) ($row['contact_email'] ?? ''),
                'contact_phone' => (string) ($row['contact_phone'] ?? ''),
                'contact_address' => (string) ($row['contact_address'] ?? ''),
                'billing_period_type' => jg_admin_partner_billing_period_type($row['billing_period_type'] ?? null),
                'discount_enabled' => (bool) ($row['discount_enabled'] ?? false),
                'discount_percent' => jg_partner_discount_percent($row),
                'password_hash' => (string) ($row['password_hash'] ?? ''),
                'password_updated_at' => (string) ($row['password_updated_at'] ?? ''),
                'password_reset_key_hash' => (string) ($row['password_reset_key_hash'] ?? ''),
                'password_reset_key_created_at' => (string) ($row['password_reset_key_created_at'] ?? ''),
                'password_reset_token_hash' => (string) ($row['password_reset_token_hash'] ?? ''),
                'password_reset_token_expires_at' => (string) ($row['password_reset_token_expires_at'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }

        return [
            'meta' => [
                'version' => 'mysql',
                'updated_at' => $updatedAt,
            ],
            'partners' => $partners,
        ];
    }

    $path = jg_partner_store_path();
    $fallbackPath = dirname(__DIR__, 2) . '/data/partners.json';
    $readPath = is_file($path) ? $path : $fallbackPath;
    if (!is_file($readPath)) {
        return [
            'meta' => [
                'version' => '1.00.00',
                'updated_at' => '',
            ],
            'partners' => [],
        ];
    }

    $raw = @file_get_contents($readPath);
    if (!is_string($raw) || trim($raw) === '') {
        return [
            'meta' => [
                'version' => '1.00.00',
                'updated_at' => '',
            ],
            'partners' => [],
        ];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        jg_partner_fail('Partner registry is unreadable.', 500);
    }

    $decoded['meta'] = is_array($decoded['meta'] ?? null) ? $decoded['meta'] : ['version' => '1.00.00', 'updated_at' => ''];
    $decoded['partners'] = array_values(array_filter($decoded['partners'] ?? [], 'is_array'));

    return $decoded;
}

function jg_partner_write_database(array $database): void
{
    $pdo = jg_partner_db();
    if ($pdo instanceof PDO) {
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM partner_profiles');
            $stmt = $pdo->prepare(
                'INSERT INTO partner_profiles
                    (code, name, partner_slug, notes, selected_skus_json, pricing_json, partner_class, contact_email, contact_phone, contact_address, billing_period_type, discount_enabled, discount_percent, password_hash, password_updated_at,
                     password_reset_key_hash, password_reset_key_created_at, password_reset_token_hash, password_reset_token_expires_at,
                     created_at, updated_at)
                 VALUES
                    (:code, :name, :partner_slug, :notes, :selected_skus_json, :pricing_json, :partner_class, :contact_email, :contact_phone, :contact_address, :billing_period_type, :discount_enabled, :discount_percent, :password_hash, :password_updated_at,
                     :password_reset_key_hash, :password_reset_key_created_at, :password_reset_token_hash, :password_reset_token_expires_at,
                     :created_at, :updated_at)'
            );

            foreach ($database['partners'] ?? [] as $partner) {
                if (!is_array($partner)) {
                    continue;
                }
                $stmt->execute([
                    ':code' => (string) ($partner['code'] ?? ''),
                    ':name' => (string) ($partner['name'] ?? ''),
                    ':partner_slug' => (string) ($partner['partner_slug'] ?? ''),
                    ':notes' => (string) ($partner['notes'] ?? ''),
                    ':selected_skus_json' => json_encode(array_values(array_filter((array) ($partner['selected_skus'] ?? []), 'is_string')), JSON_UNESCAPED_SLASHES),
                    ':pricing_json' => json_encode((array) ($partner['pricing'] ?? []), JSON_UNESCAPED_SLASHES),
                    ':partner_class' => strtoupper((string) ($partner['partner_class'] ?? 'B')) === 'A' ? 'A' : 'B',
                    ':contact_email' => (string) ($partner['contact_email'] ?? ''),
                    ':contact_phone' => (string) ($partner['contact_phone'] ?? ''),
                    ':contact_address' => (string) ($partner['contact_address'] ?? ''),
                    ':billing_period_type' => jg_admin_partner_billing_period_type($partner['billing_period_type'] ?? null),
                    ':discount_enabled' => jg_partner_discount_enabled($partner) ? 1 : 0,
                    ':discount_percent' => jg_partner_discount_percent($partner),
                    ':password_hash' => (string) ($partner['password_hash'] ?? ''),
                    ':password_updated_at' => trim((string) ($partner['password_updated_at'] ?? '')) !== '' ? gmdate('Y-m-d H:i:s', strtotime((string) ($partner['password_updated_at'] ?? jg_partner_now()))) : null,
                    ':password_reset_key_hash' => (string) ($partner['password_reset_key_hash'] ?? ''),
                    ':password_reset_key_created_at' => trim((string) ($partner['password_reset_key_created_at'] ?? '')) !== '' ? gmdate('Y-m-d H:i:s', strtotime((string) ($partner['password_reset_key_created_at'] ?? jg_partner_now()))) : null,
                    ':password_reset_token_hash' => (string) ($partner['password_reset_token_hash'] ?? ''),
                    ':password_reset_token_expires_at' => trim((string) ($partner['password_reset_token_expires_at'] ?? '')) !== '' ? gmdate('Y-m-d H:i:s', strtotime((string) ($partner['password_reset_token_expires_at'] ?? jg_partner_now()))) : null,
                    ':created_at' => gmdate('Y-m-d H:i:s', strtotime((string) ($partner['created_at'] ?? jg_partner_now()))),
                    ':updated_at' => gmdate('Y-m-d H:i:s', strtotime((string) ($partner['updated_at'] ?? jg_partner_now()))),
                ]);
            }

            $pdo->commit();
            return;
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jg_partner_fail('Unable to save partner registry.', 500);
        }
    }

    $path = jg_partner_store_path();
    $encoded = json_encode($database, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($encoded)) {
        jg_partner_fail('Unable to save partner registry.', 500);
    }

    if (@file_put_contents($path, $encoded . PHP_EOL, LOCK_EX) === false) {
        jg_partner_fail('Unable to save partner registry.', 500);
    }
}

function jg_partner_bump_version(string $version): string
{
    if (!preg_match('/^(\d+)\.(\d{2})\.(\d{2})$/', $version, $matches)) {
        return '1.00.00';
    }

    $major = (int) $matches[1];
    $middle = (int) $matches[2];
    $patch = (int) $matches[3] + 1;
    if ($patch > 99) {
        $patch = 0;
        $middle += 1;
    }

    return sprintf('%d.%02d.%02d', $major, $middle, $patch);
}

function jg_partner_touch_meta(array &$database): void
{
    $currentVersion = trim((string) ($database['meta']['version'] ?? '1.00.00'));
    $database['meta']['version'] = jg_partner_bump_version($currentVersion);
    $database['meta']['updated_at'] = jg_partner_now();
}

function jg_partner_normalize_text(mixed $value, string $label, int $maxLength = 160, bool $required = true): string
{
    $normalized = trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    if ($normalized === '') {
        if ($required) {
            jg_partner_fail($label . ' is required.');
        }

        return '';
    }

    if (mb_strlen($normalized) > $maxLength) {
        jg_partner_fail($label . ' is too long.');
    }

    return $normalized;
}

function jg_partner_normalize_password(mixed $value): string
{
    $password = trim((string) $value);
    if ($password === '') {
        return '';
    }
    if (strlen($password) < 8) {
        jg_partner_fail('Portal password must be at least 8 characters.');
    }
    if (strlen($password) > 160) {
        jg_partner_fail('Portal password is too long.');
    }

    return $password;
}

function jg_partner_generate_password_reset_key(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $segments = ['JGR'];

    for ($segmentIndex = 0; $segmentIndex < 3; $segmentIndex += 1) {
        $segment = '';
        for ($charIndex = 0; $charIndex < 4; $charIndex += 1) {
            $segment .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $segments[] = $segment;
    }

    return implode('-', $segments);
}

function jg_partner_slugify(string $value): string
{
    $slug = strtolower(trim($value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    return $slug !== '' ? $slug : 'partner';
}

function jg_partner_code_exists(array $database, string $candidate, ?string $currentCode = null): bool
{
    foreach ($database['partners'] ?? [] as $partner) {
        $existingCode = (string) ($partner['code'] ?? '');
        if ($existingCode === '') {
            continue;
        }
        if ($currentCode !== null && $currentCode !== '' && $existingCode === $currentCode) {
            continue;
        }
        if ($existingCode === $candidate) {
            return true;
        }
    }

    return false;
}

function jg_partner_code_normalize(mixed $value, array $database, ?string $currentCode = null): string
{
    $normalized = strtoupper(trim((string) $value));
    $normalized = preg_replace('/[^A-Z0-9-]+/', '-', $normalized) ?? '';
    $normalized = trim((string) $normalized, '-');

    if ($normalized === '') {
        jg_partner_fail('Partner code is required.');
    }
    if (strlen($normalized) < 10) {
        jg_partner_fail('Partner code must be at least 10 characters.');
    }
    if (strlen($normalized) > 64) {
        jg_partner_fail('Partner code is too long.');
    }
    if (jg_partner_code_exists($database, $normalized, $currentCode)) {
        jg_partner_fail('That partner code is already in use.');
    }

    return $normalized;
}

function jg_partner_generate_code(array $database, ?string $currentCode = null): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    do {
        $segments = ['JGP'];
        for ($segmentIndex = 0; $segmentIndex < 3; $segmentIndex += 1) {
            $segment = '';
            for ($charIndex = 0; $charIndex < 4; $charIndex += 1) {
                $segment .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $segments[] = $segment;
        }
        $candidate = implode('-', $segments);
    } while (jg_partner_code_exists($database, $candidate, $currentCode));

    return $candidate;
}

function jg_partner_product_name_map(): array
{
    $path = dirname(__DIR__, 2) . '/sku-product-names.json';
    if (!is_file($path)) {
        return [];
    }

    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function jg_partner_table_has_column(PDO $pdo, string $tableName, string $columnName): bool
{
    static $cache = [];

    $cacheKey = $tableName . '.' . $columnName;
    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $stmt->execute([
            ':table_name' => $tableName,
            ':column_name' => $columnName,
        ]);
        $cache[$cacheKey] = (int) $stmt->fetchColumn() > 0;
    } catch (Throwable) {
        $cache[$cacheKey] = false;
    }

    return $cache[$cacheKey];
}

function jg_partner_astra_select(PDO $pdo): string
{
    foreach (['astra_value', 'astra', 'astra_unit'] as $columnName) {
        if (jg_partner_table_has_column($pdo, 'sku_skus', $columnName)) {
            return 's.`' . $columnName . '` AS astra_value';
        }
    }

    foreach (['astra_value', 'astra', 'astra_unit'] as $columnName) {
        if (jg_partner_table_has_column($pdo, 'sku_units', $columnName)) {
            return 'u.`' . $columnName . '` AS astra_value';
        }
    }

    return 'NULL AS astra_value';
}

function jg_partner_billable_unit_count(float $volume, mixed $astraValue): float
{
    $astra = is_numeric($astraValue) ? (float) $astraValue : 0.0;
    if ($volume <= 0 || $astra <= 0) {
        return 1.0;
    }

    return max(1.0, round($volume / $astra, 4));
}

function jg_partner_decimal_string(mixed $value): string
{
    if (!is_numeric($value) || (float) $value <= 0) {
        return '';
    }

    $formatted = number_format((float) $value, 4, '.', '');
    return rtrim(rtrim($formatted, '0'), '.');
}

function jg_partner_sku_catalog(PDO $pdo): array
{
    jg_astra_stock_sync($pdo);

    $productNameMap = jg_partner_product_name_map();
    $astraSelect = jg_partner_astra_select($pdo);
    $stmt = $pdo->query(
        'SELECT
            s.sku,
            s.tag,
            s.brand_id,
            b.name AS brand_name,
            b.code AS brand_code,
            s.product_id,
            p.name AS product_name,
            p.code AS product_code,
            f.name AS flavor_name,
            u.name AS unit_name,
            s.volume,
            s.sale_price,
            ' . $astraSelect . ',
            s.current_stock
         FROM sku_skus s
         INNER JOIN sku_brands b ON b.id = s.brand_id
         INNER JOIN sku_products p ON p.id = s.product_id
         INNER JOIN sku_flavors f ON f.id = s.flavor_id
         INNER JOIN sku_units u ON u.id = s.unit_id
         ORDER BY b.name, p.name, s.sku'
    );

    $brands = [];
    $skus = [];

    foreach ($stmt->fetchAll() as $row) {
        $sku = (string) ($row['sku'] ?? '');
        $baseProductName = (string) ($row['product_name'] ?? '');
        $displayProductName = trim((string) ($productNameMap[$sku] ?? '')) ?: $baseProductName;
        $brandId = (string) ($row['brand_id'] ?? '');
        $productId = (string) ($row['product_id'] ?? '');
        $productKey = $brandId . '::' . ($productId !== '' ? $productId : $baseProductName);
        $flavorName = (string) ($row['flavor_name'] ?? '');
        $isUnflavored = strtoupper($flavorName) === 'UNFLAVORED';
        $volume = (float) ($row['volume'] ?? 0);
        $astraValue = is_numeric($row['astra_value'] ?? null) ? (float) $row['astra_value'] : 0.0;
        $unitCount = jg_partner_billable_unit_count($volume, $astraValue);
        $sizeLabel = number_format($volume, 1, '.', '') . ' ' . (string) ($row['unit_name'] ?? '');
        $labelParts = [$displayProductName];
        if (!$isUnflavored && $flavorName !== '') {
            $labelParts[] = $flavorName;
        }
        $labelParts[] = $sizeLabel;

        $skuRow = [
            'sku' => $sku,
            'tag' => (string) ($row['tag'] ?? ''),
            'brand_id' => $brandId,
            'brand_name' => (string) ($row['brand_name'] ?? ''),
            'brand_code' => (string) ($row['brand_code'] ?? ''),
            'product_id' => $productId,
            'product_key' => $productKey,
            'product_name' => $displayProductName,
            'base_product_name' => $baseProductName,
            'product_code' => (string) ($row['product_code'] ?? ''),
            'flavor_name' => $flavorName,
            'unit_name' => (string) ($row['unit_name'] ?? ''),
            'volume' => number_format($volume, 1, '.', ''),
            'sale_price' => max(0.0, (float) ($row['sale_price'] ?? 0)),
            'astra_value' => jg_partner_decimal_string($astraValue),
            'unit_count' => $unitCount,
            'size_label' => $sizeLabel,
            'label' => implode(' · ', array_filter($labelParts, static fn ($value) => trim((string) $value) !== '')),
            'current_stock' => (int) ($row['current_stock'] ?? 0),
        ];

        $brandId = $skuRow['brand_id'];
        $productKey = $skuRow['product_key'];

        if (!isset($brands[$brandId])) {
            $brands[$brandId] = [
                'id' => $brandId,
                'name' => $skuRow['brand_name'],
                'code' => $skuRow['brand_code'],
                'products' => [],
            ];
        }

        if (!isset($brands[$brandId]['products'][$productKey])) {
            $brands[$brandId]['products'][$productKey] = [
                'id' => $productKey,
                'product_id' => $skuRow['product_id'],
                'name' => $baseProductName,
                'display_name' => $baseProductName,
                'code' => $skuRow['product_code'],
                'sku_count' => 0,
            ];
        }

        $brands[$brandId]['products'][$productKey]['sku_count'] += 1;
        $skus[] = $skuRow;
    }

    $catalogBrands = [];
    foreach ($brands as $brand) {
        $brand['products'] = array_values($brand['products']);
        usort($brand['products'], static fn (array $left, array $right): int => strcmp((string) $left['name'], (string) $right['name']));
        $catalogBrands[] = $brand;
    }

    usort($catalogBrands, static fn (array $left, array $right): int => strcmp((string) $left['name'], (string) $right['name']));

    return [
        'brands' => $catalogBrands,
        'skus' => $skus,
    ];
}

function jg_partner_find_partner(array $database, string $code): ?array
{
    foreach ($database['partners'] ?? [] as $partner) {
        if ((string) ($partner['code'] ?? '') === $code) {
            return $partner;
        }
    }

    return null;
}

function jg_partner_enrich_record(array $partner, array $catalog): array
{
    $skuIndex = [];
    foreach ($catalog['skus'] ?? [] as $sku) {
        $skuIndex[(string) ($sku['sku'] ?? '')] = $sku;
    }
    $pricing = is_array($partner['pricing'] ?? null) ? $partner['pricing'] : [];

    $selectedSkuCodes = array_values(array_unique(array_filter(array_map(
        static fn ($value): string => trim((string) $value),
        (array) ($partner['selected_skus'] ?? [])
    ))));

    $selectedSkus = [];
    $companies = [];
    $companyNames = [];
    $productAccess = [];
    $brandIds = [];
    $productIds = [];

    foreach ($selectedSkuCodes as $skuCode) {
        if (!isset($skuIndex[$skuCode])) {
            continue;
        }

        $sku = $skuIndex[$skuCode];
        $partnerSkuPrice = jg_partner_effective_sku_price($partner, $sku, $pricing);
        $sku['partner_unit_price'] = $partnerSkuPrice;
        $sku['partner_price'] = $partnerSkuPrice;
        $selectedSkus[] = $sku;

        $brandId = (string) ($sku['brand_id'] ?? '');
        $brandName = (string) ($sku['brand_name'] ?? '');
        $productId = (string) ($sku['product_id'] ?? '');
        $productKey = (string) ($sku['product_key'] ?? '');
        $productName = (string) ($sku['base_product_name'] ?? $sku['product_name'] ?? '');
        $sizeLabel = (string) ($sku['size_label'] ?? '');

        $brandIds[$brandId] = $brandId;
        $productIds[$productId] = $productId;
        if ($productKey !== '') {
            $productIds[$productKey] = $productKey;
        }
        $companyNames[$brandName] = $brandName;

        if (!isset($companies[$brandId])) {
            $companies[$brandId] = [
                'id' => $brandId,
                'name' => $brandName,
            ];
        }

        if (!isset($productAccess[$brandName])) {
            $productAccess[$brandName] = [];
        }

        if (!isset($productAccess[$brandName][$productName])) {
            $productAccess[$brandName][$productName] = [
                'enabled' => true,
                'sizes' => [],
                'sku_codes' => [],
            ];
        }

        $productAccess[$brandName][$productName]['sizes'][$sizeLabel] = $sizeLabel;
        $productAccess[$brandName][$productName]['sku_codes'][$skuCode] = $skuCode;
    }

    foreach ($productAccess as $brandName => $products) {
        foreach ($products as $productName => $access) {
            $productAccess[$brandName][$productName]['sizes'] = array_values($access['sizes']);
            sort($productAccess[$brandName][$productName]['sizes']);
            $productAccess[$brandName][$productName]['sku_codes'] = array_values($access['sku_codes']);
            sort($productAccess[$brandName][$productName]['sku_codes']);
        }
    }

    $partner['selected_skus'] = $selectedSkuCodes;
    $partner['selected_brand_ids'] = array_values($brandIds);
    $partner['selected_product_ids'] = array_values($productIds);
    $partner['selected_product_keys'] = array_values(array_unique(array_filter(array_map(
        static fn (array $sku): string => trim((string) ($sku['product_key'] ?? '')),
        $selectedSkus
    ))));
    $partner['companies'] = array_values($companyNames);
    $partner['company_records'] = array_values($companies);
    $partner['product_access'] = $productAccess;
    $partner['pricing'] = $pricing;
    $passwordHash = (string) ($partner['password_hash'] ?? '');
    $partner['password_configured'] = $passwordHash !== '';
    $partner['password_updated_at'] = (string) ($partner['password_updated_at'] ?? '');
    $partner['password_reset_key_active'] = trim((string) ($partner['password_reset_key_hash'] ?? '')) !== '';
    $partner['password_reset_key_created_at'] = (string) ($partner['password_reset_key_created_at'] ?? '');
    unset($partner['password_hash']);
    unset($partner['password_reset_key_hash'], $partner['password_reset_token_hash'], $partner['password_reset_token_expires_at']);
    $partner['selected_sku_records'] = $selectedSkus;
    $partner['store_path'] = '/' . trim((string) ($partner['partner_slug'] ?? ''), '/') . '/';

    return $partner;
}

function jg_partner_validate_selected_skus(array $selectedSkus, array $catalog): array
{
    $normalized = array_values(array_unique(array_filter(array_map(
        static fn ($value): string => trim((string) $value),
        $selectedSkus
    ))));

    if ($normalized === []) {
        jg_partner_fail('Select at least one SKU for the partner.');
    }

    $catalogIndex = [];
    foreach ($catalog['skus'] ?? [] as $sku) {
        $catalogIndex[(string) ($sku['sku'] ?? '')] = $sku;
    }

    $records = [];
    foreach ($normalized as $skuCode) {
        if (!isset($catalogIndex[$skuCode])) {
            jg_partner_fail('One or more selected SKUs are no longer available in the SKU database.');
        }

        $records[] = $catalogIndex[$skuCode];
    }

    return $records;
}

function jg_partner_normalize_pricing(mixed $value, array $selectedSkuRecords, array $existingPricing = []): array
{
    $incoming = is_array($value) ? $value : [];
    $pricing = [];

    foreach ($selectedSkuRecords as $sku) {
        if (!is_array($sku)) {
            continue;
        }

        $skuCode = trim((string) ($sku['sku'] ?? ''));
        if ($skuCode === '') {
            continue;
        }

        $raw = $incoming[$skuCode] ?? $existingPricing[$skuCode] ?? 0;
        if (is_string($raw)) {
            $raw = preg_replace('/[^0-9.\-]/', '', $raw) ?? '0';
        }
        if (!is_numeric($raw)) {
            jg_partner_fail('Partner pricing values must be numeric.');
        }

        $pricing[$skuCode] = max(0.0, round((float) $raw, 2));
    }

    ksort($pricing);
    return $pricing;
}

function jg_partner_normalize_discount_settings(array $payload, ?array $existing = null): array
{
    $enabledSource = array_key_exists('discount_enabled', $payload)
        ? $payload['discount_enabled']
        : ($existing['discount_enabled'] ?? false);
    $percentSource = array_key_exists('discount_percent', $payload)
        ? $payload['discount_percent']
        : ($existing['discount_percent'] ?? 0);

    if (is_string($percentSource)) {
        $percentSource = preg_replace('/[^0-9.\-]/', '', $percentSource) ?? '0';
    }
    if (!is_numeric($percentSource)) {
        jg_partner_fail('Partner discount must be numeric.');
    }

    $percent = round((float) $percentSource, 2);
    if ($percent < 0 || $percent > 100) {
        jg_partner_fail('Partner discount must be between 0 and 100 percent.');
    }

    return [
        'discount_enabled' => filter_var($enabledSource, FILTER_VALIDATE_BOOLEAN),
        'discount_percent' => $percent,
    ];
}

function jg_partner_build_record(array $payload, array $database, array $catalog, ?array $existing = null): array
{
    $name = jg_partner_normalize_text($payload['name'] ?? null, 'Partner name');
    $slugSource = jg_partner_normalize_text($payload['partner_slug'] ?? $name, 'Partner page slug', 160, false);
    $partnerSlug = jg_partner_slugify($slugSource !== '' ? $slugSource : $name);
    $notes = jg_partner_normalize_text($payload['notes'] ?? null, 'Notes', 300, false);
    $partnerClass = strtoupper(trim((string) ($payload['partner_class'] ?? $existing['partner_class'] ?? 'B'))) === 'A' ? 'A' : 'B';
    if (in_array(mb_strtolower(trim($name)), ['baggos', 'baggos media', 'orezz'], true)
        || in_array(mb_strtolower(trim($partnerSlug)), ['baggos', 'baggosmedia', 'orezz'], true)) {
        $partnerClass = 'A';
    }
    $contactEmail = strtolower(jg_partner_normalize_text($payload['contact_email'] ?? $existing['contact_email'] ?? '', 'Email address', 190, false));
    if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        jg_partner_fail('Enter a valid partner email address.');
    }
    $contactPhone = jg_partner_normalize_text($payload['contact_phone'] ?? $existing['contact_phone'] ?? '', 'Phone number', 64, false);
    $contactAddress = trim((string) ($payload['contact_address'] ?? $existing['contact_address'] ?? ''));
    if (mb_strlen($contactAddress) > 2000) jg_partner_fail('Address must be 2,000 characters or fewer.');
    if ($partnerClass === 'B' && ($contactEmail === '' || $contactPhone === '' || $contactAddress === '')) {
        jg_partner_fail('Class B partners require an email address, phone number, and full address.');
    }
    $selectedSkuRecords = jg_partner_validate_selected_skus((array) ($payload['selected_skus'] ?? []), $catalog);

    foreach ($database['partners'] ?? [] as $partner) {
        if (!is_array($partner)) {
            continue;
        }

        if ((string) ($partner['partner_slug'] ?? '') !== $partnerSlug) {
            continue;
        }

        if ((string) ($partner['code'] ?? '') === (string) ($existing['code'] ?? '')) {
            continue;
        }

        jg_partner_fail('That partner page slug is already in use.');
    }

    $currentCode = (string) ($existing['code'] ?? '');
    $requestedCode = trim((string) ($payload['code'] ?? ''));
    $code = $requestedCode !== ''
        ? jg_partner_code_normalize($requestedCode, $database, $currentCode)
        : ($currentCode !== '' ? $currentCode : jg_partner_generate_code($database));
    $createdAt = (string) ($existing['created_at'] ?? jg_partner_now());
    $updatedAt = jg_partner_now();
    $portalPassword = jg_partner_normalize_password($payload['portal_password'] ?? '');
    $passwordHash = (string) ($existing['password_hash'] ?? '');
    $passwordUpdatedAt = (string) ($existing['password_updated_at'] ?? '');
    $resetKeyHash = (string) ($existing['password_reset_key_hash'] ?? '');
    $resetKeyCreatedAt = (string) ($existing['password_reset_key_created_at'] ?? '');
    $resetTokenHash = (string) ($existing['password_reset_token_hash'] ?? '');
    $resetTokenExpiresAt = (string) ($existing['password_reset_token_expires_at'] ?? '');
    if ($portalPassword !== '') {
        $passwordHash = password_hash($portalPassword, PASSWORD_DEFAULT);
        $passwordUpdatedAt = $updatedAt;
        $resetKeyHash = '';
        $resetKeyCreatedAt = '';
        $resetTokenHash = '';
        $resetTokenExpiresAt = '';
    } elseif ($existing === null) {
        jg_partner_fail('Initial portal password is required.');
    }

    $selectedSkuCodes = array_map(static fn (array $row): string => (string) ($row['sku'] ?? ''), $selectedSkuRecords);
    $existingPricing = is_array($existing['pricing'] ?? null) ? $existing['pricing'] : [];
    $pricing = jg_partner_normalize_pricing($payload['pricing'] ?? $existingPricing, $selectedSkuRecords, $existingPricing);
    $discountSettings = jg_partner_normalize_discount_settings($payload, $existing);
    $billingPeriodType = jg_admin_partner_billing_period_type(
        $payload['billing_period_type'] ?? $existing['billing_period_type'] ?? null
    );

    return [
        'code' => $code,
        'name' => $name,
        'partner_slug' => $partnerSlug,
        'store_path' => '/' . $partnerSlug . '/',
        'notes' => $notes,
        'selected_skus' => $selectedSkuCodes,
        'pricing' => $pricing,
        'partner_class' => $partnerClass,
        'contact_email' => $contactEmail,
        'contact_phone' => $contactPhone,
        'contact_address' => $contactAddress,
        'billing_period_type' => $billingPeriodType,
        'discount_enabled' => $discountSettings['discount_enabled'],
        'discount_percent' => $discountSettings['discount_percent'],
        'password_hash' => $passwordHash,
        'password_updated_at' => $passwordUpdatedAt,
        'password_reset_key_hash' => $resetKeyHash,
        'password_reset_key_created_at' => $resetKeyCreatedAt,
        'password_reset_token_hash' => $resetTokenHash,
        'password_reset_token_expires_at' => $resetTokenExpiresAt,
        'created_at' => $createdAt,
        'updated_at' => $updatedAt,
    ];
}

function jg_partner_response(array $database, array $catalog, ?array $partner = null, array $extra = []): void
{
    $enrichedPartners = array_map(
        static fn (array $row): array => jg_partner_enrich_record($row, $catalog),
        array_values($database['partners'] ?? [])
    );

    $response = [
        'database' => [
            'meta' => $database['meta'] ?? ['version' => '1.00.00', 'updated_at' => ''],
            'partners' => $enrichedPartners,
        ],
        'sku_catalog' => $catalog,
    ];

    if ($partner !== null) {
        $response['partner'] = jg_partner_enrich_record($partner, $catalog);
    }

    foreach ($extra as $key => $value) {
        $response[$key] = $value;
    }

    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $skuPdo = jg_sku_db();
    $skuCatalog = jg_partner_sku_catalog($skuPdo);
} catch (Throwable $throwable) {
    jg_partner_fail('Unable to read the SKU database for partner setup.', 500);
}

$database = jg_partner_read_database();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $code = trim((string) ($_GET['code'] ?? ''));
    if ($code !== '') {
        $partner = jg_partner_find_partner($database, $code);
        if ($partner === null) {
            jg_partner_fail('Partner not found.', 404);
        }

        jg_partner_response($database, $skuCatalog, $partner);
    }

    jg_partner_response($database, $skuCatalog);
}

if ($method !== 'POST') {
    jg_partner_fail('Method not allowed.', 405);
}

$request = jg_partner_request_body();
$action = trim((string) ($request['action'] ?? ''));

if ($action === 'create') {
    $record = jg_partner_build_record($request, $database, $skuCatalog);
    $database['partners'][] = $record;
    jg_partner_touch_meta($database);
    jg_partner_write_database($database);
    jg_partner_response($database, $skuCatalog, $record);
}

if ($action === 'update') {
    $currentCode = trim((string) ($request['current_code'] ?? $request['code'] ?? ''));
    if ($currentCode === '') {
        jg_partner_fail('Partner code is required.');
    }
    if (
        trim((string) ($request['portal_password'] ?? '')) !== ''
        && !jg_partner_consume_password_unlock_token($request['partner_password_unlock_token'] ?? null)
    ) {
        jg_partner_fail('Branch Tier Access is required to reset a partner password.', 403);
    }

    $matchIndex = null;
    $existing = null;
    foreach ($database['partners'] ?? [] as $index => $partner) {
        if ((string) ($partner['code'] ?? '') === $currentCode) {
            $matchIndex = $index;
            $existing = $partner;
            break;
        }
    }

    if ($matchIndex === null || !is_array($existing)) {
        jg_partner_fail('Partner not found.', 404);
    }

    $database['partners'][$matchIndex] = jg_partner_build_record($request, $database, $skuCatalog, $existing);
    jg_partner_touch_meta($database);
    jg_partner_write_database($database);
    $billingPdo = jg_admin_partner_billing_db();
    $billingPartnerCode = (string) ($database['partners'][$matchIndex]['code'] ?? $currentCode);
    $billingPeriodType = (string) ($database['partners'][$matchIndex]['billing_period_type'] ?? 'calendar_week');
    jg_admin_partner_billing_rebucket_partner(
        $billingPdo,
        $billingPartnerCode,
        $billingPeriodType
    );
    jg_admin_partner_billing_merge_duplicate_periods(
        $billingPdo,
        $billingPartnerCode,
        $billingPeriodType
    );
    jg_partner_response($database, $skuCatalog, $database['partners'][$matchIndex]);
}

if ($action === 'create_password_reset_key') {
    if (!jg_partner_consume_password_unlock_token($request['partner_password_unlock_token'] ?? null)) {
        jg_partner_fail('Branch Tier Access is required to create a partner reset key.', 403);
    }

    $code = trim((string) ($request['code'] ?? ''));
    if ($code === '') {
        jg_partner_fail('Partner code is required.');
    }

    $matchIndex = null;
    foreach ($database['partners'] ?? [] as $index => $partner) {
        if ((string) ($partner['code'] ?? '') === $code) {
            $matchIndex = $index;
            break;
        }
    }

    if ($matchIndex === null || !is_array($database['partners'][$matchIndex] ?? null)) {
        jg_partner_fail('Partner not found.', 404);
    }

    $now = jg_partner_now();
    $resetKey = jg_partner_generate_password_reset_key();
    $database['partners'][$matchIndex]['password_reset_key_hash'] = password_hash($resetKey, PASSWORD_DEFAULT);
    $database['partners'][$matchIndex]['password_reset_key_created_at'] = $now;
    $database['partners'][$matchIndex]['password_reset_token_hash'] = '';
    $database['partners'][$matchIndex]['password_reset_token_expires_at'] = '';
    $database['partners'][$matchIndex]['updated_at'] = $now;
    jg_partner_touch_meta($database);
    jg_partner_write_database($database);
    jg_partner_response($database, $skuCatalog, $database['partners'][$matchIndex], [
        'password_reset_key' => $resetKey,
        'password_reset_key_expires_in_hours' => 24,
    ]);
}

if ($action === 'delete') {
    $code = trim((string) ($request['code'] ?? ''));
    if ($code === '') {
        jg_partner_fail('Partner code is required.');
    }

    $database['partners'] = array_values(array_filter(
        $database['partners'] ?? [],
        static fn (array $partner): bool => (string) ($partner['code'] ?? '') !== $code
    ));

    jg_partner_touch_meta($database);
    jg_partner_write_database($database);
    jg_partner_response($database, $skuCatalog);
}

jg_partner_fail('Unknown action.', 400);
