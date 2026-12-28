<?php
declare(strict_types=1);

// Campaigns of ad costs in Accounting, through the real API on a private database.

require __DIR__ . '/fixtures/marketing-lab.php';
$lab = MarketingLab::start('marketing-campaign-costs-test');
require $lab->root . '/marketing-bootstrap.php';

// ---- Pure arithmetic: the parts of a bill always add up ----
lab_same([[7 => ['A' => 1, 'B' => 1], 8 => ['A' => 1, 'B' => 1], 9 => ['A' => 1]], []], jg_marketing_split_over_payments(['A' => 3, 'B' => 2], 5, [7 => 2, 8 => 2, 9 => 1]), 'Odd rupiah stay inside the payment.');
lab_same([[1 => ['A' => 500]], ['A' => 500]], jg_marketing_split_over_payments(['A' => 1000], 2000, [1 => 1000]), 'A half payment carries half of the campaign.');
lab_same([1333333333333333333, 1000000000000000000], jg_marketing_muldiv(2000000000000000000, 2000000000000000000, 3000000000000000000), 'Large products must not overflow.');
mt_srand(20261228);
for ($round = 0; $round < 3000; $round++) {
    $total = mt_rand(1, 10 ** mt_rand(1, 12));
    $links = [];
    for ($left = $total, $i = mt_rand(1, 4); $i > 0; $i--) {
        $amount = mt_rand(0, $left);
        if ($amount > 0) $links['C' . $i] = $amount;
        $left -= $amount;
    }
    $payments = [];
    for ($left = $total; count($payments) < 4; $left -= end($payments)) $payments[] = mt_rand(0, $left);
    $payments[] = $total - array_sum($payments);
    [$parts, $open] = jg_marketing_split_over_payments($links, $total, $payments);
    $sum = [];
    foreach ($parts as $id => $part) {
        lab_check(array_sum($part) <= $payments[$id] && ($part === [] || min($part) > 0), 'A payment cannot carry more than it is worth.');
        foreach ($part as $code => $amount) $sum[$code] = ($sum[$code] ?? 0) + $amount;
    }
    ksort($sum);
    ksort($links);
    lab_check($sum === $links && $open === [], 'A paid bill gives every campaign exactly its amount.');
    [$half, $rest] = jg_marketing_split_over_payments($links, $total, array_slice($payments, 0, 2));
    foreach ($links as $code => $amount) lab_same($amount, ($half[0][$code] ?? 0) + ($half[1][$code] ?? 0) + ($rest[$code] ?? 0), 'Paid and unpaid parts add up.');
}
foreach (['ZERO' => 'zero', 'Jenang Gemi' => 'jenang-gemi', 'JG' => 'jenang-gemi', 'ZFIT' => 'zfit', 'General / Shared' => '', '' => '', 'Superfoods' => '', 'Other' => ''] as $name => $key) {
    lab_same($key, jg_marketing_brand_key($name), 'Brand of "' . $name . '"');
}

// ---- The API ----
$lab->serve();
$lab->signIn();
$db = $lab->db;
$get = static function (string $action, string $query = '') use ($lab): array {
    $answer = $lab->request('GET', '/api/accounting/?action=' . $action . $query);
    lab_check($answer['status'] === 200, $action . ' answered ' . $answer['status'] . ': ' . substr($answer['text'], 0, 300));
    return $answer['json']['data'];
};
$post = static function (int $status, array $body) use ($lab): array {
    $answer = $lab->request('POST', '/api/accounting/', $body);
    lab_check($answer['status'] === $status, $body['action'] . ' answered ' . $answer['status'] . ' instead of ' . $status . ': ' . substr($answer['text'], 0, 400));
    return $status < 300 ? $answer['json']['data']['result'] : $answer['json'];
};
$refused = static function (array $body, string $words, string $field = 'campaign_allocations') use ($post): void {
    $answer = $post(422, $body);
    lab_same($field, $answer['errors'][0]['field'] ?? null, 'The refusal must name the field: ' . json_encode($answer));
    lab_check(str_contains((string) json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $words), 'The refusal must say "' . $words . '": ' . json_encode($answer, JSON_UNESCAPED_UNICODE));
};
$count = static fn (string $sql): int => (int) $db->query('SELECT COUNT(*) FROM ' . $sql)->fetchColumn();

$accounts = array_column($get('accounts')['accounts'], 'id', 'account_key');
$categories = array_column($get('categories')['categories'], 'id', 'category_key');
$bank = (int) $accounts['bca-main'];
$jakarta = new DateTimeZone('Asia/Jakarta');
$month = (new DateTimeImmutable('first day of last month', $jakarta))->format('Y-m'); // over, so nothing here is in the future
$nextMonth = (new DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m');
$expense = static fn (array $more = []): array => $more + ['action' => 'create_transaction', 'type' => 'expense', 'transaction_date' => $month . '-10', 'amount' => 1000000,
    'account_id' => $bank, 'category_id' => $categories['meta-ads'], 'counterparty_name' => 'Meta', 'brand' => 'ZERO', 'receipt_status' => 'not_required'];
$bill = static fn (array $more = []): array => $more + ['action' => 'create_bill', 'issue_date' => $month . '-05', 'due_date' => $month . '-20', 'total_amount' => 1000000,
    'category_id' => $categories['meta-ads'], 'vendor_name' => 'Agency', 'brand' => 'ZERO'];
$row = static function (string $kind, int $id) use ($get): array {
    foreach ($kind === 'bill' ? $get('bill', '&id=' . $id) : $get('transaction', '&id=' . $id) as $value) {
        if (is_array($value) && (int) ($value['id'] ?? 0) === $id) return $value;
        if (is_array($value) && is_array($value[0] ?? null) && (int) $value[0]['id'] === $id) return $value[0];
    }
    throw new RuntimeException('The ' . $kind . ' is missing.');
};
$links = static fn (array $row): array => array_column($row['campaign_allocations'], 'amount', 'campaign_code');

// Without a campaign list everything works as before.
$before = (int) $post(201, $expense())['id'];
$oldBill = (int) $post(201, $bill())['id'];
$post(201, ['action' => 'update_transaction', 'transaction_id' => $before, 'amount' => 1100000]);
lab_same([], $get('marketing_campaigns')['campaigns'], 'No campaigns yet.');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 5]]]), 'does not know campaign ZERO-0001');
lab_same(['none', []], [$row('transaction', $before)['campaign_state'], $row('transaction', $before)['campaign_allocations']], 'An ad cost without a campaign.');

$campaign = $db->prepare('INSERT INTO marketing_campaigns (code, brand_key, name, status, starts_on, ends_on, version, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, UTC_TIMESTAMP(6))');
foreach ([
    ['ZERO-0001', 'zero', 'Kopi Tanpa Gula', 'active', $month . '-01', $month . '-28'],
    ['ZERO-0002', 'zero', 'Old launch', 'ended', '2025-01-01', '2025-02-01'],
    ['ZERO-0003', 'zero', 'An idea', 'draft', null, null],
    ['JG-0001', 'jenang-gemi', 'Diet week', 'active', $month . '-01', null],
    ['ZFIT-0001', 'zfit', 'Gym', 'paused', $month . '-01', null],
] as $values) $campaign->execute($values);

$list = $get('marketing_campaigns');
lab_same(['ZERO-0001', 'JG-0001', 'ZFIT-0001', 'ZERO-0003', 'ZERO-0002'], array_column($list['campaigns'], 'code'), 'Active first, then paused, drafts and old ones last.');
lab_same(['code' => 'JG-0001', 'brand_key' => 'jenang-gemi', 'brand_name' => 'Jenang Gemi', 'name' => 'Diet week', 'status' => 'active', 'starts_on' => $month . '-01', 'ends_on' => null], $list['campaigns'][1], 'The fields of a campaign.');
$bucket = array_column($get('pnl_category_settings')['category_settings'], 'pnl_bucket', 'category_id');
lab_check($list['ad_category_ids'] !== [] && in_array((int) $categories['meta-ads'], $list['ad_category_ids'], true), 'Meta Ads is an ad category.');
foreach ($bucket as $id => $value) {
    lab_same($value === 'ad_cost', in_array((int) $id, $list['ad_category_ids'], true), 'Ad categories follow the Profit and Loss settings.');
    lab_same($value === 'marketing', in_array((int) $id, $list['marketing_category_ids'], true), 'Marketing categories follow the Profit and Loss settings.');
}

// A new ad cost needs a campaign, or somebody who says that it has none.
$rows = $count('accounting_transactions');
$refused($expense(), 'Choose a campaign for this ad spend, or mark it as not for a campaign.');
$refused($bill(), 'Choose a campaign for this ad spend, or mark it as not for a campaign.');
$refused($expense(['campaign_allocations' => []]), 'Choose a campaign for this ad spend');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 600000], ['campaign_code' => 'ZERO-0002', 'amount' => 400001]]]), 'Rp 1.000.001');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 1], ['campaign_code' => 'ZERO-0001', 'amount' => 1]]]), 'twice');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 0]]]), 'whole rupiah');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => -5]]]), 'whole rupiah');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => '12,5']]]), 'whole rupiah');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001'], ['campaign_code' => 'ZERO-0002']]]), 'Enter an amount for every campaign.');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-9999', 'amount' => 5]]]), 'does not know campaign ZERO-9999');
$refused($expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 5]], 'campaign_exempt' => ['note' => 'no']]), 'Not both');
$refused($expense(['campaign_allocations' => '{broken']), 'could not be read');
$refused($expense(['brand' => 'Jenang Gemi', 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 5]]]), 'This entry is for Jenang Gemi, but');
$refused($expense(['category_id' => $categories['internet'] ?? $categories['shipping-cost'] ?? $categories['bank-fees'], 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 5]]]), 'Only costs in an ad or marketing category');
lab_same($rows, $count('accounting_transactions'), 'A refused entry is not saved at all.');
$vendors = $count('accounting_counterparties');
$refused($bill(['vendor_name' => 'Agnecy']), 'Choose a campaign for this ad spend');
$refused($expense(['counterparty_name' => 'Mteta']), 'Choose a campaign for this ad spend');
$refused(['action' => 'update_bill', 'bill_id' => $oldBill, 'vendor_id' => 0, 'vendor_name' => 'Agnecy'], 'Choose a campaign for this ad spend');
$refused(['action' => 'update_transaction', 'transaction_id' => $before, 'counterparty_id' => 0, 'counterparty_name' => 'Mteta'], 'Choose a campaign for this ad spend');
lab_same($vendors, $count('accounting_counterparties'), 'Its new vendor is not kept either.');
// A page that was open before the campaigns came has no field for them. It is told to load again; a page with the field is not.
foreach ([$expense(), $bill(), ['action' => 'update_transaction', 'transaction_id' => $before, 'notes' => 'Only a note']] as $old) $refused($old, 'If you see no field for it, reload the page.');
lab_check(!str_contains((string) json_encode($post(422, $expense(['campaign_allocations' => []]))), 'reload'), 'This page has the field.');

$whole = (int) $post(201, $expense(['campaign_allocations' => [['campaign_code' => 'zero-0001']]]))['id'];
$part = (int) $post(201, $expense(['amount' => 900000, 'campaign_allocations' => json_encode([['campaign_code' => 'ZERO-0001', 'amount' => '300.000']])]))['id'];
$none = (int) $post(201, $expense(['amount' => 50000, 'campaign_allocations' => '', 'campaign_exempt' => '{"note":"Account  verification"}']))['id'];
$shared = (int) $post(201, $expense(['amount' => 700000, 'brand' => 'General / Shared', 'campaign_allocations' => [
    ['campaign_code' => 'ZERO-0001', 'amount' => 400000], ['campaign_code' => 'JG-0001', 'amount' => 300000]]]))['id'];
lab_same(['assigned', ['ZERO-0001' => 1000000]], [$row('transaction', $whole)['campaign_state'], $links($row('transaction', $whole))], 'One campaign without an amount has the whole entry.');
lab_same(['part', ['ZERO-0001' => 300000]], [$row('transaction', $part)['campaign_state'], $links($row('transaction', $part))], 'A part of the entry.');
lab_same(['exempt', 'Account verification', []], [$row('transaction', $none)['campaign_state'], $row('transaction', $none)['campaign_note'], $row('transaction', $none)['campaign_allocations']], 'Marked as not for a campaign.');
lab_same(['assigned', ['ZERO-0001' => 400000, 'JG-0001' => 300000]], [$row('transaction', $shared)['campaign_state'], $links($row('transaction', $shared))], 'A shared entry over two brands.');
lab_same(['campaign_code' => 'JG-0001', 'campaign_name' => 'Diet week', 'brand_key' => 'jenang-gemi', 'amount' => 300000], $row('transaction', $shared)['campaign_allocations'][1], 'The fields of one link.');

// Other marketing may have a campaign, but does not need one.
$marketing = (int) array_search('marketing', $bucket, true);
$content = (int) $post(201, $expense(['category_id' => $marketing, 'amount' => 200000]))['id'];
lab_same('not_ads', $row('transaction', $content)['campaign_state'], 'Other marketing is not asked for a campaign.');
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $content, 'allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 200000]]]);
lab_same('assigned', $row('transaction', $content)['campaign_state'], 'Other marketing with a campaign.');

// Edits.
$post(201, ['action' => 'update_transaction', 'transaction_id' => $whole, 'amount' => 1250000]);
lab_same(['ZERO-0001' => 1250000], $links($row('transaction', $whole)), 'One campaign with the whole entry follows a corrected amount.');
$refused(['action' => 'update_transaction', 'transaction_id' => $shared, 'amount' => 600000], 'Change the campaign amounts too.');
$refused(['action' => 'update_transaction', 'transaction_id' => $shared, 'brand' => 'ZERO'], 'This entry is for ZERO, but');
lab_same([700000, 'General / Shared'], [$row('transaction', $shared)['amount'], $row('transaction', $shared)['brand']], 'A refused edit changes nothing.');
$post(201, ['action' => 'update_transaction', 'transaction_id' => $shared, 'amount' => 800000]);
lab_same('part', $row('transaction', $shared)['campaign_state'], 'More money than campaigns leaves a part open.');
$post(201, ['action' => 'update_transaction', 'transaction_id' => $none, 'amount' => 60000]);
lab_same('exempt', $row('transaction', $none)['campaign_state'], 'The mark stays when the entry is corrected.');
$refused(['action' => 'update_transaction', 'transaction_id' => $before, 'amount' => 1200000], 'Choose a campaign for this ad spend');
$post(201, ['action' => 'update_transaction', 'transaction_id' => $before, 'amount' => 1200000, 'campaign_exempt' => ['note' => 'Before campaigns']]);
$other = (int) ($categories['internet'] ?? $categories['shipping-cost'] ?? $categories['bank-fees']);
$post(201, ['action' => 'update_transaction', 'transaction_id' => $content, 'category_id' => $other]);
lab_same([0, 'not_ads'], [$count('accounting_campaign_allocations WHERE entity_type = "transaction" AND entity_id = ' . $content), $row('transaction', $content)['campaign_state']], 'A cost that is no longer marketing loses its campaign.');

// A bill in two payments, over two months. The campaign counts once, in the parts that were paid.
$agency = (int) $post(201, $bill(['total_amount' => 1000001, 'brand' => '', 'campaign_allocations' => [
    ['campaign_code' => 'ZERO-0001', 'amount' => 600000], ['campaign_code' => 'JG-0001', 'amount' => 300001]]]))['id'];
lab_same('part', $row('bill', $agency)['campaign_state'], 'A bill with a part of it on campaigns.');
$pay = static fn (int $id, int $amount, string $day): array => $post(201, ['action' => 'mark_bill_paid', 'bill_id' => $id, 'amount' => $amount, 'account_id' => $bank, 'payment_date' => $day, 'receipt_status' => 'not_required']);
$pay($agency, 333334, $month . '-12');
$pay($agency, 666667, $nextMonth . '-01');
$costs = static fn (string $from, string $to): array => jg_marketing_cost_rows($db, $from, $to);
require_once $lab->root . '/accounting-bootstrap.php';
$paid = array_values(array_filter($costs($month, $nextMonth), static fn (array $row): bool => $row['entity_type'] === 'bill' && $row['entity_id'] === $agency));
lab_same([333334, 666667], array_column($paid, 'amount'), 'Two payments, and no third row for the bill itself.');
lab_same([600000, 300001], [$paid[0]['links']['ZERO-0001'] + $paid[1]['links']['ZERO-0001'], $paid[0]['links']['JG-0001'] + $paid[1]['links']['JG-0001']], 'The payments share the campaigns without losing a rupiah.');
lab_same($paid[1], array_values(array_filter($costs($nextMonth, $nextMonth), static fn (array $row): bool => $row['entity_id'] === $agency && $row['entity_type'] === 'bill'))[0], 'A month on its own gives the same parts as both months together.');
lab_same(0, count(array_filter($costs($month, $nextMonth), static fn (array $cost): bool => $cost['entity_type'] === 'transaction' && $row('transaction', $cost['entity_id'])['type'] === 'bill_payment')), 'The payment entry itself never appears.');

// Every month that has open entries is named with their number, also when the list itself is cut. This bill is open in both months.
foreach ([500, 1] as $limit) {
    $list = jg_marketing_unmatched($db, null, $limit);
    ksort($list['months']);
    lab_same([min(3, $limit), 3, [$month => 3, $nextMonth => 1]], [count($list['items']), count($list['items']) + $list['more'], $list['months']], 'The open entries of every month.');
}
foreach ([$month => 3, $nextMonth => 1] as $each => $number) lab_same([[$each => $number], $number], [$get('marketing_unmatched', '&month=' . $each)['months'], count($get('marketing_unmatched', '&month=' . $each)['items'])], 'The same number when only ' . $each . ' is read.');

// A paid bill cannot change its total, but its campaigns can change.
$refused(['action' => 'save_campaign_allocations', 'entity_type' => 'bill', 'entity_id' => $agency, 'allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 1000002]]], 'Rp 1.000.002');
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'bill', 'entity_id' => $agency, 'allocations' => [['campaign_code' => 'JG-0001', 'amount' => 1000001]]]);
lab_same(['assigned', ['JG-0001' => 1000001]], [$row('bill', $agency)['campaign_state'], $links($row('bill', $agency))], 'A paid bill gets other campaigns.');
$payment = (int) $db->query('SELECT transaction_id FROM accounting_bill_payments WHERE bill_id = ' . $agency . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
$refused(['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $payment, 'allocations' => [['campaign_code' => 'JG-0001', 'amount' => 5]]], 'Choose the campaign on the bill', 'entity_id');

// One item per open entry, and totals that equal the ads in Profit and Loss.
$adsInProfitAndLoss = static function (string $month, string $cost = 'ad_cost') use ($get): int {
    $row = $get('pnl_summary', '&year=' . substr($month, 0, 4))['months'][(int) substr($month, 5) - 1];
    lab_same((int) substr($month, 5), (int) $row['month'], 'The month in Profit and Loss.');
    return (int) $row[$cost];
};
foreach ([$month, $nextMonth] as $each) {
    $open = $get('marketing_unmatched', '&month=' . $each);
    lab_same($adsInProfitAndLoss($each), $open['totals']['spend'], 'The spend of ' . $each . ' equals the ads in Profit and Loss.');
    lab_same($open['totals']['spend'], $open['totals']['allocated'] + $open['totals']['exempt'] + $open['totals']['unassigned'], 'Nothing is missing from the totals.');
    lab_same($open['totals']['unassigned'], array_sum(array_column($open['items'], 'unassigned')), 'Every open rupiah is in the list.');
}
$open = $get('marketing_unmatched', '&month=' . $month);
lab_same([[$shared, 400000 + 300000, 100000], [$part, 300000, 600000]], array_map(static fn (array $item): array => [$item['entity_id'], $item['allocated'], $item['unassigned']], $open['items']), 'Only entries that still need a campaign, the newest first.');
lab_same('Only a part of it has a campaign.', $open['items'][0]['reason'], 'The reason in plain words.');
lab_same('ZERO-0001', $open['items'][1]['suggested'], 'The only ZERO campaign of that day is suggested.');
$pay($oldBill, 1000000, $month . '-21');
$items = array_column($get('marketing_unmatched')['items'], null, 'entity_id');
lab_same(['bill', 1000000, 'No campaign was chosen.', 'ZERO-0001'], [$items[$oldBill]['entity_type'], $items[$oldBill]['unassigned'], $items[$oldBill]['reason'], $items[$oldBill]['suggested']], 'A bill from before the campaigns is listed once it is paid.');

// The other marketing costs stand beside the ads, with the same figures of their own. What is said about ads stays as it is.
$lists = static fn (): array => array_map(static fn (string $query): array => $get('marketing_unmatched', $query), ['', '&month=' . $month, '&month=' . $nextMonth]);
$ads = static fn (array $lists): array => array_map(static fn (array $list): array => array_diff_key($list, ['other_costs' => 1]), $lists);
$before = $lists();
lab_same(array_fill(0, 3, ['items' => [], 'totals' => ['spend' => 0, 'allocated' => 0, 'exempt' => 0, 'unassigned' => 0], 'more' => 0, 'months' => []]), array_column($before, 'other_costs'), 'There are none yet.');
$creator = (int) $post(201, $expense(['category_id' => $marketing, 'amount' => 61000, 'counterparty_name' => 'Rara Kitchen']))['id'];
$studio = (int) $post(201, $bill(['category_id' => $marketing, 'total_amount' => 900000, 'vendor_name' => 'Studio Lestari', 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 300000]]]))['id'];
$pay($studio, 450000, $month . '-20');
$pay($studio, 450000, $nextMonth . '-02');
$after = $lists();
lab_same($ads($before), $ads($after), 'The list of ads does not change.');
[$all, $first, $second] = array_column($after, 'other_costs');
$short = static fn (array $list): array => array_map(static fn (array $item): array => [$item['entity_type'], $item['entity_id'], $item['amount'], $item['allocated'], $item['unassigned'], $item['suggested']], $list['items']);
lab_same([['bill', $studio, 900000, 300000, 600000, 'ZERO-0001'], ['transaction', $creator, 61000, 0, 61000, 'ZERO-0001']], $short($all), 'The same items as for ads.');
lab_same([[$month => 2, $nextMonth => 1], [$month => 2], [$nextMonth => 1]], array_map(static function (array $list): array { ksort($list['months']); return $list['months']; }, [$all, $first, $second]), 'Every month that has open ones.');
foreach ([$month => $first, $nextMonth => $second] as $each => $list) {
    lab_same($adsInProfitAndLoss($each, 'marketing_other'), $list['totals']['spend'], 'The spend of ' . $each . ' equals the other marketing in Profit and Loss.');
    lab_same([$list['totals']['spend'], $list['totals']['unassigned']], [$list['totals']['allocated'] + $list['totals']['exempt'] + $list['totals']['unassigned'], array_sum(array_column($list['items'], 'unassigned'))], 'Nothing is missing from the totals.');
}
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $creator, 'allocations' => [], 'no_campaign' => true, 'note' => 'A gift']);
$list = $get('marketing_unmatched', '&month=' . $month)['other_costs'];
lab_same(['exempt', 61000, [$studio]], [$row('transaction', $creator)['campaign_state'], $list['totals']['exempt'], array_column($list['items'], 'entity_id')], 'Marked as not for a campaign, it leaves the list.');
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $creator, 'allocations' => []]);
lab_same($after, $lists(), 'And it is back when that is taken back.');

// Remove: the campaigns stay on the entry, but no longer count.
$remove = static fn (string $kind, int $id): array => $post(201, ['action' => 'void_' . $kind, $kind . '_id' => $id, 'admin_key' => MarketingLab::CODE,
    'confirmation' => 'REMOVE ' . strtoupper($kind) . ' ' . $id, 'removal_reason' => 'Entered twice by mistake']);
$spend = $adsInProfitAndLoss($month);
$remove('transaction', $whole);
lab_same($spend - 1250000, $adsInProfitAndLoss($month), 'Profit and Loss drops the removed entry.');
lab_same($spend - 1250000, $get('marketing_unmatched', '&month=' . $month)['totals']['spend'], 'So does the campaign list.');
lab_same(1, $count('accounting_campaign_allocations WHERE entity_type = "transaction" AND entity_id = ' . $whole), 'The link of a removed entry is kept.');
$gone = array_values(array_filter($costs($month, $month), static fn (array $cost): bool => $cost['id'] === 'txn:' . $whole))[0];
lab_same(['void', false, ['ZERO-0001' => 1250000]], [$gone['status'], $gone['counted'], $gone['links']], 'A removed entry stays visible and does not count.');
$refused(['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $whole, 'allocations' => []], 'was removed', 'entity_id');
$remove('transaction', $payment);
lab_same([333334], array_column(array_filter($costs($month, $nextMonth), static fn (array $cost): bool => $cost['counted'] && $cost['entity_type'] === 'bill' && $cost['entity_id'] === $agency), 'amount'), 'A removed payment stops counting.');
lab_same(0, $get('marketing_unmatched', '&month=' . $nextMonth)['totals']['spend'], 'Nothing is left in the next month.');
$emptyBill = (int) $post(201, $bill(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
$remove('bill', $emptyBill);
$refused(['action' => 'save_campaign_allocations', 'entity_type' => 'bill', 'entity_id' => $emptyBill, 'no_campaign' => true], 'was removed', 'entity_id');

// Paid, the payment removed, and paid again: the second payment has the whole campaign.
$twice = (int) $post(201, $bill(['total_amount' => 400000, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 250000]]]))['id'];
$pay($twice, 400000, $month . '-22');
$remove('transaction', (int) $db->query('SELECT transaction_id FROM accounting_bill_payments WHERE bill_id = ' . $twice)->fetchColumn());
$pay($twice, 400000, $month . '-23');
lab_same([['void', false, ['ZERO-0001' => 250000]], ['posted', true, ['ZERO-0001' => 250000]]],
    array_map(static fn (array $cost): array => [$cost['status'], $cost['counted'], $cost['links']], array_values(array_filter($costs($month, $month), static fn (array $cost): bool => $cost['entity_type'] === 'bill' && $cost['entity_id'] === $twice))),
    'A removed payment takes nothing away from the next one.');

// The same with a correction in between. The bill is late, so its warning comes back, and the next payment closes it again.
$warnings = static fn (string $kind, int $id): array => array_column($db->query('SELECT status FROM accounting_review_queue WHERE entity_type = "' . $kind . '" AND entity_id = ' . $id . ' ORDER BY id')->fetchAll(), 'status');
$remove('transaction', (int) $db->query('SELECT MAX(transaction_id) FROM accounting_bill_payments WHERE bill_id = ' . $twice)->fetchColumn());
$post(201, ['action' => 'update_bill', 'bill_id' => $twice, 'notes' => 'From the other account']);
lab_check(in_array('open', $warnings('bill', $twice), true), 'The bill is late again.');
$pay($twice, 400000, $month . '-24');
lab_same(['paid', ['resolved']], [$row('bill', $twice)['status'], $warnings('bill', $twice)], 'A bill can be paid as often as its payment was removed.');
$large = (int) $post(201, $expense(['amount' => 10000000, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
foreach (['A first look', 'A second look'] as $note) {
    $post(201, ['action' => 'mark_review_resolved', 'review_id' => (int) $db->query('SELECT id FROM accounting_review_queue WHERE entity_type = "transaction" AND status = "open" AND entity_id = ' . $large)->fetchColumn()]);
    $post(201, ['action' => 'update_transaction', 'transaction_id' => $large, 'notes' => $note]);
}
$remove('transaction', $large);
lab_same(['resolved'], $warnings('transaction', $large), 'A large ad cost that was checked twice can still be removed.');

// Data from before has such a warning twice, resolved and open. Everything that resolves it works, and what is still open stays.
$alsoResolved = static fn (string $kind, int $id): int => (int) $db->exec('INSERT INTO accounting_review_queue (entity_type, entity_id, severity, issue_key, issue_message, status, resolved_at)
    SELECT entity_type, entity_id, severity, issue_key, issue_message, "resolved", "2026-01-01 00:00:00" FROM accounting_review_queue WHERE status = "open" AND entity_type = "' . $kind . '" AND entity_id = ' . $id);
$issues = static fn (string $kind, int $id): array => $db->query('SELECT CONCAT(issue_key, " ", status, IF(resolved_at < "2026-01-02", " before", "")) FROM accounting_review_queue
    WHERE entity_type = "' . $kind . '" AND entity_id = ' . $id . ' ORDER BY issue_key, status')->fetchAll(PDO::FETCH_COLUMN);
$resolve = static fn (string $kind, int $id, string $issue, string $status = 'open'): array => $post(201, ['action' => 'mark_review_resolved', 'review_id' => (int) $db->query('SELECT id FROM accounting_review_queue
    WHERE entity_type = "' . $kind . '" AND entity_id = ' . $id . ' AND issue_key = "' . $issue . '" AND status = "' . $status . '"')->fetchColumn()]);
$late = (int) $post(201, $bill(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
$alsoResolved('bill', $late);
lab_same(['overdue_bill open', 'overdue_bill resolved before'], $issues('bill', $late), 'A late bill with both.');
$pay($late, 1000000, $month . '-25');
lab_same(['paid', ['overdue_bill resolved']], [$row('bill', $late)['status'], $issues('bill', $late)], 'It can be paid.');
$remove('transaction', (int) $db->query('SELECT MAX(transaction_id) FROM accounting_bill_payments WHERE bill_id = ' . $late)->fetchColumn());
$db->exec('INSERT INTO accounting_review_queue (entity_type, entity_id, issue_key, issue_message) VALUES ("bill", ' . $late . ', "missing_attachment", "Older versions asked for a receipt of a bill")');
$alsoResolved('bill', $late);
$post(201, ['action' => 'update_bill', 'bill_id' => $late, 'notes' => 'Corrected']);
lab_same(['missing_attachment resolved', 'overdue_bill open'], array_values(array_diff($issues('bill', $late), ['overdue_bill resolved'])), 'A correction brings the warning back, and resolves the one that is not asked any more.');
$db->exec('DELETE FROM accounting_review_queue WHERE status = "resolved" AND issue_key = "overdue_bill" AND entity_type = "bill" AND entity_id = ' . $late);
$alsoResolved('bill', $late);
$resolve('bill', $late, 'overdue_bill', 'resolved');
lab_check(in_array('overdue_bill open', $issues('bill', $late), true), 'Whoever still sees the older one does not resolve the new one.');
$resolve('bill', $late, 'overdue_bill');
lab_same(['missing_attachment resolved', 'overdue_bill resolved'], $issues('bill', $late), 'The button Resolve works.');
$large = (int) $post(201, $expense(['amount' => 12000000, 'counterparty_name' => '', 'campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
$alsoResolved('transaction', $large);
$resolve('transaction', $large, 'high_amount');
lab_same(['high_amount resolved', 'missing_vendor open', 'missing_vendor resolved before'], $issues('transaction', $large), 'The other warning of the entry stays.');
$remove('transaction', $large);
lab_same(['high_amount resolved', 'missing_vendor resolved'], $issues('transaction', $large), 'It can be removed.');

// An open bill that is corrected.
$open = (int) $post(201, $bill(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
$post(201, ['action' => 'update_bill', 'bill_id' => $open, 'total_amount' => 1300000] + $bill());
lab_same([1300000, ['ZERO-0001' => 1300000]], [$row('bill', $open)['total_amount'], $links($row('bill', $open))], 'One campaign with the whole bill follows a corrected total.');
$post(201, ['action' => 'update_bill', 'bill_id' => $open, 'total_amount' => 1300000, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 700000], ['campaign_code' => 'ZERO-0002', 'amount' => 500000]]] + $bill());
$refused(['action' => 'update_bill', 'bill_id' => $open, 'total_amount' => 1100000] + $bill(), 'Rp 1.200.000');
lab_same([1300000, 'part'], [$row('bill', $open)['total_amount'], $row('bill', $open)['campaign_state']], 'A refused edit of a bill changes nothing.');

// Suggestions: a code that somebody wrote in the entry, and what the same vendor had last.
$cleared = static function (array $more) use ($post, $expense): int {
    $id = (int) $post(201, $expense($more + ['campaign_exempt' => ['note' => '']]))['id'];
    $post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $id, 'allocations' => []]);
    return $id;
};
$written = $cleared(['notes' => 'Late charge for zero-0002']);
$post(201, $expense(['counterparty_name' => 'Studio', 'brand' => 'General / Shared', 'transaction_date' => $month . '-08', 'campaign_allocations' => [['campaign_code' => 'JG-0001']]]));
$sameVendor = $cleared(['counterparty_name' => 'Studio', 'brand' => 'General / Shared']);
$newVendor = $cleared(['counterparty_name' => 'Somebody new', 'brand' => 'General / Shared']);
$items = array_column($get('marketing_unmatched', '&month=' . $month)['items'], 'suggested', 'entity_id');
lab_same(['ZERO-0002', 'JG-0001', null], [$items[$written], $items[$sameVendor], $items[$newVendor]], 'A suggestion only when there is a reason for one.');

// The brand of a cost is found like in Profit and Loss: the bill or the entry first, then the account that paid.
$noBrand = (int) $post(201, $expense(['brand' => '', 'campaign_exempt' => ['note' => '']]))['id'];
$brandOf = static fn (int $id, string $type): string => array_values(array_filter($costs($month, $month), static fn (array $cost): bool => $cost['entity_type'] === $type && $cost['entity_id'] === $id))[0]['brand'];
$accountBrand = $db->query('SELECT brand FROM accounting_accounts WHERE id = ' . $bank)->fetchColumn();
$setBrand = static fn (mixed $brand): bool => $db->prepare('UPDATE accounting_accounts SET brand = ? WHERE id = ?')->execute([$brand, $bank]);
$setBrand('ZFIT');
lab_same(['zfit', 'zero', 'zero'], [$brandOf($noBrand, 'transaction'), $brandOf($part, 'transaction'), $brandOf($oldBill, 'bill')], 'The brand of the account is only used when the entry has none.');
$setBrand($accountBrand);

// The entry and its campaigns are saved together, or not at all.
$db->exec('ALTER TABLE accounting_campaign_allocations RENAME COLUMN created_at TO parked');
$rows = [$count('accounting_transactions'), $count('accounting_bills'), $count('accounting_audit_log')];
$post(500, $expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]));
$post(500, $bill(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]));
lab_same($rows, [$count('accounting_transactions'), $count('accounting_bills'), $count('accounting_audit_log')], 'No entry without its campaigns.');
$db->exec('ALTER TABLE accounting_campaign_allocations RENAME COLUMN parked TO created_at');

// Clearing and marking from the list, the audit log, and the campaign fields in the ledger.
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $part, 'no_campaign' => true, 'note' => 'Test']);
lab_same(['exempt', 'Test'], [$row('transaction', $part)['campaign_state'], $row('transaction', $part)['campaign_note']], 'Marked from the list.');
$post(201, ['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => $part, 'allocations' => []]);
lab_same('none', $row('transaction', $part)['campaign_state'], 'The mark is gone again.');
$refused(['action' => 'save_campaign_allocations', 'entity_type' => 'transaction', 'entity_id' => 999999, 'allocations' => []], 'does not exist', 'entity_id');
lab_same(3, $count('accounting_audit_log WHERE entity_type = "transaction" AND action = "link_campaign" AND entity_id = ' . $part), 'Every change of campaigns is in the audit log.');
$ledger = $get('activity_ledger', '&month=' . $month)['ledger'];
lab_check($ledger !== [] && count(array_filter($ledger, static fn (array $row): bool => !isset($row['campaign_state']) && in_array($row['kind'], ['transaction', 'bill'], true))) === 0, 'The ledger shows the campaign state.');

// An entry with a receipt file is sent as a form. Lists arrive as JSON text there.
$form = static function (array $fields, int $status = 201) use ($lab): ?array {
    $fields += ['receipt_status' => 'attached'];
    $parts = '';
    foreach ($fields as $name => $value) $parts .= "--lab\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n" . (is_array($value) ? json_encode($value) : $value) . "\r\n";
    $parts .= "--lab\r\nContent-Disposition: form-data; name=\"receipt_files[]\"; filename=\"receipt.png\"\r\nContent-Type: image/png\r\n\r\n"
        . base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==') . "\r\n--lab--\r\n";
    $answer = $lab->request('POST', '/api/accounting/', $parts, ['Content-Type: multipart/form-data; boundary=lab']);
    lab_same($status, $answer['status'], 'An entry as a form: ' . substr($answer['text'], 0, 300));
    return $answer['json']['data']['result'] ?? $answer['json'];
};
$fields = array_diff_key($expense(['amount' => 800000]), ['receipt_status' => 1, 'campaign_exempt' => 1]);
$withReceipt = (int) $form($fields + ['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 500000]]])['id'];
lab_same(['part', 500000, 1], [$row('transaction', $withReceipt)['campaign_state'], $row('transaction', $withReceipt)['campaign_allocations'][0]['amount'], $count('accounting_receipt_files WHERE entity_type = "transaction" AND entity_id = ' . $withReceipt)], 'A receipt and a campaign in one step.');
$form(['action' => 'update_transaction', 'transaction_id' => $withReceipt, 'campaign_exempt' => ['note' => 'Form']] + $fields);
lab_same(['exempt', 'Form'], [$row('transaction', $withReceipt)['campaign_state'], $row('transaction', $withReceipt)['campaign_note']], 'The mark arrives as text too.');
$before = $count('accounting_transactions');
lab_same('campaign_allocations', $form($fields, 422)['errors'][0]['field'], 'A form without a campaign is refused like any other entry.');
lab_same($before, $count('accounting_transactions'), 'And nothing of it is saved.');

$missing = (int) $post(201, $expense(['receipt_status' => 'missing', 'campaign_exempt' => ['note' => 'Form']]))['id'];
$alsoResolved('transaction', $missing);
$form(['action' => 'update_transaction', 'transaction_id' => $missing, 'campaign_exempt' => ['note' => 'Form']] + $fields);
lab_check(!in_array('missing_receipt open', $issues('transaction', $missing), true), 'A receipt that arrives ends the warning about it, also when there is one from before.');

// Several people save at the same moment. Nobody is refused by the database, and nothing is undone.
$ads = static fn (int $amount): array => ['amount' => $amount, 'total_amount' => $amount, 'campaign_allocations' => [['campaign_code' => 'ZERO-0001']]];
$before = $count('accounting_transactions');
for ($round = 0; $round < 15; $round++) {
    lab_same([201, 201, 201, 201], $lab->together(array_map(static fn (int $i): array => $expense($ads(1000 + $i)), range(1, 4))), 'Four ad costs at the same moment.');
}
lab_same($before + 60, $count('accounting_transactions'), 'All of them are saved.');
for ($round = 0; $round < 30; $round++) {
    [$paidBill, $goneBill] = [(int) $post(201, $bill($ads(300000)))['id'], (int) $post(201, $bill($ads(300000)))['id']];
    $payAll = static fn (int $id): array => ['action' => 'mark_bill_paid', 'bill_id' => $id, 'amount' => 300000, 'account_id' => $bank, 'payment_date' => $month . '-25', 'receipt_status' => 'not_required'];
    lab_same([201, 201], $lab->together([$payAll($paidBill), ['action' => 'update_bill', 'bill_id' => $paidBill, 'notes' => 'Only a note']]), 'One pays a bill, the other one corrects its note.');
    $saved = $db->query('SELECT status, paid_amount, outstanding_amount, notes FROM accounting_bills WHERE id = ' . $paidBill)->fetch();
    lab_same(['paid', 300000, 0, 'Only a note'], [$saved['status'], (int) $saved['paid_amount'], (int) $saved['outstanding_amount'], $saved['notes']], 'A bill that was paid stays paid.');
    $answers = $lab->together([$payAll($goneBill), ['action' => 'void_bill', 'bill_id' => $goneBill, 'admin_key' => MarketingLab::CODE, 'confirmation' => 'REMOVE BILL ' . $goneBill, 'removal_reason' => 'Entered twice by mistake']]);
    sort($answers);
    lab_same([201, 422], $answers, 'A bill is paid or removed, never both.');
}
$both = (int) $post(201, $expense($ads(500000)))['id'];
for ($round = 1; $round <= 30; $round++) {
    $change = static fn (array $what): array => ['action' => 'update_transaction', 'transaction_id' => $both] + $what;
    lab_same([201, 201], $lab->together([$change(['amount' => 500000 + $round]), $change(['notes' => 'Note ' . $round])]), 'One corrects the amount of an entry, the other one its note.');
    $saved = $row('transaction', $both);
    lab_same([500000 + $round, 'Note ' . $round, ['ZERO-0001' => 500000 + $round]], [$saved['amount'], $saved['notes'], $links($saved)], 'Neither of them takes back what the other one corrected.');
}
$tries = 0;
$again = static function (int $code) use ($db, &$tries): int {
    $tries = 0;
    return jg_accounting_in_transaction($db, static function () use ($db, $code, &$tries): int {
        $db->exec('UPDATE accounting_accounts SET sort_order = sort_order + 1');
        if (++$tries === 3) return $tries;
        $error = new PDOException('Stopped by the database');
        $error->errorInfo = ['40001', $code, 'Stopped by the database'];
        throw $error;
    });
};
$sorted = (int) $db->query('SELECT SUM(sort_order) FROM accounting_accounts')->fetchColumn();
lab_same(3, $again(1213), 'What the database stopped, because two people blocked each other, is done again.');
lab_same($sorted + $count('accounting_accounts'), (int) $db->query('SELECT SUM(sort_order) FROM accounting_accounts')->fetchColumn(), 'And it is saved once.');
try {
    $again(1062);
    throw new RuntimeException('Any other error must be shown.');
} catch (PDOException) {
    lab_same(1, $tries, 'Any other error is not tried again.');
}

// Switching it off: without the list nothing is asked, and an entry that already has campaigns can still be corrected.
$whole = (int) $post(201, $expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001']]]))['id'];
$split = (int) $post(201, $expense(['campaign_allocations' => [['campaign_code' => 'ZERO-0001', 'amount' => 400000], ['campaign_code' => 'ZERO-0002', 'amount' => 600000]]]))['id'];
$list = $db->query('SELECT * FROM marketing_campaigns')->fetchAll();
$db->exec('DELETE FROM marketing_campaigns');
$post(201, $expense(['amount' => 5000]));
$correct = static fn (int $id, array $more): array => $post(201, ['action' => 'update_transaction', 'transaction_id' => $id] + $more + $expense());
$correct($whole, ['amount' => 1200000]);
lab_same([['assigned', 1200000]], array_map(static fn (array $link): array => [$row('transaction', $whole)['campaign_state'], $link['amount']], $row('transaction', $whole)['campaign_allocations']), 'The campaign follows the corrected amount.');
$correct($split, ['notes' => 'Only a note']);
lab_same(1000000, array_sum(array_column($row('transaction', $split)['campaign_allocations'], 'amount')), 'A correction of something else keeps both campaigns.');
$correct($split, ['amount' => 900000]);
lab_same(['none', []], [$row('transaction', $split)['campaign_state'], $row('transaction', $split)['campaign_allocations']], 'Campaigns that no longer fit are taken off instead of blocking the correction.');
$restore = $db->prepare('INSERT INTO marketing_campaigns VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
foreach ($list as $campaign) $restore->execute(array_values($campaign));
$refused(['action' => 'update_transaction', 'transaction_id' => $split] + $expense(['amount' => 900000]), 'Choose a campaign for this ad spend');

// The tables can disappear without breaking Accounting (for example before the first request after an update).
$db->exec('RENAME TABLE accounting_campaign_allocations TO parked_allocations, marketing_campaigns TO parked_campaigns, marketing_spend_marks TO parked_marks');
$post(201, $expense(['amount' => 10000]));
lab_check(count($get('transactions', '&month=' . $month)['transactions']) > 3, 'Accounting works without the campaign tables.');
$errors = $lab->phpErrors();
lab_check(str_contains($errors, 'Campaigns of accounting entries are unavailable') && !preg_match('/PHP (Warning|Notice|Fatal|Deprecated)/', $errors), "Unexpected PHP messages:\n" . $errors);

echo "marketing-campaign-costs-test: ok\n";
