<?php
declare(strict_types=1);
// Monthly purchase totals (api/product-purchases/?action=monthly) must use exactly the report's rules:
// confirmed POs only, dated by confirmation (placed_at for older POs), Jakarta calendar months,
// saved line costs, and the same totals as the product report for the same range.
require dirname(__DIR__) . '/product-purchases-bootstrap.php';
require __DIR__ . '/fixtures/product-purchases.php';

function monthly_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) throw new RuntimeException($message . "\nExpected: " . var_export($expected, true) . "\nActual: " . var_export($actual, true));
}

$pdo = product_purchases_fixture();
$range = ['start_date' => '2026-09-01', 'end_date' => '2026-09-02'];
$monthly = jg_product_purchases_monthly_payload($pdo, $range);
$report = jg_product_purchases_payload($pdo, $range);
monthly_expect('monthly', $monthly['action'], 'The response must say which action answered.');
monthly_expect(['2026-09'], array_column($monthly['months'], 'month'), 'A range inside one month returns that month only.');
monthly_expect('Sep 2026', $monthly['months'][0]['label'], 'Months carry a readable label.');
monthly_expect(47, $monthly['months'][0]['ordered_qty'], 'Drafts, cancelled POs and POs after the range are left out.');
monthly_expect($report['totals']['ordered_qty'], array_sum(array_column($monthly['months'], 'ordered_qty')), 'Monthly units must add up to the report total for the same range.');
monthly_expect($report['totals']['received_qty'], array_sum(array_column($monthly['months'], 'received_qty')), 'Monthly received units must add up to the report total.');
monthly_expect($report['totals']['purchase_value'], round(array_sum(array_column($monthly['months'], 'purchase_value')), 2), 'Monthly value must add up to the report value (saved line costs).');
monthly_expect(5080.0, $monthly['months'][0]['purchase_value'], 'Value is ordered units times each saved line cost.');
monthly_expect($report['totals']['order_count'], $monthly['months'][0]['order_count'], 'A PO with several products counts once in its month.');
monthly_expect($monthly['months'][0]['ordered_qty'], array_sum(array_column($monthly['months'][0]['skus'], 'ordered_qty')), 'The per-SKU split must add up to the month.');
monthly_expect(['010125000101', '010125000201', 'ARCHIVED'], array_column($monthly['products'], 'sku'), 'Products are ranked by units and keep archived SKUs.');
monthly_expect('Archived product <old>', $monthly['products'][2]['product_name'], 'Archived products keep their saved name.');

// Jakarta month boundaries: 16:59:59 UTC on 31 Aug is still August in Jakarta, 17:00:00 is September.
$order = $pdo->prepare('INSERT INTO purchase_orders (id, po_number, status, note, placed_at, confirmed_at, updated_at, tag, order_type) VALUES (?, ?, "received", "", ?, ?, ?, "", "reorder")');
$item = $pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id, sku, product_name, ordered_qty, received_qty, unit_cost, created_at, updated_at) VALUES (?, "010125000201", "250ml MINT Syrup", ?, ?, 10, "2026-08-31 10:00:00", "2026-08-31 10:00:00")');
foreach ([[8, '2026-08-31 16:59:59', 4], [9, '2026-08-31 17:00:00', 6]] as [$id, $at, $qty]) {
    $order->execute([$id, 'TEST-PO-' . $id, $at, $at, $at]);
    $item->execute([$id, $qty, $qty]);
}
$wide = jg_product_purchases_monthly_payload($pdo, ['start_date' => '2026-06-01', 'end_date' => '2026-09-30']);
monthly_expect(['2026-06', '2026-07', '2026-08', '2026-09'], array_column($wide['months'], 'month'), 'Every month of the range is listed, including months without purchases.');
monthly_expect([0, 0], array_column(array_slice($wide['months'], 0, 2), 'ordered_qty'), 'Months without purchases are zero, not missing or estimated.');
monthly_expect(4, $wide['months'][2]['ordered_qty'], 'A PO confirmed at 23:59:59 Jakarta on 31 Aug belongs to August.');
monthly_expect(47 + 6 + 99, $wide['months'][3]['ordered_qty'], 'A PO confirmed at 00:00 Jakarta on 1 Sep belongs to September.');
monthly_expect(jg_product_purchases_payload($pdo, ['start_date' => '2026-06-01', 'end_date' => '2026-09-30'])['totals']['ordered_qty'], array_sum(array_column($wide['months'], 'ordered_qty')), 'A wider range still matches the report.');

$one = jg_product_purchases_monthly_payload($pdo, ['start_date' => '2026-08-01', 'end_date' => '2026-09-30', 'sku' => '010125000201']);
monthly_expect([4, 16], array_column($one['months'], 'ordered_qty'), 'A product filter keeps only that SKU (6 + 3 + 7 in September).');
monthly_expect(['010125000201'], array_column($one['products'], 'sku'), 'A product filter returns only that product.');

$all = jg_product_purchases_monthly_payload($pdo, []);
monthly_expect(['2026-08', '2026-09'], array_column($all['months'], 'month'), 'All time runs from the first to the last PO month.');
monthly_expect(jg_product_purchases_payload($pdo, [])['totals']['purchase_value'], round(array_sum(array_column($all['months'], 'purchase_value')), 2), 'All-time months must add up to the all-time report.');

$none = jg_product_purchases_monthly_payload($pdo, ['start_date' => '2025-01-01', 'end_date' => '2025-02-28']);
monthly_expect([0, 0], array_column($none['months'], 'ordered_qty'), 'A range without purchases returns zero months.');
monthly_expect([], $none['products'], 'A range without purchases has no products.');

foreach ([['start_date' => '2026-02-30', 'end_date' => '2026-03-01'], ['start_date' => '2026-09-03', 'end_date' => '2026-09-02'], ['start_date' => '2026-09-02'], ['sku' => str_repeat('X', 40)]] as $invalid) {
    try { jg_product_purchases_monthly_payload($pdo, $invalid); throw new RuntimeException('Invalid filters were accepted.'); }
    catch (InvalidArgumentException $expected) { }
}
echo "PASS: monthly purchase totals use the report's statuses, confirmation dates, Jakarta months, line costs and ranges.\n";
