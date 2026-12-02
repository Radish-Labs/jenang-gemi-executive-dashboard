<?php
declare(strict_types=1);

require_once __DIR__ . '/analytics-bootstrap.php';
require_once __DIR__ . '/analytics-reporting.php';

header('Content-Type: application/json; charset=utf-8');

analyticsRunOneTimePreDevicePurge(ANALYTICS_DEVICE_ROLLOUT_CUTOFF);

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
if ($action !== '') {
    handleAdminAnalyticsAction($action);
    exit;
}

$displayTimezone = analyticsResolveTimezone($_GET['timezone'] ?? null);
$timeframe = (string) ($_GET['timeframe'] ?? '7d');
$recentLimit = max(15, min(300, (int) ($_GET['recent_limit'] ?? 180)));
$dataset = strtolower(trim((string) ($_GET['dataset'] ?? 'landing')));
$siteFilter = strtolower(trim((string) ($_GET['site'] ?? 'all')));
$affiliateCodeFilter = strtoupper(trim((string) ($_GET['affiliate_code'] ?? '')));
$allowedTimeframes = ['1h', '24h', '7d', '30d', '90d', 'all'];
if (!in_array($timeframe, $allowedTimeframes, true)) {
    $timeframe = '7d';
}
if (!in_array($dataset, ['landing', 'affiliate', 'website'], true)) {
    $dataset = 'landing';
}
if (!in_array($siteFilter, ['all', 'jenang_gemi', 'zero'], true)) {
    $siteFilter = 'all';
}

$now = new DateTimeImmutable('now', $displayTimezone);
$window = analyticsReportingWindow($timeframe, $now);
$rangeStart = $window['range_start'];
$bucketInterval = $window['bucket_interval'];
$bucketLabelFormat = $window['bucket_label_format'];

$excludedDeviceLookup = analyticsLoadExcludedDeviceLookup();
$excludedIpItems = $dataset === 'website' ? analyticsLoadIpExclusions() : [];
$excludedIpLookup = $dataset === 'website' ? analyticsBuildExcludedIpLookup($excludedIpItems) : [];
$events = analyticsLoadEvents($rangeStart, [
    'dataset' => $dataset,
    'site' => $siteFilter,
    'affiliate_code' => $affiliateCodeFilter,
]);
$affiliates = $dataset === 'website' ? [] : analyticsLoadAffiliates();

$filteredEvents = analyticsFilterReportingEvents($events, $dataset, $siteFilter, $affiliateCodeFilter, $displayTimezone, $rangeStart, $excludedDeviceLookup, $excludedIpLookup);

if ($dataset === 'website') {
    echo json_encode(
        buildWebsiteAnalyticsPayload($filteredEvents, $timeframe, $displayTimezone, $now, $rangeStart, $bucketInterval, $bucketLabelFormat, $recentLimit, $siteFilter, $excludedIpItems),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );
    exit;
}

echo json_encode(
    buildTrafficAnalyticsPayload($filteredEvents, $affiliates, $dataset, $affiliateCodeFilter, $timeframe, $displayTimezone, $now, $rangeStart, $bucketInterval, $bucketLabelFormat, $recentLimit),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);

function handleAdminAnalyticsAction(string $action): void
{
    if ($action === 'website_settings') {
        $currentRequestIps = analyticsResolveClientIps();
        $currentRequestMatchKeys = [];
        foreach ($currentRequestIps as $currentRequestIp) {
            $currentRequestMatchKeys = array_merge($currentRequestMatchKeys, analyticsBuildIpMatchKeys((string) $currentRequestIp));
        }
        analyticsJsonResponse([
            'excluded_ips' => analyticsLoadIpExclusions(),
            'excluded_devices' => analyticsLoadDeviceExclusions(),
            'current_request_ips' => $currentRequestIps,
            'current_request_match_keys' => array_values(array_unique($currentRequestMatchKeys)),
        ]);
    }

    if ($action === 'website_exclusion_add') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            analyticsJsonResponse(['error' => 'Method not allowed.'], 405);
        }
        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($payload)) {
            analyticsJsonResponse(['error' => 'Invalid JSON payload.'], 400);
        }
        $item = analyticsCreateIpExclusion((string) ($payload['ip_address'] ?? ''), (string) ($payload['label'] ?? ''));
        analyticsJsonResponse([
            'ok' => true,
            'item' => $item,
            'excluded_ips' => analyticsLoadIpExclusions(),
        ], 201);
    }

    if ($action === 'website_exclusion_delete') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            analyticsJsonResponse(['error' => 'Method not allowed.'], 405);
        }
        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($payload)) {
            analyticsJsonResponse(['error' => 'Invalid JSON payload.'], 400);
        }
        analyticsDeleteIpExclusion((int) ($payload['id'] ?? 0), (string) ($payload['ip_address'] ?? ''));
        analyticsJsonResponse([
            'ok' => true,
            'excluded_ips' => analyticsLoadIpExclusions(),
        ]);
    }

    if ($action === 'website_device_exclusion_add') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            analyticsJsonResponse(['error' => 'Method not allowed.'], 405);
        }
        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($payload)) {
            analyticsJsonResponse(['error' => 'Invalid JSON payload.'], 400);
        }
        $item = analyticsCreateDeviceExclusion((string) ($payload['device_id'] ?? ''), (string) ($payload['label'] ?? ''));
        analyticsJsonResponse([
            'ok' => true,
            'item' => $item,
            'excluded_devices' => analyticsLoadDeviceExclusions(),
        ], 201);
    }

    if ($action === 'website_device_exclusion_delete') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            analyticsJsonResponse(['error' => 'Method not allowed.'], 405);
        }
        $payload = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($payload)) {
            analyticsJsonResponse(['error' => 'Invalid JSON payload.'], 400);
        }
        analyticsDeleteDeviceExclusion((int) ($payload['id'] ?? 0), (string) ($payload['device_id'] ?? ''));
        analyticsJsonResponse([
            'ok' => true,
            'excluded_devices' => analyticsLoadDeviceExclusions(),
        ]);
    }

    if ($action === 'affiliate_leaderboard') {
        analyticsJsonResponse(analyticsAffiliateLeaderboardResponse());
    }

    analyticsJsonResponse(['error' => 'Unknown action.'], 404);
}

/**
 * GET ?action=affiliate_leaderboard&timeframe=30d[&compare=1][&daily_days=30]
 * Per-affiliate views, Order Now clicks, checkouts and time spent for the window, a daily
 * views/checkouts series per affiliate, the previous window's totals (compare=1) and revenue from
 * paid website orders linked to an affiliate checkout (see analyticsBuildAffiliateRevenue).
 */
function analyticsAffiliateLeaderboardResponse(): array
{
    $displayTimezone = analyticsResolveTimezone($_GET['timezone'] ?? null);
    $timeframe = (string) ($_GET['timeframe'] ?? '30d');
    if (!in_array($timeframe, ['1h', '24h', '7d', '30d', '90d', 'all'], true)) {
        $timeframe = '30d';
    }
    $compare = ($_GET['compare'] ?? '') === '1' && $timeframe !== 'all';
    $dailyDays = max(1, min(90, (int) ($_GET['daily_days'] ?? 30)));
    $now = new DateTimeImmutable('now', $displayTimezone);
    $rangeStart = analyticsReportingWindow($timeframe, $now)['range_start'];
    $previousStart = ($compare && $rangeStart !== null) ? $rangeStart->sub($rangeStart->diff($now)) : null;
    $loadStart = $previousStart ?? $rangeStart;

    $excludedDeviceLookup = analyticsLoadExcludedDeviceLookup();
    $events = analyticsLoadEvents($loadStart, ['dataset' => 'affiliate', 'site' => 'all', 'affiliate_code' => '']);
    $filtered = analyticsFilterReportingEvents($events, 'affiliate', 'all', '', $displayTimezone, $loadStart, $excludedDeviceLookup, []);
    $current = [];
    $previous = [];
    foreach ($filtered as $event) {
        if ($rangeStart !== null && $event['_occurred_at_dt'] < $rangeStart) {
            $previous[] = $event;
        } else {
            $current[] = $event;
        }
    }

    $leaderboard = analyticsBuildAffiliateLeaderboard($current, analyticsLoadAffiliates(), $now, $rangeStart, $dailyDays);

    $revenue = null;
    $revenueError = null;
    try {
        $revenue = analyticsLoadAffiliateRevenue(analyticsDb(), $rangeStart, $now, $excludedDeviceLookup);
    } catch (Throwable $error) {
        error_log('Affiliate revenue aggregate failed: ' . $error->getMessage());
        $revenueError = 'Website orders could not be read, so affiliate revenue is unavailable.';
    }
    foreach ($leaderboard['affiliates'] as &$row) {
        $linked = $revenue['by_affiliate'][$row['code']] ?? null;
        $row['paid_orders'] = $revenue === null ? null : (int) ($linked['paid_orders'] ?? 0);
        $row['net_revenue'] = $revenue === null ? null : (float) ($linked['net_revenue'] ?? 0);
    }
    unset($row);
    if (is_array($revenue)) unset($revenue['by_affiliate']);

    return [
        'ok' => true,
        'meta' => [
            'timeframe' => $timeframe,
            'timezone' => $displayTimezone->getName(),
            'generated_at' => $now->format(DATE_ATOM),
            'range_start' => $rangeStart?->format(DATE_ATOM),
            'previous_range_start' => $previousStart?->format(DATE_ATOM),
            'daily_dates' => $leaderboard['daily_dates'],
            'best_converting_min_views' => 20,
        ],
        'totals' => $leaderboard['totals'],
        'previous_totals' => $compare ? analyticsCountAffiliateTotals($previous) : null,
        'best_converting' => $leaderboard['best_converting'],
        'revenue' => $revenue,
        'revenue_error' => $revenueError,
        'affiliates' => $leaderboard['affiliates'],
    ];
}
