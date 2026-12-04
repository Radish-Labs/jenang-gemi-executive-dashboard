<?php
declare(strict_types=1);

// The purchase order list reads items, payments and proofs for all orders in a fixed number of
// queries (it used to run two queries per order and one per payment), and returns exactly what the
// per-order reads returned.

require dirname(__DIR__) . '/purchase-orders-bootstrap.php';

function po_batch_expect(bool $condition, string $message): void
{
    if ($condition) return;
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

final class CountingPdo extends PDO
{
    public int $statements = 0;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->statements++;
        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->statements++;
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

$pdo = new CountingPdo('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
jg_purchase_orders_ensure_schema($pdo);

$now = '2026-12-01 08:00:00';
for ($order = 1; $order <= 40; $order++) {
    $pdo->exec(sprintf(
        "INSERT INTO purchase_orders (id, po_number, request_key, status, note, line_count, ordered_qty, received_qty, estimated_total, placed_by, placed_at, updated_at, tag)
         VALUES (%d, 'JG-PO-%04d', 'key-%d', '%s', 'note %d', 2, 20, %d, %d, 'Executive', '2026-11-%02d 08:00:00', '%s', '%s')",
        $order, $order, $order, $order % 3 === 0 ? 'received' : 'pending', $order, $order % 3 === 0 ? 20 : 0, 100000 + $order,
        1 + ($order % 28), $now, $order % 5 === 0 ? 'Returned damaged goods' : ''
    ));
    for ($line = 1; $line <= 2; $line++) {
        $pdo->exec(sprintf(
            "INSERT INTO purchase_order_items (purchase_order_id, sku, product_name, moq, ordered_qty, received_qty, unit_cost, line_note, created_at, updated_at)
             VALUES (%d, 'SKU-%d-%d', 'Product %d', 10, 10, %d, 5000, '', '%s', '%s')",
            $order, $order, $line, $line, $order % 3 === 0 ? 10 : 0, $now, $now
        ));
    }
    // Orders 1-30 have payments; every third payment has a legacy proof, every second has extra proofs.
    if ($order <= 30) {
        foreach ([1, 2] as $part) {
            $paymentId = $order * 10 + $part;
            $pdo->exec(sprintf(
                "INSERT INTO purchase_order_payments (id, purchase_order_id, request_key, accounting_transaction_id, account_id, account_name, amount, payment_mode, item_ids_json, proof_original_name, proof_mime_type, proof_size_bytes, paid_by, paid_at)
                 VALUES (%d, %d, 'pay-%d', %d, 3, 'BCA', %d, 'amount', '[1]', %s, %s, %s, 'Executive', '2026-11-%02d 1%d:00:00')",
                $paymentId, $order, $paymentId, 900 + $paymentId, 20000 + $part,
                $paymentId % 3 === 0 ? "'legacy.pdf'" : 'NULL', $paymentId % 3 === 0 ? "'application/pdf'" : 'NULL', $paymentId % 3 === 0 ? '1234' : 'NULL',
                1 + ($order % 28), $part
            ));
            if ($paymentId % 2 === 0) {
                for ($proof = 1; $proof <= 3; $proof++) {
                    $pdo->exec(sprintf(
                        "INSERT INTO purchase_order_payment_proofs (payment_id, original_name, mime_type, size_bytes, file_data, created_at)
                         VALUES (%d, 'proof-%d-%d.jpg', 'image/jpeg', %d, 'x', '%s')",
                        $paymentId, $paymentId, $proof, 1000 + $proof, $now
                    ));
                }
            }
        }
    }
}

// The per-order reads the list used before, kept here as the reference answer.
$reference = static function (PDO $pdo): array {
    $orders = $pdo->query('SELECT id FROM purchase_orders ORDER BY placed_at DESC, id DESC LIMIT 1000')->fetchAll();
    $out = [];
    foreach ($orders as $order) {
        $items = $pdo->prepare('SELECT id, sku, ordered_qty, received_qty, unit_cost FROM purchase_order_items WHERE purchase_order_id = ? ORDER BY id');
        $items->execute([(int) $order['id']]);
        $payments = $pdo->prepare('SELECT id, amount, proof_size_bytes, proof_original_name, proof_mime_type FROM purchase_order_payments WHERE purchase_order_id = ? ORDER BY paid_at ASC, id ASC');
        $payments->execute([(int) $order['id']]);
        $paymentRows = [];
        foreach ($payments->fetchAll() as $payment) {
            $proofs = [];
            if ((int) ($payment['proof_size_bytes'] ?? 0) > 0) $proofs[] = '/api/inventory-recap/?action=payment_proof&id=' . (int) $payment['id'];
            $proofStmt = $pdo->prepare('SELECT id FROM purchase_order_payment_proofs WHERE payment_id = ? ORDER BY id ASC');
            $proofStmt->execute([(int) $payment['id']]);
            foreach ($proofStmt->fetchAll() as $proof) $proofs[] = '/api/inventory-recap/?action=payment_proof&id=' . (int) $payment['id'] . '&proof_id=' . (int) $proof['id'];
            $paymentRows[] = [(int) $payment['id'], (float) $payment['amount'], array_slice($proofs, 0, 5)];
        }
        $out[] = [(int) $order['id'], array_map(static fn (array $item): array => [(int) $item['id'], (string) $item['sku'], (int) $item['ordered_qty']], $items->fetchAll()), $paymentRows];
    }
    return $out;
};

$pdo->statements = 0;
$orders = jg_purchase_orders_fetch($pdo, 1000, null, false);
$batchedStatements = $pdo->statements;
po_batch_expect(count($orders) === 40, 'Every purchase order is listed.');
po_batch_expect($batchedStatements <= 4, "The list reads in at most 4 queries whatever the order count (ran {$batchedStatements}).");

$pdo->statements = 0;
$expected = $reference($pdo);
$perOrderStatements = $pdo->statements;
$actual = array_map(static fn (array $order): array => [
    $order['id'],
    array_map(static fn (array $item): array => [$item['id'], $item['sku'], $item['ordered_qty']], $order['items']),
    array_map(static fn (array $payment): array => [$payment['id'], $payment['amount'], array_column($payment['proofs'], 'url')], $order['payments']),
], $orders);
po_batch_expect($actual === $expected, 'Items, payments and proofs match the per-order reads, in the same order.');

$withProof = array_values(array_filter($orders, static fn (array $order): bool => (int) $order['id'] === 6))[0];
po_batch_expect($withProof['payments'][0]['proof'] === null && $withProof['payments'][0]['proofs'] === [], 'A payment without proofs has none.');
po_batch_expect(count($withProof['payments'][1]['proofs']) === 3 && $withProof['payments'][1]['proof'] === $withProof['payments'][1]['proofs'][0], 'The first proof is still the payment\'s primary proof.');
$legacy = array_values(array_filter($orders, static fn (array $order): bool => (int) $order['id'] === 2))[0];
po_batch_expect($legacy['payments'][0]['proofs'][0]['url'] === '/api/inventory-recap/?action=payment_proof&id=21', 'A proof stored on the payment row comes first.');
$paid = array_values(array_filter($orders, static fn (array $order): bool => (int) $order['id'] === 2))[0];
po_batch_expect(abs($paid['paid_total'] - 40003.0) < 0.01, 'Paid totals add up the batched payments.');
$unpaid = array_values(array_filter($orders, static fn (array $order): bool => (int) $order['id'] === 35))[0];
po_batch_expect($unpaid['payments'] === [] && $unpaid['is_paid'] === false, 'An order without payments has none.');

$single = jg_purchase_orders_fetch($pdo, 1, 12, false);
po_batch_expect(count($single) === 1 && count($single[0]['items']) === 2 && count($single[0]['payments']) === 2, 'One order by id still reads its items and payments.');
$noProofs = jg_purchase_orders_fetch($pdo, 1000, null, false, false);
po_batch_expect(array_merge(...array_map(static fn (array $order): array => array_merge([], ...array_map(static fn (array $payment): array => $payment['proofs'], $order['payments'])), $noProofs)) === [], 'Proofs are skipped when not asked for.');
po_batch_expect(jg_purchase_orders_payment_proofs($pdo, ['id' => 62, 'proof_size_bytes' => 0]) !== [], 'The single-payment proof reader still works.');

fwrite(STDOUT, sprintf("purchase-order-fetch-batch-test: ok (40 orders: %d queries, was %d)\n", $batchedStatements, $perOrderStatements));
