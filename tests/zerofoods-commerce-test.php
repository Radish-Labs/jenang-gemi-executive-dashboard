<?php
declare(strict_types=1);

/*
 * Zero Foods hub commerce: the rules that need no database (who may call, cart limits, totals,
 * weights, voucher windows, product input, the 24-hour tracking window).
 * The full path on a real database is tests/zerofoods-commerce-http-test.php.
 *
 *   php tests/zerofoods-commerce-test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

putenv('JG_ZERO_COMMERCE_MODE=sandbox');
putenv('JG_ZERO_COMMERCE_SIGNING_SECRET=zerofoods-commerce-test-secret-that-is-long-enough');
putenv('JG_ZERO_SHIPPING_WEIGHTS_JSON={"250ml":480,"550ml":900}');
putenv('JG_ZEROFOODS_SHIPPING_WEIGHTS_JSON={"jenanggemi:bubur:original:10sachet":310,"30sachet":820}');
putenv('JG_ZEROFOODS_EXTRA_ORIGINS=https://preview.example.com');

require_once dirname(__DIR__) . '/zerofoods-commerce-bootstrap.php';

$checks = 0;
$failures = 0;
function zf_expect(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if (!$condition) {
        $failures++;
        fwrite(STDERR, "  FAIL: {$message}\n");
    }
}
function zf_refuses(callable $work, string $class = InvalidArgumentException::class): bool
{
    try {
        $work();
    } catch (Throwable $error) {
        return $error instanceof $class;
    }
    return false;
}

echo "1. Which websites may call the public routes\n";
foreach (['https://zerofoods.id', 'https://zero.zerofoods.id', 'https://zfit.zerofoods.id', 'https://www.jenanggemi.com', 'https://jenanggemi.com', 'https://preview.example.com', 'http://localhost:5173'] as $origin) {
    zf_expect(jg_zf_allowed_origin($origin), "{$origin} is allowed.");
}
foreach (['', 'http://zerofoods.id', 'https://zerofoods.id.evil.com', 'https://evilzerofoods.id', 'https://zerofoods.id:8443', 'https://shop.jenanggemi.com', 'https://example.com', 'null'] as $origin) {
    zf_expect(!jg_zf_allowed_origin($origin), "'{$origin}' is refused.");
}
putenv('JG_ZERO_COMMERCE_MODE=production');
zf_expect(!jg_zf_allowed_origin('http://localhost:5173') && jg_zf_allowed_origin('https://zerofoods.id'), 'A developer machine is refused once the store is live.');
putenv('JG_ZERO_COMMERCE_MODE=sandbox');

echo "2. The switch\n";
zf_expect(jg_zf_enabled() === false && zf_refuses('jg_zf_require_enabled', RuntimeException::class), 'Checkout is off until it is switched on.');
putenv('JG_ZEROFOODS_COMMERCE_ENABLED=true');
zf_expect(jg_zf_enabled() === true, 'Setting it to true opens checkout.');
putenv('JG_ZEROFOODS_COMMERCE_ENABLED=maybe');
zf_expect(jg_zf_enabled() === false, 'Anything unclear leaves it off.');

echo "3. Stores and carts\n";
zf_expect(jg_zf_platform_for_store('zero') === 'zero_website' && jg_zf_platform_for_store(' JenangGemi ') === 'jenang_gemi_website', 'Each store writes to its own order book.');
zf_expect(jg_zf_store_for_platform('jenang_gemi_website') === 'jenanggemi' && zf_refuses(static fn () => jg_zf_store_for_platform('shopee')), 'Only the two website order books are known.');
zf_expect(zf_refuses(static fn () => jg_zf_platform_for_store('zfit')), 'ZFIT sells through the ZERO store, so "zfit" is not a store.');
$merged = jg_zf_requested_items(['items' => [
    ['store' => 'zero', 'item_key' => 'Syrup:Plain:250ml', 'quantity' => 2],
    ['store' => 'ZERO', 'item_key' => 'syrup:plain:250ml', 'quantity' => 3],
    ['store' => 'jenanggemi', 'item_key' => 'bubur:original:10sachet', 'quantity' => -4],
    'not an item',
]]);
zf_expect($merged === [['store' => 'zero', 'item_key' => 'syrup:plain:250ml', 'quantity' => 5], ['store' => 'jenanggemi', 'item_key' => 'bubur:original:10sachet', 'quantity' => 1]], 'The same product twice is added up, and a silly quantity becomes 1: ' . json_encode($merged));
zf_expect(jg_zf_requested_items(['items' => [['store' => 'zero', 'item_key' => 'a', 'quantity' => 5000]]])[0]['quantity'] === 100, 'A line holds 100 at most.');
zf_expect(zf_refuses(static fn () => jg_zf_requested_items(['items' => []])) && zf_refuses(static fn () => jg_zf_requested_items([])), 'An empty cart is refused.');
zf_expect(zf_refuses(static fn () => jg_zf_requested_items(['items' => [['store' => 'tokopedia', 'item_key' => 'a']]])), 'An unknown store is refused.');
zf_expect(zf_refuses(static fn () => jg_zf_requested_items(['items' => [['store' => 'zero', 'item_key' => '']]])) && zf_refuses(static fn () => jg_zf_requested_items(['items' => [['store' => 'zero', 'item_key' => str_repeat('a', 161)]]])), 'A missing or absurd item key is refused.');
$many = array_map(static fn (int $i): array => ['store' => 'zero', 'item_key' => 'item-' . $i], range(1, 51));
zf_expect(zf_refuses(static fn () => jg_zf_requested_items(['items' => $many])) && count(jg_zf_requested_items(['items' => array_slice($many, 0, 50)])) === 50, 'A cart holds 50 different products at most.');

echo "4. Totals, weights and the payment lines\n";
$syrup = ['store' => 'zero', 'item_key' => 'syrup:plain:250ml', 'sku' => 'ZEROSYRP001', 'product_name' => 'ZERO Syrup', 'option_name' => 'Plain', 'size_label' => '250ml', 'quantity' => 2, 'unit_net_price' => 31590.0];
$maple = ['store' => 'zero', 'item_key' => 'maple:classic:550ml', 'sku' => 'ZEROMAPL001', 'product_name' => 'ZERO Maple Topping', 'option_name' => 'Classic', 'size_label' => '550 ml', 'quantity' => 1, 'unit_net_price' => 116100.0];
$bubur = ['store' => 'jenanggemi', 'item_key' => 'bubur:original:10sachet', 'sku' => 'JGBBOR010001', 'product_name' => 'Bubur Jenang Gemi', 'option_name' => 'Original', 'size_label' => '10 Sachet', 'quantity' => 1, 'unit_net_price' => 49500.0];
$items = [$syrup, $maple, $bubur];
zf_expect(jg_zf_items_total($items) === 228780, 'Lines add up in whole rupiah.');
zf_expect(jg_zf_line_total(['unit_net_price' => 33333.5, 'quantity' => 3]) === 100001, 'A line is rounded once, after multiplying.');
zf_expect(jg_zf_shipping_weight($syrup) === 480 && jg_zf_shipping_weight($maple) === 900, 'ZERO sizes use the ZERO weight table (spaces in the size do not matter).');
zf_expect(jg_zf_shipping_weight($bubur) === 310, 'A weight set for one store item wins.');
zf_expect(jg_zf_shipping_weight(['store' => 'jenanggemi', 'item_key' => 'jamu:kunyit:30sachet', 'size_label' => '30 Sachet']) === 820, 'A weight set for a size is used next.');
zf_expect(jg_zf_items_weight($items) === 2 * 480 + 900 + 310, 'The parcel weight counts every unit.');
zf_expect(jg_zf_shipping_weight(['store' => 'jenanggemi', 'item_key' => 'jamu:jahe:5sachet', 'size_label' => '5 Sachet']) === 275, 'In sandbox an unlisted sachet box gets an estimate.');
putenv('JG_ZERO_COMMERCE_MODE=production');
zf_expect(zf_refuses(static fn () => jg_zf_shipping_weight(['store' => 'jenanggemi', 'item_key' => 'jamu:jahe:5sachet', 'size_label' => '5 Sachet', 'product_name' => 'Jamu']), RuntimeException::class), 'Live, a product without a weight cannot be shipped (no guessing).');
putenv('JG_ZERO_COMMERCE_MODE=sandbox');
zf_expect(zf_refuses(static fn () => jg_zf_shipping_weight(['store' => 'zero', 'item_key' => 'syrup:plain:5l', 'size_label' => '5L']), RuntimeException::class), 'A ZERO size without a weight cannot be shipped.');
$parcel = jg_zf_biteship_items($items);
zf_expect(count($parcel) === 3 && $parcel[0] === ['name' => 'ZERO Syrup Plain 250ml', 'description' => 'Plain', 'category' => 'food_and_drink', 'sku' => 'ZEROSYRP001', 'value' => 31590, 'quantity' => 2, 'weight' => 480], 'The courier gets name, SKU, value, quantity and weight per line.');
$lines = jg_zf_duitku_item_details($items, 243780, 'SiCepat REG');
zf_expect(array_sum(array_column($lines, 'price')) === 243780 && end($lines) === ['name' => 'Shipping - SiCepat REG', 'price' => 15000, 'quantity' => 1], 'Payment lines add up exactly to the amount charged, shipping last.');
zf_expect(zf_refuses(static fn () => jg_zf_duitku_item_details($items, 228780, 'x'), RuntimeException::class) && zf_refuses(static fn () => jg_zf_duitku_item_details($items, 1000, 'x'), RuntimeException::class), 'A total that leaves nothing for shipping is refused.');
zf_expect(max(array_map(static fn (array $l): int => mb_strlen($l['name']), jg_zf_duitku_item_details([['product_name' => str_repeat('Long ', 30)] + $syrup], 100000, str_repeat('Courier ', 20)))) <= 50, 'Names are cut to the length Duitku accepts.');

echo "5. The cart fingerprint behind a shipping quote\n";
$voucher = ['source' => 'zerofoods', 'id' => 7, 'discount_percent' => 10.0];
$print = jg_zf_cart_fingerprint($items, $voucher);
zf_expect($print === jg_zf_cart_fingerprint(array_reverse($items), $voucher), 'The order of the lines does not matter.');
zf_expect($print !== jg_zf_cart_fingerprint([['quantity' => 3] + $syrup, $maple, $bubur], $voucher), 'A changed quantity changes it.');
zf_expect($print !== jg_zf_cart_fingerprint([['unit_net_price' => 31589.0] + $syrup, $maple, $bubur], $voucher), 'A changed price changes it.');
zf_expect($print !== jg_zf_cart_fingerprint($items, null) && $print !== jg_zf_cart_fingerprint($items, ['id' => 8] + $voucher) && $print !== jg_zf_cart_fingerprint($items, ['discount_percent' => 20.0] + $voucher), 'A removed, swapped or changed voucher changes it.');

echo "6. Vouchers\n";
$row = ['is_enabled' => 1, 'starts_at_utc' => '2026-12-01 00:00:00', 'ends_at_utc' => '2026-12-31 16:59:59', 'max_uses' => 2, 'uses_count' => 1];
zf_expect(jg_zf_voucher_usable($row, '2026-12-10 05:00:00'), 'Inside its dates and under its limit, a voucher works.');
zf_expect(!jg_zf_voucher_usable($row, '2026-11-30 23:59:59') && !jg_zf_voucher_usable($row, '2026-12-31 17:00:00'), 'Before the start or after the end it does not.');
zf_expect(!jg_zf_voucher_usable(['uses_count' => 2] + $row, '2026-12-10 05:00:00') && jg_zf_voucher_usable(['max_uses' => 0, 'uses_count' => 9000] + $row, '2026-12-10 05:00:00'), 'It stops at its limit; a limit of 0 means no limit.');
zf_expect(!jg_zf_voucher_usable(['is_enabled' => 0] + $row, '2026-12-10 05:00:00'), 'A switched-off voucher does not work.');
zf_expect(jg_zf_voucher_applies_to(['store_scope' => 'all'], 'jenanggemi') && jg_zf_voucher_applies_to(['store_scope' => 'zero'], 'zero') && !jg_zf_voucher_applies_to(['store_scope' => 'zero'], 'jenanggemi') && jg_zf_voucher_applies_to([], 'zero'), 'A voucher covers every store or only its own.');
$public = jg_zf_voucher_row_public(['id' => 3, 'code_hash' => str_repeat('a', 64), 'code_hint' => 'HU***', 'label' => 'Launch', 'discount_percent' => '10.00', 'stacking_mode' => 'compound', 'store_scope' => 'all', 'min_subtotal' => '0.00', 'max_uses' => 1, 'uses_count' => 0, 'starts_at_utc' => '2026-12-01 00:00:00', 'ends_at_utc' => '2026-12-31 16:59:59', 'is_enabled' => 1, 'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00']);
zf_expect(!str_contains(json_encode($public), str_repeat('a', 64)), 'The dashboard list never carries the stored hash of a code.');

echo "7. Phones and tracking\n";
zf_expect(jg_zf_phone_digits('+62 812-3456-7890') === '081234567890' && jg_zf_phone_digits('0812 3456 7890') === '081234567890', 'Phone numbers are stored one way.');
zf_expect(jg_zf_phones_match('081234567890', '+6281234567890') && !jg_zf_phones_match('081234567890', '081234567891') && !jg_zf_phones_match('', '') && !jg_zf_phones_match('1234567', '1234567'), 'The same phone matches however it is typed; short or empty numbers never match.');
zf_expect(jg_zf_tracking_closes_at(null) === null && jg_zf_tracking_closes_at('') === null, 'Tracking has no closing time before delivery.');
zf_expect(jg_zf_tracking_closes_at('2026-12-10 03:00:00') === gmmktime(3, 0, 0, 12, 11, 2026), 'Tracking closes exactly 24 hours after delivery.');
zf_expect(jg_zf_status_note('DELIVERED') === 'Delivered.' && jg_zf_status_note('picked') === 'Picked up from Zero Foods.' && jg_zf_status_note('some_new_state') === 'Status: some new state', 'Courier states are put in plain words, and a new one is still shown.');
zf_expect(strlen(jg_zf_view_token('ZF-20261210-000001')) === 40 && jg_zf_view_token('ZF-20261210-000001') !== jg_zf_view_token('ZF-20261210-000002'), 'Each order has its own tracking link token.');
zf_expect(jg_zf_ip_hash('203.0.113.9') !== '203.0.113.9' && jg_zf_ip_hash('203.0.113.9') === jg_zf_ip_hash(' 203.0.113.9 ') && jg_zf_ip_hash('203.0.113.9') !== jg_zf_ip_hash('203.0.113.10'), 'Visitor addresses are kept only as a keyed hash.');
zf_expect(jg_zf_atom('2026-12-10 03:00:00') === '2026-12-10T03:00:00+00:00' && jg_zf_atom(null) === null && jg_zf_atom(' ') === null, 'Times go out in one clear format.');

echo "8. Product pages typed in the dashboard\n";
$input = [
    'id' => 'zero-syrup', 'brand' => 'ZERO', 'product_slug' => 'syrup', 'name' => "ZERO  Syrup\u{200B}",
    'description' => "Line one\r\n\r\nLine two <script>alert(1)</script>", 'ingredients' => "Water\nErythritol\n\nSucralose",
    'facts' => [['Calories', '0'], ['label' => 'Sugar', 'value' => '0 g'], ['', 'dropped'], 'junk'],
    'images' => ['plain' => 'img/syrup-plain.webp', 'Bad Key!' => 'img/x.webp', 'maple' => 'https://cdn.example.com/maple.webp'],
    'gallery' => ['/img/a.webp', ''], 'lab' => 'syrup', 'visible' => 'false', 'sort_order' => 99999,
    'nutrition' => ['head' => ['Per 15 ml', 'Amount'], 'rows' => [['Energy', '0 kcal', 'extra'], 'junk']],
];
$product = jg_zf_product_normalize($input);
zf_expect($product['brand'] === 'zero' && $product['store'] === 'zero' && $product['name'] === 'ZERO Syrup' && $product['visible'] === false && $product['sort_order'] === 10000, 'Text is tidied, hidden characters dropped, numbers kept in range.');
zf_expect($product['ingredients'] === ['Water', 'Erythritol', 'Sucralose'] && $product['facts'] === [['Calories', '0'], ['Sugar', '0 g']], 'Ingredients are one per line; incomplete facts are dropped.');
zf_expect($product['images'] === ['plain' => 'img/syrup-plain.webp', 'maple' => 'https://cdn.example.com/maple.webp'] && $product['gallery'] === ['/img/a.webp'], 'Pictures keep only valid option ids and links.');
zf_expect($product['nutrition'] === ['head' => ['Per 15 ml', 'Amount'], 'rows' => [['Energy', '0 kcal']]] && $product['lab'] === 'syrup', 'The nutrition table is cut to its header; the lab report must be one we have.');
zf_expect(str_contains($product['description'], "Line one\n\nLine two"), 'Descriptions keep their paragraphs.');
zf_expect(jg_zf_product_normalize(['brand' => 'jenanggemi', 'lab' => 'made-up'] + $input)['store'] === 'jenanggemi' && jg_zf_product_normalize(['lab' => 'made-up'] + $input)['lab'] === null, 'Jenang Gemi products sell through the Jenang Gemi store; an unknown lab report is not linked.');
zf_expect(jg_zf_product_normalize(['ingredients' => []] + $input)['ingredients'] === null, 'No ingredient list is stored as "not published", never as an empty list.');
foreach ([
    'an id with spaces' => ['id' => 'Zero Syrup'],
    'an unknown brand' => ['brand' => 'cola'],
    'an unknown store' => ['store' => 'tokopedia'],
    'a missing product link' => ['product_slug' => ''],
    'a missing name' => ['name' => ' '],
    'a script link as a picture' => ['images' => ['plain' => 'javascript:alert(1)']],
    'a plain http picture' => ['gallery' => ['http://cdn.example.com/a.webp']],
    'a picture on another host written as a path' => ['gallery' => ['//evil.example.com/a.webp']],
    'a picture path that climbs out of the site' => ['images' => ['plain' => 'img/../../secret.png']],
    'more than 40 ingredient lines' => ['ingredients' => array_fill(0, 41, 'Water')],
] as $what => $bad) {
    zf_expect(zf_refuses(static fn () => jg_zf_product_normalize($bad + $input)), "A product with {$what} is refused.");
}
$seed = jg_zf_seed_data();
$seeded = 0;
foreach ((array) ($seed['products'] ?? []) as $seedProduct) {
    $clean = jg_zf_product_normalize($seedProduct);
    $seeded += (int) ($clean['id'] === $seedProduct['id'] && isset(JG_ZF_BRANDS[$clean['brand']]));
}
zf_expect($seeded === count($seed['products'] ?? []) && $seeded >= 7, "Every starter product in data/zerofoods-catalog-seed.json passes the same rules ({$seeded}).");

echo "9. What is still missing before checkout can open\n";
$live = [[
    'id' => 'zero-syrup', 'store' => 'zero', 'name' => 'ZERO Syrup', 'sizes' => [['id' => '250ml', 'label' => '250ml'], ['id' => '5l', 'label' => '5L']],
    'options' => [['id' => 'plain', 'name' => 'Plain', 'keys' => ['250ml' => 'syrup:plain:250ml', '5l' => 'syrup:plain:5l']]],
], [
    'id' => 'jg-jamu', 'store' => 'jenanggemi', 'name' => 'Jamu', 'sizes' => [['id' => '5sachet', 'label' => '5 Sachet'], ['id' => '30sachet', 'label' => '30 Sachet']],
    'options' => [['id' => 'jahe', 'name' => 'Jahe', 'keys' => ['5sachet' => 'jamu:jahe:5sachet', '30sachet' => 'jamu:jahe:30sachet']]],
]];
$readiness = jg_zf_readiness($live);
$steps = array_column($readiness['steps'], null, 'id');
zf_expect($readiness['ready'] === false && $readiness['live'] === false && $steps['signing_secret']['ok'] === true, 'A sandbox with only a signing secret is not ready.');
zf_expect($steps['duitku']['ok'] === false && $steps['biteship_token']['ok'] === false && $steps['biteship_origin']['ok'] === false && $steps['biteship_webhook']['ok'] === false, 'Each missing setting is named.');
zf_expect($steps['weights']['ok'] === false && $steps['weights']['missing'] === ['ZERO Syrup Plain 5L', 'Jamu Jahe 5 Sachet'], 'Product sizes with no real weight are listed by name (a sandbox estimate does not count): ' . json_encode($steps['weights']['missing']));
foreach (['JG_DUITKU_MERCHANT_CODE=D0001', 'JG_DUITKU_MERCHANT_KEY=key-kept-out-of-the-answer', 'JG_BITESHIP_API_TOKEN=biteship_test.token-kept-out', 'JG_BITESHIP_ORIGIN_ADDRESS=Jl. Jombor', 'JG_BITESHIP_ORIGIN_AREA_ID=IDNP5', 'JG_BITESHIP_ORIGIN_CONTACT_NAME=Zero Foods', 'JG_BITESHIP_WEBHOOK_SECRET=hook-secret-kept-out'] as $setting) {
    putenv($setting);
}
zf_expect(array_column(jg_zf_readiness($live)['steps'], 'ok', 'id')['biteship_origin'] === false, 'A pickup address without a phone is still incomplete.');
putenv('JG_BITESHIP_ORIGIN_CONTACT_PHONE=081200000000');
putenv('JG_ZERO_SHIPPING_WEIGHTS_JSON={"250ml":480,"550ml":900,"5l":5600}');
putenv('JG_ZEROFOODS_SHIPPING_WEIGHTS_JSON={"5sachet":180,"30sachet":820}');
$readiness = jg_zf_readiness($live);
zf_expect($readiness['ready'] === true && !in_array(false, array_column($readiness['steps'], 'ok'), true), 'With everything set it is ready.');
$text = json_encode($readiness);
zf_expect(!str_contains($text, 'kept-out') && !str_contains($text, 'zerofoods-commerce-test-secret'), 'The answer never carries a secret.');
putenv('JG_ZERO_COMMERCE_SIGNING_SECRET=short');
zf_expect(array_column(jg_zf_readiness($live)['steps'], 'ok', 'id')['signing_secret'] === false, 'A short signing secret does not count.');

if ($failures > 0) {
    fwrite(STDERR, "zerofoods-commerce-test: {$failures} failure(s) in {$checks} checks\n");
    exit(1);
}
echo "zerofoods-commerce-test: ok ({$checks} checks)\n";
