<?php
declare(strict_types=1);

// The money side of online payments. A customer pays through DOKU, but the money first lands with somebody else (for
// example EZkart) who passes it on to our bank later. So it is our sale from the day it was paid, and it is money in our
// bank only from the day it arrived. This file answers who holds how much, writes down what arrived, and books its cost.
//
//   paid by customers - refunded by the holder - passed on to us = still with the holder

require_once __DIR__ . '/accounting-bootstrap.php';
require_once __DIR__ . '/zero-doku-bootstrap.php';

/** Something we do not write down, said in words staff can act on. details goes to the page, for example the difference. */
final class JGZeroPaymentsRefused extends RuntimeException
{
    /** @param array<string,mixed> $details */
    public function __construct(string $message, public readonly string $field = '', public readonly array $details = [])
    {
        parent::__construct($message);
    }
}

/** The tables of both sides. Runs before a database transaction starts, because creating a table would end it. */
function jg_zero_payments_prepare(PDO $pdo): void
{
    jg_accounting_ensure_schema($pdo);
    jg_zero_payments_ensure_schema($pdo);
}

function jg_zero_payments_rupiah(int $amount): string
{
    return ($amount < 0 ? '-' : '') . 'Rp ' . number_format(abs($amount), 0, ',', '.');
}

/** "12 Dec" from a day like 2026-12-12. */
function jg_zero_payments_day(string $date): string
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    return $day ? $day->format('j M') : $date;
}

/** Row locks exist on MySQL only; the tests run on SQLite, where one connection never competes with itself. */
function jg_zero_payments_lock(PDO $pdo): string
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
}

/**
 * Runs $work in one database transaction: all of it is saved, or nothing. The holding account is locked first, so two people
 * who work on transfers of the same holder at the same moment wait for each other.
 */
function jg_zero_payments_locked(PDO $pdo, int $holdingAccountId, callable $work): mixed
{
    for ($try = 1; ; $try++) {
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM accounting_accounts WHERE id = :id' . jg_zero_payments_lock($pdo));
            $lock->execute([':id' => $holdingAccountId]);
            $lock->fetchAll();
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // 1213 = blocked each other, 1205 = waited too long. Nothing was saved, so it can simply be done again.
            $code = $error instanceof PDOException ? (int) ($error->errorInfo[1] ?? 0) : 0;
            if ($try >= 3 || !in_array($code, [1205, 1213], true)) throw $error;
            usleep(random_int(50, 250) * 1000);
        }
    }
}

/** Payments that are real money in the hands of somebody else. z is zero_commerce_orders. */
function jg_zero_payments_counted_sql(): string
{
    return 'z.payment_held_by <> "" AND z.paid_at IS NOT NULL'
        . (jg_zero_test_payments_count() ? '' : ' AND z.payment_mode <> "sandbox"');
}

/**
 * Shares an amount out by size. Every share is rounded down first; the rupiah that are left go to the largest remainders,
 * so the shares always add up to exactly the amount.
 *
 * @param array<int|string,int> $sizes
 * @return array<int|string,int>
 */
function jg_zero_payments_split(int $amount, array $sizes): array
{
    $total = array_sum($sizes);
    if ($amount < 0 || $total <= 0 || min($sizes) < 0) {
        throw new InvalidArgumentException('There is nothing to share this amount over.');
    }
    $shares = [];
    $remainders = [];
    foreach ($sizes as $key => $size) {
        $shares[$key] = intdiv($amount * $size, $total);
        $remainders[$key] = ($amount * $size) % $total;
    }
    arsort($remainders);
    foreach (array_slice(array_keys($remainders), 0, $amount - array_sum($shares)) as $key) {
        $shares[$key]++;
    }
    return $shares;
}

/**
 * The account in Accounting that stands for our money in the hands of somebody else. It is of the type "receivable" and in
 * the balance group "other", which no bank balance and no cash total ever reads. It can pay (refunds to customers), but it
 * can never receive. Opening the page puts these settings back if somebody turned it into a bank account by mistake.
 *
 * @return array<string,mixed>|null
 */
function jg_zero_payments_holding_account(PDO $pdo, string $heldBy, bool $create = true): ?array
{
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($heldBy)) ?? '', '-');
    $key = substr('held-by-' . ($slug !== '' ? $slug : 'others'), 0, 80);
    $find = $pdo->prepare('SELECT * FROM accounting_accounts WHERE account_key = :account_key LIMIT 1');
    $find->execute([':account_key' => $key]);
    $account = $find->fetch();
    if (!$create) {
        return is_array($account) ? $account : null;
    }
    $right = ['type' => 'receivable', 'balance_class' => 'other', 'is_spendable' => 0, 'can_pay' => 1, 'can_receive' => 0, 'receives_automatic' => 0, 'is_active' => 1];
    if (is_array($account)) {
        foreach ($right as $column => $value) {
            if ((string) $account[$column] === (string) $value) continue;
            $pdo->prepare(
                'UPDATE accounting_accounts
                 SET type = "receivable", balance_class = "other", is_spendable = 0, can_pay = 1, can_receive = 0,
                     receives_automatic = 0, is_active = 1
                 WHERE id = :id'
            )->execute([':id' => $account['id']]);
            return array_merge($account, $right);
        }
        return $account;
    }
    try {
        $pdo->prepare(
            'INSERT INTO accounting_accounts
                (account_key, name, type, platform, brand, is_spendable, balance_class, can_pay, can_receive,
                 receives_automatic, is_active, sort_order, created_at)
             VALUES
                (:account_key, :name, "receivable", NULL, "ZERO", 0, "other", 1, 0, 0, 1, 80, :created_at)'
        )->execute([
            ':account_key' => $key,
            ':name' => mb_substr('Money held by ' . $heldBy, 0, 160),
            ':created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    } catch (PDOException $error) {
        // Two pages opened at the same moment both want to make it. The second one takes what is there.
        if ((string) $error->getCode() !== '23000') throw $error;
    }
    $find->execute([':account_key' => $key]);
    $account = $find->fetch();
    if (!is_array($account)) {
        throw new RuntimeException('Unable to prepare the account for money held by ' . $heldBy . '.');
    }
    return $account;
}

/** @return array{payments:list<array<string,mixed>>,refunds:list<array<string,mixed>>} What a transfer covered. */
function jg_zero_payments_transfer_lines(mixed $json): array
{
    $lines = json_decode((string) $json, true);
    return [
        'payments' => array_values(array_filter((array) ($lines['payments'] ?? []), 'is_array')),
        'refunds' => array_values(array_filter((array) ($lines['refunds'] ?? []), 'is_array')),
    ];
}

/** Transfers that stand, without those made only of test payments. t is zero_payment_transfers. */
function jg_zero_payments_posted_sql(): string
{
    return 't.state = "posted"' . (jg_zero_test_payments_count() ? '' :
        ' AND NOT EXISTS (SELECT 1 FROM zero_commerce_orders z WHERE z.payment_transfer_id = t.id AND z.payment_mode = "sandbox")');
}

/**
 * Refunds the holder paid to customers out of our money: ordinary refunds in Accounting, booked on the holding account.
 * open is the part no transfer has taken off yet. It is worked out per booking, so when a refund is changed or removed in
 * Accounting after a transfer took it off, the next transfer puts it right (open is negative then).
 *
 * @return list<array{id:int,date:string,order_id:string,amount:int,open:int}>
 */
function jg_zero_payments_refunds(PDO $pdo, string $heldBy): array
{
    $account = jg_zero_payments_holding_account($pdo, $heldBy, false);
    if ($account === null) return [];

    $taken = [];
    $transfers = $pdo->prepare('SELECT t.orders_json FROM zero_payment_transfers t WHERE ' . jg_zero_payments_posted_sql() . ' AND t.held_by = :held_by');
    $transfers->execute([':held_by' => $heldBy]);
    foreach ($transfers->fetchAll() as $transfer) {
        foreach (jg_zero_payments_transfer_lines($transfer['orders_json'])['refunds'] as $line) {
            $id = (int) ($line['id'] ?? 0);
            $taken[$id]['amount'] = (int) ($taken[$id]['amount'] ?? 0) + (int) ($line['amount'] ?? 0);
            $taken[$id]['order_id'] = (string) ($line['order_id'] ?? '');
            $taken[$id]['date'] = (string) ($line['date'] ?? '');
        }
    }

    $refunds = [];
    $stmt = $pdo->prepare(
        'SELECT id, transaction_date, status, amount, transfer_fee_amount, order_no, reference_no, invoice_no
         FROM accounting_transactions
         WHERE account_id = :account_id AND type = "refund" AND direction = "money_out"
         ORDER BY transaction_date ASC, id ASC'
    );
    $stmt->execute([':account_id' => $account['id']]);
    foreach ($stmt->fetchAll() as $row) {
        $id = (int) $row['id'];
        $amount = (string) $row['status'] === 'posted' ? (int) $row['amount'] + (int) $row['transfer_fee_amount'] : 0;
        $open = $amount - (int) ($taken[$id]['amount'] ?? 0);
        unset($taken[$id]);
        if ($amount === 0 && $open === 0) continue;
        $orderId = '';
        foreach (['order_no', 'reference_no', 'invoice_no'] as $field) {
            $orderId = $orderId !== '' ? $orderId : strtoupper(preg_replace('/\s+/', '', (string) ($row[$field] ?? '')) ?? '');
        }
        $refunds[] = ['id' => $id, 'date' => (string) $row['transaction_date'], 'order_id' => $orderId, 'amount' => $amount, 'open' => $open];
    }
    foreach ($taken as $id => $line) {
        // The booking moved to another account or is gone: the holder never paid it after all.
        if ($line['amount'] !== 0) {
            $refunds[] = ['id' => $id, 'date' => $line['date'], 'order_id' => $line['order_id'], 'amount' => 0, 'open' => -$line['amount']];
        }
    }
    return $refunds;
}

/**
 * What the holder still has to pass on, payment by payment, oldest first. Refunds that belong to a payment in the list are
 * taken off that payment; the others (their payment was passed on before the refund) are listed apart.
 *
 * @return array{payments:list<array<string,mixed>>,refunds:list<array<string,mixed>>}
 */
function jg_zero_payments_open(PDO $pdo, string $heldBy): array
{
    $stmt = $pdo->prepare(
        'SELECT z.id, z.payment_total, z.payment_channel, z.payment_mode, z.paid_at, o.order_id, o.customer_name
         FROM zero_commerce_orders z INNER JOIN website_orders o ON o.id = z.website_order_id
         WHERE ' . jg_zero_payments_counted_sql() . ' AND z.payment_held_by = :held_by AND z.payment_transfer_id IS NULL
         ORDER BY z.paid_at ASC, z.id ASC'
    );
    $stmt->execute([':held_by' => $heldBy]);
    $payments = [];
    foreach ($stmt->fetchAll() as $row) {
        $paid = (int) round((float) $row['payment_total']);
        $payments[strtoupper((string) $row['order_id'])] = [
            'id' => (int) $row['id'],
            'order_id' => (string) $row['order_id'],
            'customer' => (string) $row['customer_name'],
            'paid_at' => (string) $row['paid_at'],
            'day' => jg_accounting_source_local_date((string) $row['paid_at']),
            'method' => jg_zero_payments_method((string) $row['payment_channel']),
            'is_test' => (string) $row['payment_mode'] === 'sandbox',
            'paid' => $paid,
            'refunded' => 0,
            'amount' => $paid,
            'refunds' => [],
        ];
    }
    $apart = [];
    foreach (jg_zero_payments_refunds($pdo, $heldBy) as $refund) {
        if ($refund['open'] === 0) continue;
        if (!isset($payments[$refund['order_id']])) {
            $apart[] = $refund;
            continue;
        }
        $payments[$refund['order_id']]['refunded'] += $refund['open'];
        $payments[$refund['order_id']]['amount'] -= $refund['open'];
        $payments[$refund['order_id']]['refunds'][] = $refund;
    }
    return ['payments' => array_values($payments), 'refunds' => $apart];
}

/**
 * Per holder: what customers paid, what the holder paid back to customers, what was passed on to us (before fees), and what
 * is still there. payments and oldest_day are about the money that is still there.
 *
 * @return list<array{held_by:string,paid:int,refunded:int,transferred:int,received:int,fees:int,still_there:int,payments:int,oldest_day:?string}>
 */
function jg_zero_payments_balance(PDO $pdo): array
{
    $holders = [];
    $blank = static fn (string $heldBy): array => [
        'held_by' => $heldBy, 'paid' => 0, 'refunded' => 0, 'transferred' => 0, 'received' => 0, 'fees' => 0,
        'still_there' => 0, 'payments' => 0, 'oldest_day' => null,
    ];
    foreach ($pdo->query(
        'SELECT z.payment_held_by AS held_by, SUM(z.payment_total) AS paid
         FROM zero_commerce_orders z WHERE ' . jg_zero_payments_counted_sql() . '
         GROUP BY z.payment_held_by ORDER BY z.payment_held_by'
    )->fetchAll() as $row) {
        $holders[strtolower((string) $row['held_by'])] = ['paid' => (int) round((float) $row['paid'])] + $blank((string) $row['held_by']);
    }
    foreach ($pdo->query(
        'SELECT t.held_by, SUM(t.gross) AS gross, SUM(t.amount_received) AS received, SUM(t.provider_fee + t.other_deduction) AS fees
         FROM zero_payment_transfers t WHERE ' . jg_zero_payments_posted_sql() . ' GROUP BY t.held_by'
    )->fetchAll() as $row) {
        $key = strtolower((string) $row['held_by']);
        $holders[$key] = [
            'transferred' => (int) round((float) $row['gross']),
            'received' => (int) round((float) $row['received']),
            'fees' => (int) round((float) $row['fees']),
        ] + ($holders[$key] ?? $blank((string) $row['held_by']));
    }
    foreach ($holders as $key => $holder) {
        $refunded = array_sum(array_column(jg_zero_payments_refunds($pdo, $holder['held_by']), 'amount'));
        $still = array_filter(jg_zero_payments_open($pdo, $holder['held_by'])['payments'], static fn (array $payment): bool => $payment['amount'] > 0);
        $days = array_column($still, 'day');
        $holders[$key]['refunded'] = $refunded;
        $holders[$key]['still_there'] = $holder['paid'] - $refunded - $holder['transferred'];
        $holders[$key]['payments'] = count($still);
        $holders[$key]['oldest_day'] = $days === [] ? null : min($days);
    }
    return array_values($holders);
}

/**
 * Writes down money that arrived from the holder: which payments it covers, what was kept back, and what reached our bank.
 * transfer_key comes from the page: sending the same one twice (a double click, a retry after a lost connection) gives back
 * the transfer that is already there.
 *
 * @param array<string,mixed> $input
 * @return array<string,mixed>
 */
function jg_zero_payments_record_transfer(PDO $pdo, array $input): array
{
    $key = trim((string) ($input['transfer_key'] ?? ''));
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $key) !== 1) {
        throw new JGZeroPaymentsRefused('Reload the page and record the transfer again.');
    }
    $heldBy = jg_accounting_text($input['held_by'] ?? '', 80);
    if ($heldBy === '') throw new JGZeroPaymentsRefused('Choose who sent the money.', 'held_by');
    $receivedOn = trim((string) ($input['received_on'] ?? ''));
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $receivedOn);
    if (!$day || $day->format('Y-m-d') !== $receivedOn) {
        throw new JGZeroPaymentsRefused('Enter the day the money arrived.', 'received_on');
    }
    if ($receivedOn > jg_accounting_now()->format('Y-m-d')) {
        throw new JGZeroPaymentsRefused('The money cannot have arrived in the future. Check the day.', 'received_on');
    }
    $received = jg_zero_payments_whole_amount($input['amount_received'] ?? '', 'amount_received', 'Enter the amount that arrived in the bank.');
    if ($received <= 0) throw new JGZeroPaymentsRefused('Enter the amount that arrived in the bank.', 'amount_received');
    $fee = jg_zero_payments_whole_amount($input['provider_fee'] ?? '', 'provider_fee', 'Enter the fee, or 0 when there was none.');
    $other = jg_zero_payments_whole_amount(($input['other_deduction'] ?? '') === '' ? 0 : $input['other_deduction'], 'other_deduction', 'Enter the other deductions as an amount.');
    $otherReason = jg_accounting_text($input['other_reason'] ?? '', 200);
    if ($other > 0 && $otherReason === '') {
        throw new JGZeroPaymentsRefused('Say what the other deductions were for.', 'other_reason');
    }
    $chosen = array_values(array_unique(array_filter(array_map(
        static fn (mixed $id): string => strtoupper(trim((string) (is_scalar($id) ? $id : ''))),
        (array) ($input['order_ids'] ?? [])
    ))));
    if ($chosen === []) throw new JGZeroPaymentsRefused('Choose the payments this transfer covers.', 'order_ids');
    $chosenRefunds = array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, (array) ($input['refund_ids'] ?? []))));

    $holding = jg_zero_payments_holding_account($pdo, $heldBy);
    $bank = $pdo->prepare('SELECT account_key, name FROM accounting_accounts WHERE account_key = :account_key AND is_active = 1 AND can_receive = 1 AND balance_class = "bank" LIMIT 1');
    $bank->execute([':account_key' => trim((string) ($input['bank_account_key'] ?? ''))]);
    $bank = $bank->fetch();
    if (!is_array($bank)) throw new JGZeroPaymentsRefused('Choose the bank account the money arrived in.', 'bank_account_key');

    $saved = false;
    $transferId = jg_zero_payments_locked($pdo, (int) $holding['id'], static function () use (
        $pdo, $key, $heldBy, $holding, $bank, $receivedOn, $received, $fee, $other, $otherReason, $chosen, $chosenRefunds, $input, &$saved
    ): int {
        $same = $pdo->prepare('SELECT * FROM zero_payment_transfers WHERE transfer_key = :transfer_key LIMIT 1');
        $same->execute([':transfer_key' => $key]);
        $before = $same->fetch();
        if (is_array($before)) {
            // Pressed twice, or the first answer got lost: that is fine. But whoever corrected something in between has to hear about it,
            // and so does everybody whose transfer was voided in between.
            $orders = array_map('strtoupper', array_column(jg_zero_payments_transfer_lines($before['orders_json'])['payments'], 'order_id'));
            if ($before['state'] !== 'posted' || array_diff($orders, $chosen) !== [] || array_diff($chosen, $orders) !== []
                || [$before['received_on'], $before['bank_account_key']] !== [$receivedOn, (string) $bank['account_key']]
                || array_map('intval', [$before['amount_received'], $before['provider_fee'], $before['other_deduction']]) !== [$received, $fee, $other]) {
                throw new JGZeroPaymentsRefused('This form was already saved once. Reload the page to see that transfer. To change it, void it and record it again.');
            }
            $saved = true;
            return (int) $before['id'];
        }

        $rows = jg_zero_payments_locked_payments($pdo, $chosen);
        $open = jg_zero_payments_open($pdo, $heldBy);
        $payments = array_column($open['payments'], null, 'order_id');
        $payments = array_combine(array_map('strtoupper', array_keys($payments)), array_values($payments));
        $sizes = [];
        $refunds = [];
        foreach ($chosen as $orderId) {
            if (!isset($payments[$orderId])) {
                throw jg_zero_payments_not_open($pdo, $orderId, $rows[$orderId] ?? null, $heldBy);
            }
            if ($payments[$orderId]['day'] > $receivedOn) {
                throw new JGZeroPaymentsRefused(
                    $payments[$orderId]['order_id'] . ' was paid on ' . jg_zero_payments_day($payments[$orderId]['day'])
                    . ', after the day of this transfer. Check the day, or leave this payment out.',
                    'received_on'
                );
            }
            $sizes[$orderId] = $payments[$orderId]['paid'];
            $refunds = array_merge($refunds, $payments[$orderId]['refunds']);
        }
        $apart = array_column($open['refunds'], null, 'id');
        foreach ($chosenRefunds as $refundId) {
            if (!isset($apart[$refundId])) {
                throw new JGZeroPaymentsRefused('A refund changed in the meantime. Reload the page and record the transfer again.');
            }
            $refunds[] = $apart[$refundId];
        }

        $gross = array_sum($sizes) - array_sum(array_column($refunds, 'open'));
        $expected = $gross - $fee - $other;
        if ($received !== $expected) {
            $difference = $received - $expected;
            throw new JGZeroPaymentsRefused(
                'This does not add up yet. The payments come to ' . jg_zero_payments_rupiah($gross) . ', less '
                . jg_zero_payments_rupiah($fee + $other) . ' kept back leaves ' . jg_zero_payments_rupiah($expected)
                . '. That is ' . jg_zero_payments_rupiah(abs($difference)) . ($difference < 0 ? ' more' : ' less') . ' than what arrived.',
                'amount_received',
                ['gross' => $gross, 'provider_fee' => $fee, 'other_deduction' => $other, 'amount_received' => $received, 'expected' => $expected, 'difference' => $difference]
            );
        }

        $shares = jg_zero_payments_split($fee + $other, $sizes);
        $now = jg_website_now();
        $insert = $pdo->prepare(
            'INSERT INTO zero_payment_transfers
                (transfer_key, held_by, received_on, bank_account_key, gross, provider_fee, other_deduction, other_reason,
                 amount_received, reference, note, orders_json, state, created_at)
             VALUES
                (:transfer_key, :held_by, :received_on, :bank_account_key, :gross, :provider_fee, :other_deduction, :other_reason,
                 :amount_received, :reference, :note, :orders_json, "posted", :created_at)'
        );
        $insert->execute([
            ':transfer_key' => $key,
            ':held_by' => $heldBy,
            ':received_on' => $receivedOn,
            ':bank_account_key' => (string) $bank['account_key'],
            ':gross' => $gross,
            ':provider_fee' => $fee,
            ':other_deduction' => $other,
            ':other_reason' => $other > 0 ? $otherReason : '',
            ':amount_received' => $received,
            ':reference' => jg_accounting_text($input['reference'] ?? '', 120),
            ':note' => jg_accounting_text($input['note'] ?? '', 300),
            ':orders_json' => json_encode([
                'payments' => array_map(static fn (string $orderId): array => [
                    'order_id' => $payments[$orderId]['order_id'], 'paid' => $sizes[$orderId], 'fee' => $shares[$orderId],
                ], $chosen),
                'refunds' => array_map(static fn (array $refund): array => [
                    'id' => $refund['id'], 'order_id' => $refund['order_id'], 'date' => $refund['date'], 'amount' => $refund['open'],
                ], $refunds),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':created_at' => $now,
        ]);
        $transferId = (int) $pdo->lastInsertId();

        $mark = $pdo->prepare(
            'UPDATE zero_commerce_orders SET payment_transfer_id = :transfer_id, payment_fee = :fee, updated_at = :updated_at
             WHERE id = :id AND payment_transfer_id IS NULL'
        );
        foreach ($chosen as $orderId) {
            $mark->execute([':transfer_id' => $transferId, ':fee' => $shares[$orderId], ':updated_at' => $now, ':id' => $payments[$orderId]['id']]);
            if ($mark->rowCount() !== 1) throw new RuntimeException('A payment changed while the transfer was being saved.');
        }
        if ($fee + $other > 0) {
            $transactionId = jg_zero_payments_book_fee($pdo, $transferId, $holding, $fee, $other, $otherReason, $receivedOn, $heldBy, count($chosen));
            $pdo->prepare('UPDATE zero_payment_transfers SET fee_transaction_id = :transaction_id WHERE id = :id')
                ->execute([':transaction_id' => $transactionId, ':id' => $transferId]);
        }
        return $transferId;
    });
    return ['already_saved' => $saved] + jg_zero_payments_transfer($pdo, $transferId);
}

/** Whole rupiah from what somebody typed ("1.250.000", "Rp 1.250.000", 1250000). Anything else is refused, never rounded. */
function jg_zero_payments_whole_amount(mixed $value, string $field, string $message): int
{
    if (is_int($value) && $value >= 0) return $value;
    $text = trim(preg_replace('/^Rp\s*/i', '', is_string($value) ? trim($value) : '') ?? '');
    if (preg_match('/^(\d{1,15}|\d{1,3}(\.\d{3}){1,4})$/D', $text) !== 1) {
        throw new JGZeroPaymentsRefused($message, $field);
    }
    return (int) str_replace('.', '', $text);
}

/**
 * Locks the chosen payments so that the payment side cannot change them while a transfer is saved.
 *
 * @param list<string> $orderIds
 * @return array<string,array<string,mixed>>
 */
function jg_zero_payments_locked_payments(PDO $pdo, array $orderIds): array
{
    $rows = [];
    foreach (array_chunk($orderIds, 200) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));
        $find = $pdo->prepare('SELECT id, order_id FROM website_orders WHERE order_id IN (' . $marks . ')');
        $find->execute($chunk);
        $names = array_column($find->fetchAll(), 'order_id', 'id');
        if ($names === []) continue;
        $lock = $pdo->prepare(
            'SELECT id, website_order_id, payment_held_by, payment_mode, paid_at, payment_transfer_id FROM zero_commerce_orders
             WHERE website_order_id IN (' . implode(',', array_fill(0, count($names), '?')) . ') ORDER BY id' . jg_zero_payments_lock($pdo)
        );
        $lock->execute(array_keys($names));
        foreach ($lock->fetchAll() as $row) {
            $rows[strtoupper((string) $names[$row['website_order_id']])] = $row;
        }
    }
    return $rows;
}

/** Why a payment cannot be in this transfer. */
function jg_zero_payments_not_open(PDO $pdo, string $orderId, ?array $row, string $heldBy): JGZeroPaymentsRefused
{
    $reason = match (true) {
        $row === null => 'was not found.',
        (int) ($row['payment_transfer_id'] ?? 0) > 0 => 'is already in another transfer (number ' . (int) $row['payment_transfer_id'] . ').',
        empty($row['paid_at']) => 'is not paid yet.',
        strcasecmp((string) $row['payment_held_by'], $heldBy) !== 0 => 'was not paid through ' . $heldBy . '.',
        default => 'is a test payment and never counts as money.',
    };
    return new JGZeroPaymentsRefused($orderId . ' ' . $reason . ' Reload the page and choose again.', 'order_ids', ['order_id' => $orderId]);
}

/**
 * What the transfer cost, as one ordinary expense. It is booked on the holding account, because that is where the money was
 * kept back: Profit and Loss gets the cost once, and our bank does not move.
 */
function jg_zero_payments_book_fee(PDO $pdo, int $transferId, array $holding, int $fee, int $other, string $otherReason, string $receivedOn, string $heldBy, int $payments): int
{
    $category = $pdo->query('SELECT id FROM accounting_categories WHERE category_key = "payment-fees" LIMIT 1')->fetchColumn();
    if ($category === false) throw new RuntimeException('The category "Payment fees" is missing in Accounting.');
    $values = [
        ':transaction_key' => 'website-transfer-fee-' . $transferId,
        ':transaction_date' => $receivedOn,
        ':business_month' => jg_accounting_business_month($receivedOn),
        ':account_id' => (int) $holding['id'],
        ':counterparty_id' => jg_accounting_get_counterparty($pdo, null, $heldBy, 'other'),
        ':category_id' => (int) $category,
        ':amount' => $fee + $other,
        ':reference_no' => 'Transfer ' . $transferId,
        ':description' => 'Fees of ' . $payments . ' online ' . ($payments === 1 ? 'payment' : 'payments') . ', kept back by ' . $heldBy,
        ':notes' => 'Payment fee ' . jg_zero_payments_rupiah($fee) . '.'
            . ($other > 0 ? ' Other deductions ' . jg_zero_payments_rupiah($other) . ': ' . $otherReason . '.' : '')
            . ' To change it, void the transfer under Online payments and record it again.',
        ':created_at' => gmdate('Y-m-d H:i:s'),
    ];
    $pdo->prepare(
        'INSERT INTO accounting_transactions
            (transaction_key, transaction_date, business_month, type, direction, status, account_id, to_account_id,
             counterparty_id, category_id, bill_id, brand, channel, amount, transfer_fee_amount, currency, payment_method,
             reference_no, invoice_no, order_no, receipt_url, receipt_status, description, notes, review_status, created_by, created_at)
         VALUES
            (:transaction_key, :transaction_date, :business_month, "expense", "money_out", "posted", :account_id, NULL,
             :counterparty_id, :category_id, NULL, "ZERO", "Website", :amount, 0, "IDR", "Other",
             :reference_no, NULL, NULL, NULL, "not_required", :description, :notes, "clean", NULL, :created_at)'
    )->execute($values);
    $id = (int) $pdo->lastInsertId();
    jg_accounting_insert_audit($pdo, 'transaction', $id, 'create', null, $values);
    return $id;
}

/**
 * Voids a transfer: its payments are with the holder again, their fee is unknown again, the booked cost is voided and
 * the money no longer counts in the bank. The transfer itself stays in the list, with the reason.
 *
 * @return array<string,mixed>
 */
function jg_zero_payments_void_transfer(PDO $pdo, int $transferId, string $reason): array
{
    $reason = jg_accounting_text($reason, 200);
    if ($reason === '') throw new JGZeroPaymentsRefused('Say why this transfer is not right.', 'reason');
    $heldBy = jg_zero_payments_transfer($pdo, $transferId)['held_by'];
    $holding = jg_zero_payments_holding_account($pdo, $heldBy);
    jg_zero_payments_locked($pdo, (int) $holding['id'], static function () use ($pdo, $transferId, $reason): void {
        $find = $pdo->prepare('SELECT state, fee_transaction_id FROM zero_payment_transfers WHERE id = :id' . jg_zero_payments_lock($pdo));
        $find->execute([':id' => $transferId]);
        $transfer = $find->fetch();
        if (($transfer['state'] ?? '') !== 'posted') return;
        $now = jg_website_now();
        $pdo->prepare('UPDATE zero_payment_transfers SET state = "void", voided_at = :voided_at, void_reason = :reason WHERE id = :id')
            ->execute([':voided_at' => $now, ':reason' => $reason, ':id' => $transferId]);
        $pdo->prepare('UPDATE zero_commerce_orders SET payment_transfer_id = NULL, payment_fee = NULL, updated_at = :updated_at WHERE payment_transfer_id = :id')
            ->execute([':updated_at' => $now, ':id' => $transferId]);
        if ((int) ($transfer['fee_transaction_id'] ?? 0) > 0) {
            jg_zero_payments_void_fee($pdo, (int) $transfer['fee_transaction_id'], 'Transfer ' . $transferId . ' of online payments was voided: ' . $reason);
        }
    });
    return jg_zero_payments_transfer($pdo, $transferId);
}

/** The same steps as jg_accounting_void_transaction(), which cannot run inside our transaction because it opens its own. */
function jg_zero_payments_void_fee(PDO $pdo, int $transactionId, string $reason): void
{
    $find = $pdo->prepare('SELECT * FROM accounting_transactions WHERE id = :id' . jg_zero_payments_lock($pdo));
    $find->execute([':id' => $transactionId]);
    $transaction = $find->fetch();
    // Somebody may have removed it in Accounting already. Then there is nothing left to undo.
    if (!is_array($transaction) || (string) $transaction['status'] === 'void') return;
    $now = gmdate('Y-m-d H:i:s');
    $pdo->prepare('UPDATE accounting_transactions SET status = "void", voided_at = :voided_at, void_reason = :reason WHERE id = :id')
        ->execute([':voided_at' => $now, ':reason' => $reason, ':id' => $transactionId]);
    $pdo->prepare(
        'UPDATE accounting_review_queue SET status = "resolved", resolved_at = :resolved_at
         WHERE entity_type = "transaction" AND entity_id = :id AND status = "open"'
    )->execute([':resolved_at' => $now, ':id' => $transactionId]);
    jg_accounting_insert_audit($pdo, 'transaction', $transactionId, 'void', $transaction, ['void_reason' => $reason]);
}

// ------------------------------------------------------------------------------------------------- what the page shows

/** DOKU calls it VIRTUAL_ACCOUNT_BCA. Staff read "BCA virtual account". */
function jg_zero_payments_method(string $channel): string
{
    $channel = strtoupper(trim($channel));
    $known = [
        '' => '', 'QRIS' => 'QRIS', 'CREDIT_CARD' => 'Card', 'EMONEY_SHOPEE_PAY' => 'ShopeePay', 'EMONEY_SHOPEEPAY' => 'ShopeePay',
        'EMONEY_LINKAJA' => 'LinkAja', 'EMONEY_DOKU' => 'DOKU wallet', 'ONLINE_TO_OFFLINE_ALFA' => 'Alfamart',
        'ONLINE_TO_OFFLINE_INDOMARET' => 'Indomaret',
    ];
    if (isset($known[$channel])) return $known[$channel];
    $words = static fn (string $name): string => implode(' ', array_map(
        static fn (string $word): string => strlen($word) <= 4 ? $word : ucfirst(strtolower($word)),
        explode('_', $name)
    ));
    if (preg_match('/^VIRTUAL_ACCOUNT_(?:BANK_)?(.+)$/D', $channel, $match) === 1) return $words($match[1]) . ' virtual account';
    if (preg_match('/^DIRECT_DEBIT_(?:BANK_)?(.+)$/D', $channel, $match) === 1) return $words($match[1]) . ' direct debit';
    if (preg_match('/^(?:EMONEY|PEER_TO_PEER|ONLINE_TO_OFFLINE)_(.+)$/D', $channel, $match) === 1) return $words($match[1]);
    return ucfirst(strtolower(str_replace('_', ' ', $channel)));
}

/** @return list<string> Everybody who holds or held money of ours. */
function jg_zero_payments_holders(PDO $pdo): array
{
    return array_map('strval', array_column($pdo->query(
        'SELECT z.payment_held_by AS held_by FROM zero_commerce_orders z WHERE ' . jg_zero_payments_counted_sql() . '
         GROUP BY z.payment_held_by ORDER BY z.payment_held_by'
    )->fetchAll(), 'held_by'));
}

/** @return list<array{key:string,name:string}> Bank accounts that money can arrive in, the usual one first. */
function jg_zero_payments_bank_accounts(PDO $pdo): array
{
    return array_map(static fn (array $row): array => ['key' => (string) $row['account_key'], 'name' => (string) $row['name']], $pdo->query(
        'SELECT account_key, name FROM accounting_accounts
         WHERE is_active = 1 AND can_receive = 1 AND balance_class = "bank"
         ORDER BY receives_automatic DESC, sort_order ASC, id ASC'
    )->fetchAll());
}

/**
 * Transfers, newest first, or one by its number. fee_booking says whether the cost in Accounting still is what the transfer
 * says: "none" (no cost), "booked", "changed" or "removed".
 *
 * @return list<array<string,mixed>>
 */
function jg_zero_payments_transfers(PDO $pdo, int $limit = 100, int $only = 0): array
{
    $stmt = $pdo->prepare(
        'SELECT t.*, b.name AS bank_name, f.status AS fee_status, f.amount AS fee_amount, f.transfer_fee_amount AS fee_extra, a.type AS fee_account_type
         FROM zero_payment_transfers t
         LEFT JOIN accounting_accounts b ON b.account_key = t.bank_account_key
         LEFT JOIN accounting_transactions f ON f.id = t.fee_transaction_id
         LEFT JOIN accounting_accounts a ON a.id = f.account_id
         ' . ($only > 0 ? 'WHERE t.id = :id' : '') . '
         ORDER BY t.received_on DESC, t.id DESC LIMIT ' . max(1, min(500, $limit))
    );
    $stmt->execute($only > 0 ? [':id' => $only] : []);
    return array_map(static function (array $row): array {
        $lines = jg_zero_payments_transfer_lines($row['orders_json']);
        $cost = (int) round((float) $row['provider_fee'] + (float) $row['other_deduction']);
        return [
            'id' => (int) $row['id'],
            'held_by' => (string) $row['held_by'],
            'received_on' => (string) $row['received_on'],
            'bank' => (string) ($row['bank_name'] ?? $row['bank_account_key']),
            'gross' => (int) round((float) $row['gross']),
            'provider_fee' => (int) round((float) $row['provider_fee']),
            'other_deduction' => (int) round((float) $row['other_deduction']),
            'other_reason' => (string) $row['other_reason'],
            'amount_received' => (int) round((float) $row['amount_received']),
            'reference' => (string) $row['reference'],
            'note' => (string) $row['note'],
            'payments' => $lines['payments'],
            'refunds' => $lines['refunds'],
            'state' => (string) $row['state'],
            'void_reason' => (string) $row['void_reason'],
            'voided_on' => empty($row['voided_at']) ? null : jg_accounting_source_local_date((string) $row['voided_at']),
            'fee_booking' => match (true) {
                $cost === 0 || (string) $row['state'] !== 'posted' => 'none',
                (string) ($row['fee_status'] ?? '') !== 'posted' => 'removed',
                (int) $row['fee_amount'] + (int) $row['fee_extra'] !== $cost || (string) $row['fee_account_type'] !== 'receivable' => 'changed',
                default => 'booked',
            },
        ];
    }, $stmt->fetchAll());
}

/** @return array<string,mixed> */
function jg_zero_payments_transfer(PDO $pdo, int $transferId): array
{
    // Without a number the list would give its newest transfer, and "Void" would seem to have worked on that one.
    $found = $transferId > 0 ? jg_zero_payments_transfers($pdo, 1, $transferId) : [];
    return $found[0] ?? throw new JGZeroPaymentsRefused('This transfer was not found. Reload the page.');
}

/** Repeated news is one item. Two refunds of one payment are two: each part has its own amount or its own time. */
function jg_zero_payments_event_group(array $event): string
{
    $time = (string) $event['outcome'] === 'refund_reported' ? json_decode((string) $event['payload_json'], true)['date'] ?? '' : '';
    return implode('|', [$event['provider'], $event['invoice_number'], $event['outcome'], $event['amount'], $time]);
}

/**
 * What a person has to look at: messages of the payment company that did not fit, and paid orders without a courier.
 * Repeated messages about the same thing are one item.
 *
 * @return list<array<string,mixed>>
 */
function jg_zero_payments_attention(PDO $pdo): array
{
    $items = [];
    $events = $pdo->query(
        'SELECT e.id, e.provider, e.invoice_number, e.order_id, e.status, e.amount, e.outcome, e.payload_json, e.received_at,
                a.amount AS asked, a.mode, a.held_by, o.customer_name, o.paid_at AS order_paid_at,
                z.payment_total, z.payment_mode, z.payment_held_by, z.paid_at AS online_paid_at,
                EXISTS (SELECT 1 FROM zero_payment_events p WHERE p.provider = e.provider AND p.invoice_number = e.invoice_number AND p.outcome = "paid") AS was_counted,
                EXISTS (SELECT 1 FROM zero_payment_attempts b WHERE b.provider = e.provider AND b.order_id = e.order_id AND b.invoice_number <> e.invoice_number AND b.state = "paid") AS paid_on_another_page
         FROM zero_payment_events e
         LEFT JOIN zero_payment_attempts a ON a.provider = e.provider AND a.invoice_number = e.invoice_number
         LEFT JOIN website_orders o ON o.order_id = e.order_id
         LEFT JOIN zero_commerce_orders z ON z.website_order_id = o.id
         WHERE e.needs_attention = 1 AND e.resolved_at IS NULL
         ORDER BY e.received_at ASC, e.id ASC'
    )->fetchAll();
    foreach ($events as $event) {
        $key = jg_zero_payments_event_group($event);
        if (isset($items[$key])) continue;
        $items[$key] = [
            'kind' => 'event',
            'id' => (int) $event['id'],
            'order_id' => (string) ($event['order_id'] !== '' ? $event['order_id'] : $event['invoice_number']),
            'customer' => (string) ($event['customer_name'] ?? ''),
            'day' => jg_accounting_source_local_date((string) $event['received_at']),
            'is_test' => in_array('sandbox', [(string) ($event['mode'] ?? ''), (string) ($event['payment_mode'] ?? '')], true),
        ] + jg_zero_payments_event_words($event);
    }
    // While "Hard Set" is off, every paid order keeps the status PAID_MANUAL_ERA and staff send it themselves. Orders paid online are the
    // exception: Executive books their courier, so a booking that did not work has to be seen here.
    $couriers = $pdo->query(
        'SELECT o.order_id, o.customer_name, o.paid_at, z.payment_total, z.payment_mode, z.courier_name, z.courier_service_name, z.shipment_error
         FROM zero_commerce_orders z INNER JOIN website_orders o ON o.id = z.website_order_id
         WHERE o.paid_at IS NOT NULL AND z.biteship_order_id = "" AND z.biteship_status <> "sent_another_way"
           AND (o.status = "AWAITING_FULFILLMENT_SETUP" OR (o.status = "PAID_MANUAL_ERA" AND z.payment_provider = "doku" AND z.payment_status = "PAID"))
         ORDER BY o.paid_at ASC, o.id ASC'
    )->fetchAll();
    // The courier is booked just after the payment. Give that a moment before calling it a problem.
    $recent = gmdate('Y-m-d H:i:s', time() - 180);
    foreach ($couriers as $order) {
        $error = trim((string) $order['shipment_error']);
        if ($error === '' && (string) $order['paid_at'] > $recent) continue;
        $courier = trim($order['courier_name'] . ' ' . $order['courier_service_name']);
        $items[] = [
            'kind' => 'courier',
            'id' => 0,
            'order_id' => (string) $order['order_id'],
            'customer' => (string) $order['customer_name'],
            'day' => jg_accounting_source_local_date((string) $order['paid_at']),
            'is_test' => (string) $order['payment_mode'] === 'sandbox',
            'title' => 'No courier booked',
            'happened' => 'This order is paid, but ' . ($courier !== '' ? $courier : 'the courier') . ' is not booked yet.'
                . ($error !== '' ? ' The booking failed: ' . rtrim($error, '.') . '.' : ''),
            'to_do' => 'Try again here. If it fails again, check the address and the balance at Biteship. If you send it another way, say so here.',
        ];
    }
    return array_values($items);
}

/** @return array{title:string,happened:string,to_do:string} What happened and what to do, for one message that did not fit. */
function jg_zero_payments_event_words(array $event): array
{
    $amount = $event['amount'] === null ? 'an unknown amount' : jg_zero_payments_rupiah((int) round((float) $event['amount']));
    $asked = $event['asked'] ?? $event['payment_total'] ?? null;
    $holder = trim((string) ($event['held_by'] ?? '')) ?: (trim((string) ($event['payment_held_by'] ?? '')) ?: jg_zero_payment_held_by());
    $second = (string) $event['invoice_number'] !== (string) $event['order_id'] ? ' (payment ' . $event['invoice_number'] . ')' : '';
    // A person marked the order as paid before the online money came in. That may be the same money, seen by two people.
    $byHand = !empty($event['order_paid_at']) && (empty($event['online_paid_at']) || (string) $event['order_paid_at'] < (string) $event['online_paid_at']);
    $refund = '“Customer refund paid”, paid from “Money held by ' . $holder . '”, with this order number under “More details”';
    return match ((string) $event['outcome']) {
        // Seen only when jg_zero_doku_finish_payments() could not mark the order.
        'paid' => [
            'title' => 'Paid, but the order still looks unpaid',
            'happened' => $amount . ' arrived at ' . $holder . ', but Executive could not mark the order as paid.',
            'to_do' => 'Reload this page, then Executive tries again. If this stays here, ask the person who looks after Executive.',
        ],
        'amount_differs' => [
            'title' => 'Different amount paid',
            'happened' => 'The customer paid ' . $amount . ($asked !== null ? ' for an order of ' . jg_zero_payments_rupiah((int) round((float) $asked)) : '') . '. The order is not marked as paid.',
            'to_do' => 'Ask ' . $holder . ' to pay it back, then press Done. From then on the customer can press “Pay again” for this order, or order again when it is more than a day old. There is nothing to record in Accounting.',
        ],
        'order_missing' => [
            'title' => 'Paid, but the order is gone',
            'happened' => $amount . ' arrived at ' . $holder . ' for an order that was removed.',
            'to_do' => 'Ask ' . $holder . ' to pay it back, or make the order again with the customer.',
        ],
        'paid_twice' => $byHand ? [
            'title' => 'Paid online after it was marked as paid',
            'happened' => 'Somebody marked this order as paid by hand. Later ' . $amount . ' arrived at ' . $holder . $second . '.',
            'to_do' => 'Is it the same money? Then nothing is missing. Did the customer pay twice? Then ask ' . $holder . ' to pay this one back, and record a transfer of '
                . $amount . ' for only this order, without a fee: the first payment is already in our bank.',
        ] : [
            'title' => 'Paid twice',
            'happened' => 'The customer paid this order again: ' . $amount . $second . '.',
            'to_do' => 'Ask ' . $holder . ' to pay the second payment back. It was never counted here, so there is nothing to record in Accounting.',
        ],
        'refund_reported' => [
            'title' => (string) $event['status'] === 'VOIDED' ? 'Card payment cancelled' : 'Paid back to the customer',
            'happened' => 'DOKU says that ' . $amount . ' went back to the customer.',
            // Only money that was counted can go off again: not a second payment, another amount, or the payment of a removed order.
            'to_do' => match (true) {
                $byHand, ($event['was_counted'] ?? false) && ($event['paid_on_another_page'] ?? false)
                    => 'Did the customer pay twice, and get one payment back? Then there is nothing to record. If not, record it in Accounting: ' . $refund . '.',
                (bool) ($event['was_counted'] ?? false) => 'Record it in Accounting: ' . $refund . '.',
                default => 'That payment was never counted here, so there is nothing to record in Accounting.',
            },
        ],
        default => [
            'title' => 'Payment to check',
            'happened' => 'A message about ' . $amount . ' did not fit any order.',
            'to_do' => 'Look this payment up together with ' . $holder . '.',
        ],
    };
}

/** Somebody dealt with it. Repeats of the same message are done at the same time. */
function jg_zero_payments_resolve(PDO $pdo, int $eventId, string $note): void
{
    $note = jg_accounting_text($note, 300);
    if ($note === '') throw new JGZeroPaymentsRefused('Write in a few words what you did.', 'note');
    $find = $pdo->prepare(
        'SELECT s.id, s.provider, s.invoice_number, s.outcome, s.amount, s.payload_json
         FROM zero_payment_events e INNER JOIN zero_payment_events s ON s.provider = e.provider AND s.invoice_number = e.invoice_number AND s.outcome = e.outcome
         WHERE e.id = :id'
    );
    $find->execute([':id' => $eventId]);
    $same = array_column($find->fetchAll(), null, 'id');
    $event = $same[$eventId] ?? throw new JGZeroPaymentsRefused('This item was not found. Reload the page.');
    $close = $pdo->prepare(
        'UPDATE zero_payment_events SET resolved_at = :resolved_at, resolved_note = :note WHERE id = :id AND needs_attention = 1 AND resolved_at IS NULL'
    );
    foreach ($same as $repeat) {
        if (jg_zero_payments_event_group($repeat) !== jg_zero_payments_event_group($event)) continue;
        $close->execute([':resolved_at' => jg_website_now(), ':note' => $note, ':id' => $repeat['id']]);
    }
    if ((string) $event['outcome'] === 'amount_differs') {
        $pdo->prepare(
            'UPDATE zero_payment_attempts SET state = "settled", updated_at = :updated_at
             WHERE provider = :provider AND invoice_number = :invoice_number AND state = "amount_differs"'
        )->execute([':updated_at' => jg_website_now(), ':provider' => $event['provider'], ':invoice_number' => $event['invoice_number']]);
    }
}

/** Staff sent a paid order without the courier booking of Executive. From then on nothing here books a courier for it. */
function jg_zero_payments_sent_another_way(PDO $pdo, string $orderId, string $note): void
{
    $note = jg_accounting_text($note, 300);
    if ($note === '') throw new JGZeroPaymentsRefused('Write in a few words how it was sent.', 'note');
    $find = $pdo->prepare('SELECT id FROM website_orders WHERE order_id = :order_id AND paid_at IS NOT NULL');
    $find->execute([':order_id' => $orderId]);
    $save = $pdo->prepare(
        'UPDATE zero_commerce_orders SET biteship_status = "sent_another_way", shipment_error = :note, updated_at = :updated_at
         WHERE website_order_id = :id AND biteship_order_id = ""'
    );
    $save->execute([':note' => 'Sent another way: ' . $note, ':updated_at' => jg_website_now(), ':id' => (int) $find->fetchColumn()]);
    if ($save->rowCount() !== 1) {
        throw new JGZeroPaymentsRefused('This order is not waiting for a courier any more. Reload the page.');
    }
}

/** Payment pages that may still bring money. a = zero_payment_attempts, o = website_orders, d = website_order_dismissals. */
function jg_zero_payments_waiting_sql(): string
{
    return 'a.state IN ("creating", "unsure", "open", "failed") AND o.paid_at IS NULL AND d.order_id IS NULL'
        . (jg_zero_test_payments_count() ? '' : ' AND a.mode = "production"');
}

/** @return array{held:int,transferred:int,waiting:int,refunded:int,test:int} How many payments each filter shows. */
function jg_zero_payments_counts(PDO $pdo): array
{
    $attempts = 'FROM zero_payment_attempts a
         LEFT JOIN website_orders o ON o.order_id = a.order_id
         LEFT JOIN website_order_dismissals d ON d.order_id = a.order_id';
    $held = $refunded = 0;
    foreach (jg_zero_payments_holders($pdo) as $heldBy) {
        $amounts = array_column(jg_zero_payments_open($pdo, $heldBy)['payments'], 'amount');
        $held += count(array_filter($amounts));
        $refunded += count($amounts) - count(array_filter($amounts));
    }
    return [
        'held' => $held,
        'transferred' => (int) $pdo->query('SELECT COUNT(*) FROM zero_commerce_orders z WHERE ' . jg_zero_payments_counted_sql() . ' AND z.payment_transfer_id IS NOT NULL')->fetchColumn(),
        'waiting' => (int) $pdo->query('SELECT COUNT(*) ' . $attempts . ' WHERE ' . jg_zero_payments_waiting_sql())->fetchColumn(),
        'refunded' => $refunded,
        'test' => jg_zero_test_payments_count() ? 0 : (int) $pdo->query('SELECT COUNT(*) FROM zero_payment_attempts a WHERE a.mode <> "production"')->fetchColumn(),
    ];
}

/**
 * One page of payments, newest first.
 *
 * @param string $filter held, transferred, waiting, refunded (paid back before a transfer) or test
 * @return array{rows:list<array<string,mixed>>,total:int,page:int,pages:int}
 */
function jg_zero_payments_list(PDO $pdo, string $filter, string $search = '', int $page = 1, int $perPage = 25): array
{
    $search = jg_accounting_text($search, 80);
    $like = '%' . strtr($search, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
    $perPage = max(5, min(100, $perPage));
    $blank = [
        'order_id' => '', 'customer' => '', 'day' => '', 'method' => '', 'held_by' => '', 'amount' => 0, 'refunded' => 0, 'fee' => null,
        'state' => $filter, 'transfer_id' => null, 'transfer_day' => null, 'invoice_number' => '', 'until' => null, 'page_state' => '', 'is_test' => false,
    ];
    if (in_array($filter, ['held', 'refunded'], true)) {
        $rows = [];
        foreach (jg_zero_payments_holders($pdo) as $heldBy) {
            foreach (jg_zero_payments_open($pdo, $heldBy)['payments'] as $payment) {
                if (($payment['amount'] === 0) !== ($filter === 'refunded')) continue;
                if ($search !== '' && mb_stripos($payment['order_id'] . ' ' . $payment['customer'], $search) === false) continue;
                $rows[] = ['held_by' => $heldBy, 'amount' => $payment['paid']] + array_intersect_key($payment, $blank + ['paid_at' => '']) + $blank;
            }
        }
        usort($rows, static fn (array $left, array $right): int => strcmp((string) $right['paid_at'], (string) $left['paid_at']));
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $rows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        return ['rows' => array_map(static fn (array $row): array => array_diff_key($row, ['paid_at' => '']), $rows), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    if ($filter === 'transferred') {
        $from = 'FROM zero_commerce_orders z INNER JOIN website_orders o ON o.id = z.website_order_id
             LEFT JOIN zero_payment_transfers t ON t.id = z.payment_transfer_id
             WHERE ' . jg_zero_payments_counted_sql() . ' AND z.payment_transfer_id IS NOT NULL';
        $columns = 'o.order_id, o.customer_name, z.paid_at AS moment, z.payment_channel AS channel, z.payment_held_by AS held_by, z.payment_total AS amount,
             z.payment_fee AS fee, z.payment_transfer_id AS transfer_id, z.payment_mode AS mode, t.received_on';
        $order = 'z.paid_at DESC, z.id DESC';
    } else {
        // A removed order keeps its payment pages, so the number comes from the page and the customer only when still known.
        $from = 'FROM zero_payment_attempts a
             LEFT JOIN website_orders o ON o.order_id = a.order_id
             LEFT JOIN website_order_dismissals d ON d.order_id = a.order_id
             WHERE ' . ($filter === 'test' && !jg_zero_test_payments_count() ? 'a.mode <> "production"' : jg_zero_payments_waiting_sql());
        $columns = 'a.order_id, o.customer_name, a.created_at AS moment, a.channel, a.held_by, a.amount, a.mode, a.invoice_number, a.expires_at, a.state AS page_state';
        $order = 'a.created_at DESC, a.id DESC';
    }
    $params = [];
    if ($search !== '') {
        $from .= ' AND (' . ($filter === 'transferred' ? 'o' : 'a') . '.order_id LIKE :search_order OR o.customer_name LIKE :search_name)';
        $params = [':search_order' => $like, ':search_name' => $like];
    }
    $count = $pdo->prepare('SELECT COUNT(*) ' . $from);
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($pages, $page));
    $stmt = $pdo->prepare('SELECT ' . $columns . ' ' . $from . ' ORDER BY ' . $order . ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
    $stmt->execute($params);
    $refunded = [];
    if ($filter === 'transferred') {
        foreach (jg_zero_payments_holders($pdo) as $heldBy) {
            foreach (jg_zero_payments_refunds($pdo, $heldBy) as $refund) {
                $refunded[$refund['order_id']] = ($refunded[$refund['order_id']] ?? 0) + $refund['amount'];
            }
        }
    }
    return ['rows' => array_map(static fn (array $row): array => [
        'order_id' => (string) $row['order_id'],
        'customer' => (string) ($row['customer_name'] ?? ''),
        'day' => jg_accounting_source_local_date((string) $row['moment']),
        'method' => jg_zero_payments_method((string) $row['channel']),
        'held_by' => (string) $row['held_by'],
        'amount' => (int) round((float) $row['amount']),
        'refunded' => $refunded[strtoupper((string) $row['order_id'])] ?? 0,
        'fee' => ($row['fee'] ?? null) === null ? null : (int) round((float) $row['fee']),
        'transfer_id' => ($row['transfer_id'] ?? null) === null ? null : (int) $row['transfer_id'],
        'transfer_day' => $row['received_on'] ?? null,
        'invoice_number' => (string) ($row['invoice_number'] ?? ''),
        'until' => empty($row['expires_at']) ? null : jg_website_atom((string) $row['expires_at']),
        'page_state' => (string) ($row['page_state'] ?? ''),
        'is_test' => (string) $row['mode'] === 'sandbox',
    ] + $blank, $stmt->fetchAll()), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/**
 * Everything at the top of the page. The holding accounts are made here, so that a refund can be recorded in Accounting
 * before the first transfer.
 *
 * @return array<string,mixed>
 */
function jg_zero_payments_overview(PDO $pdo): array
{
    $options = jg_zero_payment_options();
    $balance = jg_zero_payments_balance($pdo);
    if ($options['provider'] === 'doku' && !in_array(strtolower($options['paid_through']), array_map('strtolower', array_column($balance, 'held_by')), true)) {
        $balance[] = [
            'held_by' => $options['paid_through'], 'paid' => 0, 'refunded' => 0, 'transferred' => 0, 'received' => 0, 'fees' => 0,
            'still_there' => 0, 'payments' => 0, 'oldest_day' => null,
        ];
    }
    foreach ($balance as $index => $holder) {
        $balance[$index]['account'] = (string) jg_zero_payments_holding_account($pdo, $holder['held_by'])['name'];
    }
    return [
        'holders' => $balance,
        'switched_on' => $options['provider'] === 'doku',
        'mode' => $options['mode'],
        'tests_count' => jg_zero_test_payments_count(),
        'attention' => jg_zero_payments_attention($pdo),
        'counts' => jg_zero_payments_counts($pdo),
        'transfers' => jg_zero_payments_transfers($pdo),
        'today' => jg_accounting_now()->format('Y-m-d'),
    ];
}

/** What the "Record a transfer" form offers for one holder. */
function jg_zero_payments_transfer_choices(PDO $pdo, string $heldBy): array
{
    $open = jg_zero_payments_open($pdo, $heldBy);
    return [
        'held_by' => $heldBy,
        'payments' => array_values(array_map(
            static fn (array $payment): array => array_intersect_key($payment, array_flip(['order_id', 'customer', 'day', 'method', 'paid', 'refunded', 'amount', 'is_test'])),
            array_filter($open['payments'], static fn (array $payment): bool => $payment['amount'] !== 0)
        )),
        'refunds' => $open['refunds'],
        'banks' => jg_zero_payments_bank_accounts($pdo),
    ];
}
