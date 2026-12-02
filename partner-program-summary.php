<?php
declare(strict_types=1);

require_once __DIR__ . '/partner-sales-bootstrap.php';

/**
 * Partner program totals across every partner, built from the same rows and rules as Partner
 * Sales: partner_orders without Class B stock orders, settlements from partner_order_payments
 * (voided payments excluded), and jg_partner_sales_normalize_order() for each order's total,
 * paid amount, outstanding balance and payment status. Cancelled orders are never sales and never
 * unpaid. Months follow the Asia/Jakarta business calendar, like Sales.
 */

/** 'YYYY-MM' of an order in Asia/Jakarta, or '' when it has no usable timestamp. */
function jg_partner_program_month_key(array $order): string
{
    $raw = trim((string) ($order['order_timestamp'] ?? $order['created_at'] ?? ''));
    if ($raw === '') {
        return '';
    }
    try {
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $raw) !== 1) {
            $raw .= ' UTC';
        }
        return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m');
    } catch (Throwable) {
        return '';
    }
}

/** The order's moment as an ISO 8601 UTC string, or '' when it has no usable timestamp. */
function jg_partner_program_order_time(array $order): string
{
    $raw = trim((string) ($order['order_timestamp'] ?? $order['created_at'] ?? ''));
    if ($raw === '') {
        return '';
    }
    try {
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $raw) !== 1) {
            $raw .= ' UTC';
        }
        return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    } catch (Throwable) {
        return '';
    }
}

/**
 * @param array<int, array<string, mixed>> $orderRows partner_orders rows for every partner
 * @param array<string, array<int, array<string, mixed>>> $paymentsByOrder "PARTNER_CODE|ORDER_ID" => payments
 * @param array<string, array<string, mixed>> $profiles partner code => profile (name, partner_class, billing_period_type)
 */
function jg_partner_program_summary(array $orderRows, array $paymentsByOrder, array $profiles, int $year, DateTimeImmutable $now): array
{
    $jakarta = new DateTimeZone('Asia/Jakarta');
    $today = $now->setTimezone($jakarta);
    $currentKey = $today->format('Y-m');
    $previousKey = $today->modify('first day of previous month')->format('Y-m');

    $months = [];
    for ($month = 1; $month <= 12; $month++) {
        $months[$month] = [
            'month' => $month,
            'key' => sprintf('%04d-%02d', $year, $month),
            'orders' => 0,
            'order_value' => 0.0,
            'stock_partner_value' => 0.0,
            'dropshipper_value' => 0.0,
            'paid_amount' => 0.0,
            'outstanding_amount' => 0.0,
        ];
    }

    $partners = [];
    $partnerRow = static function (string $code) use ($profiles): array {
        $profile = $profiles[$code] ?? [];
        return [
            'code' => $code,
            'name' => (string) ($profile['name'] ?? $code),
            'partner_class' => strtoupper((string) ($profile['partner_class'] ?? 'B')) === 'A' ? 'A' : 'B',
            'billing_period_type' => (string) ($profile['billing_period_type'] ?? ''),
            'month_orders' => 0,
            'month_order_value' => 0.0,
            'year_order_value' => 0.0,
            'outstanding_amount' => 0.0,
            'unpaid_orders' => 0,
            'last_order_at' => '',
        ];
    };
    foreach ($profiles as $code => $_profile) {
        $code = strtoupper((string) $code);
        if ($code !== '') $partners[$code] = $partnerRow($code);
    }

    $current = ['orders' => 0, 'order_value' => 0.0];
    $previous = ['orders' => 0, 'order_value' => 0.0];
    $unpaid = ['amount' => 0.0, 'orders' => 0, 'partners' => 0];

    foreach ($orderRows as $row) {
        if (!is_array($row)) continue;
        $code = strtoupper(trim((string) ($row['partner_code'] ?? '')));
        if ($code === '') continue;
        $partners[$code] ??= $partnerRow($code);
        $order = jg_partner_sales_normalize_order($row, $paymentsByOrder[$code . '|' . (string) ($row['id'] ?? '')] ?? []);
        if ($order['payment_status'] === 'cancelled') continue;
        // The directory's "Last order": the latest active order of any year.
        $orderTime = jg_partner_program_order_time($row);
        if ($orderTime !== '' && $orderTime > $partners[$code]['last_order_at']) {
            $partners[$code]['last_order_at'] = $orderTime;
        }

        $value = (float) $order['order_total'];
        $outstanding = (float) $order['outstanding_amount'];
        if ($outstanding > 0.005) {
            $unpaid['amount'] += $outstanding;
            $unpaid['orders']++;
            $partners[$code]['outstanding_amount'] += $outstanding;
            $partners[$code]['unpaid_orders']++;
        }

        $key = jg_partner_program_month_key($row);
        if ($key === $currentKey) {
            $current['orders']++;
            $current['order_value'] += $value;
            $partners[$code]['month_orders']++;
            $partners[$code]['month_order_value'] += $value;
        } elseif ($key === $previousKey) {
            $previous['orders']++;
            $previous['order_value'] += $value;
        }
        if ($key !== '' && (int) substr($key, 0, 4) === $year) {
            $month = (int) substr($key, 5, 2);
            $months[$month]['orders']++;
            $months[$month]['order_value'] += $value;
            $months[$month][$partners[$code]['partner_class'] === 'A' ? 'dropshipper_value' : 'stock_partner_value'] += $value;
            $months[$month]['paid_amount'] += (float) $order['paid_amount'];
            $months[$month]['outstanding_amount'] += $outstanding;
            $partners[$code]['year_order_value'] += $value;
        }
    }

    foreach ($partners as $code => $partner) {
        if ($partner['outstanding_amount'] > 0.005) $unpaid['partners']++;
        foreach (['month_order_value', 'year_order_value', 'outstanding_amount'] as $field) {
            $partners[$code][$field] = round($partner[$field], 2);
        }
    }
    foreach ($months as &$month) {
        foreach (['order_value', 'stock_partner_value', 'dropshipper_value', 'paid_amount', 'outstanding_amount'] as $field) {
            $month[$field] = round($month[$field], 2);
        }
    }
    unset($month);

    $partners = array_values($partners);
    usort($partners, static fn (array $a, array $b): int => ($b['month_order_value'] <=> $a['month_order_value']) ?: ($b['outstanding_amount'] <=> $a['outstanding_amount']) ?: strcmp($a['name'], $b['name']));

    return [
        'year' => $year,
        'months' => array_values($months),
        'this_month' => [
            'key' => $currentKey,
            'orders' => $current['orders'],
            'order_value' => round($current['order_value'], 2),
            'previous_key' => $previousKey,
            'previous_orders' => $previous['orders'],
            'previous_order_value' => round($previous['order_value'], 2),
            'change_percent' => $previous['order_value'] > 0 ? round(($current['order_value'] - $previous['order_value']) / $previous['order_value'] * 100, 1) : null,
        ],
        'unpaid' => ['amount' => round($unpaid['amount'], 2), 'orders' => $unpaid['orders'], 'partners' => $unpaid['partners']],
        'partners' => $partners,
    ];
}

/** Every partner order Partner Sales would show (all partners, no Class B stock orders). */
function jg_partner_program_order_rows(PDO $partnerPdo, int $limit = 20000): array
{
    $stmt = $partnerPdo->prepare(
        'SELECT id, partner_code, customer_name, brand_name, product_name, sku_code, sku_label, quantity,
                status, order_timestamp, revenue_total, items_json, created_at
         FROM partner_orders
         WHERE COALESCE(order_type, \'class_a_dropship\') <> \'class_b_stock\'
         ORDER BY COALESCE(order_timestamp, created_at) DESC, id DESC
         LIMIT ' . max(1, min(50000, $limit))
    );
    $stmt->execute();
    return array_values(array_filter($stmt->fetchAll(), 'is_array'));
}

/** Non-voided settlements for every partner, keyed "PARTNER_CODE|ORDER_ID". */
function jg_partner_program_payments(PDO $paymentPdo): array
{
    $stmt = $paymentPdo->query('SELECT partner_code, order_id, amount FROM partner_order_payments WHERE voided_at IS NULL');
    $payments = [];
    foreach ($stmt->fetchAll() as $row) {
        $key = strtoupper(trim((string) ($row['partner_code'] ?? ''))) . '|' . (string) ($row['order_id'] ?? '');
        $payments[$key][] = ['amount' => round((float) ($row['amount'] ?? 0), 2)];
    }
    return $payments;
}

/** Partner names, classes and billing periods keyed by code. */
function jg_partner_program_profiles(PDO $partnerPdo): array
{
    $profiles = [];
    foreach ($partnerPdo->query('SELECT code, name, partner_class, billing_period_type FROM partner_profiles')->fetchAll() as $row) {
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if ($code !== '') $profiles[$code] = $row;
    }
    return $profiles;
}
