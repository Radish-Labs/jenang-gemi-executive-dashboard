<?php
declare(strict_types=1);

require dirname(__DIR__) . '/purchase-orders-bootstrap.php';

function supplier_expect(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) return;
    fwrite(STDERR, $message . PHP_EOL . 'Expected: ' . var_export($expected, true) . PHP_EOL . 'Actual: ' . var_export($actual, true) . PHP_EOL);
    exit(1);
}

function supplier_expect_refused(callable $action, string $message): void
{
    try {
        $action();
    } catch (InvalidArgumentException) {
        return;
    }
    supplier_expect('refused', 'allowed', $message);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE sku_brands (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_products (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_flavors (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_units (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE sku_skus (
    sku TEXT PRIMARY KEY, purchase_moq INTEGER NOT NULL, cogs NUMERIC NOT NULL, volume NUMERIC NOT NULL,
    astra NUMERIC NOT NULL, brand_id INTEGER NOT NULL, product_id INTEGER NOT NULL, flavor_id INTEGER NOT NULL, unit_id INTEGER NOT NULL
)');
$pdo->exec("INSERT INTO sku_brands VALUES (1, 'Jenang Gemi')");
$pdo->exec("INSERT INTO sku_products VALUES (1, 'Bubur')");
$pdo->exec("INSERT INTO sku_flavors VALUES (1, 'Original')");
$pdo->exec("INSERT INTO sku_units VALUES (1, 'g')");
$pdo->exec("INSERT INTO sku_skus VALUES ('JG-SUP', 10, 12500, 250, 250, 1, 1, 1, 1)");

// A PO table from before suppliers existed: one old PO with no supplier columns at all.
$pdo->exec('CREATE TABLE purchase_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT, po_number TEXT NOT NULL UNIQUE, request_key TEXT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT "pending", note TEXT NOT NULL DEFAULT "", line_count INTEGER NOT NULL DEFAULT 0,
    ordered_qty INTEGER NOT NULL DEFAULT 0, received_qty INTEGER NOT NULL DEFAULT 0, estimated_total NUMERIC NOT NULL DEFAULT 0,
    placed_by TEXT NOT NULL DEFAULT "Executive", placed_at TEXT NOT NULL, updated_at TEXT NOT NULL, completed_at TEXT NULL,
    tag TEXT NOT NULL DEFAULT "", confirmed_at TEXT NULL, order_type TEXT NOT NULL DEFAULT "reorder", no_cogs INTEGER NOT NULL DEFAULT 0
)');
$pdo->exec('CREATE TABLE purchase_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_order_id INTEGER NOT NULL, sku TEXT NOT NULL, product_name TEXT NOT NULL,
    moq INTEGER NOT NULL DEFAULT 1, ordered_qty INTEGER NOT NULL, received_qty INTEGER NOT NULL DEFAULT 0, unit_cost NUMERIC NOT NULL DEFAULT 0,
    line_note TEXT NOT NULL DEFAULT "", created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE (purchase_order_id, sku)
)');
$pdo->exec('CREATE TABLE purchase_order_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_order_id INTEGER NOT NULL, request_key TEXT NOT NULL UNIQUE,
    accounting_transaction_id INTEGER NOT NULL, account_id INTEGER NOT NULL, account_name TEXT NOT NULL, amount NUMERIC NOT NULL,
    payment_mode TEXT NOT NULL DEFAULT "amount", item_ids_json TEXT NOT NULL DEFAULT "[]", proof_original_name TEXT NULL,
    proof_mime_type TEXT NULL, proof_size_bytes INTEGER NULL, proof_data BLOB NULL, paid_by TEXT NOT NULL DEFAULT "Executive", paid_at TEXT NOT NULL
)');
$pdo->exec("INSERT INTO purchase_orders (po_number, status, placed_at, updated_at) VALUES ('JG-PO-OLD', 'received', '2026-01-01 00:00:00', '2026-01-01 00:00:00')");

// A read that may not change the schema still works before the supplier columns exist.
supplier_expect(false, jg_purchase_suppliers_ready($pdo, false), 'An old table has no supplier columns yet.');
$beforeMigration = jg_purchase_orders_fetch($pdo, 10, null, false, false);
supplier_expect('JG-PO-OLD', $beforeMigration[0]['po_number'] ?? '', 'Reading POs must not need the supplier columns.');
supplier_expect('', $beforeMigration[0]['supplier_name'] ?? null, 'Without the columns a PO reads with no supplier.');
supplier_expect(false, jg_purchase_suppliers_ready($pdo, false), 'A read-only check never adds the columns.');

jg_purchase_orders_ensure_schema($pdo);
$suppliers = jg_purchase_suppliers_list($pdo);
supplier_expect(['Royal Production'], array_column($suppliers, 'name'), 'The list starts with Royal Production only.');
$royalId = (int) $suppliers[0]['id'];
$old = jg_purchase_orders_fetch($pdo, 10)[0];
supplier_expect('Royal Production', $old['supplier_name'], 'POs placed before suppliers existed belong to Royal Production.');
supplier_expect($royalId, $old['supplier_id'], 'Old POs point at the Royal Production row.');

// Running the schema again never duplicates the seed.
jg_purchase_orders_ensure_schema($pdo);
supplier_expect(1, count(jg_purchase_suppliers_list($pdo)), 'The seed runs once.');

// Adding suppliers: trimmed, case-insensitive duplicates return the existing one, sorted by name.
$new = jg_purchase_suppliers_add($pdo, '  Sari   Rasa  ');
supplier_expect('Sari Rasa', $new['name'], 'Names are trimmed and inner spaces collapsed.');
supplier_expect($new['id'], jg_purchase_suppliers_add($pdo, 'sari rasa')['id'], 'Adding the same name again returns the existing supplier.');
supplier_expect(['Royal Production', 'Sari Rasa'], array_column(jg_purchase_suppliers_list($pdo), 'name'), 'A new supplier appears in the list.');
supplier_expect_refused(static fn () => jg_purchase_suppliers_add($pdo, '   '), 'An empty supplier name is refused.');

// Supplier is mandatory for a placed PO and a draft.
supplier_expect_refused(static fn () => jg_purchase_orders_place($pdo, [['sku' => 'JG-SUP', 'quantity' => 5]], '', 'no-supplier'), 'A PO without a supplier is refused.');
supplier_expect_refused(static fn () => jg_purchase_orders_create_draft($pdo, [['sku' => 'JG-SUP', 'quantity' => 5]], '', 'no-supplier-draft'), 'A draft without a supplier is refused.');
supplier_expect_refused(static fn () => jg_purchase_orders_place($pdo, [['sku' => 'JG-SUP', 'quantity' => 5]], '', 'bad-supplier', 'Executive', 'pending', 'reorder', false, 9999), 'An unknown supplier is refused.');
supplier_expect(1, (int) $pdo->query('SELECT COUNT(*) FROM purchase_orders')->fetchColumn(), 'Refused POs are not saved.');

$placed = jg_purchase_orders_place($pdo, [['sku' => 'JG-SUP', 'quantity' => 5]], '', 'with-supplier', 'Executive', 'pending', 'reorder', false, (int) $new['id']);
supplier_expect('Sari Rasa', $placed['supplier_name'], 'A placed PO carries its supplier name.');
supplier_expect((int) $new['id'], $placed['supplier_id'], 'A placed PO carries its supplier id.');
$draft = jg_purchase_orders_create_draft($pdo, [['sku' => 'JG-SUP', 'quantity' => 5]], '', 'draft-supplier', 'reorder', false, $royalId);
supplier_expect('Royal Production', jg_purchase_orders_confirm($pdo, (int) $draft['id'])['supplier_name'], 'A confirmed draft keeps its supplier.');

echo "purchase-order-supplier-test: ok\n";
