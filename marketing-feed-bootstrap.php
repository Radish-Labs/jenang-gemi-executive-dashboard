<?php
declare(strict_types=1);

// What Executive tells the Marketing dashboard (api/marketing/): orders, refunds, sales, costs and the result per month.
// Reads only. Every number comes from the same rows and rules as the pages of Executive, so both show the same amounts.
// No answer contains a name, phone number, address, email address or IP address.
//
// Not used here on purpose, because they change data while reading: analyticsDb(), jg_sku_db(), jg_partner_db(),
// jg_accounting_bills() and the ensure-schema functions of other parts.

defined('JG_ORDERS_API_NO_DISPATCH') || define('JG_ORDERS_API_NO_DISPATCH', true); // the orders API as a library
require_once __DIR__ . '/accounting-bootstrap.php';
require_once __DIR__ . '/profit-share-bootstrap.php';
require_once __DIR__ . '/customer-profiles-bootstrap.php';
require_once __DIR__ . '/partner-sales-summary.php';
require_once __DIR__ . '/navigation.php';
require_once __DIR__ . '/api/orders/index.php';

const JG_MARKETING_FEED_PAGE = 1000;
const JG_MARKETING_FEED_MAX_DAYS = 400;
const JG_MARKETING_FEED_MAX_MONTHS = 36;
/** Shopee is the only marketplace whose whole wallet is imported. The import starts on this day. */
const JG_MARKETING_WALLET_START = '2026-05-20';
/** Before this day the sales in Profit and Loss are historical totals that were typed in, without orders behind them. */
const JG_MARKETING_ORDERS_START = '2026-05-20';

/** One consistent view of the database, in which the database itself refuses every change. */
function jg_marketing_feed_db(): PDO
{
    $db = analyticsFreshDb();
    jg_marketing_ensure_schema($db);
    $db->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('SET SESSION TRANSACTION READ ONLY');
    $db->beginTransaction();
    return $db;
}

/** The product database without the maintenance that jg_sku_db() does on every connection. */
function jg_marketing_feed_sku_db(): PDO
{
    return jg_marketing_feed_connect(jg_sku_db_config());
}

/** The same for the partner database, without jg_partner_db(). Null when it is not set up or does not answer. */
function jg_marketing_feed_partner_db(): ?PDO
{
    $config = jg_partner_db_config();
    if ($config['name'] === '' || $config['user'] === '' || $config['pass'] === '') return null;
    foreach (jg_partner_db_host_candidates($config['host']) as $host) {
        try {
            return jg_marketing_feed_connect(['host' => $host] + $config);
        } catch (PDOException) {
        }
    }
    return null;
}

/** Another database that Executive reads. It refuses every change too. */
function jg_marketing_feed_connect(array $config): PDO
{
    $db = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $config['host'], $config['port'], $config['name'], $config['charset']),
        $config['user'],
        $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]
    );
    $db->exec('SET SESSION TRANSACTION READ ONLY');
    return $db;
}

/** @return list<array<string,mixed>> nothing when the table was never created, for example wallets before their first import */
function jg_marketing_feed_rows(PDO $db, string $sql, array $params = []): array
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $error) {
        if (!jg_marketing_is_missing_table($error)) throw $error;
        return [];
    }
}

/** As many question marks as there are values. An empty list matches nothing. */
function jg_marketing_feed_in(array $values): string
{
    return $values === [] ? 'NULL' : implode(',', array_fill(0, count($values), '?'));
}

function jg_marketing_feed_ms(string $utc): int
{
    return (int) (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->format('Uv');
}

/** @return array{0:string,1:string} */
function jg_marketing_feed_days(mixed $from, mixed $to): array
{
    return jg_marketing_feed_period($from, $to, 'Y-m-d', 'a day such as 2026-12-31', '+' . JG_MARKETING_FEED_MAX_DAYS . ' days');
}

/** @return array{0:string,1:string} */
function jg_marketing_feed_months(mixed $from, mixed $to): array
{
    return jg_marketing_feed_period($from, $to, 'Y-m', 'a month such as 2026-12', '+' . JG_MARKETING_FEED_MAX_MONTHS . ' months');
}

function jg_marketing_feed_period(mixed $from, mixed $to, string $format, string $example, string $limit): array
{
    $dates = [];
    foreach (['from' => $from, 'to' => $to] as $field => $value) {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC')) : false;
        if ($date === false || $date->format($format) !== $value) throw new JgMarketingInputError($field . ' must be ' . $example . '.', $field);
        $dates[] = $date;
    }
    if ($dates[1] < $dates[0]) throw new JgMarketingInputError('to must not be before from.', 'to');
    if ($dates[1] >= $dates[0]->modify($limit)) throw new JgMarketingInputError('This period is too long. Ask for ' . substr($limit, 1) . ' at most.', 'to');
    return [$dates[0]->format($format), $dates[1]->format($format)];
}

/** @return list<string> every month from the first to the last one */
function jg_marketing_feed_month_list(string $from, string $to): array
{
    $months = [];
    for ($month = new DateTimeImmutable($from . '-01'); $month->format('Y-m') <= $to; $month = $month->modify('+1 month')) $months[] = $month->format('Y-m');
    return $months;
}

// ---- Products --------------------------------------------------------------------------------------------------------

/** Products by their exact code or tag, the way Profit and Loss looks them up. Never a guess from a name. */
function jg_marketing_feed_products(PDO $sku): array
{
    $products = [];
    foreach (jg_orders_sku_lookup($sku) as $record) {
        foreach ([$record['sku'], $record['tag']] as $code) {
            $key = strtoupper(trim((string) $code));
            if ($key !== '') $products[$key] = $record;
        }
    }
    return $products;
}

function jg_marketing_feed_product(array $products, mixed $sku): ?array
{
    return $products[strtoupper(trim((string) $sku))] ?? null;
}

/** The cost of one unit in Profit and Loss: the price at the end of the month in which it was sold. 0 means unknown. */
function jg_marketing_feed_unit_cost(?array $product, string $month): float
{
    static $costs = [];
    if ($product === null) return 0.0;
    return $costs[$product['sku'] . '|' . $month] ??= ($product['cogs_history'] ?? []) === []
        ? (float) $product['cogs']
        : jg_sku_cogs_at($product['cogs_history'], (new DateTimeImmutable($month . '-01'))->format('Y-m-t') . ' 23:59:59', (float) $product['cogs']);
}

/**
 * Shares an amount over lines so that the parts always add up to it: by the amount of each line, or by units when no line
 * has an amount. The last paid line takes the difference.
 * @return list<float>
 */
function jg_marketing_feed_split(float $amount, array $amounts, array $units): array
{
    foreach ([$amounts, $units, array_fill(0, count($amounts), 1)] as $weights) {
        $weights = array_map(static fn (int|float $weight): float => max(0.0, (float) $weight), array_values($weights));
        if (array_sum($weights) > 0) break;
    }
    $total = array_sum($weights);
    $last = max(array_keys(array_filter($weights)));
    $left = $amount;
    $parts = [];
    foreach ($weights as $index => $weight) {
        $parts[$index] = $index === $last ? $left : round($amount * $weight / $total, 2);
        $left -= $parts[$index];
    }
    return $parts;
}

/** Whole rupiah whose sum is the rounded sum. @param list<float> $amounts @return list<int> */
function jg_marketing_feed_whole(array $amounts): array
{
    $exact = 0.0;
    $given = 0;
    $whole = [];
    foreach ($amounts as $amount) {
        $exact += $amount;
        $whole[] = (int) round(round($exact, 2)) - $given;
        $given += end($whole);
    }
    return $whole;
}

// ---- Orders ----------------------------------------------------------------------------------------------------------

/** Paid orders of the two websites, by the moment of payment. @return array{orders:list<array<string,mixed>>,next:?string} */
function jg_marketing_feed_orders(PDO $db, PDO $sku, string $from, string $to, string $cursor = '', int $limit = JG_MARKETING_FEED_PAGE): array
{
    [$start, $end] = jg_orders_range_bounds($from, $to);
    $params = [$start, $end];
    $after = '';
    if ($cursor !== '') {
        $place = (string) base64_decode(strtr($cursor, '-_', '+/'), true);
        if (preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6})\|(\d{1,19})$/D', $place, $match) !== 1) {
            throw new JgMarketingInputError('This cursor is not valid. Start again without it.', 'cursor');
        }
        $after = ' AND (o.paid_at > ? OR (o.paid_at = ? AND o.id > ?))';
        array_push($params, $match[1], $match[1], (int) $match[2]);
    }
    $orders = jg_marketing_feed_rows(
        $db,
        'SELECT o.id, o.platform, o.order_id, o.created_at, o.paid_at, o.customer_name, o.customer_phone
         FROM website_orders o
         WHERE o.paid_at >= ? AND o.paid_at < ? AND o.platform IN ("zero_website", "jenang_gemi_website")' . $after . '
         ORDER BY o.paid_at, o.id LIMIT ' . ($limit + 1),
        $params
    );
    $next = null;
    if (count($orders) > $limit) {
        $orders = array_slice($orders, 0, $limit);
        $last = end($orders);
        $next = rtrim(strtr(base64_encode($last['paid_at'] . '|' . $last['id']), '+/', '-_'), '=');
    }
    if ($orders === []) return ['orders' => [], 'next' => null];

    $ids = array_column($orders, 'id');
    $codes = array_column($orders, 'order_id');
    $lines = [];
    foreach (jg_marketing_feed_rows(
        $db,
        'SELECT website_order_id, sku, product_name, option_name, size_label, quantity, unit_net_price, unit_cogs
         FROM website_order_items WHERE website_order_id IN (' . jg_marketing_feed_in($ids) . ') ORDER BY id',
        $ids
    ) as $line) $lines[(int) $line['website_order_id']][] = $line;
    $attribution = array_column(jg_marketing_feed_rows($db, 'SELECT * FROM website_order_attribution WHERE order_id IN (' . jg_marketing_feed_in($codes) . ')', $codes), null, 'order_id');
    $affiliate = array_column(jg_marketing_feed_rows(
        $db,
        'SELECT DISTINCT order_code FROM analytics_events
         WHERE event_type = "checkout_click" AND TRIM(affiliate_code) <> "" AND order_code IN (' . jg_marketing_feed_in($codes) . ')',
        $codes
    ), 'order_code', 'order_code');
    $fees = jg_marketing_feed_payment_fees($db, 'o.id IN (' . jg_marketing_feed_in($ids) . ')', $ids);
    $customers = jg_marketing_feed_customers($db, $orders);
    $returned = [];
    foreach (jg_marketing_feed_rows(
        $sku,
        'SELECT r.source_platform, r.order_id, SUM(i.returned_qty) AS units
         FROM store_ops_returns r INNER JOIN store_ops_return_items i ON i.return_id = r.id
         WHERE r.status <> "draft" AND r.status NOT LIKE "%cancel%" AND r.order_id IN (' . jg_marketing_feed_in($codes) . ')
         GROUP BY r.source_platform, r.order_id',
        $codes
    ) as $row) $returned[$row['source_platform'] . '|' . $row['order_id']] = (int) $row['units'];
    $products = jg_marketing_feed_products($sku);

    $result = [];
    foreach ($orders as $order) {
        $orderLines = $lines[(int) $order['id']] ?? [];
        $nets = jg_marketing_feed_whole(array_map(static fn (array $line): float => (float) $line['unit_net_price'] * (int) $line['quantity'], $orderLines));
        $touch = $attribution[$order['order_id']] ?? null;
        $variable = array_map(static fn (?float $part): ?int => $part === null ? null : (int) $part, jg_marketing_feed_fee_parts($fees, (string) $order['order_id'], $nets, array_column($orderLines, 'quantity')));
        $result[] = [
            'order_id' => (string) $order['order_id'],
            'platform' => (string) $order['platform'],
            'created_at' => jg_marketing_feed_ms($order['created_at']),
            'paid_at' => jg_marketing_feed_ms($order['paid_at']),
            'net' => array_sum($nets),
            'customer' => $customers[$order['order_id']],
            'affiliate' => isset($affiliate[$order['order_id']]),
            'attribution' => $touch === null ? null : [
                'link' => $touch['link_code'], 'campaign' => $touch['campaign'], 'source' => $touch['source'], 'medium' => $touch['medium'],
                'content' => $touch['content'], 'term' => $touch['term'], 'landing' => $touch['landing'], 'referrer' => $touch['referrer'],
                'at' => $touch['touched_at'] === null ? null : (int) $touch['touched_at'], 'first_link' => $touch['first_link'],
                'first_at' => $touch['first_at'] === null ? null : (int) $touch['first_at'],
            ],
            'returned_units' => $returned[$order['platform'] . '|' . $order['order_id']] ?? 0,
            'lines' => array_map(static function (array $line, int $net, ?int $variable) use ($products): array {
                $quantity = (int) $line['quantity'];
                $cost = (float) $line['unit_cogs'] * $quantity; // the cost that was saved with the order, like Profit and Loss
                return [
                    'brand' => jg_marketing_brand_key(jg_marketing_feed_product($products, $line['sku'])['brand_name'] ?? ''),
                    'sku' => (string) $line['sku'],
                    'name' => jg_marketing_text($line['product_name'] . ' ' . $line['option_name'] . ' ' . $line['size_label'], 190),
                    'quantity' => $quantity,
                    'net' => $net,
                    'cost' => $cost > 0 ? (int) round($cost) : null,
                    'packing' => $quantity * JG_PROFIT_SHARE_PACKING_COST_PER_SOLD_UNIT,
                    'variable' => $variable,
                ];
            }, $orderLines, $nets, $variable),
        ];
    }
    return ['orders' => $result, 'next' => $next];
}

/**
 * What the online payment provider keeps, for the website orders that were paid online. null when nobody recorded it (yet),
 * so it is unknown and not zero. The column is only there on an installation that records these fees.
 * @return array<string,?float> by order id
 */
function jg_marketing_feed_payment_fees(PDO $db, string $where, array $params): array
{
    $fee = jg_accounting_table_has_column($db, 'zero_commerce_orders', 'payment_fee') ? 'z.payment_fee' : 'NULL';
    $fees = [];
    foreach (jg_marketing_feed_rows(
        $db,
        'SELECT o.order_id, ' . $fee . ' AS fee FROM zero_commerce_orders z INNER JOIN website_orders o ON o.id = z.website_order_id
         WHERE z.paid_at IS NOT NULL AND ' . $where,
        $params
    ) as $row) $fees[(string) $row['order_id']] = $row['fee'] === null ? null : round((float) $row['fee']);
    return $fees;
}

/** The payment fee of one order in whole rupiah, shared over its lines. @return list<?float> */
function jg_marketing_feed_fee_parts(array $fees, string $order, array $nets, array $units): array
{
    $fee = array_key_exists($order, $fees) ? $fees[$order] : 0.0; // not paid online, so there is no fee
    if (!$fee || $nets === []) return array_fill(0, count($nets), $fee);
    return array_map(floatval(...), jg_marketing_feed_whole(jg_marketing_feed_split($fee, $nets, $units)));
}

/**
 * New or returning, with the same matching as the order page of Executive (jg_customer_profiles_order_history), but for a
 * whole page of orders at once. Names and phone numbers are only compared here. They never leave this function.
 * @return array<string,array{kind:string,matched_by:string}> by order id
 */
function jg_marketing_feed_customers(PDO $db, array $orders): array
{
    $targets = [];
    $endings = [];
    foreach ($orders as $order) {
        $target = ['channel' => $order['platform'], 'account' => $order['platform'], 'order_id' => $order['order_id'], 'occurred_at' => $order['paid_at'],
            'customer_name' => $order['customer_name'], 'username' => '', 'phone' => $order['customer_phone']];
        $identity = jg_customer_profiles_identity($target);
        $targets[(string) $order['order_id']] = [$target, $identity['key']];
        if ($identity['phone'] !== '') $endings[substr($identity['phone'], -8)] = true;
    }
    $known = array_filter(array_flip(array_column($targets, 1)), static fn (string $key): bool => $key !== '', ARRAY_FILTER_USE_KEY);
    $sources = [
        ['SELECT o.platform AS channel, o.platform AS account, o.order_id, o.paid_at AS occurred_at, o.customer_name, "" AS username, o.customer_phone AS phone
          FROM website_orders o WHERE o.paid_at IS NOT NULL', []],
        ['SELECT o.sales_channel AS channel, o.sales_channel AS account, o.order_id, COALESCE(o.listed_at, o.created_at) AS occurred_at, o.customer_name,
                 "" AS username, o.customer_phone AS phone
          FROM whatsapp_orders o WHERE o.status IN ("IS_LISTED", "IS_BEING_FULFILLED", "FULFILLED") AND o.archive_hide_charts = 0', []],
    ];
    if ($endings !== []) { // marketplaces can only match by phone number: names are matched within one channel
        $digits = 'phone';
        foreach ([' ', '-', '+', '.', '(', ')'] as $character) $digits = 'REPLACE(' . $digits . ', "' . $character . '", "")';
        $sources[] = ['SELECT platform AS channel, account_key AS account, order_id, order_create_time AS occurred_at, username AS customer_name, username, phone
            FROM dashboard_order_mirror
            WHERE deleted_at IS NULL AND order_create_time IS NOT NULL AND phone <> ""
              AND UPPER(status) NOT LIKE "%CANCEL%" AND UPPER(status) NOT LIKE "%REFUND%" AND UPPER(status) NOT IN ("UNPAID", "FAILED", "EXPIRED", "REJECTED")
              AND RIGHT(' . $digits . ', 8) IN (' . jg_marketing_feed_in($endings) . ')', array_map('strval', array_keys($endings))];
    }
    $history = [];
    foreach ($sources as [$sql, $params]) {
        foreach (jg_marketing_feed_rows($db, $sql, $params) as $row) {
            $key = jg_customer_profiles_identity($row)['key'];
            if (isset($known[$key])) $history[$key][] = $row;
        }
    }
    return array_map(static function (array $target) use ($history): array {
        $position = $target[1] === '' ? null : jg_customer_profiles_order_position($target[0], $history[$target[1]] ?? []);
        return $position === null
            ? ['kind' => 'unknown', 'matched_by' => '']
            : ['kind' => $position['order_number'] > 1 ? 'repeat' : 'new', 'matched_by' => $position['matched_by']];
    }, $targets);
}

/** Money that went back to customers, as Accounting booked it. Together they are the refunds in Profit and Loss. */
function jg_marketing_feed_refunds(PDO $db, string $from, string $to): array
{
    $rows = jg_marketing_feed_rows(
        $db,
        'SELECT t.id, t.transaction_date, t.order_no, t.reference_no, t.invoice_no, COALESCE(NULLIF(TRIM(t.brand), ""), a.brand) AS brand, t.amount
         FROM accounting_transactions t LEFT JOIN accounting_accounts a ON a.id = t.account_id
         WHERE t.status = "posted" AND t.type = "refund" AND t.direction = "money_out" AND t.transaction_date BETWEEN ? AND ?
         ORDER BY t.transaction_date, t.id',
        [$from, $to]
    );
    // These fields are free text. Only the number of an order that really exists is passed on.
    $written = [];
    foreach ($rows as $row) foreach (['order_no', 'reference_no', 'invoice_no'] as $field) $written[trim((string) $row[$field])] = true;
    unset($written['']);
    $written = array_map('strval', array_keys($written));
    $known = [];
    foreach (['website_orders' => 'order_id', 'whatsapp_orders' => 'order_id', 'dashboard_order_mirror' => 'order_id'] as $table => $column) {
        foreach (array_chunk($written, 500) as $chunk) {
            foreach (jg_marketing_feed_rows($db, "SELECT DISTINCT $column AS order_id FROM $table WHERE $column IN (" . jg_marketing_feed_in($chunk) . ')', $chunk) as $row) {
                $known[strtolower((string) $row['order_id'])] ??= (string) $row['order_id'];
            }
        }
    }
    return array_map(static function (array $row) use ($known): array {
        $order = '';
        $entered = false;
        foreach (['order_no', 'reference_no', 'invoice_no'] as $field) {
            $value = strtolower(trim((string) $row[$field]));
            $entered = $entered || ($field === 'order_no' && $value !== '');
            if ($order === '' && $value !== '') $order = $known[$value] ?? '';
        }
        return ['id' => 'refund:' . $row['id'], 'order_id' => $order, 'brand' => jg_marketing_brand_key($row['brand']), 'day' => (string) $row['transaction_date'],
            'amount' => (int) $row['amount'], 'label' => $order !== '' ? 'Refund' : ($entered ? 'Refund, order number not found' : 'Refund without an order number')];
    }, $rows);
}

// ---- Sales of every channel ------------------------------------------------------------------------------------------

/**
 * Sales per day, brand and channel, by the same rules as Profit and Loss: websites on the day of payment, WhatsApp and
 * walk-in on the day of listing, marketplaces on the day of the order. Partner orders count as units on their own day and
 * as money on the day the partner paid.
 */
function jg_marketing_feed_sales(PDO $db, PDO $sku, string $from, string $to): array
{
    $products = jg_marketing_feed_products($sku);
    $groups = [];
    $add = static function (string $day, string $brand, string $channel, string $order, int $units, float $net, float $cost, bool $costKnown = true, ?float $variable = 0.0) use (&$groups): void {
        $group = &$groups[$channel . '|' . $brand . '|' . $day];
        $group ??= ['day' => $day, 'brand' => $brand, 'channel' => $channel, 'orders' => [], 'units' => 0, 'net' => 0.0, 'cost' => 0.0, 'variable' => 0.0, 'units_without_cost' => 0];
        if ($order !== '') $group['orders'][$order] = true;
        $group['units'] += $units;
        $group['net'] += $net;
        $group['cost'] += $cost;
        if (!$costKnown) $group['units_without_cost'] += $units;
        $group['variable'] = $variable === null || $group['variable'] === null ? null : $group['variable'] + $variable;
    };
    $brandOf = static fn (mixed $code, mixed $fallback = ''): string => jg_marketing_brand_key(jg_marketing_feed_product($products, $code)['brand_name'] ?? $fallback);

    // Marketplaces: what the seller receives per order, so their fees are already off. Same filter as the Daily page.
    $stmt = $db->prepare(
        'SELECT CONCAT_WS("|", platform, account_key, COALESCE(NULLIF(order_id, ""), order_item_hash)) AS order_key, platform, sku, brand_name, quantity, cogs_quantity, is_free_gift,
                revenue, order_net_revenue, COALESCE(NULLIF(CAST(order_create_date AS CHAR), ""), DATE(DATE_ADD(order_create_time, INTERVAL 7 HOUR))) AS day
         FROM dashboard_order_mirror
         WHERE deleted_at IS NULL AND ' . jg_orders_included_sale_status_sql('status') . ' AND ' . jg_orders_active_sale_status_sql('funds_release_status') . '
           AND order_create_time >= ? AND order_create_time < ?'
    );
    // Week by week, because a long period has very many rows. All lines of an order have the same moment.
    for ($week = new DateTimeImmutable($from); $week->format('Y-m-d') <= $to; $week = $week->modify('+7 days')) {
        $days = [$week->format('Y-m-d'), min($to, $week->modify('+6 days')->format('Y-m-d'))];
        $bounds = jg_orders_range_bounds(...$days);

        // Websites: price and cost as saved with the order.
        $website = [];
        foreach (jg_website_paid_order_rows($db, $days[0], $days[1], false, false, ['zero_website', 'jenang_gemi_website']) as $row) $website[$row['order_id']][] = $row;
        $fees = jg_marketing_feed_payment_fees($db, 'o.paid_at >= ? AND o.paid_at < ?', $bounds);
        foreach ($website as $order => $lines) {
            $variable = jg_marketing_feed_fee_parts($fees, (string) $order, array_column($lines, 'revenue'), array_column($lines, 'quantity'));
            foreach ($lines as $index => $row) {
                $add(jg_marketing_feed_day($row['paid_at']), $brandOf($row['sku']), 'website', (string) $order, $row['quantity'], $row['revenue'], $row['cogs'],
                    $row['cogs'] > 0, $variable[$index]);
            }
        }

        // WhatsApp and walk-in: the total of the order, shared over its lines.
        $direct = [];
        foreach (jg_whatsapp_metric_order_rows($db, $days[0], $days[1], false, false) as $row) $direct[$row['order_id']][] = $row;
        foreach ($direct as $order => $lines) {
            $nets = jg_marketing_feed_split($lines[0]['order_net_revenue'], array_column($lines, 'revenue'), array_column($lines, 'quantity'));
            foreach ($lines as $index => $row) {
                $add(jg_marketing_feed_day($row['order_create_time']), $brandOf($row['sku'], $row['brand_name']), $row['platform'] === 'walk-in' ? 'walk_in' : 'whatsapp',
                    (string) $order, $row['quantity'], $nets[$index], $row['cogs'], $row['cogs'] > 0);
            }
        }

        $stmt->execute($bounds);
        $marketplace = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $marketplace[$row['order_key']][] = $row;
        foreach ($marketplace as $order => $lines) {
            $units = array_map(static fn (array $row): int => (int) $row['is_free_gift'] === 1 ? 0 : (int) $row['quantity'], $lines);
            $amounts = array_map(static fn (array $row): float => (float) $row['revenue'], $lines);
            $net = max(array_map(static fn (array $row): float => (float) $row['order_net_revenue'], $lines)) ?: array_sum($amounts);
            $nets = jg_marketing_feed_split($net, $amounts, $units);
            foreach ($lines as $index => $row) {
                $unitCost = jg_marketing_feed_unit_cost(jg_marketing_feed_product($products, $row['sku']), substr($row['day'], 0, 7));
                $shipped = (int) $row['cogs_quantity'] > 0 ? (int) $row['cogs_quantity'] : (int) $row['quantity']; // a free gift has a cost too
                $add($row['day'], $brandOf($row['sku'], $row['brand_name']), (string) $row['platform'], (string) $order, $units[$index], $nets[$index], $unitCost * $shipped, $unitCost > 0);
            }
        }
    }
    unset($website, $direct, $marketplace);

    // Partners.
    $partner = jg_marketing_feed_partner_db();
    if (!$partner instanceof PDO) throw new RuntimeException('Partner sales are temporarily unavailable.');
    for ($year = (int) substr($from, 0, 4); $year <= (int) substr($to, 0, 4); $year++) {
        try {
            $partnerOrders = jg_partner_sales_summary_orders($partner, $year);
        } catch (Throwable $error) {
            if (!jg_marketing_is_missing_table($error)) throw $error;
            $partnerOrders = [];
        }
        foreach ($partnerOrders as $order) {
            $day = jg_marketing_feed_day(jg_marketing_feed_utc((string) ($order['order_timestamp'] ?? $order['created_at'])));
            if ($day < $from || $day > $to) continue;
            foreach (jg_partner_sales_summary_facts([$order], $year)['products'] as $row) {
                $unitCost = jg_marketing_feed_unit_cost(jg_marketing_feed_product($products, $row['sku']), substr($day, 0, 7));
                $add($day, $brandOf($row['sku'], $row['brand_name']), 'partner', (string) $order['id'], $row['quantity'], 0.0, $unitCost * $row['quantity'], $unitCost > 0);
            }
        }
    }
    foreach (jg_marketing_feed_rows(
        $db,
        'SELECT t.transaction_date, t.brand, t.amount FROM accounting_transactions t INNER JOIN accounting_categories c ON c.id = t.category_id
         WHERE t.status = "posted" AND t.direction = "money_in" AND t.type = "manual_income" AND c.category_key = "partner-bill-collections"
           AND t.transaction_date BETWEEN ? AND ?',
        [$from, $to]
    ) as $row) $add((string) $row['transaction_date'], jg_marketing_brand_key($row['brand']), 'partner', '', 0, (float) $row['amount'], 0.0);

    // Whole rupiah that still add up per month, also when a price has cents.
    uasort($groups, static fn (array $a, array $b): int => [$a['day'], $a['brand'], $a['channel']] <=> [$b['day'], $b['brand'], $b['channel']]);
    $months = [];
    foreach ($groups as $key => $group) $months[substr($group['day'], 0, 7)][] = $key;
    $rows = [];
    foreach ($months as $keys) {
        $nets = jg_marketing_feed_whole(array_map(static fn (string $key): float => $groups[$key]['net'], $keys));
        $costs = jg_marketing_feed_whole(array_map(static fn (string $key): float => $groups[$key]['cost'], $keys));
        foreach ($keys as $index => $key) {
            $group = $groups[$key];
            $rows[] = [
                'day' => $group['day'], 'brand' => $group['brand'], 'channel' => $group['channel'], 'orders' => count($group['orders']), 'units' => $group['units'],
                'net' => $nets[$index],
                'cost' => $group['units'] > 0 && $group['units_without_cost'] === $group['units'] && $group['cost'] <= 0 ? null : $costs[$index],
                'packing' => $group['units'] * JG_PROFIT_SHARE_PACKING_COST_PER_SOLD_UNIT,
                'variable' => $group['variable'] === null ? null : (int) $group['variable'], 'units_without_cost' => $group['units_without_cost'],
            ];
        }
    }
    return $rows;
}

function jg_marketing_feed_utc(string $moment): string
{
    return preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $moment) === 1 ? $moment : $moment . ' UTC';
}

/** The day in Jakarta of a moment that names its time zone. */
function jg_marketing_feed_day(string $moment): string
{
    return (new DateTimeImmutable($moment))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m-d');
}

// ---- Costs -----------------------------------------------------------------------------------------------------------

/** @return array{spend:list<array<string,mixed>>,committed:list<array<string,mixed>>} */
function jg_marketing_feed_spend(PDO $db, string $fromMonth, string $toMonth): array
{
    jg_marketing_feed_require_pnl_settings($db);
    $spend = [];
    foreach (jg_marketing_cost_rows($db, $fromMonth, $toMonth) as $row) {
        $why = match (true) {
            $row['counted'] => '',
            $row['status'] === 'void' => 'Removed in Accounting.',
            $row['status'] !== 'posted' => 'Not posted in Accounting yet.',
            $row['bucket'] === '' => 'This category is no longer an ad or marketing category.',
            default => 'This category is switched off in Profit and Loss.',
        };
        $isTax = $row['bucket'] === 'ad_cost' && preg_match('/\b(ppn|vat|pajak|tax)\b/i', $row['category'] . ' ' . str_replace('-', ' ', $row['category_key'])) === 1;
        $spend[] = [
            'id' => $row['id'], 'brand' => $row['brand'], 'day' => $row['date'], 'month' => $row['month'],
            'kind' => $isTax ? 'tax' : ($row['bucket'] === 'ad_cost' ? 'ads' : 'campaign_cost'),
            'channel' => jg_marketing_feed_ad_channel($row['category_key'] . ' ' . $row['category'], $row['channel']),
            'label' => $row['category'], 'amount' => $row['amount'], 'counted' => $row['counted'], 'why' => $why,
            'state' => match ($row['status']) { 'posted' => 'posted', 'void' => 'void', default => 'pending' },
            'source' => 'accounting', 'allocations' => jg_marketing_feed_allocations($row['links']),
            'no_campaign' => $row['exempt'] !== null, // somebody said that it belongs to no campaign
        ];
    }
    foreach (jg_marketing_feed_deposits($db, $fromMonth, $toMonth) as $row) $spend[] = $row;
    foreach (jg_marketing_feed_wallet_ads($db, $fromMonth, $toMonth)['rows'] as $row) $spend[] = $row;
    usort($spend, static fn (array $a, array $b): int => strcmp($a['day'], $b['day']) ?: strnatcmp($a['id'], $b['id']));
    return ['spend' => $spend, 'committed' => jg_marketing_feed_committed($db)];
}

/** Without this table Profit and Loss falls back to default categories. The feed must not send such numbers as facts. */
function jg_marketing_feed_require_pnl_settings(PDO $db): void
{
    $db->query('SELECT category_id, include_in_net_profit, pnl_bucket FROM accounting_pnl_category_settings LIMIT 1')->fetchAll();
}

/** @param array<string,int> $links */
function jg_marketing_feed_allocations(array $links): array
{
    $allocations = [];
    foreach ($links as $code => $amount) {
        $allocations[] = ['campaign' => (string) $code, 'brand' => jg_marketing_code_brand($code), 'amount' => $amount];
    }
    return $allocations;
}

function jg_marketing_feed_ad_channel(string $category, string $entryChannel): string
{
    foreach (['meta' => '/\b(meta|facebook|instagram|fb|ig)\b/i', 'tiktok' => '/tik ?tok/i', 'google' => '/\b(google|youtube)\b/i',
        'shopee' => '/shopee/i', 'tokopedia' => '/tokopedia/i', 'lazada' => '/lazada/i'] as $channel => $pattern) {
        if (preg_match($pattern, str_replace('-', ' ', $category)) === 1 || preg_match($pattern, $entryChannel) === 1) return $channel;
    }
    return strtolower(jg_marketing_text($entryChannel, 40));
}

/** Money moved to an advertising account. It becomes a cost when the ads themselves are booked. */
function jg_marketing_feed_deposits(PDO $db, string $fromMonth, string $toMonth): array
{
    return array_map(static fn (array $row): array => [
        'id' => 'txn:' . $row['id'], 'brand' => jg_marketing_brand_key($row['brand']), 'day' => (string) $row['transaction_date'], 'month' => (string) $row['business_month'],
        'kind' => 'deposit', 'channel' => jg_marketing_feed_ad_channel((string) $row['account_name'], (string) $row['platform']), 'label' => 'Money moved to an ad account',
        'amount' => (int) $row['amount'], 'counted' => false, 'why' => 'A deposit is not a cost. The ads count when they are booked.',
        'state' => match ((string) $row['status']) { 'posted' => 'posted', 'void' => 'void', default => 'pending' }, 'source' => 'accounting', 'allocations' => [], 'no_campaign' => false,
    ], jg_marketing_feed_rows(
        $db,
        'SELECT t.id, t.transaction_date, t.business_month, t.status, t.amount, COALESCE(NULLIF(TRIM(a.brand), ""), t.brand) AS brand, a.name AS account_name, a.platform
         FROM accounting_transactions t INNER JOIN accounting_accounts a ON a.id = t.to_account_id
         WHERE t.type = "transfer" AND t.business_month BETWEEN ? AND ?
           AND LOWER(CONCAT(" ", REPLACE(a.account_key, "-", " "), " ", a.name, " ")) REGEXP "[^a-z](ads|iklan)[^a-z]"
         ORDER BY t.transaction_date, t.id',
        [$fromMonth, $toMonth]
    ));
}

/** Bills that are not paid yet, with the part of every campaign that the next payments will carry. */
function jg_marketing_feed_committed(PDO $db): array
{
    $categories = jg_marketing_cost_categories($db);
    if ($categories === []) return [];
    $bills = jg_marketing_feed_rows(
        $db,
        'SELECT id, category_id, brand, due_date, total_amount, outstanding_amount FROM accounting_bills
         WHERE status NOT IN ("void", "paid") AND outstanding_amount > 0 AND category_id IN (' . implode(',', array_keys($categories)) . ')
         ORDER BY COALESCE(due_date, "9999-12-31"), id'
    );
    $ids = array_map('intval', array_column($bills, 'id'));
    $links = jg_marketing_stored_links_map($db, 'bill', $ids);
    $payments = jg_marketing_bill_payments($db, $ids);
    return array_map(static function (array $bill) use ($categories, $links, $payments): array {
        $posted = array_filter($payments[(int) $bill['id']] ?? [], static fn (array $payment): bool => (string) $payment['status'] === 'posted');
        [, $open] = jg_marketing_split_over_payments($links[(int) $bill['id']]['links'] ?? [], (int) $bill['total_amount'], array_column($posted, 'amount', 'payment_id'));
        return ['id' => 'bill:' . $bill['id'], 'brand' => jg_marketing_brand_key($bill['brand']), 'label' => $categories[(int) $bill['category_id']]['name'],
            'amount' => (int) $bill['outstanding_amount'], 'due' => $bill['due_date'] === null ? null : (string) $bill['due_date'], 'allocations' => jg_marketing_feed_allocations($open)];
    }, $bills);
}

/** The brand of a marketplace shop, as Accounting names its wallet. */
function jg_marketing_feed_shop_brand(string $platform, string $account): string
{
    return jg_marketing_brand_key(trim((string) strstr(jg_accounting_wallet_label($platform, $account), '·'), ' ·'));
}

/**
 * Ads and affiliate fees that were paid from a marketplace wallet and that Accounting does not know yet. They are shown,
 * but not counted: Profit and Loss does not have them either, and somebody may still book them by hand.
 *
 * @return array{rows:list<array<string,mixed>>,open:list<array{account:string,platform:string,kind:string,brand:string,month:string,amount:int,booked:int}>}
 */
function jg_marketing_feed_wallet_ads(PDO $db, string $fromMonth, string $toMonth): array
{
    [$start] = jg_orders_range_bounds($fromMonth . '-01', $fromMonth . '-01');
    [, $end] = jg_orders_range_bounds($toMonth . '-01', (new DateTimeImmutable($toMonth . '-01'))->format('Y-m-t'));
    $ads = [];
    foreach (jg_marketing_feed_rows(
        $db,
        // Only rows with one of the words below: a shop has very many others, and reading them all takes too much memory.
        'SELECT id, platform, account_key, transaction_id, order_id, transaction_type, money_flow, amount, transaction_at, raw_json FROM dashboard_wallet_platform_transactions
         WHERE transaction_at >= ? AND transaction_at < ? AND LOWER(CONCAT_WS(" ", transaction_type, money_flow, order_id, raw_json)) REGEXP "ads|iklan|affiliate|spm"
         ORDER BY transaction_at, id',
        [$start, $end]
    ) as $row) {
        $amount = -(int) round((float) $row['amount']); // a payment from the wallet is negative there
        if ($amount === 0) continue;
        $text = ' ' . jg_accounting_wallet_platform_transaction_text($row) . ' ';
        $kind = match (1) {
            preg_match('/ (top ?up|isi ulang|isi saldo) .*(ads|iklan) | (ads|iklan) .*(top ?up|isi ulang|isi saldo) /', $text) => 'deposit',
            preg_match('/ affiliates? /', $text) => 'campaign_cost', // Accounting has these under other marketing
            preg_match('/ (spm deduct|spm refund add|ads|iklan) /', $text) => 'ads',
            default => '',
        };
        if ($kind === '') continue;
        $day = jg_accounting_source_local_date((string) $row['transaction_at']);
        $ads[] = [
            'id' => 'wallet:' . $row['id'], 'account' => (string) $row['account_key'], 'transaction_id' => trim((string) $row['transaction_id']), 'booked' => jg_accounting_is_august_2026_wallet_ads_payment($row),
            'brand' => jg_marketing_feed_shop_brand((string) $row['platform'], (string) $row['account_key']),
            'platform' => (string) $row['platform'], 'day' => $day, 'month' => substr($day, 0, 7), 'amount' => $amount,
            'kind' => $kind, 'type' => jg_marketing_text($row['transaction_type'], 60),
        ];
    }
    if ($ads === []) return ['rows' => [], 'open' => []];

    // What Accounting has around that time. Every entry can explain one wallet row only.
    $margin = static fn (string $month, string $by): string => (new DateTimeImmutable($month . '-01'))->modify($by)->format('Y-m');
    $entries = array_values(array_filter(jg_marketing_cost_rows($db, $margin($fromMonth, '-1 month'), $margin($toMonth, '+1 month')),
        static fn (array $entry): bool => $entry['counted']));
    $references = [];
    foreach (jg_marketing_feed_rows($db, 'SELECT reference_no FROM accounting_transactions WHERE status <> "void" AND reference_no IN (' . jg_marketing_feed_in($ads) . ')', array_column($ads, 'transaction_id')) as $row) {
        if (trim((string) $row['reference_no']) !== '') $references[trim((string) $row['reference_no'])] = true;
    }
    foreach ($ads as $index => $row) {
        if ($row['booked'] || isset($references[$row['transaction_id']])) {
            $ads[$index]['booked'] = true;
            continue;
        }
        foreach ($entries as $key => $entry) {
            if ($entry['amount'] !== $row['amount'] || abs(strtotime($entry['date']) - strtotime($row['day'])) > 2 * 86400 || !in_array($entry['brand'], ['', $row['brand']], true)
                || ($row['kind'] === 'ads' && $entry['bucket'] !== 'ad_cost')) continue;
            $ads[$index]['booked'] = true;
            unset($entries[$key]);
            break;
        }
    }

    // Finance may book one amount for the whole month instead. Then the month is covered, even if no single row matches.
    $open = [];
    foreach ($ads as $row) {
        if ($row['booked'] || $row['kind'] === 'deposit') continue;
        $key = $row['account'] . '|' . $row['month'] . '|' . $row['kind'];
        $open[$key] ??= ['account' => $row['account'], 'platform' => $row['platform'], 'kind' => $row['kind'], 'brand' => $row['brand'], 'month' => $row['month'], 'amount' => 0, 'booked' => 0];
        $open[$key]['amount'] += $row['amount'];
    }
    foreach ($open as $key => $month) {
        foreach ($entries as $entry) {
            if ($entry['month'] === $month['month'] && $entry['brand'] === $month['brand'] && $entry['bucket'] === ($month['kind'] === 'ads' ? 'ad_cost' : 'marketing')
                && jg_marketing_feed_ad_channel($entry['category_key'] . ' ' . $entry['category'], $entry['channel']) === $month['platform']) $open[$key]['booked'] += $entry['amount'];
        }
        if ($open[$key]['booked'] >= $month['amount']) $open[$key]['covered'] = true;
    }
    $rows = [];
    foreach ($ads as $row) {
        if ($row['booked']) continue;
        $covered = !empty($open[$row['account'] . '|' . $row['month'] . '|' . $row['kind']]['covered']);
        $rows[] = [
            'id' => $row['id'], 'brand' => $row['brand'], 'day' => $row['day'], 'month' => $row['month'], 'kind' => $row['kind'],
            'channel' => $row['platform'], 'label' => ucfirst($row['platform']) . ' wallet: ' . ($row['type'] !== '' ? $row['type'] : 'ads'), 'amount' => $row['amount'], 'counted' => false,
            'why' => match (true) {
                $row['kind'] === 'deposit' => 'A deposit is not a cost. The ads count when they are booked.',
                $covered => 'Accounting already has these costs of the wallet for the month as other entries.',
                default => 'Paid from the wallet, but not booked in Accounting yet.',
            },
            'state' => 'posted', 'source' => 'wallet', 'allocations' => [], 'no_campaign' => false,
        ];
    }
    return ['rows' => $rows, 'open' => array_values(array_filter($open, static fn (array $month): bool => empty($month['covered']) && $month['amount'] > 0))];
}

// ---- The company result ----------------------------------------------------------------------------------------------

/** The lines of the Profit and Loss page, computed by the same functions. Months that did not start yet are left out. */
function jg_marketing_feed_company(PDO $db, string $fromMonth, string $toMonth, ?DateTimeImmutable $now = null): array
{
    jg_marketing_feed_require_pnl_settings($db);
    $jakarta = new DateTimeZone('Asia/Jakarta');
    $now = ($now ?? new DateTimeImmutable('now'))->setTimezone($jakarta);
    $years = [];
    $result = [];
    foreach (jg_marketing_feed_month_list(max('2025-01', $fromMonth), min($toMonth, $now->format('Y-m'))) as $month) {
        $year = (int) substr($month, 0, 4);
        $number = (int) substr($month, 5);
        $years[$year] ??= jg_marketing_feed_year($db, $year);
        ['books' => $books, 'sales' => $sales, 'combined' => $combined] = $years[$year];
        $lines = $books['months'][$number - 1];
        $monthEnd = (new DateTimeImmutable($month . '-01', $jakarta))->modify('+1 month');
        $updated = $sales === null ? null : new DateTimeImmutable((string) ($sales['meta']['snapshot_at'] ?? '@0'));
        $why = match (true) {
            $sales === null => 'Executive has no complete sales summary for ' . $year . ' yet. Open its dashboard once.',
            $now < $monthEnd => 'This month is not over yet.',
            $updated < $monthEnd => 'The sales were last updated on ' . $updated->setTimezone($jakarta)->format('j M Y H:i') . ', before the month was over.',
            default => '',
        };
        $sale = $sales === null ? null : $combined[$number];
        $whole = static fn (string $key): ?int => $sale === null ? null : (int) round($sale[$key]);
        $result[] = [
            'month' => $month, 'complete' => $why === '', 'why' => $why,
            'revenue' => $whole('revenue'), 'product_cost' => $whole('cogs'), 'packing' => $whole('packing'),
            'gross_profit' => $sale === null ? null : (int) round($sale['revenue'] - $sale['cogs'] - $sale['packing']),
            'ads' => (int) $lines['ad_cost'], 'other_marketing' => (int) $lines['marketing_other'], 'payroll' => (int) $lines['payroll'],
            'operations' => (int) $lines['operations'], 'fees' => (int) $lines['fees'], 'net_profit' => $whole('netProfit'),
        ];
    }
    return $result;
}

/** @return array{books:array<string,mixed>,sales:?array<string,mixed>,combined:?array<int,array<string,float|int>>} */
function jg_marketing_feed_year(PDO $db, int $year): array
{
    $books = jg_accounting_pnl_summary($db, $year);
    $sales = jg_profit_share_read_sales_snapshot($year);
    return ['books' => $books, 'sales' => $sales, 'combined' => $sales === null ? null : jg_profit_share_combine($sales, $books)];
}

// ---- Status ----------------------------------------------------------------------------------------------------------

function jg_marketing_feed_status(PDO $db, ?DateTimeImmutable $now = null): array
{
    $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('Asia/Jakarta'));
    return ['build' => ed_navigation_build_version(), 'now' => (int) $now->format('Uv'), 'brands' => array_keys(JG_MARKETING_BRANDS), 'gaps' => jg_marketing_feed_gaps($db, $now)];
}

/** What Executive itself knows to be missing. Every gap says in plain words what it means for the numbers. */
function jg_marketing_feed_gaps(PDO $db, DateTimeImmutable $now): array
{
    $gaps = [];
    $gap = static function (string $id, string $brand, string $source, string $month, string $note) use (&$gaps): void {
        $gaps[] = ['id' => $id, 'brand' => $brand, 'source' => $source, 'month' => $month, 'note' => $note];
    };
    $thisMonth = $now->format('Y-m');
    $firstMonth = max(substr(JG_MARKETING_WALLET_START, 0, 7), $now->modify('first day of this month')->modify('-11 months')->format('Y-m'));
    $day = static fn (string $date): string => (new DateTimeImmutable($date))->format('j M Y');

    // Wallets that were not imported, or only in part. This looks at every shop that has orders or a wallet, because a shop
    // that is not named here would look as if it had no ads.
    $shops = [];
    foreach (['dashboard_order_mirror', 'dashboard_wallet_platform_transactions'] as $table) {
        foreach (jg_marketing_feed_rows($db, "SELECT DISTINCT platform, account_key FROM $table") as $row) $shops[$row['platform'] . '|' . $row['account_key']] = $row;
    }
    ksort($shops);
    foreach ($shops as ['platform' => $platform, 'account_key' => $account]) {
        if ($account === '') continue;
        $brand = jg_marketing_feed_shop_brand($platform, $account);
        if ($platform === 'tiktok') {
            $gap('tiktok-ads:' . $account, $brand, 'TikTok wallet', '', 'TikTok ads that are paid from the shop balance are not imported. They only count when somebody books them in Accounting.');
            continue;
        }
        $source = ucfirst($platform) . ' wallet';
        [$start] = jg_orders_range_bounds($firstMonth . '-01', $firstMonth . '-01');
        $days = array_column(jg_marketing_feed_rows(
            $db,
            'SELECT DISTINCT DATE(DATE_ADD(transaction_at, INTERVAL 7 HOUR)) AS day FROM dashboard_wallet_platform_transactions
             WHERE platform = ? AND account_key = ? AND transaction_at >= ? ORDER BY day',
            [$platform, $account, $start]
        ), 'day');
        if ($days === []) {
            $gap('wallet:' . $account, $brand, $source, '', 'This wallet was never imported. Ads that were paid from it are missing.');
            continue;
        }
        foreach (jg_marketing_feed_month_list($firstMonth, $thisMonth) as $month) {
            $from = max($month . '-01', JG_MARKETING_WALLET_START);
            $to = min((new DateTimeImmutable($month . '-01'))->format('Y-m-t'), $now->modify('-1 day')->format('Y-m-d')); // today may still come in
            if ($to < $from) continue;
            $seen = array_values(array_filter($days, static fn (string $date): bool => $date >= $from && $date <= $to));
            if ($seen === []) {
                if ((strtotime($to) - strtotime($from)) / 86400 >= 6) $gap('wallet:' . $account . ':' . $month, $brand, $source, $month, 'Nothing of this wallet was imported for this month. Ads that were paid from it are missing.');
                continue;
            }
            $longest = [0, '', ''];
            $before = (new DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
            foreach ([...$seen, (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d')] as $date) {
                $silent = (int) ((strtotime($date) - strtotime($before)) / 86400) - 1;
                if ($silent > $longest[0]) $longest = [$silent, (new DateTimeImmutable($before))->modify('+1 day')->format('Y-m-d'), (new DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d')];
                $before = $date;
            }
            if ($longest[0] >= 7) $gap('wallet:' . $account . ':' . $month, $brand, $source, $month, 'No wallet entries from ' . $day($longest[1]) . ' to ' . $day($longest[2]) . '. The import of this month may not be complete.');
        }
    }

    // Ads that left a wallet and are in no book.
    foreach (jg_marketing_feed_wallet_ads($db, $firstMonth, $thisMonth)['open'] as $open) {
        $what = $open['kind'] === 'ads' ? 'ads' : 'affiliates';
        $gap('wallet-' . $what . ':' . $open['account'] . ':' . $open['month'], $open['brand'], ucfirst($open['platform']) . ' wallet', $open['month'],
            jg_marketing_rupiah($open['amount']) . ' was paid for ' . $what . ' from the wallet and is not booked in Accounting yet, so it is not in the costs.'
            . ($open['booked'] > 0 ? ' Other ' . ucfirst($open['platform']) . ($what === 'ads' ? ' ads' : ' marketing') . ' booked in this month: ' . jg_marketing_rupiah($open['booked']) . '.' : ''));
    }

    // Sales.
    $year = (int) $now->format('Y');
    $sales = jg_profit_share_read_sales_snapshot($year);
    if ($sales === null) {
        $gap('sales-summary', '', 'Profit and Loss', '', 'Executive has no complete sales summary for ' . $year . ' yet. Open its dashboard once.');
    } else {
        $updated = new DateTimeImmutable((string) ($sales['meta']['snapshot_at'] ?? '@0'));
        if ($updated < $now->modify('-1 day')) $gap('sales-summary', '', 'Profit and Loss', '', 'The sales in Profit and Loss were last updated on ' . $updated->setTimezone($now->getTimezone())->format('j M Y H:i') . '.');
    }
    [$start] = jg_orders_range_bounds($firstMonth . '-01', $firstMonth . '-01');
    $unknown = count(array_filter(jg_marketing_feed_payment_fees($db, 'o.paid_at >= ?', [$start]), is_null(...)));
    if ($unknown > 0) {
        $gap('payment-fees', 'zero', 'Online payments', '', 'What the payment provider keeps is not recorded for ' . $unknown . ' online ' . ($unknown === 1 ? 'order' : 'orders') . ', so it is not in the costs of ' . ($unknown === 1 ? 'that order' : 'those orders') . '.');
    }
    if ($now->modify('first day of this month')->modify('-11 months')->format('Y-m') <= substr(JG_MARKETING_ORDERS_START, 0, 7)) {
        $gap('sales-history', '', 'Sales per day', substr(JG_MARKETING_ORDERS_START, 0, 7),
            'Sales before ' . $day(JG_MARKETING_ORDERS_START) . ' are totals that were typed in, without orders behind them. Before that day the sales per day do not add up to Profit and Loss.');
    }
    try {
        return [...$gaps, ...jg_marketing_feed_sales_gaps($db, $now)];
    } catch (Throwable $error) { // for example when the partner database does not answer
        error_log('Marketing feed: sales check failed: ' . $error->getMessage());
        $gap('sales-check', '', 'Sales per day', '', 'The sales per day could not be compared with Profit and Loss just now.');
        return $gaps;
    }
}

/**
 * Compares the sales per day with Profit and Loss for the last two months that are over. That reads very many orders, so
 * the answer is kept for an hour.
 */
function jg_marketing_feed_sales_gaps(PDO $db, DateTimeImmutable $now): array
{
    $first = $now->modify('first day of this month');
    $months = [$first->modify('-2 months')->format('Y-m'), $first->modify('-1 month')->format('Y-m')];
    $file = sys_get_temp_dir() . '/jg-marketing-sales-check-' . hash('sha256', implode('|', [$db->query('SELECT DATABASE()')->fetchColumn(), ...$months])) . '.json';
    $kept = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    if (is_array($kept) && is_array($kept['gaps'] ?? null) && abs($now->getTimestamp() - (int) ($kept['at'] ?? 0)) < 3600) return $kept['gaps'];
    $gaps = [];
    foreach ($months as $month) {
        if ($month . '-01' < JG_MARKETING_ORDERS_START) continue; // typed-in totals: nothing to compare
        $check = jg_marketing_feed_compare($db, $month);
        if ($check === null || abs($check['difference']) <= max(1000, (int) ($check['revenue'] / 1000))) continue;
        $gaps[] = ['id' => 'sales:' . $month, 'brand' => '', 'source' => 'Sales per day', 'month' => $month,
            'note' => 'The sales per day are ' . jg_marketing_rupiah(abs($check['difference'])) . ($check['difference'] < 0 ? ' lower' : ' higher') . ' than Profit and Loss for this month.'];
    }
    @file_put_contents($file, json_encode(['at' => $now->getTimestamp(), 'gaps' => $gaps]), LOCK_EX);
    return $gaps;
}

/**
 * The sales rows of one month against Profit and Loss. Other income and refunds are in its revenue, but they are not sales.
 * @return array{net:int,cost:int,packing:int,revenue:int,product_cost:int,pnl_packing:int,difference:int}|null null without a sales summary
 */
function jg_marketing_feed_compare(PDO $db, string $month): ?array
{
    ['books' => $books, 'combined' => $combined] = jg_marketing_feed_year($db, (int) substr($month, 0, 4));
    if ($combined === null) return null;
    $number = (int) substr($month, 5);
    $rows = jg_marketing_feed_sales($db, jg_marketing_feed_sku_db(), $month . '-01', (new DateTimeImmutable($month . '-01'))->format('Y-m-t'));
    $revenue = (int) round($combined[$number]['revenue'] - $books['months'][$number - 1]['other_income'] + $books['months'][$number - 1]['manual_refunds']);
    $net = array_sum(array_column($rows, 'net'));
    return ['net' => $net, 'cost' => array_sum(array_column($rows, 'cost')), 'packing' => array_sum(array_column($rows, 'packing')),
        'revenue' => $revenue, 'product_cost' => (int) round($combined[$number]['cogs']), 'pnl_packing' => (int) round($combined[$number]['packing']), 'difference' => $net - $revenue];
}
