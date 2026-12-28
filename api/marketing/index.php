<?php
declare(strict_types=1);

// The connection with the Marketing dashboard. Two tokens, and no admin session:
//   GET  /api/marketing/?action=status|orders|refunds|sales|spend|company   Bearer JG_MARKETING_READ_TOKEN
//   POST /api/marketing/?action=campaigns                                   Bearer JG_MARKETING_WRITE_TOKEN
// Without a token in the settings the endpoint is closed (503). docs/MARKETING-INTEGRATION.md explains every action.

require_once dirname(__DIR__, 2) . '/profit-share-bootstrap.php';
require_once dirname(__DIR__, 2) . '/marketing-bootstrap.php';

const JG_MARKETING_API_MAX_BODY = 2 * 1024 * 1024;

function jg_marketing_api_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$action = is_string($_GET['action'] ?? null) ? strtolower(trim($_GET['action'])) : '';
$isWrite = $action === 'campaigns';
$rejection = jg_profit_share_authorize(
    $isWrite ? jg_website_config('JG_MARKETING_WRITE_TOKEN', 'marketing_write_token') : jg_website_config('JG_MARKETING_READ_TOKEN', 'marketing_read_token'),
    jg_profit_share_authorization_header()
);
if ($rejection !== null) {
    if ($rejection[0] === 401) header('WWW-Authenticate: Bearer');
    jg_marketing_api_json(['ok' => false, 'error' => $rejection[0] === 503 ? 'marketing_token_not_configured' : 'unauthorized'], $rejection[0]);
}
if (!in_array($action, ['status', 'orders', 'refunds', 'sales', 'spend', 'company', 'campaigns'], true)) {
    jg_marketing_api_json(['ok' => false, 'error' => 'unknown_action'], 404);
}
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== ($isWrite ? 'POST' : 'GET')) {
    header('Allow: ' . ($isWrite ? 'POST' : 'GET'));
    jg_marketing_api_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

try {
    if ($isWrite) {
        require_once dirname(__DIR__, 2) . '/analytics-bootstrap.php';
        $raw = (string) file_get_contents('php://input', false, null, 0, JG_MARKETING_API_MAX_BODY + 1);
        if (strlen($raw) > JG_MARKETING_API_MAX_BODY) jg_marketing_api_json(['ok' => false, 'error' => 'body_too_large'], 413);
        $body = json_decode($raw, true, 32);
        if (!is_array($body)) throw new JgMarketingInputError('Send a JSON object.');
        $pdo = analyticsFreshDb();
        jg_marketing_ensure_schema($pdo);
        $result = jg_marketing_save_campaigns($pdo, $body['campaigns'] ?? null);
        jg_marketing_api_json(['ok' => true, 'saved' => $result['saved'], 'versions' => (object) $result['versions']]);
    }

    require_once dirname(__DIR__, 2) . '/marketing-feed-bootstrap.php';
    [$from, $to] = match ($action) {
        'status' => ['', ''],
        'spend', 'company' => jg_marketing_feed_months($_GET['from'] ?? null, $_GET['to'] ?? null),
        default => jg_marketing_feed_days($_GET['from'] ?? null, $_GET['to'] ?? null),
    };
    $pdo = jg_marketing_feed_db();
    jg_marketing_api_json(['ok' => true] + match ($action) {
        'status' => jg_marketing_feed_status($pdo),
        'orders' => jg_marketing_feed_orders($pdo, jg_marketing_feed_sku_db(), $from, $to, is_string($_GET['cursor'] ?? null) ? $_GET['cursor'] : ''),
        'refunds' => ['refunds' => jg_marketing_feed_refunds($pdo, $from, $to)],
        'sales' => ['sales' => jg_marketing_feed_sales($pdo, jg_marketing_feed_sku_db(), $from, $to)],
        'spend' => jg_marketing_feed_spend($pdo, $from, $to),
        'company' => ['months' => jg_marketing_feed_company($pdo, $from, $to)],
    });
} catch (JgMarketingInputError $error) {
    jg_marketing_api_json(['ok' => false, 'error' => $error->getMessage(), 'field' => $error->field], 422);
} catch (Throwable $error) {
    error_log('Marketing feed ' . $action . ' failed: ' . $error->getMessage() . ' in ' . basename($error->getFile()) . ':' . $error->getLine());
    jg_marketing_api_json(['ok' => false, 'error' => 'marketing_feed_unavailable'], 500);
}
