<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/sku-db-bootstrap.php';
require_once dirname(__DIR__, 2) . '/product-costs-bootstrap.php';
require_once dirname(__DIR__, 2) . '/analytics-bootstrap.php';
require_once dirname(__DIR__, 2) . '/executive-context.php';
require_once dirname(__DIR__, 2) . '/sales-summary-stability.php';
require_once dirname(__DIR__, 2) . '/sales-flavor-scope.php';
require_once dirname(__DIR__, 2) . '/website-commerce-bootstrap.php';
require_once dirname(__DIR__, 2) . '/whatsapp-orders-bootstrap.php';
require_once dirname(__DIR__, 2) . '/partner-sales-summary.php';

jg_admin_require_auth();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$action = strtolower(trim((string) ($_GET['action'] ?? 'summary')));
if ($action === 'sku_catalog') {
    try {
        $pdo = jg_sku_db();
        $brands = [];

        $brandStmt = $pdo->query('SELECT id, name, code FROM sku_brands ORDER BY CAST(code AS UNSIGNED), name');
        foreach ($brandStmt->fetchAll() as $row) {
            $brands[(string) $row['id']] = [
                'id' => (string) $row['id'],
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'products' => [],
            ];
        }

        $productStmt = $pdo->query('SELECT id, brand_id, name, code FROM sku_products ORDER BY brand_id, CAST(code AS UNSIGNED), name');
        foreach ($productStmt->fetchAll() as $row) {
            $brandId = (string) $row['brand_id'];
            if (!isset($brands[$brandId])) {
                continue;
            }
            $brands[$brandId]['products'][(string) $row['id']] = [
                'id' => (string) $row['id'],
                'brand_id' => $brandId,
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
                'flavors' => [],
            ];
        }

        $flavorStmt = $pdo->query('SELECT id, brand_id, name, code FROM sku_flavors ORDER BY brand_id, CAST(code AS UNSIGNED), name');
        foreach ($flavorStmt->fetchAll() as $row) {
            $brandId = (string) $row['brand_id'];
            if (!isset($brands[$brandId])) {
                continue;
            }
            $flavor = [
                'id' => (string) $row['id'],
                'brand_id' => $brandId,
                'name' => (string) $row['name'],
                'code' => (string) $row['code'],
            ];
            foreach ($brands[$brandId]['products'] as &$product) {
                $product['flavors'][] = $flavor;
            }
            unset($product);
        }

        $skus = [];
        $skuStmt = $pdo->query(
            'SELECT
                s.sku,
                s.tag,
                b.name AS brand_name,
                p.name AS product_name,
                f.name AS flavor_name
             FROM sku_skus s
             INNER JOIN sku_brands b ON b.id = s.brand_id
             INNER JOIN sku_products p ON p.id = s.product_id
             INNER JOIN sku_flavors f ON f.id = s.flavor_id
             ORDER BY b.name, p.name, f.name, s.sku'
        );
        foreach ($skuStmt->fetchAll() as $row) {
            $skus[] = [
                'sku' => (string) ($row['sku'] ?? ''),
                'tag' => (string) ($row['tag'] ?? ''),
                'brand_name' => (string) ($row['brand_name'] ?? ''),
                'product_name' => (string) ($row['product_name'] ?? ''),
                'flavor_name' => (string) ($row['flavor_name'] ?? ''),
            ];
        }

        $catalog = array_map(static function (array $brand): array {
            $brand['products'] = array_values($brand['products']);
            return $brand;
        }, array_values($brands));

        echo json_encode([
            'ok' => true,
            'catalog' => $catalog,
            'skus' => $skus,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $error) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'sku_catalog_unavailable',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$year = max(2025, (int) ($_GET['year'] ?? gmdate('Y')));
$setupToken = jg_dashboard_marketplace_api_setup_token();
if ($setupToken === '') {
    $contextOnly = jg_sales_context_only_summary($year);
    if ($contextOnly !== null) {
        echo json_encode($contextOnly, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => 'missing_marketplace_api_setup_token',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$includeAudit = in_array(strtolower(trim((string) ($_GET['audit'] ?? $_GET['include_audit'] ?? ''))), ['1', 'true', 'yes', 'on'], true);
$cacheKey = 'sales-summary-base-v9-sold-flavor-scope-' . $year . ($includeAudit ? '-audit' : '-core');
$lean = in_array(strtolower(trim((string) ($_GET['lean'] ?? ''))), ['1', 'true', 'yes'], true);
$lastKnownResponse = jg_sales_cache_read($cacheKey, 0);

if ($action === 'refresh') {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo json_encode([
            'ok' => false,
            'error' => 'method_not_allowed',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $refresh = jg_sales_run_manual_refresh($setupToken, $year, $includeAudit);
    if (empty($refresh['ok']) || !is_array($refresh['payload'] ?? null)) {
        http_response_code((int) ($refresh['status'] ?? 502));
        echo json_encode([
            'ok' => false,
            'error' => (string) ($refresh['error'] ?? 'marketplace_refresh_failed'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $decoded = $refresh['payload'];
    $syncDetails = is_array($decoded['sync'] ?? null) ? $decoded['sync'] : [];
    unset($decoded['sync']);
    $decoded = jg_sales_enrich_with_sku_db($decoded, $year);
    jg_sales_remove_customer_paid_fields($decoded);
    $baseEncoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($baseEncoded)) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'marketplace_refresh_encoding_failed',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    $regressedMonths = jg_sales_regressed_cached_months($decoded, $lastKnownResponse);
    if ($regressedMonths !== [] && is_string($lastKnownResponse)) {
        error_log('Protected marketplace sales cache from empty month regression: ' . implode(',', $regressedMonths));
        header('X-JG-Cache: STALE-REGRESSION');
        echo jg_sales_prepare_cached_response($lastKnownResponse, $year, $includeAudit, $lean);
        exit;
    }

    jg_sales_cache_write($cacheKey, $baseEncoded);
    $prepared = json_decode(jg_sales_prepare_cached_response($baseEncoded, $year, $includeAudit, $lean), true);
    if (!is_array($prepared)) {
        $prepared = $decoded;
    }
    $prepared['manual_refresh'] = [
        'ok' => true,
        'completed_at' => gmdate(DATE_ATOM),
        'mode' => 'marketplace_rolling_sync',
        'stored' => (int) ($syncDetails['stored'] ?? 0),
        'accounts_checked' => (int) ($syncDetails['status']['accounts_checked'] ?? count($syncDetails['accounts'] ?? [])),
        'accounts_ok' => (int) ($syncDetails['status']['accounts_ok'] ?? 0),
    ];
    header('X-JG-Cache: CLIENT-REFRESH');
    echo json_encode($prepared, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$urlParams = [
    'setup_token' => $setupToken,
    'year' => (string) $year,
];
if ($includeAudit) {
    $urlParams['audit'] = '1';
}
$url = jg_dashboard_marketplace_api_base_url() . '/sales/summary?' . http_build_query($urlParams);

$forceRefresh = (string) ($_GET['refresh'] ?? '') === '1';
$cachedResponse = $forceRefresh
    ? null
    : jg_sales_cache_read($cacheKey, JG_SALES_SUMMARY_CACHE_FRESH_SECONDS);
if (is_string($cachedResponse)) {
    header('X-JG-Cache: FRESH');
    echo jg_sales_prepare_cached_response($cachedResponse, $year, $includeAudit, $lean);
    exit;
}

// A summary older than a minute is answered at once from the cache and refreshed from the marketplace
// after the answer has gone out (the refresh took 1.6-7 s, and the page waited for it). Past years
// (the Overview's comparison line, last year in P&L) are served this way for up to a day; the current
// year for up to 15 minutes, and only when the caller asks for it (swr=1: the dashboard, which reads
// again once the refresh is done). Otherwise, or where the server cannot finish a response early, the
// request waits for the refresh as before.
$staleWhileRevalidate = $year < (int) gmdate('Y') || (string) ($_GET['swr'] ?? '') === '1';
if (!$forceRefresh && $staleWhileRevalidate && jg_sales_can_finish_early()) {
    $staleForRevalidate = jg_sales_cache_read($cacheKey, $year < (int) gmdate('Y') ? 86400 : 900);
    if (is_string($staleForRevalidate)) {
        header('X-JG-Cache: STALE-REVALIDATE');
        echo jg_sales_prepare_cached_response($staleForRevalidate, $year, $includeAudit, $lean);
        jg_sales_finish_early();
        jg_sales_revalidate($url, $cacheKey, $year, $lastKnownResponse);
        exit;
    }
}

$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'timeout' => 12,
        'header' => "Accept: application/json\r\n",
        'ignore_errors' => true,
    ],
]);

$response = @file_get_contents($url, false, $context);
if (!is_string($response) || $response === '') {
    $staleResponse = jg_sales_cache_read($cacheKey, 0);
    if (is_string($staleResponse)) {
        header('X-JG-Cache: STALE');
        echo jg_sales_prepare_cached_response($staleResponse, $year, $includeAudit, $lean);
        exit;
    }
    $contextOnly = jg_sales_context_only_summary($year);
    if ($contextOnly !== null) {
        echo json_encode($contextOnly, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(502);
    echo json_encode([
        'ok' => false,
        'error' => 'marketplace_sales_upstream_unreachable',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$status = 200;
foreach (($http_response_header ?? []) as $headerLine) {
    if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $headerLine, $matches)) {
        $status = (int) ($matches[1] ?? 200);
        break;
    }
}

$decoded = json_decode($response, true);
if (is_array($decoded) && ($status < 400 || $status === 200)) {
    http_response_code($status >= 100 ? $status : 200);
    $decoded = jg_sales_enrich_with_sku_db($decoded, $year);
    jg_sales_remove_customer_paid_fields($decoded);
    $baseEncoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (is_string($baseEncoded)) {
        $regressedMonths = jg_sales_regressed_cached_months($decoded, $lastKnownResponse);
        if ($regressedMonths !== [] && is_string($lastKnownResponse)) {
            error_log('Protected marketplace sales cache from empty month regression: ' . implode(',', $regressedMonths));
            header('X-JG-Cache: STALE-REGRESSION');
            echo jg_sales_prepare_cached_response($lastKnownResponse, $year, $includeAudit, $lean);
            exit;
        }
        jg_sales_cache_write($cacheKey, $baseEncoded);
        header('X-JG-Cache: MISS');
        echo jg_sales_prepare_cached_response($baseEncoded, $year, $includeAudit, $lean);
    } else {
        echo '{}';
    }
    exit;
}

$staleResponse = jg_sales_cache_read($cacheKey, 0);
if (is_string($staleResponse)) {
    header('X-JG-Cache: STALE');
    echo jg_sales_prepare_cached_response($staleResponse, $year, $includeAudit, $lean);
    exit;
}

$contextOnly = jg_sales_context_only_summary($year);
if ($contextOnly !== null) {
    echo json_encode($contextOnly, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code($status >= 100 ? $status : 200);
echo $response;

function jg_sales_normalize_sku_key(mixed $value): string
{
    return strtoupper(trim((string) $value));
}

/**
 * Merge non-canceled Partner orders into the all-channel Executive summary.
 * Daily already includes this source, so keeping it here prevents the monthly
 * Sales Recap from reporting a different definition of sold quantity.
 *
 * @param array<string, mixed> $summary
 * @return array<string, mixed>
 */
function jg_sales_merge_partner_summary(array $summary, int $year): array
{
    if (!empty($summary['meta']['partner_sales_merged'])) {
        return $summary;
    }
    $pdo = jg_partner_db();
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Partner sales are temporarily unavailable.');
    }

    $facts = jg_partner_sales_summary_facts(jg_partner_sales_summary_orders($pdo, $year), $year);
    if ($facts['months'] === []) {
        $summary['meta'] = is_array($summary['meta'] ?? null) ? $summary['meta'] : [];
        $summary['meta']['partner_sales_merged'] = true;
        return $summary;
    }

    $monthsByNumber = [];
    foreach (array_values((array) ($summary['months'] ?? [])) as $index => $monthRow) {
        if (!is_array($monthRow)) {
            continue;
        }
        $monthNumber = (int) ($monthRow['month'] ?? $index + 1);
        if ($monthNumber >= 1 && $monthNumber <= 12) {
            $monthsByNumber[$monthNumber] = $monthRow;
        }
    }
    for ($month = 1; $month <= 12; $month++) {
        $monthsByNumber[$month] ??= [
            'month' => $month,
            'label' => (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('M'),
        ];
    }

    // Monthly Context rows are authoritative historical replacements. Live
    // Partner facts are only additive outside those hard-set months.
    $includedMonths = [];
    foreach ($facts['months'] as $month => $values) {
        if (($monthsByNumber[$month]['context_source'] ?? '') === 'monthly_context') {
            continue;
        }
        $includedMonths[(int) $month] = true;
    }
    if ($includedMonths === []) {
        $summary['months'] = array_values($monthsByNumber);
        $summary['meta'] = is_array($summary['meta'] ?? null) ? $summary['meta'] : [];
        $summary['meta']['partner_sales_merged'] = true;
        return $summary;
    }

    $lookup = jg_sales_sku_lookup();
    $monthlyCogs = [];
    $partnerProducts = [];
    foreach ($facts['products'] as $row) {
        $month = (int) ($row['month'] ?? 0);
        if (empty($includedMonths[$month])) {
            continue;
        }
        $quantity = max(0, (int) ($row['quantity'] ?? 0));
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? $row['tag'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        $unitCogs = is_array($skuRecord) ? jg_sales_sku_cogs_for_month($skuRecord, $year, $month) : 0.0;
        $cogs = (int) round($unitCogs * $quantity);
        $revenue = jg_sales_seller_received($row);
        $row['cogs_quantity'] = $quantity;
        $row['unit_cogs'] = $unitCogs;
        $row['cogs'] = $cogs;
        $row['packing_cost'] = 0;
        $row['gross_profit'] = $revenue - $cogs;
        $row['cogs_source'] = is_array($skuRecord)
            ? ((is_array($skuRecord['cogs_history'] ?? null) && $skuRecord['cogs_history'] !== []) ? 'sku_quarter_history' : 'sku_static_average')
            : 'none';
        $monthlyCogs[$month] = (int) ($monthlyCogs[$month] ?? 0) + $cogs;
        $partnerProducts[] = $row;
    }

    $platformTotals = [
        'orders' => 0,
        'item_count' => 0,
        'gross_revenue' => 0.0,
        'revenue' => 0.0,
        'net_revenue' => 0.0,
        'marketplace_fees' => 0.0,
        'cogs' => 0.0,
        'packing_cost' => 0.0,
        'gross_profit' => 0.0,
        'sales' => 0.0,
    ];
    foreach ($facts['months'] as $month => $fact) {
        $month = (int) $month;
        if (empty($includedMonths[$month])) {
            continue;
        }
        $revenue = (float) ($fact['revenue'] ?? 0);
        $cogs = (float) ($monthlyCogs[$month] ?? 0);
        $values = [
            'orders' => (int) ($fact['orders'] ?? 0),
            'item_count' => (int) ($fact['item_count'] ?? 0),
            'gross_revenue' => $revenue,
            'revenue' => $revenue,
            'net_revenue' => $revenue,
            'marketplace_fees' => 0.0,
            'cogs' => $cogs,
            'packing_cost' => 0.0,
            'gross_profit' => $revenue - $cogs,
            'sales' => $revenue,
        ];
        foreach ($values as $key => $value) {
            $monthsByNumber[$month][$key] = (float) ($monthsByNumber[$month][$key] ?? 0) + $value;
            $platformTotals[$key] += $value;
        }
        // Keep the all-channel totals above unchanged for Sales Recap and its
        // charts, while exposing the Partner portion so reports that recognize
        // confirmed Partner payments can remove order revenue before adding
        // those payments. Without this marker, the P&L counts Partner revenue
        // once at order time and again when the Partner bill is paid.
        $monthsByNumber[$month]['revenue_breakdown'] =
            is_array($monthsByNumber[$month]['revenue_breakdown'] ?? null)
                ? $monthsByNumber[$month]['revenue_breakdown']
                : [];
        $monthsByNumber[$month]['revenue_breakdown']['partner_orders'] =
            (float) ($monthsByNumber[$month]['revenue_breakdown']['partner_orders'] ?? 0) + $revenue;
        $monthsByNumber[$month]['platforms'] = is_array($monthsByNumber[$month]['platforms'] ?? null)
            ? $monthsByNumber[$month]['platforms'] : [];
        $monthsByNumber[$month]['platforms']['partner'] = array_merge(
            ['key' => 'partner', 'label' => 'Partner'],
            $values
        );
        $monthsByNumber[$month]['accounts'] = is_array($monthsByNumber[$month]['accounts'] ?? null)
            ? $monthsByNumber[$month]['accounts'] : [];
        $monthsByNumber[$month]['accounts']['partner'] = array_merge(
            ['key' => 'partner', 'account_key' => 'partner', 'platform' => 'partner', 'label' => 'Partner'],
            $values
        );
    }

    ksort($monthsByNumber);
    $summary['months'] = array_values($monthsByNumber);
    $summary['totals'] = is_array($summary['totals'] ?? null) ? $summary['totals'] : [];
    foreach ($platformTotals as $key => $value) {
        $summary['totals'][$key] = (float) ($summary['totals'][$key] ?? 0) + $value;
    }
    $summary['totals']['revenue_breakdown'] =
        is_array($summary['totals']['revenue_breakdown'] ?? null)
            ? $summary['totals']['revenue_breakdown']
            : [];
    $summary['totals']['revenue_breakdown']['partner_orders'] =
        (float) ($summary['totals']['revenue_breakdown']['partner_orders'] ?? 0) + (float) $platformTotals['revenue'];

    $platformRows = [];
    foreach ((array) ($summary['platforms'] ?? []) as $row) {
        if (is_array($row)) {
            $platformRows[(string) ($row['key'] ?? $row['platform'] ?? '')] = $row;
        }
    }
    $platformRows['partner'] = array_merge(
        $platformRows['partner'] ?? [],
        ['key' => 'partner', 'platform' => 'partner', 'label' => 'Partner'],
        $platformTotals
    );
    $summary['platforms'] = array_values($platformRows);

    $accountRows = [];
    foreach ((array) ($summary['accounts'] ?? []) as $row) {
        if (is_array($row)) {
            $accountRows[(string) ($row['key'] ?? $row['account_key'] ?? '')] = $row;
        }
    }
    $accountRows['partner'] = array_merge(
        $accountRows['partner'] ?? [],
        ['key' => 'partner', 'account_key' => 'partner', 'platform' => 'partner', 'label' => 'Partner'],
        $platformTotals
    );
    $summary['accounts'] = array_values($accountRows);

    $summary['products'] = is_array($summary['products'] ?? null) ? $summary['products'] : [];
    $summary['products']['by_month'] = array_merge(
        is_array($summary['products']['by_month'] ?? null) ? $summary['products']['by_month'] : [],
        $partnerProducts
    );
    $summary['meta'] = is_array($summary['meta'] ?? null) ? $summary['meta'] : [];
    $summary['meta']['partner_sales_merged'] = true;
    $summary['meta']['revenue_includes_partner_orders'] = true;
    return $summary;
}

/*
 * $lean leaves out products.by_month (one row per month, account, platform and SKU: 2.4 MB of the 2.9 MB
 * summary). The dashboard and P&L never read it; Accounting does and asks without lean.
 */
function jg_sales_prepare_cached_response(string $baseResponse, int $year, bool $includeAudit, bool $lean = false): string
{
    $completeKey = 'sales-summary-complete-v1-' . $year . ($includeAudit ? '-audit' : '-core');
    $snapshotAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
    try {
        $decoded = json_decode($baseResponse, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || empty($decoded['ok']) || !is_array($decoded['months'] ?? null)
            || !is_array($decoded['totals'] ?? null) || !empty($decoded['context_only'])) {
            throw new RuntimeException('Marketplace summary is incomplete.');
        }
        // Publish only after every channel has loaded. A failed source is not zero sales.
        $decoded = jg_website_merge_sales_summary(analyticsDb(), $decoded, $year);
        $decoded = jg_sales_apply_executive_context($decoded, $year);
        $decoded = jg_whatsapp_merge_sales_summary(analyticsDb(), $decoded, $year);
        $decoded = jg_sales_merge_partner_summary($decoded, $year);
        $decoded = jg_sales_apply_all_channel_packing($decoded, $year);
        $decoded = jg_sales_summary_enforce_profit_formula($decoded);
        if ($includeAudit) {
            jg_sales_attach_calculation_audit($decoded, $year);
        }
        jg_sales_remove_customer_paid_fields($decoded);
        $decoded['meta']['summary_complete'] = true;
        $decoded['meta']['snapshot_at'] = $snapshotAt;
        unset($decoded['meta']['refresh_error']);
        $encoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        jg_sales_cache_write($completeKey, $encoded);
        if (!$lean || !isset($decoded['products']['by_month'])) return $encoded;
        unset($decoded['products']['by_month']);
        return json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        error_log('Unable to assemble complete sales summary: ' . $error->getMessage());
        $previous = jg_sales_cache_read($completeKey, 0);
        $fallback = is_string($previous) ? json_decode($previous, true) : null;
        if (is_array($fallback) && !empty($fallback['meta']['summary_complete'])) {
            // Return the entire verified snapshot, never a mixture of old and missing sources.
            $fallback['meta']['refresh_error'] = 'A sales source is unavailable. Showing the last complete update.';
            $fallback['sync_status']['fresh'] = false;
            if ($lean) unset($fallback['products']['by_month']);
            header('X-JG-Cache: COMPLETE-STALE');
            return json_encode($fallback, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        http_response_code(503);
        return json_encode([
            'ok' => false,
            'error' => 'complete_sales_summary_unavailable',
            'message' => 'The complete sales summary is temporarily unavailable. Please try again.',
            'meta' => ['summary_complete' => false],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

/**
 * @return array<int, array<string, int>>
 */
function jg_sales_context_by_month(int $year): array
{
    if ($year < 2025 || $year > 2026) {
        return [];
    }

    try {
        $pdo = analyticsDb();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS executive_chart_context (
                period_key VARCHAR(10) NOT NULL PRIMARY KEY,
                granularity VARCHAR(10) NOT NULL,
                revenue BIGINT NULL,
                gross_profit BIGINT NULL,
                orders_qty INT NULL,
                items_qty INT NULL,
                updated_at DATETIME(6) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $stmt = $pdo->query(
            'SELECT period_key, revenue, gross_profit, orders_qty, items_qty
             FROM executive_chart_context
             ORDER BY period_key'
        );
        $allRows = $stmt ? $stmt->fetchAll() : [];
        $cachedRows = jg_executive_context_cache_read();
        if ($allRows === [] && is_array($cachedRows) && $cachedRows !== []) {
            $allRows = $cachedRows;
            error_log('Protected executive chart context from an unexpected empty database read.');
        } else {
            jg_executive_context_cache_write($allRows);
        }
        $rows = array_values(array_filter(
            $allRows,
            static fn (array $row): bool => str_starts_with((string) ($row['period_key'] ?? ''), $year . '-')
        ));
    } catch (Throwable $error) {
        error_log('Unable to load executive chart context: ' . $error->getMessage());
        $cachedRows = jg_executive_context_cache_read();
        if (!is_array($cachedRows)) {
            throw new RuntimeException('Executive sales context is temporarily unavailable.', 0, $error);
        }
        $rows = array_values(array_filter(
            $cachedRows,
            static fn (array $row): bool => str_starts_with((string) ($row['period_key'] ?? ''), $year . '-')
        ));
    }

    return jg_executive_context_group_by_month($rows);
}

/**
 * @param array<string, mixed> $summary
 * @return array<string, mixed>
 */
function jg_sales_apply_executive_context(array $summary, int $year): array
{
    return jg_executive_context_apply_summary($summary, jg_sales_context_by_month($year));
}

/**
 * @return array<string, mixed>|null
 */
function jg_sales_context_only_summary(int $year): ?array
{
    // Historical context alone must never be presented as all-channel revenue.
    $previous = jg_sales_cache_read('sales-summary-complete-v1-' . $year . '-core', 0);
    $summary = is_string($previous) ? json_decode($previous, true) : null;
    if (!is_array($summary) || empty($summary['meta']['summary_complete'])) {
        return null;
    }
    $summary['meta']['refresh_error'] = 'Marketplace sales are unavailable. Showing the last complete update.';
    $summary['sync_status']['fresh'] = false;
    return $summary;
}

function jg_sales_can_finish_early(): bool
{
    return function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
}

function jg_sales_finish_early(): void
{
    ignore_user_abort(true);
    if (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } elseif (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
}

/**
 * Refreshes the cached marketplace summary after the response was sent. One refresh per summary at a
 * time; the same checks as a waiting refresh (complete answer, no month emptied) guard the cache.
 */
function jg_sales_revalidate(string $url, string $cacheKey, int $year, ?string $lastKnownResponse): void
{
    $lock = @fopen(jg_sales_cache_path($cacheKey) . '.revalidate', 'c');
    if (!is_resource($lock)) return;
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return;
    }
    try {
        @set_time_limit(60);
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => 12,
            'header' => "Accept: application/json\r\n",
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if (!is_string($response) || $response === '') return;
        $status = 200;
        foreach (($http_response_header ?? []) as $headerLine) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $headerLine, $matches)) {
                $status = (int) ($matches[1] ?? 200);
                break;
            }
        }
        $decoded = json_decode($response, true);
        if ($status >= 400 || !is_array($decoded)) return;
        $decoded = jg_sales_enrich_with_sku_db($decoded, $year);
        jg_sales_remove_customer_paid_fields($decoded);
        $encoded = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($encoded)) return;
        if (jg_sales_regressed_cached_months($decoded, $lastKnownResponse) !== []) {
            error_log('Protected marketplace sales cache from empty month regression (background refresh).');
            return;
        }
        jg_sales_cache_write($cacheKey, $encoded);
    } catch (Throwable $error) {
        error_log('Background sales summary refresh failed: ' . $error->getMessage());
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function jg_sales_cache_dir(): string
{
    $dir = sys_get_temp_dir() . '/jg-dashboard-sales-cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function jg_sales_cache_path(string $key): string
{
    return jg_sales_cache_dir() . '/' . hash('sha256', $key) . '.json';
}

function jg_sales_cache_read(string $key, int $ttlSeconds): ?string
{
    $path = jg_sales_cache_path($key);
    if (!is_file($path)) {
        return null;
    }
    if ($ttlSeconds > 0 && filemtime($path) < time() - $ttlSeconds) {
        return null;
    }
    $raw = @file_get_contents($path);
    return is_string($raw) && $raw !== '' ? $raw : null;
}

function jg_sales_cache_write(string $key, string $payload): void
{
    $path = jg_sales_cache_path($key);
    $lock = null;
    if (str_starts_with($key, 'sales-summary-')) {
        $lock = @fopen($path . '.lock', 'c');
        if (!is_resource($lock)) return;
        if (!flock($lock, LOCK_EX)) { fclose($lock); return; }
        $previous = json_decode((string) @file_get_contents($path), true);
        $candidate = json_decode($payload, true);
        $olderMarketplace = (strtotime((string) ($candidate['generated_at'] ?? '')) ?: 0)
            < (strtotime((string) ($previous['generated_at'] ?? '')) ?: 0);
        $olderSnapshot = strcmp((string) ($previous['meta']['snapshot_at'] ?? ''), (string) ($candidate['meta']['snapshot_at'] ?? '')) > 0;
        if ($olderMarketplace || $olderSnapshot) {
            flock($lock, LOCK_UN);
            fclose($lock);
            return;
        }
    }
    try {
        $temporary = @tempnam(dirname($path), '.sales-');
        if (!is_string($temporary)) {
            return;
        }
        if (@file_put_contents($temporary, $payload, LOCK_EX) === false || !@rename($temporary, $path)) {
            @unlink($temporary);
        }
    } finally {
        if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    }
}

/**
 * @param array<string, mixed> $candidate
 * @return array<int, int>
 */
function jg_sales_regressed_cached_months(array $candidate, ?string $previousResponse): array
{
    if (!is_string($previousResponse) || $previousResponse === '') {
        return [];
    }
    $previous = json_decode($previousResponse, true);
    if (!is_array($previous)) {
        return [];
    }
    return jg_sales_summary_regressed_months($candidate, $previous);
}

/**
 * @return array{ok:bool,status:int,error?:string,payload?:array<string,mixed>}
 */
function jg_sales_run_manual_refresh(string $setupToken, int $year, bool $includeAudit): array
{
    $lock = @fopen(sys_get_temp_dir() . '/jg-dashboard-marketplace-refresh.lock', 'c+');
    if (!is_resource($lock)) {
        return [
            'ok' => false,
            'status' => 500,
            'error' => 'marketplace_refresh_lock_unavailable',
        ];
    }
    if (!@flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return [
            'ok' => false,
            'status' => 409,
            'error' => 'marketplace_refresh_in_progress',
        ];
    }

    try {
        @set_time_limit(110);
        $params = [
            'setup_token' => $setupToken,
            'year' => (string) $year,
            'mode' => 'rolling',
        ];
        if ($includeAudit) {
            $params['audit'] = '1';
        }
        $url = jg_dashboard_marketplace_api_base_url() . '/sales/sync?' . http_build_query($params);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 80,
                'header' => "Accept: application/json\r\nUser-Agent: Jenang-Gemi-Executive-Dashboard/1.0\r\n",
                'ignore_errors' => true,
            ],
        ]);
        $response = @file_get_contents($url, false, $context);
        if (!is_string($response) || $response === '') {
            return [
                'ok' => false,
                'status' => 502,
                'error' => 'marketplace_sync_unreachable',
            ];
        }

        $status = 200;
        foreach (($http_response_header ?? []) as $headerLine) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $headerLine, $matches)) {
                $status = (int) ($matches[1] ?? 200);
                break;
            }
        }
        $decoded = json_decode($response, true);
        if ($status >= 400 || !is_array($decoded) || empty($decoded['ok'])) {
            error_log('Manual marketplace refresh rejected with HTTP ' . $status);
            return [
                'ok' => false,
                'status' => $status >= 400 ? $status : 502,
                'error' => 'marketplace_sync_rejected',
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'payload' => $decoded,
        ];
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * @return array<string, array{sku:string, tag:string, brand_name:string, product_name:string, base_product_name:string, product_key:string, flavor_name:string, flavor_group:?string, volume:float, volume_label:string, unit_name:string, unit_code:string, cogs:float, is_syrup:bool, is_drops:bool, is_bubur:bool}>
 */
function jg_sales_sku_lookup(): array
{
    $historyBySku = [];
    $packingBySku = [];
    try {
        $pdo = jg_sku_db();
        try {
            jg_product_costs_import_legacy_packing($pdo);
        } catch (Throwable $migrationError) {
            error_log('Unable to migrate legacy packing costs during sales enrichment: ' . $migrationError->getMessage());
        }
        $productNameMap = jg_sales_product_name_map();
        $stmt = $pdo->query(
            'SELECT
                s.sku,
                s.tag,
                s.brand_id,
                s.unit_id,
                s.product_id,
                s.flavor_id,
                s.volume,
                s.astra,
                s.current_stock,
                s.cogs,
                s.packing_required,
                b.name AS brand_name,
                p.name AS product_name,
                f.name AS flavor_name,
                u.name AS unit_name,
                u.code AS unit_code
             FROM sku_skus s
             INNER JOIN sku_brands b ON b.id = s.brand_id
             INNER JOIN sku_products p ON p.id = s.product_id
             INNER JOIN sku_flavors f ON f.id = s.flavor_id
             INNER JOIN sku_units u ON u.id = s.unit_id'
        );
        if ($stmt === false) {
            return [];
        }
        $skuRows = array_values(array_filter($stmt->fetchAll(), 'is_array'));
        $historyStmt = $pdo->query(
            'SELECT id, sku, old_price, new_price, change_mode, effective_at, effective_until, recorded_at
             FROM sku_cogs_history ORDER BY sku, recorded_at, id'
        );
        foreach (($historyStmt !== false ? $historyStmt->fetchAll() : []) as $historyRow) {
            $historySku = jg_sales_normalize_sku_key($historyRow['sku'] ?? '');
            if ($historySku === '') {
                continue;
            }
            $historyBySku[$historySku][] = [
                'id' => (int) ($historyRow['id'] ?? 0),
                'old_price' => $historyRow['old_price'] === null ? null : (float) $historyRow['old_price'],
                'new_price' => (float) ($historyRow['new_price'] ?? 0),
                'change_mode' => (string) ($historyRow['change_mode'] ?? 'legacy'),
                'effective_at' => $historyRow['effective_at'] === null ? null : (string) $historyRow['effective_at'],
                'effective_until' => $historyRow['effective_until'] === null ? null : (string) $historyRow['effective_until'],
                'recorded_at' => (string) ($historyRow['recorded_at'] ?? ''),
            ];
        }
        $packingStmt = $pdo->query(
            'SELECT year, month, sku, packing_per_item
             FROM sku_packing_costs
             ORDER BY sku, year, month'
        );
        foreach (($packingStmt !== false ? $packingStmt->fetchAll() : []) as $packingRow) {
            $packingSku = jg_sales_normalize_sku_key($packingRow['sku'] ?? '');
            $packingYear = (int) ($packingRow['year'] ?? 0);
            $packingMonth = (int) ($packingRow['month'] ?? 0);
            if ($packingSku === '' || $packingYear < 2025 || $packingMonth < 1 || $packingMonth > 12) {
                continue;
            }
            $packingBySku[$packingSku][sprintf('%04d-%02d', $packingYear, $packingMonth)] = (float) ($packingRow['packing_per_item'] ?? 0);
        }
    } catch (Throwable $error) {
        error_log('Unable to load SKU DB for sales enrichment: ' . $error->getMessage());
        return jg_sales_sku_lookup_cache_read();
    }

    $lookup = [];
    $stockMap = jg_astra_stock_map($skuRows ?? []);
    foreach ($skuRows ?? [] as $row) {
        $sku = (string) ($row['sku'] ?? '');
        $stockTarget = $stockMap[$sku] ?? [
            'stock_sku' => $sku,
            'stock_ratio' => 1.0,
        ];
        $baseSku = (string) ($stockTarget['stock_sku'] ?? $sku);
        $cogsMultiplier = (float) ($stockTarget['stock_ratio'] ?? 1.0);
        $brandName = trim((string) ($row['brand_name'] ?? ''));
        $productName = (string) ($row['product_name'] ?? '');
        $displayProductName = jg_sales_sku_product_display_name($sku, $productName, $productNameMap);
        $flavorGroup = jg_sales_flavor_group_for_catalog($brandName, $productName);
        $productKindName = strtolower($productName . ' ' . $displayProductName);
        $volume = (float) ($row['volume'] ?? 0);
        $unitName = (string) ($row['unit_name'] ?? '');
        $unitCode = (string) ($row['unit_code'] ?? '');
        $baseProductName = trim($productName) !== '' ? trim($productName) : trim($displayProductName);
        $record = [
            'sku' => $sku,
            'tag' => (string) ($row['tag'] ?? ''),
            'brand_name' => $brandName,
            'product_name' => $displayProductName,
            'base_product_name' => $baseProductName,
            'product_key' => jg_sales_rollup_key($baseProductName),
            'flavor_name' => (string) ($row['flavor_name'] ?? 'Unspecified'),
            'flavor_group' => $flavorGroup,
            'volume' => $volume,
            'volume_label' => jg_sales_volume_label($volume, $unitName, $unitCode),
            'unit_name' => $unitName,
            'unit_code' => $unitCode,
            'cogs' => (float) ($row['cogs'] ?? 0),
            'cogs_history' => jg_astra_cogs_scale_history(
                $historyBySku[jg_sales_normalize_sku_key($baseSku)] ?? [],
                $cogsMultiplier
            ),
            'packing_required' => (int) ($row['packing_required'] ?? 1) === 1,
            'packing_costs' => $packingBySku[jg_sales_normalize_sku_key($sku)] ?? [],
            'is_syrup' => str_contains($productKindName, 'syrup') || str_contains($productKindName, 'sirup'),
            'is_drops' => str_contains($productKindName, 'drop'),
            'is_bubur' => str_contains($productKindName, 'bubur'),
        ];

        foreach ([$record['sku'], $record['tag']] as $keyValue) {
            $key = jg_sales_normalize_sku_key($keyValue);
            if ($key !== '') {
                $lookup[$key] = $record;
            }
        }
    }

    if ($lookup !== []) {
        jg_sales_sku_lookup_cache_write($lookup);
        return $lookup;
    }
    return jg_sales_sku_lookup_cache_read();
}

/** @param array<string, mixed> $skuRecord */
function jg_sales_sku_cogs_for_month(array $skuRecord, int $year, int $month): float
{
    $history = is_array($skuRecord['cogs_history'] ?? null) ? $skuRecord['cogs_history'] : [];
    if ($history === [] || $month < 1 || $month > 12) {
        return (float) ($skuRecord['cogs'] ?? 0);
    }
    $monthEnd = (new DateTimeImmutable(
        sprintf('%04d-%02d-01 00:00:00', $year, $month),
        jg_sku_business_timezone()
    ))->modify('last day of this month')->setTime(23, 59, 59);
    return jg_sku_cogs_at($history, $monthEnd->format('Y-m-d H:i:s'), (float) ($skuRecord['cogs'] ?? 0));
}

/** @param array<string, mixed> $skuRecord */
function jg_sales_sku_packing_for_month(array $skuRecord, int $year, int $month): ?float
{
    if (array_key_exists('packing_required', $skuRecord) && empty($skuRecord['packing_required'])) {
        return 0.0;
    }
    $costs = is_array($skuRecord['packing_costs'] ?? null) ? $skuRecord['packing_costs'] : [];
    $key = sprintf('%04d-%02d', $year, $month);
    return array_key_exists($key, $costs) ? max(0.0, (float) $costs[$key]) : null;
}

function jg_sales_packing_period_supported(int $year, int $month): bool
{
    return $year >= 2025 && $month >= 1 && $month <= 12;
}

/** @param array<string, mixed> $summary */
function jg_sales_apply_all_channel_packing(array $summary, int $year): array
{
    $lookup = jg_sales_sku_lookup();
    $products = is_array($summary['products'] ?? null) ? $summary['products'] : [];
    $rows = is_array($products['by_month'] ?? null) ? $products['by_month'] : [];
    $monthlyPacking = [];
    $monthlyMissing = [];
    foreach ($rows as &$row) {
        if (!is_array($row)) {
            continue;
        }
        $month = (int) ($row['month'] ?? 0);
        if ($month < 1 || $month > 12) {
            continue;
        }
        if (!jg_sales_packing_period_supported($year, $month)) {
            $row['unit_packing_cost'] = null;
            $row['packing_cost'] = 0;
            $row['packing_status'] = 'legacy_unavailable';
            continue;
        }
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? $row['tag'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        $quantity = (int) ($row['quantity'] ?? $row['item_count'] ?? 0);
        $physicalQuantity = (int) ($row['cogs_quantity'] ?? $row['physical_quantity'] ?? $quantity);
        $unitPacking = is_array($skuRecord) ? jg_sales_sku_packing_for_month($skuRecord, $year, $month) : null;
        $packing = (int) round(($unitPacking ?? 0.0) * max(0, $physicalQuantity));
        $required = is_array($skuRecord)
            && (!array_key_exists('packing_required', $skuRecord) || !empty($skuRecord['packing_required']));
        $row['cogs_quantity'] = $physicalQuantity;
        $row['unit_packing_cost'] = $unitPacking;
        $row['packing_cost'] = $packing;
        $row['packing_status'] = !is_array($skuRecord) ? 'unmapped' : (!$required ? 'not_required' : ($unitPacking === null ? 'missing' : 'complete'));
        $rowRevenue = jg_sales_seller_received($row);
        $row['gross_profit'] = $rowRevenue - (float) ($row['cogs'] ?? 0) - $packing;
        $monthlyPacking[$month] = (int) ($monthlyPacking[$month] ?? 0) + $packing;
        if ((!is_array($skuRecord) || $required) && $unitPacking === null) {
            $monthlyMissing[$month] = (int) ($monthlyMissing[$month] ?? 0) + max(0, $physicalQuantity);
        }
    }
    unset($row);
    $products['by_month'] = $rows;
    $summary['products'] = $products;

    $months = is_array($summary['months'] ?? null) ? array_values($summary['months']) : [];
    foreach ($months as $index => &$monthRow) {
        if (!is_array($monthRow)) {
            continue;
        }
        $month = (int) ($monthRow['month'] ?? $index + 1);
        $monthRow['packing_cost'] = (int) ($monthlyPacking[$month] ?? 0);
        $monthRow['packing_missing_units'] = (int) ($monthlyMissing[$month] ?? 0);
        $monthRow['packing_cost_status'] = !jg_sales_packing_period_supported($year, $month)
            ? 'legacy_unavailable'
            : ($monthRow['packing_missing_units'] > 0 ? 'incomplete' : 'complete');
    }
    unset($monthRow);
    $summary['months'] = $months;
    $summary['totals'] = is_array($summary['totals'] ?? null) ? $summary['totals'] : [];
    $summary['totals']['packing_cost'] = array_sum($monthlyPacking);
    $summary['totals']['packing_missing_units'] = array_sum($monthlyMissing);
    $summary['packing_missing_units'] = array_sum($monthlyMissing);
    $summary['packing_cost_status'] = $summary['packing_missing_units'] > 0 ? 'incomplete' : 'complete';
    return $summary;
}

function jg_sales_product_name_map(): array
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

function jg_sales_sku_product_display_name(string $sku, string $fallback, array $productNameMap): string
{
    $mapped = trim((string) ($productNameMap[$sku] ?? ''));
    return $mapped !== '' ? $mapped : trim($fallback);
}

/**
 * @param array<string, mixed> $current
 * @return array<string, mixed>
 */
function jg_sales_add_product_total(array $current, int $quantity, int $netRevenue, int $orders = 0, int $cogs = 0, int $packing = 0): array
{
    $current['quantity'] = (int) ($current['quantity'] ?? 0) + $quantity;
    $current['item_count'] = (int) ($current['item_count'] ?? 0) + $quantity;
    $current['net_revenue'] = (int) ($current['net_revenue'] ?? 0) + $netRevenue;
    $current['revenue'] = (int) ($current['revenue'] ?? 0) + $netRevenue;
    $current['orders'] = (int) ($current['orders'] ?? 0) + $orders;
    $current['cogs'] = (int) ($current['cogs'] ?? 0) + $cogs;
    $current['packing_cost'] = (int) ($current['packing_cost'] ?? 0) + $packing;
    $current['gross_profit'] = (int) ($current['revenue'] ?? 0)
        - (int) ($current['cogs'] ?? 0)
        - (int) ($current['packing_cost'] ?? 0);
    return $current;
}

function jg_sales_flavor_key(string $flavorName): string
{
    $key = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $flavorName) ?? $flavorName);
    $key = trim($key, '-');
    return $key !== '' ? $key : 'unspecified';
}

function jg_sales_rollup_key(string $value): string
{
    $key = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $value) ?? $value);
    $key = trim($key, '-');
    return $key !== '' ? $key : 'unspecified';
}

function jg_sales_volume_key(float $volume): string
{
    $rounded = round($volume, 1);
    if (abs($rounded - round($rounded)) < 0.01) {
        return (string) (int) round($rounded);
    }

    return rtrim(rtrim(number_format($rounded, 1, '.', ''), '0'), '.');
}

function jg_sales_volume_label(float $volume, string $unitName = '', string $unitCode = ''): string
{
    $unitSource = preg_match('/[a-z]/i', $unitCode) ? $unitCode : $unitName;
    $unit = strtolower(trim($unitSource));
    if ($unit === '' || str_contains($unit, 'milli') || str_contains($unit, 'mili')) {
        $unit = 'ml';
    }

    return jg_sales_volume_key($volume) . $unit;
}

/**
 * @return array<string, array{label:string, volumes:array<int, float>}>
 */
function jg_sales_target_volume_groups(): array
{
    return [
        'syrup' => [
            'label' => 'Syrup',
            'volumes' => [550.0, 250.0, 60.0, 50.0],
        ],
        'drops' => [
            'label' => 'Drops',
            'volumes' => [30.0, 10.0, 5.0],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function jg_sales_empty_rollup_row(string $key, string $label): array
{
    return [
        'key' => $key,
        'label' => $label,
        'quantity' => 0,
        'item_count' => 0,
        'net_revenue' => 0,
        'revenue' => 0,
        'orders' => 0,
        'cogs' => 0,
        'packing_cost' => 0,
        'gross_profit' => 0,
    ];
}

/**
 * @return array<string, mixed>
 */
function jg_sales_empty_volume_row(string $groupKey, string $groupLabel, float $volume): array
{
    $volumeKey = jg_sales_volume_key($volume);
    return array_merge(jg_sales_empty_rollup_row($groupKey . '-' . $volumeKey . 'ml', $groupLabel . ' ' . $volumeKey . 'ml'), [
        'product_key' => $groupKey,
        'product_label' => $groupLabel,
        'volume' => $volume,
        'volume_key' => $volumeKey,
        'volume_label' => $volumeKey . 'ml',
        'short_label' => $volumeKey . 'ml',
    ]);
}

/**
 * @param array<string, mixed> $row
 */
function jg_sales_seller_received(array $row, int $fallback = 0): int
{
    $zeroCandidate = null;
    foreach (['seller_received', 'seller_receivable', 'settlement_amount', 'payout_amount', 'net_revenue', 'net_sales', 'sales', 'revenue'] as $field) {
        if (array_key_exists($field, $row) && is_numeric($row[$field])) {
            $value = (int) round((float) $row[$field]);
            if ($value !== 0) {
                return $value;
            }
            $zeroCandidate ??= 0;
        }
    }

    return $fallback !== 0 ? $fallback : ($zeroCandidate ?? 0);
}

function jg_sales_remove_customer_paid_fields(mixed &$value): void
{
    if (!is_array($value)) {
        return;
    }

    unset($value['gross_revenue'], $value['gross_sales'], $value['customer_paid'], $value['buyer_paid']);

    foreach ($value as &$child) {
        jg_sales_remove_customer_paid_fields($child);
    }
    unset($child);
}

function jg_sales_ratio(int $part, int $total): float
{
    return $total > 0 ? $part / $total : 0.0;
}

/**
 * @param array<int, int> $monthlyCogs
 * @param array<int, int> $monthlyFees
 * @param array<int, int> $monthlyPacking
 */
function jg_sales_enrich_totals_with_profit(array &$summary, int $totalCogs, int $totalRevenue, int $totalItems, array $monthlyCogs = [], array $monthlyFees = [], array $monthlyPacking = []): void
{
    $totals = is_array($summary['totals'] ?? null) ? $summary['totals'] : [];
    if ($monthlyCogs !== []) {
        $totalCogs = array_sum($monthlyCogs);
    }
    $revenue = jg_sales_seller_received($totals, $totalRevenue);
    $fees = $monthlyFees !== []
        ? array_sum($monthlyFees)
        : (int) round((float) ($totals['marketplace_fees'] ?? 0));
    $cogs = $totalCogs;
    $packing = array_sum($monthlyPacking);
    $totals['revenue'] = $revenue;
    $totals['marketplace_fees'] = $fees;
    $totals['cogs'] = $cogs;
    $totals['packing_cost'] = $packing;
    $totals['gross_profit'] = $revenue - $cogs - $packing;
    $summary['totals'] = $totals;

    $months = is_array($summary['months'] ?? null) ? $summary['months'] : [];
    $allocatedCogs = 0;
    $remainingMonthIndexes = [];
    foreach ($months as $index => &$month) {
        if (!is_array($month)) {
            continue;
        }
        $monthRevenue = jg_sales_seller_received($month);
        $monthItems = (int) ($month['item_count'] ?? 0);
        $monthNumber = (int) ($month['month'] ?? $index + 1);
        $monthCogs = $monthlyCogs !== []
            ? (int) ($monthlyCogs[$monthNumber] ?? 0)
            : (int) round($totalCogs * jg_sales_ratio($monthItems, $totalItems));
        $monthFees = $monthlyFees !== []
            ? (int) ($monthlyFees[$monthNumber] ?? 0)
            : (int) round((float) ($month['marketplace_fees'] ?? 0));
        $monthPacking = (int) ($monthlyPacking[$monthNumber] ?? 0);
        $allocatedCogs += $monthCogs;
        if ($monthItems > 0) {
            $remainingMonthIndexes[] = $index;
        }
        $month['revenue'] = $monthRevenue;
        $month['marketplace_fees'] = $monthFees;
        $month['cogs'] = $monthCogs;
        $month['packing_cost'] = $monthPacking;
        $month['gross_profit'] = $monthRevenue - $monthCogs - $monthPacking;
        $month['cogs_source'] = $monthlyCogs !== [] ? 'product_monthly_rollups' : 'product_total_allocation';
    }
    unset($month);

    if ($totalCogs !== $allocatedCogs && $remainingMonthIndexes !== []) {
        $lastIndex = $remainingMonthIndexes[count($remainingMonthIndexes) - 1];
        $delta = $totalCogs - $allocatedCogs;
        $months[$lastIndex]['cogs'] = (int) ($months[$lastIndex]['cogs'] ?? 0) + $delta;
        $months[$lastIndex]['gross_profit'] = (int) ($months[$lastIndex]['revenue'] ?? 0)
            - (int) ($months[$lastIndex]['cogs'] ?? 0)
            - (int) ($months[$lastIndex]['packing_cost'] ?? 0);
    }
    $summary['months'] = $months;
}

/**
 * @param array<string, mixed> $products
 * @param array<string, array{sku:string, tag:string, product_name:string, base_product_name:string, flavor_name:string, cogs:float, is_syrup:bool, is_drops:bool}> $lookup
 * @return array{cogs: array<int, int>, packing: array<int, int>, fees: array<int, int>, sku_cogs: array<string, int>, sku_packing: array<string, int>, packing_missing_units: array<int, int>}
 */
function jg_sales_enrich_monthly_product_cogs(array &$products, array $lookup, int $year): array
{
    $rows = is_array($products['by_month'] ?? null) ? $products['by_month'] : [];
    if ($rows === []) {
        return ['cogs' => [], 'packing' => [], 'fees' => [], 'sku_cogs' => [], 'sku_packing' => [], 'packing_missing_units' => []];
    }

    $monthlyCogs = [];
    $monthlyFees = [];
    $monthlyPacking = [];
    $monthlyPackingMissingUnits = [];
    $skuCogs = [];
    $skuPacking = [];
    $enrichedRows = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $month = (int) ($row['month'] ?? 0);
        if ($month < 1 || $month > 12) {
            continue;
        }
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        $quantity = (int) ($row['quantity'] ?? 0);
        $cogsQuantity = (int) ($row['cogs_quantity'] ?? $quantity);
        $revenue = jg_sales_seller_received($row);
        $grossRevenue = (int) round((float) ($row['gross_revenue'] ?? $revenue));
        $fees = max(0, $grossRevenue - $revenue);
        $unitCogs = is_array($skuRecord) ? jg_sales_sku_cogs_for_month($skuRecord, $year, $month) : 0.0;
        $unitPacking = is_array($skuRecord) ? jg_sales_sku_packing_for_month($skuRecord, $year, $month) : null;
        $displayProductName = trim((string) ($skuRecord['product_name'] ?? ''));
        $rowCogs = (int) round($unitCogs * $cogsQuantity);
        $rowPacking = (int) round(($unitPacking ?? 0.0) * $cogsQuantity);
        $row['cogs_quantity'] = $cogsQuantity;
        $row['unit_cogs'] = $unitCogs;
        $row['cogs'] = $rowCogs;
        $row['unit_packing_cost'] = $unitPacking;
        $row['packing_cost'] = $rowPacking;
        $row['packing_status'] = !is_array($skuRecord)
            ? 'unmapped'
            : (array_key_exists('packing_required', $skuRecord) && empty($skuRecord['packing_required']) ? 'not_required' : ($unitPacking === null ? 'missing' : 'complete'));
        $row['cogs_source'] = is_array($skuRecord)
            ? ((is_array($skuRecord['cogs_history'] ?? null) && $skuRecord['cogs_history'] !== []) ? 'sku_quarter_history' : 'sku_static_average')
            : 'none';
        $row['revenue'] = $revenue;
        $row['marketplace_fees'] = $fees;
        $row['gross_profit'] = $revenue - $rowCogs - $rowPacking;
        if ($displayProductName !== '') {
            $row['product_name'] = $displayProductName;
            $row['label'] = $displayProductName;
            $row['sku_db_product_name'] = $displayProductName;
            $row['product_name_source'] = 'sku_db_product_name';
        }
        $monthlyCogs[$month] = (int) ($monthlyCogs[$month] ?? 0) + $rowCogs;
        $monthlyPacking[$month] = (int) ($monthlyPacking[$month] ?? 0) + $rowPacking;
        if ((!is_array($skuRecord)
                || !array_key_exists('packing_required', $skuRecord)
                || !empty($skuRecord['packing_required']))
            && $unitPacking === null) {
            $monthlyPackingMissingUnits[$month] = (int) ($monthlyPackingMissingUnits[$month] ?? 0) + $cogsQuantity;
        }
        $monthlyFees[$month] = (int) ($monthlyFees[$month] ?? 0) + $fees;
        $skuCogs[$sku] = (int) ($skuCogs[$sku] ?? 0) + $rowCogs;
        $skuPacking[$sku] = (int) ($skuPacking[$sku] ?? 0) + $rowPacking;
        $enrichedRows[] = $row;
    }

    $products['by_month'] = $enrichedRows;
    return [
        'cogs' => $monthlyCogs,
        'packing' => $monthlyPacking,
        'fees' => $monthlyFees,
        'sku_cogs' => $skuCogs,
        'sku_packing' => $skuPacking,
        'packing_missing_units' => $monthlyPackingMissingUnits,
    ];
}

/**
 * @param array<int, mixed> $rows
 * @param array<string, array<string, mixed>> $lookup
 * @return array<int, array<string, mixed>>
 */
function jg_sales_monthly_product_groups(array $rows, array $lookup, int $year): array
{
    $months = [];
    for ($month = 1; $month <= 12; $month++) {
        $months[$month] = [
            'key' => sprintf('%04d-%02d', $year, $month),
            'month' => $month,
            'label' => (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('M'),
            'quantity' => 0,
            'item_count' => 0,
            'net_revenue' => 0,
            'revenue' => 0,
            'orders' => 0,
            'cogs' => 0,
            'gross_profit' => 0,
            'products' => [],
        ];
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $month = (int) ($row['month'] ?? 0);
        if ($month < 1 || $month > 12) {
            continue;
        }
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        $productLabel = trim((string) ($skuRecord['base_product_name'] ?? $row['base_product_name'] ?? $row['product_name'] ?? ''));
        if ($productLabel === '') {
            $productLabel = 'Unlinked SKU';
        }
        $productKey = jg_sales_rollup_key((string) ($skuRecord['product_key'] ?? $productLabel));
        $quantity = (int) ($row['quantity'] ?? $row['item_count'] ?? 0);
        $net = jg_sales_seller_received($row);
        $orders = (int) ($row['orders'] ?? 0);
        $cogs = (int) round((float) ($row['cogs'] ?? 0));
        $packing = (int) round((float) ($row['packing_cost'] ?? 0));

        $months[$month] = jg_sales_add_product_total($months[$month], $quantity, $net, $orders, $cogs, $packing);
        $months[$month]['products'][$productKey] = jg_sales_add_product_total(
            $months[$month]['products'][$productKey] ?? jg_sales_empty_rollup_row($productKey, $productLabel),
            $quantity,
            $net,
            $orders,
            $cogs,
            $packing
        );
    }

    foreach ($months as &$month) {
        $productRows = array_values($month['products']);
        usort($productRows, static fn (array $left, array $right): int => (int) ($right['quantity'] ?? 0) <=> (int) ($left['quantity'] ?? 0));
        $month['products'] = [];
        foreach ($productRows as $productRow) {
            $month['products'][(string) ($productRow['key'] ?? '')] = $productRow;
        }
    }
    unset($month);

    return array_values($months);
}

/**
 * @param array<int, mixed> $rows
 * @param array<string, array<string, mixed>> $lookup
 * @return array<string, mixed>
 */
function jg_sales_product_detail_rollups(array $rows, array $lookup): array
{
    $flavorGroups = [
        'syrup' => [],
        'drops' => [],
        'bubur' => [],
    ];
    $volumeGroups = [];
    foreach (jg_sales_target_volume_groups() as $groupKey => $group) {
        $volumeGroups[$groupKey] = [
            'key' => $groupKey,
            'label' => (string) $group['label'],
            'volumes' => [],
        ];
        foreach ($group['volumes'] as $volume) {
            $volumeKey = jg_sales_volume_key((float) $volume);
            $volumeGroups[$groupKey]['volumes'][$volumeKey] = jg_sales_empty_volume_row($groupKey, (string) $group['label'], (float) $volume);
        }
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        if (!is_array($skuRecord)) {
            continue;
        }

        $quantity = (int) ($row['quantity'] ?? $row['item_count'] ?? 0);
        $net = jg_sales_seller_received($row);
        $orders = (int) ($row['orders'] ?? 0);
        $cogs = (int) round((float) ($row['cogs'] ?? 0));
        $packing = (int) round((float) ($row['packing_cost'] ?? 0));
        $flavorName = trim((string) ($skuRecord['flavor_name'] ?? '')) !== '' ? trim((string) $skuRecord['flavor_name']) : 'Unspecified';
        $flavorKey = jg_sales_flavor_key($flavorName);
        $flavorGroup = (string) ($skuRecord['flavor_group'] ?? '');
        $productFlavorGroups = in_array($flavorGroup, ['syrup', 'drops', 'bubur'], true) ? [$flavorGroup] : [];

        foreach ($productFlavorGroups as $flavorGroup) {
            $flavorGroups[$flavorGroup][$flavorKey] = jg_sales_add_product_total($flavorGroups[$flavorGroup][$flavorKey] ?? [
                'key' => $flavorKey,
                'label' => $flavorName,
                'platforms' => [],
            ], $quantity, $net, $orders, $cogs, $packing);
        }

        $volumeKey = jg_sales_volume_key((float) ($skuRecord['volume'] ?? 0));
        foreach (['syrup', 'drops'] as $volumeGroupKey) {
            if (empty($skuRecord['is_' . $volumeGroupKey]) || !isset($volumeGroups[$volumeGroupKey]['volumes'][$volumeKey])) {
                continue;
            }
            $volumeGroups[$volumeGroupKey]['volumes'][$volumeKey] = jg_sales_add_product_total(
                $volumeGroups[$volumeGroupKey]['volumes'][$volumeKey],
                $quantity,
                $net,
                $orders,
                $cogs,
                $packing
            );
        }
    }

    foreach ($volumeGroups as &$volumeGroup) {
        $volumeGroup['volumes'] = array_values($volumeGroup['volumes']);
    }
    unset($volumeGroup);

    return [
        'syrup_flavors' => jg_sales_sorted_sold_flavor_rows($flavorGroups['syrup']),
        'drops_flavors' => jg_sales_sorted_sold_flavor_rows($flavorGroups['drops']),
        'bubur_flavors' => jg_sales_sorted_sold_flavor_rows($flavorGroups['bubur']),
        'volume_breakdown' => $volumeGroups,
    ];
}

/**
 * @param array<string, mixed> $summary
 * @return array<string, mixed>
 */
function jg_sales_enrich_with_sku_db(array $summary, int $year): array
{
    $lookup = jg_sales_sku_lookup();
    if ($lookup === []) {
        return $summary;
    }

    $products = is_array($summary['products'] ?? null) ? $summary['products'] : [];
    $rows = is_array($products['by_product'] ?? null) ? $products['by_product'] : [];
    $monthlyProductMetrics = jg_sales_enrich_monthly_product_cogs($products, $lookup, $year);
    $flavorGroups = [
        'syrup' => [],
        'drops' => [],
        'bubur' => [],
    ];
    $enrichedRows = [];
    $totalCogs = 0;
    $totalPacking = 0;
    $totalRevenue = 0;
    $totalItems = 0;

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $sku = jg_sales_normalize_sku_key($row['sku'] ?? '');
        $skuRecord = $lookup[$sku] ?? null;
        $quantity = (int) ($row['quantity'] ?? 0);
        $cogsQuantity = (int) ($row['cogs_quantity'] ?? $quantity);
        $net = jg_sales_seller_received($row);
        $rowCogs = array_key_exists($sku, $monthlyProductMetrics['sku_cogs'])
            ? (int) $monthlyProductMetrics['sku_cogs'][$sku]
            : (int) round((float) ($skuRecord['cogs'] ?? 0) * $cogsQuantity);
        $rowPacking = array_key_exists($sku, $monthlyProductMetrics['sku_packing'])
            ? (int) $monthlyProductMetrics['sku_packing'][$sku]
            : 0;
        $unitCogs = $cogsQuantity > 0 ? $rowCogs / $cogsQuantity : (float) ($skuRecord['cogs'] ?? 0);
        $unitPacking = $cogsQuantity > 0 ? $rowPacking / $cogsQuantity : 0.0;
        $displayProductName = trim((string) ($skuRecord['product_name'] ?? ''));
        $row['cogs_quantity'] = $cogsQuantity;
        $row['unit_cogs'] = $unitCogs;
        $row['cogs'] = $rowCogs;
        $row['packing_cost'] = $rowPacking;
        $row['cogs_source'] = is_array($skuRecord)
            ? ((is_array($skuRecord['cogs_history'] ?? null) && $skuRecord['cogs_history'] !== []) ? 'sku_quarter_history' : 'sku_static_average')
            : 'none';
        $row['revenue'] = $net;
        $row['gross_profit'] = $net - $rowCogs - $rowPacking;
        if ($displayProductName !== '') {
            $row['product_name'] = $displayProductName;
            $row['label'] = $displayProductName;
            $row['sku_db_product_name'] = $displayProductName;
            $row['product_name_source'] = 'sku_db_product_name';
        }
        $totalCogs += $rowCogs;
        $totalPacking += $rowPacking;
        $totalRevenue += $net;
        $totalItems += $quantity;

        $platforms = is_array($row['platforms'] ?? null) ? $row['platforms'] : [];
        foreach ($platforms as $platformKey => &$platformRow) {
            if (!is_array($platformRow)) {
                continue;
            }
            $platformQuantity = (int) ($platformRow['quantity'] ?? 0);
            $platformCogsQuantity = (int) ($platformRow['cogs_quantity'] ?? $platformQuantity);
            $platformRevenue = jg_sales_seller_received($platformRow);
            $platformCogs = (int) round($unitCogs * $platformCogsQuantity);
            $platformPacking = (int) round($unitPacking * $platformCogsQuantity);
            $platformRow['cogs_quantity'] = $platformCogsQuantity;
            $platformRow['unit_cogs'] = $unitCogs;
            $platformRow['cogs'] = $platformCogs;
            $platformRow['packing_cost'] = $platformPacking;
            $platformRow['revenue'] = $platformRevenue;
            $platformRow['gross_profit'] = $platformRevenue - $platformCogs - $platformPacking;
        }
        unset($platformRow);
        $row['platforms'] = $platforms;
        $enrichedRows[] = $row;

        $flavorGroup = is_array($skuRecord) ? (string) ($skuRecord['flavor_group'] ?? '') : '';
        $productFlavorGroups = in_array($flavorGroup, ['syrup', 'drops', 'bubur'], true) ? [$flavorGroup] : [];
        if ($productFlavorGroups === []) {
            continue;
        }

        $flavorName = trim($skuRecord['flavor_name']) !== '' ? $skuRecord['flavor_name'] : 'Unspecified';
        $flavorKey = jg_sales_flavor_key($flavorName);

        foreach ($productFlavorGroups as $flavorGroup) {
            $flavorGroups[$flavorGroup][$flavorKey] = jg_sales_add_product_total($flavorGroups[$flavorGroup][$flavorKey] ?? [
                'key' => $flavorKey,
                'label' => $flavorName,
                'platforms' => [],
            ], $quantity, $net, (int) ($row['orders'] ?? 0), $rowCogs, $rowPacking);

            foreach ($platforms as $platformKey => $platformRow) {
                if (!is_array($platformRow)) {
                    continue;
                }
                $platform = (string) $platformKey;
                $platformQuantity = (int) ($platformRow['quantity'] ?? 0);
                $platformNet = jg_sales_seller_received($platformRow);
                $platformCogs = (int) round((float) ($platformRow['cogs'] ?? 0));
                $platformPacking = (int) round((float) ($platformRow['packing_cost'] ?? 0));
                $flavorGroups[$flavorGroup][$flavorKey]['platforms'][$platform] = jg_sales_add_product_total($flavorGroups[$flavorGroup][$flavorKey]['platforms'][$platform] ?? [
                    'key' => $platform,
                    'label' => (string) ($platformRow['label'] ?? ucfirst($platform)),
                ], $platformQuantity, $platformNet, (int) ($platformRow['orders'] ?? 0), $platformCogs, $platformPacking);
            }
        }
    }

    $rollupRows = is_array($products['by_month'] ?? null) && $products['by_month'] !== []
        ? $products['by_month']
        : $enrichedRows;
    $detailRollups = jg_sales_product_detail_rollups($rollupRows, $lookup);
    $products['by_product'] = $enrichedRows;
    $products['monthly_product_groups'] = jg_sales_monthly_product_groups(
        is_array($products['by_month'] ?? null) ? $products['by_month'] : [],
        $lookup,
        $year
    );
    $products['syrup_flavors'] = $detailRollups['syrup_flavors'];
    $products['drops_flavors'] = $detailRollups['drops_flavors'];
    $products['bubur_flavors'] = $detailRollups['bubur_flavors'];
    $products['volume_breakdown'] = $detailRollups['volume_breakdown'];
    $products['syrup_flavor_source'] = 'sku_db';
    $products['drops_flavor_source'] = 'sku_db';
    $products['bubur_flavor_source'] = 'sku_db';
    $products['volume_breakdown_source'] = 'sku_db';
    $products['monthly_product_group_source'] = 'sku_db_product_field';
    $summary['products'] = $products;
    jg_sales_enrich_totals_with_profit(
        $summary,
        $totalCogs,
        $totalRevenue,
        $totalItems,
        $monthlyProductMetrics['cogs'],
        $monthlyProductMetrics['fees'],
        $monthlyProductMetrics['packing']
    );

    $summary['packing_cost_status'] = array_sum($monthlyProductMetrics['packing_missing_units']) > 0 ? 'incomplete' : 'complete';
    $summary['packing_missing_units'] = array_sum($monthlyProductMetrics['packing_missing_units']);
    if (is_array($summary['months'] ?? null)) {
        foreach ($summary['months'] as $index => &$monthRow) {
            if (!is_array($monthRow)) {
                continue;
            }
            $monthNumber = (int) ($monthRow['month'] ?? $index + 1);
            $monthRow['packing_missing_units'] = (int) ($monthlyProductMetrics['packing_missing_units'][$monthNumber] ?? 0);
            $monthRow['packing_cost_status'] = $monthRow['packing_missing_units'] > 0 ? 'incomplete' : 'complete';
        }
        unset($monthRow);
    }

    return $summary;
}

/**
 * @param array<string, mixed> $summary
 */
function jg_sales_attach_calculation_audit(array &$summary, int $year): void
{
    $totals = is_array($summary['totals'] ?? null) ? $summary['totals'] : [];
    $revenue = jg_sales_seller_received($totals);
    $marketplaceFees = (int) round((float) ($totals['marketplace_fees'] ?? 0));
    $cogs = (int) round((float) ($totals['cogs'] ?? 0));
    $packing = (int) round((float) ($totals['packing_cost'] ?? 0));
    $grossProfit = (int) round((float) ($totals['gross_profit'] ?? ($revenue - $cogs - $packing)));
    $orders = (int) round((float) ($totals['orders'] ?? 0));
    $itemCount = (int) round((float) ($totals['item_count'] ?? 0));
    $averageOrderValue = $orders > 0 ? (int) round($revenue / $orders) : 0;
    $financialSources = is_array($summary['financial_sources'] ?? null) ? array_values($summary['financial_sources']) : [];
    $rawSourceTotals = jg_sales_financial_source_totals($financialSources);
    $summary['calculations'] = [
        'year' => $year,
        'timezone' => 'Asia/Jakarta for dashboard date controls; ingest stores order timestamps in UTC',
        'upstream_api_calls' => [
            [
                'name' => 'Marketplace yearly sales summary',
                'method' => 'GET',
                'endpoint' => '/sales/summary',
                'used_for' => 'Executive homepage revenue, marketplace fees, orders, item quantity, account/platform splits, and product rollups',
                'json_paths' => [
                    'months[].net_revenue',
                    'months[].accounts[*].net_revenue',
                    'months[].platforms[*].net_revenue',
                    'products.by_month[].net_revenue',
                    'products.by_product[].net_revenue',
                    'totals.net_revenue',
                ],
            ],
            [
                'name' => 'Marketplace order facts',
                'method' => 'GET',
                'endpoint' => '/sales/orders',
                'used_for' => 'Orders page, custom date-range charting, and per-order audit rows',
                'json_paths' => [
                    'orders[].net_revenue',
                    'orders[].order_net_revenue',
                    'orders[].quantity',
                    'orders[].raw',
                ],
            ],
            [
                'name' => 'Marketplace sync/backfill',
                'method' => 'GET',
                'endpoint' => '/sales/sync',
                'used_for' => 'Scheduled and manual pulls from Shopee, TikTok Shop, and Tokopedia APIs into raw order storage',
                'json_paths' => [
                    'Shopee /api/v2/order/get_order_list',
                    'Shopee /api/v2/order/get_order_detail',
                    'Shopee /api/v2/payment/get_escrow_detail',
                    'TikTok /order/202309/orders/search',
                    'TikTok /order/202309/orders',
                    'TikTok /finance/202501/orders/{order_id}/statement_transactions',
                    'raw_json.finance_statement.sku_transactions[].settlement_amount',
                    'Tokopedia configured order list endpoint',
                    'sync.accounts[].platform',
                    'sync.accounts[].account_key',
                    'sync.accounts[].fetched',
                    'sync.accounts[].stored',
                ],
            ],
            [
                'name' => 'Dashboard SKU DB enrichment',
                'method' => 'local SQL',
                'endpoint' => 'sku_skus',
                'used_for' => 'COGS, monthly per-item packing, and gross profit',
                'json_paths' => [
                    'sku_skus.sku',
                    'sku_skus.tag',
                    'sku_skus.cogs',
                    'sku_packing_costs.packing_per_item',
                ],
            ],
            [
                'name' => 'Partner sales',
                'method' => 'local SQL',
                'endpoint' => 'partner_orders',
                'used_for' => 'Non-canceled Partner revenue, completed orders, item quantity, and product rollups',
                'json_paths' => [
                    'months[].platforms.partner',
                    'months[].accounts.partner',
                    'products.by_month[].source=partner_order',
                ],
            ],
        ],
        'metrics' => [
            'revenue' => [
                'definition' => 'Seller-received company revenue after marketplace deductions; never customer-paid gross merchandise value.',
                'formula' => 'SUM(months[].net_revenue) from stored seller/settlement fields; when a raw order lacks a seller-received field, Back Dash marks any customer-paid fallback as gross_revenue_fallback instead of hiding it.',
                'field_precedence' => ['seller_received', 'seller_receivable', 'settlement_amount', 'payout_amount', 'net_revenue', 'net_sales', 'sales', 'revenue'],
                'dashboard_json_paths' => ['months[].revenue', 'months[].net_revenue', 'totals.revenue', 'totals.net_revenue'],
                'raw_storage' => 'API Ingest stores the original marketplace JSON in marketplace_orders.raw_json; changing this formula recalculates from stored facts/rollups without a full marketplace backfill.',
            ],
            'marketplace_fees' => [
                'definition' => 'Marketplace deductions when both gross and seller-received values are known.',
                'formula' => 'SUM(gross_revenue - net_revenue), clamped at zero per source row where calculated',
                'dashboard_json_paths' => ['months[].marketplace_fees', 'totals.marketplace_fees'],
            ],
            'cogs' => [
                'definition' => 'Cost of goods sold from effective SKU DB costs plus historical Executive Context costs.',
                'formula' => 'Live COGS is SUM(effective sku_skus.cogs * products.by_month[].cogs_quantity); historical context COGS is context revenue - context gross profit. Free-gift physical quantity affects COGS while sales quantity and item revenue remain zero.',
                'dashboard_json_paths' => ['months[].cogs', 'products.by_month[].cogs', 'products.by_product[].cogs'],
            ],
            'gross_profit' => [
                'definition' => 'Company revenue after product COGS and per-item packing cost.',
                'formula' => 'revenue - cogs - packing_cost',
                'dashboard_json_paths' => ['months[].gross_profit', 'totals.gross_profit', 'products.by_month[].gross_profit'],
            ],
            'packing_cost' => [
                'definition' => 'Monthly shipment packing cost per physical SKU item, including free gifts.',
                'formula' => 'SUM(sku_packing_costs.packing_per_item * products.by_month[].cogs_quantity)',
                'dashboard_json_paths' => ['months[].packing_cost', 'totals.packing_cost', 'products.by_month[].packing_cost'],
            ],
            'orders' => [
                'definition' => 'Completed marketplace orders included in revenue.',
                'formula' => 'SUM(months[].orders), excluding cancelled, unpaid, refunded, returned, rejected, failed, expired, or closed statuses.',
                'dashboard_json_paths' => ['months[].orders', 'totals.orders'],
            ],
            'item_count' => [
                'definition' => 'Units sold across included marketplace order items.',
                'formula' => 'SUM(months[].item_count)',
                'dashboard_json_paths' => ['months[].item_count', 'totals.item_count', 'products.by_month[].quantity'],
            ],
            'average_order_value' => [
                'definition' => 'Average seller-received revenue per included marketplace order.',
                'formula' => 'revenue / orders',
                'dashboard_json_paths' => ['totals.average_order_value', 'totals.revenue', 'totals.orders'],
            ],
        ],
        'current_values' => [
            'revenue' => [
                'value' => $revenue,
                'formula' => 'SUM(months[].revenue)',
                'components' => [
                    ['path' => 'totals.revenue', 'value' => (int) round((float) ($totals['revenue'] ?? 0))],
                    ['path' => 'totals.net_revenue', 'value' => (int) round((float) ($totals['net_revenue'] ?? 0))],
                    ['path' => 'totals.sales', 'value' => (int) round((float) ($totals['sales'] ?? 0))],
                ],
            ],
            'marketplace_fees' => [
                'value' => $marketplaceFees,
                'formula' => 'SUM(months[].marketplace_fees)',
                'components' => [
                    ['path' => 'totals.marketplace_fees', 'value' => $marketplaceFees],
                ],
            ],
            'cogs' => [
                'value' => $cogs,
                'formula' => 'SUM(months[].cogs), including effective quarterly SKU DB COGS and context-derived historical COGS',
                'components' => [
                    ['path' => 'totals.cogs', 'value' => $cogs],
                ],
            ],
            'gross_profit' => [
                'value' => $grossProfit,
                'formula' => 'revenue - cogs - packing_cost',
                'components' => [
                    ['path' => 'calculations.current_values.revenue.value', 'value' => $revenue],
                    ['path' => 'calculations.current_values.cogs.value', 'value' => $cogs],
                    ['path' => 'totals.packing_cost', 'value' => $packing],
                ],
            ],
            'orders' => [
                'value' => $orders,
                'formula' => 'SUM(months[].orders)',
                'components' => [
                    ['path' => 'totals.orders', 'value' => $orders],
                ],
            ],
            'item_count' => [
                'value' => $itemCount,
                'formula' => 'SUM(months[].item_count)',
                'components' => [
                    ['path' => 'totals.item_count', 'value' => $itemCount],
                ],
            ],
            'average_order_value' => [
                'value' => $averageOrderValue,
                'formula' => 'revenue / orders',
                'components' => [
                    ['path' => 'calculations.current_values.revenue.value', 'value' => $revenue],
                    ['path' => 'calculations.current_values.orders.value', 'value' => $orders],
                ],
            ],
        ],
        'financial_source_summary' => $financialSources,
        'raw_integrity' => [
            'net_revenue' => [
                'rollup_value' => $revenue,
                'raw_recomputed_value' => (int) ($rawSourceTotals['net_revenue'] ?? 0),
                'delta' => $revenue - (int) ($rawSourceTotals['net_revenue'] ?? 0),
            ],
            'gross_revenue' => [
                'rollup_value' => (int) round((float) ($totals['gross_revenue'] ?? 0)),
                'raw_recomputed_value' => (int) ($rawSourceTotals['gross_revenue'] ?? 0),
                'delta' => (int) round((float) ($totals['gross_revenue'] ?? 0)) - (int) ($rawSourceTotals['gross_revenue'] ?? 0),
            ],
            'marketplace_fees' => [
                'rollup_value' => $marketplaceFees,
                'raw_recomputed_value' => (int) ($rawSourceTotals['marketplace_fees'] ?? 0),
                'delta' => $marketplaceFees - (int) ($rawSourceTotals['marketplace_fees'] ?? 0),
            ],
        ],
        'cache' => [
            'default_behavior' => 'Dashboard serves the last calculated JSON immediately and refreshes with refresh=1 in the background.',
            'fresh_refresh_query' => '../api/sales/?year=' . $year . '&refresh=1&audit=1',
        ],
        'generated_at' => gmdate(DATE_ATOM),
    ];
}

/**
 * @param array<int, mixed> $financialSources
 * @return array<string, int>
 */
function jg_sales_financial_source_totals(array $financialSources): array
{
    $totals = [];
    foreach ($financialSources as $source) {
        if (!is_array($source)) {
            continue;
        }
        $metric = (string) ($source['metric'] ?? '');
        if ($metric === '') {
            continue;
        }
        $totals[$metric] = (int) ($totals[$metric] ?? 0) + (int) round((float) ($source['value'] ?? 0));
    }

    return $totals;
}
