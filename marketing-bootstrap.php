<?php
declare(strict_types=1);

// Marketing campaigns inside Executive: the list that the Marketing dashboard sends, the campaigns of ad costs, and the
// costs per campaign. The read feed for the Marketing dashboard is in marketing-feed-bootstrap.php and api/marketing/.
// Accounting stays the owner of every amount. Nothing in this file changes an entry; it only says which campaign it is for.
// Used by accounting-bootstrap.php, so this file must stay light and must not require it back.

require_once __DIR__ . '/schema-check-cache.php';

const JG_MARKETING_BRANDS = ['zero' => 'ZERO', 'jenang-gemi' => 'Jenang Gemi', 'zfit' => 'ZFIT'];
const JG_MARKETING_CODE_BRANDS = ['ZERO' => 'zero', 'JG' => 'jenang-gemi', 'ZFIT' => 'zfit'];
const JG_MARKETING_CAMPAIGN_STATUSES = ['draft', 'active', 'paused', 'ended'];
/** Ads and the "other marketing" line of Profit and Loss. Only these costs can belong to a campaign. */
const JG_MARKETING_COST_BUCKETS = ['ad_cost', 'marketing'];
const JG_MARKETING_MAX_CAMPAIGNS_PER_REQUEST = 1000;

/** Something in a request is wrong. The message is for a person, the field says which input it is about. */
final class JgMarketingInputError extends InvalidArgumentException
{
    public function __construct(string $message, public readonly string $field = '')
    {
        parent::__construct($message);
    }
}

function jg_marketing_ensure_schema(PDO $pdo): void
{
    if (jg_schema_checked_recently($pdo, 'marketing', __FILE__)) return;
    foreach ([
        'CREATE TABLE IF NOT EXISTS marketing_campaigns (
            code VARCHAR(20) NOT NULL PRIMARY KEY,
            brand_key VARCHAR(20) NOT NULL,
            name VARCHAR(190) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT "active",
            starts_on DATE NULL DEFAULT NULL,
            ends_on DATE NULL DEFAULT NULL,
            budget BIGINT NULL DEFAULT NULL,
            version BIGINT UNSIGNED NOT NULL DEFAULT 0,
            updated_at DATETIME(6) NOT NULL,
            KEY idx_marketing_campaigns_brand (brand_key, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS accounting_campaign_allocations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            entity_type ENUM("transaction","bill") NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            campaign_code VARCHAR(20) NOT NULL,
            brand_key VARCHAR(20) NOT NULL,
            amount BIGINT NOT NULL,
            created_at DATETIME(6) NOT NULL,
            UNIQUE KEY uniq_accounting_campaign_allocation (entity_type, entity_id, campaign_code),
            KEY idx_accounting_campaign_allocation_code (campaign_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS marketing_spend_marks (
            entity_type ENUM("transaction","bill") NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            state VARCHAR(20) NOT NULL DEFAULT "no_campaign",
            note VARCHAR(255) NOT NULL DEFAULT "",
            updated_at DATETIME(6) NOT NULL,
            PRIMARY KEY (entity_type, entity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ] as $statement) {
        $pdo->exec($statement);
    }
    jg_schema_mark_checked($pdo, 'marketing', __FILE__);
}

function jg_marketing_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
}

/** One line of plain text without control characters. */
function jg_marketing_text(mixed $value, int $max): string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) return '';
    $text = preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub((string) $value, 'UTF-8')) ?? '';
    return mb_substr(trim($text), 0, $max);
}

/** The brand behind a name that somebody typed. '' for "General / Shared", empty and brands without campaigns. */
function jg_marketing_brand_key(mixed $name): string
{
    return match (preg_replace('/[^a-z0-9]+/', '', strtolower((string) $name))) {
        'zero', 'zerofoods' => 'zero',
        'jenanggemi', 'jg' => 'jenang-gemi',
        'zfit' => 'zfit',
        default => '',
    };
}

/** The brand of a campaign is in its code. */
function jg_marketing_code_brand(string|int $code): string
{
    return JG_MARKETING_CODE_BRANDS[strstr((string) $code, '-', true)] ?? '';
}

function jg_marketing_rupiah(int $amount): string
{
    return ($amount < 0 ? '-' : '') . 'Rp ' . number_format(abs($amount), 0, ',', '.');
}

/** True for "this table does not exist", which only means that nothing was ever saved in it. */
function jg_marketing_is_missing_table(Throwable $error): bool
{
    return $error instanceof PDOException
        && ((string) $error->getCode() === '42S02' || str_contains(strtolower($error->getMessage()), 'no such table'));
}

// ---- Campaigns -----------------------------------------------------------------------------------------------------

/**
 * Saves the campaigns that the Marketing dashboard sends. All of them or none. A lower version never overwrites a higher
 * one, so messages may arrive late or twice.
 *
 * @return array{saved:int,versions:array<string,int>}
 */
function jg_marketing_save_campaigns(PDO $pdo, mixed $campaigns): array
{
    if (!is_array($campaigns) || !array_is_list($campaigns)) {
        throw new JgMarketingInputError('Send the campaigns as a list.', 'campaigns');
    }
    if (count($campaigns) > JG_MARKETING_MAX_CAMPAIGNS_PER_REQUEST) {
        throw new JgMarketingInputError('Send at most ' . JG_MARKETING_MAX_CAMPAIGNS_PER_REQUEST . ' campaigns at once.', 'campaigns');
    }
    $rows = [];
    foreach ($campaigns as $index => $campaign) {
        $row = jg_marketing_campaign_input($campaign, 'campaigns.' . $index);
        if (isset($rows[$row['code']])) throw new JgMarketingInputError('Campaign ' . $row['code'] . ' is in the list twice.', 'campaigns.' . $index . '.code');
        $rows[$row['code']] = $row;
    }
    if ($rows === []) return ['saved' => 0, 'versions' => []];

    // version comes last: MySQL applies the assignments from left to right, and the others compare with the stored version.
    $keep = static fn (string $column): string => $column . ' = IF(VALUES(version) >= version, VALUES(' . $column . '), ' . $column . ')';
    $save = $pdo->prepare(
        'INSERT INTO marketing_campaigns (code, brand_key, name, status, starts_on, ends_on, budget, version, updated_at)
         VALUES (:code, :brand_key, :name, :status, :starts_on, :ends_on, :budget, :version, :updated_at)
         ON DUPLICATE KEY UPDATE ' . implode(', ', array_map($keep, ['name', 'status', 'starts_on', 'ends_on', 'budget', 'updated_at'])) . ',
            version = GREATEST(version, VALUES(version))'
    );
    $read = $pdo->prepare('SELECT version FROM marketing_campaigns WHERE code = :code');
    $versions = [];
    $saved = 0;
    $pdo->beginTransaction();
    try {
        $now = jg_marketing_now();
        ksort($rows); // the same order in every request, so two requests cannot block each other
        foreach ($rows as $code => $row) {
            $save->execute([...array_combine(array_map(static fn (string $key): string => ':' . $key, array_keys($row)), $row), ':updated_at' => $now]);
            $read->execute([':code' => $code]);
            $versions[$code] = (int) $read->fetchColumn();
            if ($versions[$code] === $row['version']) $saved++;
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    return ['saved' => $saved, 'versions' => $versions];
}

/** @return array{code:string,brand_key:string,name:string,status:string,starts_on:?string,ends_on:?string,budget:?int,version:int} */
function jg_marketing_campaign_input(mixed $campaign, string $at): array
{
    if (!is_array($campaign)) throw new JgMarketingInputError('A campaign must be an object.', $at);
    $code = is_string($campaign['code'] ?? null) ? $campaign['code'] : '';
    if (preg_match('/^(ZERO|JG|ZFIT)-[0-9]{4,8}$/D', $code, $match) !== 1) {
        throw new JgMarketingInputError('A campaign code looks like ZERO-0012, JG-0003 or ZFIT-0001.', $at . '.code');
    }
    $brand = is_string($campaign['brand'] ?? null) ? $campaign['brand'] : '';
    if ($brand !== JG_MARKETING_CODE_BRANDS[$match[1]]) {
        throw new JgMarketingInputError('The brand of ' . $code . ' must be ' . JG_MARKETING_CODE_BRANDS[$match[1]] . '.', $at . '.brand');
    }
    $name = jg_marketing_text($campaign['name'] ?? '', 190);
    if ($name === '') throw new JgMarketingInputError('Campaign ' . $code . ' needs a name.', $at . '.name');
    $status = is_string($campaign['status'] ?? null) ? $campaign['status'] : '';
    if (!in_array($status, JG_MARKETING_CAMPAIGN_STATUSES, true)) {
        throw new JgMarketingInputError('The status of ' . $code . ' must be ' . implode(', ', JG_MARKETING_CAMPAIGN_STATUSES) . '.', $at . '.status');
    }
    $day = static function (string $key) use ($campaign, $code, $at): ?string {
        $value = $campaign[$key] ?? null;
        if ($value === null || $value === '') return null;
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new JgMarketingInputError('A date of ' . $code . ' must look like 2026-12-31.', $at . '.' . $key);
        }
        return $value;
    };
    $startsOn = $day('starts_on');
    $endsOn = $day('ends_on');
    if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
        throw new JgMarketingInputError('Campaign ' . $code . ' ends before it starts.', $at . '.ends_on');
    }
    $budget = $campaign['budget'] ?? null;
    if ($budget !== null && (!is_int($budget) || $budget < 0)) {
        throw new JgMarketingInputError('The budget of ' . $code . ' must be whole rupiah.', $at . '.budget');
    }
    $version = $campaign['version'] ?? null;
    if (!is_int($version) || $version < 1) throw new JgMarketingInputError('Campaign ' . $code . ' needs a version number.', $at . '.version');
    return ['code' => $code, 'brand_key' => $brand, 'name' => $name, 'status' => $status,
        'starts_on' => $startsOn, 'ends_on' => $endsOn, 'budget' => $budget, 'version' => $version];
}

/** Before the first list arrives nothing about campaigns is asked of anybody. */
function jg_marketing_has_campaigns(PDO $pdo): bool
{
    try {
        return $pdo->query('SELECT 1 FROM marketing_campaigns LIMIT 1')->fetchColumn() !== false;
    } catch (Throwable $error) {
        if (!jg_marketing_is_missing_table($error)) throw $error;
        return false;
    }
}

/**
 * The list for the campaign picker: active, paused and recently ended campaigns first, then drafts and old ones.
 * @return list<array{code:string,brand_key:string,brand_name:string,name:string,status:string,starts_on:?string,ends_on:?string}>
 */
function jg_marketing_campaigns(PDO $pdo, ?DateTimeImmutable $today = null): array
{
    $recently = ($today ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-60 days')->format('Y-m-d');
    $rows = $pdo->query('SELECT code, brand_key, name, status, starts_on, ends_on FROM marketing_campaigns')->fetchAll(PDO::FETCH_ASSOC);
    $rank = static fn (array $row): int => match ((string) $row['status']) {
        'active' => 0,
        'paused' => 1,
        'ended' => (string) $row['ends_on'] >= $recently ? 2 : 4,
        default => 3,
    };
    usort($rows, static fn (array $a, array $b): int => $rank($a) <=> $rank($b)
        ?: strcmp((string) $b['starts_on'], (string) $a['starts_on'])
        ?: strnatcmp((string) $b['code'], (string) $a['code']));
    return array_map(static fn (array $row): array => [
        'code' => (string) $row['code'],
        'brand_key' => (string) $row['brand_key'],
        'brand_name' => JG_MARKETING_BRANDS[(string) $row['brand_key']] ?? (string) $row['brand_key'],
        'name' => (string) $row['name'],
        'status' => (string) $row['status'],
        'starts_on' => $row['starts_on'] === null ? null : (string) $row['starts_on'],
        'ends_on' => $row['ends_on'] === null ? null : (string) $row['ends_on'],
    ], $rows);
}

/** @param array<int,string> $codes @return array<string,array{brand_key:string,name:string}> */
function jg_marketing_campaigns_by_code(PDO $pdo, array $codes): array
{
    if ($codes === []) return [];
    $stmt = $pdo->prepare('SELECT code, brand_key, name FROM marketing_campaigns WHERE code IN (' . implode(',', array_fill(0, count($codes), '?')) . ')');
    $stmt->execute(array_values($codes));
    $found = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $found[(string) $row['code']] = ['brand_key' => (string) $row['brand_key'], 'name' => (string) $row['name']];
    }
    return $found;
}

// ---- Which costs can belong to a campaign ----------------------------------------------------------------------------

/**
 * Categories that are ads or other marketing, by the bucket that Profit and Loss really uses. Never by name or number.
 * @return array<int,array{bucket:string,in_profit:bool,name:string,key:string}>
 */
function jg_marketing_cost_categories(PDO $pdo): array
{
    $categories = [];
    foreach (jg_accounting_pnl_category_settings($pdo) as $setting) {
        if (!in_array($setting['pnl_bucket'], JG_MARKETING_COST_BUCKETS, true)) continue;
        $categories[(int) $setting['category_id']] = [
            'bucket' => (string) $setting['pnl_bucket'],
            'in_profit' => (bool) $setting['include_in_net_profit'],
            'name' => (string) $setting['name'],
            'key' => (string) $setting['category_key'],
        ];
    }
    return $categories;
}

/** @return array{ad_category_ids:list<int>,marketing_category_ids:list<int>} */
function jg_marketing_category_ids(PDO $pdo): array
{
    $ids = ['ad_cost' => [], 'marketing' => []];
    foreach (jg_marketing_cost_categories($pdo) as $id => $category) $ids[$category['bucket']][] = $id;
    return ['ad_category_ids' => $ids['ad_cost'], 'marketing_category_ids' => $ids['marketing']];
}

/** Money out that Profit and Loss reads by its own category. A bill payment is not: its bill says what it was for. */
function jg_marketing_is_cost(string $type, string $direction): bool
{
    return $direction === 'money_out' && in_array($type, ['expense', 'adjustment'], true);
}

// ---- The campaigns of one entry --------------------------------------------------------------------------------------

/**
 * What a request says about campaigns.
 *   null                              it says nothing
 *   links = [code => amount or null]  the campaigns; a missing amount means the whole entry
 *   exempt = note                     somebody looked at it: it belongs to no campaign
 *
 * @return array{links:array<string,?int>,exempt:?string}|null
 */
function jg_marketing_links_input(array $body): ?array
{
    $decode = static function (mixed $value, string $field): mixed {
        if (!is_string($value)) return $value; // a form with a receipt sends JSON as text
        if (trim($value) === '') return null;
        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE) throw new JgMarketingInputError('The campaigns could not be read. Try again.', $field);
        return $decoded;
    };
    $rows = $decode($body['campaign_allocations'] ?? null, 'campaign_allocations');
    $exempt = $decode($body['campaign_exempt'] ?? null, 'campaign_exempt');
    if ($rows !== null && !is_array($rows)) throw new JgMarketingInputError('The campaigns could not be read. Try again.', 'campaign_allocations');
    $isExempt = is_array($exempt) || $exempt === true || $exempt === 1;
    if ($rows === null && !$isExempt) return null;

    $links = [];
    foreach ($rows ?? [] as $row) {
        $code = is_array($row) ? strtoupper(jg_marketing_text($row['campaign_code'] ?? $row['code'] ?? '', 20)) : '';
        if ($code === '') throw new JgMarketingInputError('Choose a campaign on every line.', 'campaign_allocations');
        if (array_key_exists($code, $links)) throw new JgMarketingInputError('A campaign is in the list twice. Put its amounts together.', 'campaign_allocations');
        $amount = $row['amount'] ?? null;
        if ($amount === null || $amount === '') {
            $links[$code] = null;
            continue;
        }
        // "1.250.000" and "1250000" are both fine; "1250000.00" is not, because the dot would be read as thousands.
        if (is_string($amount)) $amount = preg_match('/^\s*(?:Rp\.?\s*)?([0-9]{1,3}(?:\.[0-9]{3})+|[0-9]{1,15})\s*$/iD', $amount, $match) === 1 ? (int) str_replace('.', '', $match[1]) : 0;
        if (is_float($amount) && $amount === floor($amount) && abs($amount) < PHP_INT_MAX) $amount = (int) $amount;
        if (!is_int($amount) || $amount < 1) throw new JgMarketingInputError('Enter an amount in whole rupiah for every campaign.', 'campaign_allocations');
        $links[$code] = $amount;
    }
    if (count($links) > 50) throw new JgMarketingInputError('One entry can have at most 50 campaigns.', 'campaign_allocations');
    if ($links !== [] && $isExempt) {
        throw new JgMarketingInputError('Choose campaigns, or mark it as not for a campaign. Not both.', 'campaign_allocations');
    }
    return ['links' => $links, 'exempt' => $isExempt ? jg_marketing_text(is_array($exempt) ? ($exempt['note'] ?? '') : '', 255) : null];
}

/** @return array{links:array<string,int>,exempt:?string} */
function jg_marketing_stored_links(PDO $pdo, string $entityType, int $entityId): array
{
    try {
        return jg_marketing_stored_links_map($pdo, $entityType, [$entityId])[$entityId] ?? ['links' => [], 'exempt' => null];
    } catch (Throwable $error) {
        if (!jg_marketing_is_missing_table($error)) throw $error;
        return ['links' => [], 'exempt' => null];
    }
}

/** @param array<int,int> $entityIds @return array<int,array{links:array<string,int>,exempt:?string}> only entries that have something */
function jg_marketing_stored_links_map(PDO $pdo, string $entityType, array $entityIds): array
{
    $map = [];
    foreach (array_chunk(array_values(array_unique(array_map('intval', $entityIds))), 1000) as $ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $links = $pdo->prepare('SELECT entity_id, campaign_code, amount FROM accounting_campaign_allocations WHERE entity_type = ? AND entity_id IN (' . $in . ') ORDER BY entity_id, id');
        $links->execute([$entityType, ...$ids]);
        foreach ($links->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['entity_id']] ??= ['links' => [], 'exempt' => null];
            $map[(int) $row['entity_id']]['links'][(string) $row['campaign_code']] = (int) $row['amount'];
        }
        $marks = $pdo->prepare('SELECT entity_id, note FROM marketing_spend_marks WHERE state = "no_campaign" AND entity_type = ? AND entity_id IN (' . $in . ')');
        $marks->execute([$entityType, ...$ids]);
        foreach ($marks->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['entity_id']] ??= ['links' => [], 'exempt' => null];
            if ($map[(int) $row['entity_id']]['links'] === []) $map[(int) $row['entity_id']]['exempt'] = (string) $row['note'];
        }
    }
    return $map;
}

/**
 * Decides which campaigns an entry has after a request, before anything is written. Throws when they do not fit.
 *
 * @param array{entity_type:string,entity_id:int,is_cost:bool,category_id:int,brand:string,amount:int,old_amount?:int} $entry
 * @return array{links:array<string,int>,exempt:?string}|null the new set to store, or null when nothing changes
 */
function jg_marketing_entry_links(PDO $pdo, array $body, array $entry): ?array
{
    $said = jg_marketing_links_input($body);
    $stored = $entry['entity_id'] > 0
        ? jg_marketing_stored_links($pdo, $entry['entity_type'], $entry['entity_id'])
        : ['links' => [], 'exempt' => null];
    $listed = jg_marketing_has_campaigns($pdo);
    if ($said === null && $stored['links'] === [] && $stored['exempt'] === null && !$listed) return null;

    $bucket = $entry['is_cost'] ? (jg_marketing_cost_categories($pdo)[$entry['category_id']]['bucket'] ?? '') : '';
    if ($bucket === '') {
        if ($said !== null && $said['links'] !== []) {
            throw new JgMarketingInputError('Only costs in an ad or marketing category can have a campaign. Change the category first.', 'campaign_allocations');
        }
        $set = ['links' => [], 'exempt' => null]; // it is no longer an ad cost, so its campaigns end here
    } elseif ($said !== null) {
        $set = $said;
        foreach ($set['links'] as $code => $amount) {
            if ($amount !== null) continue;
            if (count($set['links']) > 1) throw new JgMarketingInputError('Enter an amount for every campaign.', 'campaign_allocations');
            $set['links'][$code] = $entry['amount'];
        }
    } else {
        $set = $stored;
        // One campaign that had the whole entry keeps the whole entry when the amount is corrected.
        if (count($set['links']) === 1 && reset($set['links']) === ($entry['old_amount'] ?? null)) {
            $set['links'][array_key_first($set['links'])] = $entry['amount'];
        }
    }
    try {
        jg_marketing_check_links($pdo, $set['links'], $entry['amount'], $entry['brand'], $said === null);
    } catch (JgMarketingInputError $error) {
        if ($listed || $said !== null) throw $error;
        $set['links'] = []; // the campaign list was emptied, so nobody could correct them on the screen
    }
    if ($bucket === 'ad_cost' && $set['links'] === [] && $set['exempt'] === null && $listed) {
        // A page that was opened before the campaigns came has no field for them, so its request does not name them at all.
        throw new JgMarketingInputError('Choose a campaign for this ad spend, or mark it as not for a campaign.'
            . ($said === null ? ' If you see no field for it, reload the page.' : ''), 'campaign_allocations');
    }
    return jg_marketing_same_links($set, $stored) ? null : $set;
}

/** The order of the campaigns does not matter. An empty note is still a mark, so null and '' are different. */
function jg_marketing_same_links(array $a, array $b): bool
{
    return $a['exempt'] === $b['exempt'] && $a['links'] == $b['links'];
}

/** @param array<string,int> $links */
function jg_marketing_check_links(PDO $pdo, array $links, int $entryAmount, string $entryBrand, bool $stored = false): void
{
    if ($links === []) return;
    $campaigns = jg_marketing_campaigns_by_code($pdo, array_keys($links));
    $brand = jg_marketing_brand_key($entryBrand);
    foreach (array_keys($links) as $code) {
        $campaign = $campaigns[$code] ?? null;
        if ($campaign === null && $stored) $campaign = ['brand_key' => jg_marketing_code_brand($code), 'name' => $code]; // it was in the list before
        if ($campaign === null) throw new JgMarketingInputError('Executive does not know campaign ' . $code . '. Choose another one.', 'campaign_allocations');
        // An entry for one brand cannot pay for a campaign of another. A shared entry may be split over all brands.
        if ($brand !== '' && $campaign['brand_key'] !== $brand) {
            throw new JgMarketingInputError(
                'This entry is for ' . JG_MARKETING_BRANDS[$brand] . ', but “' . $campaign['name'] . '” is a campaign of ' . JG_MARKETING_BRANDS[$campaign['brand_key']]
                    . '. Choose a campaign of ' . JG_MARKETING_BRANDS[$brand] . ', or change the brand to General / Shared.',
                'campaign_allocations'
            );
        }
    }
    $sum = array_sum($links);
    if ($sum > $entryAmount) {
        throw new JgMarketingInputError(
            'The campaigns add up to ' . jg_marketing_rupiah((int) $sum) . ', but this entry is only ' . jg_marketing_rupiah($entryAmount) . '.'
                . ($stored ? ' Change the campaign amounts too.' : ''),
            'campaign_allocations'
        );
    }
}

/**
 * Replaces the campaigns of an entry and writes the audit log. Call it inside the database transaction of the entry.
 * @param array{links:array<string,int>,exempt:?string} $set already checked
 */
function jg_marketing_store_links(PDO $pdo, string $entityType, int $entityId, array $set): void
{
    $old = jg_marketing_stored_links($pdo, $entityType, $entityId);
    if (jg_marketing_same_links($old, $set)) return;
    $key = [':entity_type' => $entityType, ':entity_id' => $entityId];
    // A DELETE that finds nothing still locks the place where the next entries are written, and two people who save at the same
    // moment would block each other. So only what is there is deleted.
    if ($old['links'] !== []) $pdo->prepare('DELETE FROM accounting_campaign_allocations WHERE entity_type = :entity_type AND entity_id = :entity_id')->execute($key);
    if ($old['exempt'] !== null) $pdo->prepare('DELETE FROM marketing_spend_marks WHERE entity_type = :entity_type AND entity_id = :entity_id')->execute($key);
    $now = jg_marketing_now();
    if ($set['links'] !== []) {
        $insert = $pdo->prepare(
            'INSERT INTO accounting_campaign_allocations (entity_type, entity_id, campaign_code, brand_key, amount, created_at)
             VALUES (:entity_type, :entity_id, :campaign_code, :brand_key, :amount, :created_at)'
        );
        foreach ($set['links'] as $code => $amount) {
            $insert->execute([...$key, ':campaign_code' => $code, ':brand_key' => jg_marketing_code_brand($code), ':amount' => $amount, ':created_at' => $now]);
        }
    } elseif ($set['exempt'] !== null) {
        $pdo->prepare('INSERT INTO marketing_spend_marks (entity_type, entity_id, state, note, updated_at) VALUES (:entity_type, :entity_id, "no_campaign", :note, :updated_at)')
            ->execute([...$key, ':note' => $set['exempt'], ':updated_at' => $now]);
    }
    jg_accounting_insert_audit($pdo, $entityType, $entityId, 'link_campaign', $old, $set);
}

/**
 * Sets the campaigns of an entry without editing the entry. This also works for paid bills, for costs that were paid from
 * a marketplace wallet and for other rows that the form refuses to edit.
 */
function jg_marketing_save_campaign_allocations(PDO $pdo, array $body): array
{
    $entityType = is_string($body['entity_type'] ?? null) ? $body['entity_type'] : '';
    $entityId = (int) ($body['entity_id'] ?? 0);
    if (!in_array($entityType, ['transaction', 'bill'], true) || $entityId < 1) {
        throw new JgMarketingInputError('Choose an entry first.', 'entity_id');
    }
    $noCampaign = in_array($body['no_campaign'] ?? false, [true, 1, '1', 'true'], true);
    $request = [
        'campaign_allocations' => $body['allocations'] ?? $body['campaign_allocations'] ?? [],
        'campaign_exempt' => $noCampaign ? ['note' => $body['note'] ?? ''] : null,
    ];
    if ($request['campaign_allocations'] === '') $request['campaign_allocations'] = [];

    jg_accounting_in_transaction($pdo, static function () use ($pdo, $entityType, $entityId, $request): void {
        $stmt = $pdo->prepare($entityType === 'bill'
            ? 'SELECT total_amount AS amount, status, category_id, brand, "" AS type, "" AS direction FROM accounting_bills WHERE id = :id FOR UPDATE'
            : 'SELECT amount, status, category_id, brand, type, direction FROM accounting_transactions WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new JgMarketingInputError('This entry does not exist.', 'entity_id');
        if ((string) $row['status'] === 'void') throw new JgMarketingInputError('This entry was removed, so its campaigns cannot be changed.', 'entity_id');
        if ((string) $row['type'] === 'bill_payment') throw new JgMarketingInputError('Choose the campaign on the bill. Its payments follow it.', 'entity_id');
        $entry = [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'is_cost' => $entityType === 'bill' || jg_marketing_is_cost((string) $row['type'], (string) $row['direction']),
            'category_id' => (int) $row['category_id'],
            'brand' => (string) $row['brand'],
            'amount' => (int) $row['amount'],
        ];
        if (!$entry['is_cost'] || !isset(jg_marketing_cost_categories($pdo)[$entry['category_id']])) {
            throw new JgMarketingInputError('Only costs in an ad or marketing category can have a campaign. Change the category first.', 'entity_id');
        }
        $set = jg_marketing_links_input($request) ?? ['links' => [], 'exempt' => null];
        if (count($set['links']) === 1 && reset($set['links']) === null) $set['links'][array_key_first($set['links'])] = $entry['amount'];
        if (in_array(null, $set['links'], true)) throw new JgMarketingInputError('Enter an amount for every campaign.', 'campaign_allocations');
        jg_marketing_check_links($pdo, $set['links'], $entry['amount'], $entry['brand']);
        jg_marketing_store_links($pdo, $entityType, $entityId, $set);
    });
    return ['entity_type' => $entityType, 'entity_id' => $entityId, ...(jg_marketing_campaign_fields($pdo, $entityType, [$entityId])[$entityId] ?? [])];
}

/** 'exempt' and 'not_ads' are both fine as they are; 'none' and 'part' still need somebody. */
function jg_marketing_campaign_state(bool $isAds, int $amount, int $linked, bool $exempt): string
{
    return match (true) {
        $linked > 0 => $linked >= $amount ? 'assigned' : 'part',
        $exempt => 'exempt',
        default => $isAds ? 'none' : 'not_ads',
    };
}

/**
 * campaign_allocations, campaign_state and campaign_note of entries, for the screens of Accounting.
 * @param array<int,int> $ids
 * @return array<int,array{campaign_allocations:list<array{campaign_code:string,campaign_name:string,brand_key:string,amount:int}>,campaign_state:string,campaign_note:string}>
 */
function jg_marketing_campaign_fields(PDO $pdo, string $entityType, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    if ($ids === []) return [];
    $stored = jg_marketing_stored_links_map($pdo, $entityType, $ids);
    $codes = [];
    foreach ($stored as $set) $codes += $set['links'];
    $campaigns = jg_marketing_campaigns_by_code($pdo, array_keys($codes));
    $categories = jg_marketing_cost_categories($pdo);
    $fields = [];
    foreach (array_chunk($ids, 1000) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $pdo->prepare($entityType === 'bill'
            ? 'SELECT id, total_amount AS amount, category_id, "expense" AS type, "money_out" AS direction FROM accounting_bills WHERE id IN (' . $in . ')'
            : 'SELECT id, amount, category_id, type, direction FROM accounting_transactions WHERE id IN (' . $in . ')');
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $set = $stored[(int) $row['id']] ?? ['links' => [], 'exempt' => null];
            $isAds = jg_marketing_is_cost((string) $row['type'], (string) $row['direction'])
                && ($categories[(int) $row['category_id']]['bucket'] ?? '') === 'ad_cost';
            $allocations = [];
            foreach ($set['links'] as $code => $amount) {
                $allocations[] = ['campaign_code' => (string) $code, 'campaign_name' => $campaigns[$code]['name'] ?? (string) $code,
                    'brand_key' => jg_marketing_code_brand($code), 'amount' => $amount];
            }
            $fields[(int) $row['id']] = [
                'campaign_allocations' => $allocations,
                'campaign_state' => jg_marketing_campaign_state($isAds, (int) $row['amount'], (int) array_sum($set['links']), $set['exempt'] !== null),
                'campaign_note' => (string) $set['exempt'],
            ];
        }
    }
    return $fields;
}

/**
 * Adds the campaign fields to rows of Accounting. A problem with campaigns never hides the rows themselves.
 * @param list<array<string,mixed>> $rows
 */
function jg_marketing_with_campaigns(PDO $pdo, string $entityType, array $rows, string $idKey = 'id', ?string $kind = null): array
{
    $mine = array_filter($rows, static fn (array $row): bool => $kind === null || ($row['kind'] ?? '') === $kind);
    try {
        $fields = jg_marketing_campaign_fields($pdo, $entityType, array_column($mine, $idKey));
    } catch (Throwable $error) {
        error_log('Campaigns of accounting entries are unavailable: ' . $error->getMessage());
        $fields = [];
    }
    foreach ($mine as $index => $row) {
        $rows[$index] += $fields[(int) $row[$idKey]] ?? ['campaign_allocations' => [], 'campaign_state' => 'not_ads', 'campaign_note' => ''];
    }
    return $rows;
}

// ---- What was spent --------------------------------------------------------------------------------------------------

/** floor(a * b / c) and the remainder, also when a * b does not fit in 64 bits. Needs 0 <= a <= c, 0 <= b <= c and c below 3 * 10^18. */
function jg_marketing_muldiv(int $a, int $b, int $c): array
{
    if ($a === 0 || $b === 0) return [0, 0];
    if ($a <= intdiv(PHP_INT_MAX, $b)) return [intdiv($a * $b, $c), ($a * $b) % $c];
    $quotient = $remainder = 0;
    for ($bit = 62; $bit >= 0; $bit--) {
        $quotient *= 2;
        $remainder *= 2;
        if (($b >> $bit) & 1) $remainder += $a;
        $quotient += intdiv($remainder, $c);
        $remainder %= $c;
    }
    return [$quotient, $remainder];
}

/**
 * Spreads the campaigns of a bill over its payments, oldest payment first. Every payment takes its part of what is still
 * open. So a payment never carries more than it is worth, and the last one closes every campaign to the rupiah.
 *
 * @param array<string,int> $links campaign => rupiah of the whole bill
 * @param array<int,int> $payments payment id => rupiah
 * @return array{0:array<int,array<string,int>>,1:array<string,int>} the parts per payment, and what later payments still carry
 */
function jg_marketing_split_over_payments(array $links, int $total, array $payments): array
{
    $open = $links;
    $open[''] = max(0, $total - (int) array_sum($links)); // the part of the bill without a campaign
    $openTotal = (int) array_sum($open);
    $parts = [];
    foreach ($payments as $id => $paid) {
        $parts[$id] = [];
        $take = min($paid, $openTotal);
        if ($take <= 0) continue;
        $shares = $remainders = [];
        foreach ($open as $code => $amount) [$shares[$code], $remainders[$code]] = jg_marketing_muldiv($amount, $take, $openTotal);
        $left = $take - array_sum($shares);
        arsort($remainders);
        foreach (array_slice(array_keys($remainders), 0, (int) $left) as $code) $shares[$code]++;
        foreach ($shares as $code => $share) {
            $open[$code] -= $share;
            if ($code !== '' && $share > 0) $parts[$id][$code] = $share;
        }
        $openTotal -= $take;
    }
    unset($open['']);
    return [$parts, array_filter($open)];
}

/**
 * Every ad and marketing cost of these months, one row per expense and per bill payment. The counted rows are exactly the
 * ones that Profit and Loss adds up: posted, in the month of the payment, with the category of the expense or of the bill.
 * Rows that do not count (removed, waiting, switched off in the settings) are listed too, with 'counted' = false.
 *
 * @return list<array{id:string,entity_type:string,entity_id:int,date:string,month:string,status:string,category_id:int,category:string,
 *   category_key:string,bucket:string,counted:bool,brand:string,brand_name:string,channel:string,amount:int,links:array<string,int>,
 *   entry_amount:int,entry_links:array<string,int>,exempt:?string}>
 */
function jg_marketing_cost_rows(PDO $pdo, string $fromMonth, string $toMonth): array
{
    $categories = jg_marketing_cost_categories($pdo);
    $in = $categories === [] ? 'NULL' : implode(',', array_keys($categories)); // integers from the database
    $row = static function (array $raw, string $id, string $type, int $entityId, int $entryAmount, array $brands) use ($categories): array {
        $category = $categories[(int) $raw['category_id']] ?? ['bucket' => '', 'in_profit' => false, 'name' => (string) ($raw['category_name'] ?? ''), 'key' => ''];
        $brandName = '';
        foreach ($brands as $name) if ($brandName === '') $brandName = trim((string) $name); // the same order as in Profit and Loss
        return [
            'id' => $id, 'entity_type' => $type, 'entity_id' => $entityId,
            'date' => (string) $raw['transaction_date'], 'month' => (string) $raw['business_month'], 'status' => (string) $raw['status'],
            'category_id' => (int) $raw['category_id'], 'category' => $category['name'], 'category_key' => $category['key'], 'bucket' => $category['bucket'],
            'counted' => (string) $raw['status'] === 'posted' && $category['in_profit'],
            'brand' => jg_marketing_brand_key($brandName), 'brand_name' => $brandName, 'channel' => trim((string) $raw['channel']),
            'amount' => (int) $raw['amount'], 'links' => [], 'entry_amount' => $entryAmount, 'entry_links' => [], 'exempt' => null,
        ];
    };

    $stmt = $pdo->prepare(
        'SELECT t.id, t.transaction_date, t.business_month, t.status, t.category_id, c.name AS category_name, t.brand, a.brand AS account_brand, t.channel, t.amount
         FROM accounting_transactions t
         LEFT JOIN accounting_categories c ON c.id = t.category_id
         LEFT JOIN accounting_accounts a ON a.id = t.account_id
         WHERE t.direction = "money_out" AND t.type IN ("expense", "adjustment") AND t.business_month BETWEEN ? AND ?
           AND (t.category_id IN (' . $in . ') OR EXISTS (SELECT 1 FROM accounting_campaign_allocations x WHERE x.entity_type = "transaction" AND x.entity_id = t.id))
         ORDER BY t.transaction_date, t.id'
    );
    $stmt->execute([$fromMonth, $toMonth]);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $raw) {
        $rows[] = $row($raw, 'txn:' . $raw['id'], 'transaction', (int) $raw['id'], (int) $raw['amount'], [$raw['brand'], $raw['account_brand']]);
    }
    $stored = jg_marketing_stored_links_map($pdo, 'transaction', array_column($rows, 'entity_id'));
    foreach ($rows as $index => $entry) {
        $set = $stored[$entry['entity_id']] ?? null;
        if ($set !== null) $rows[$index] = ['links' => $set['links'], 'entry_links' => $set['links'], 'exempt' => $set['exempt']] + $entry;
    }

    // Bills count through their payments. All payments of a bill are needed to share its campaigns, also those of other months.
    $bills = $pdo->prepare(
        'SELECT DISTINCT bp.bill_id
         FROM accounting_bill_payments bp
         INNER JOIN accounting_transactions t ON t.id = bp.transaction_id
         INNER JOIN accounting_bills b ON b.id = bp.bill_id
         WHERE t.business_month BETWEEN ? AND ?
           AND (b.category_id IN (' . $in . ') OR EXISTS (SELECT 1 FROM accounting_campaign_allocations x WHERE x.entity_type = "bill" AND x.entity_id = b.id))'
    );
    $bills->execute([$fromMonth, $toMonth]);
    $billIds = array_map('intval', $bills->fetchAll(PDO::FETCH_COLUMN));
    $billRows = jg_marketing_bill_payments($pdo, $billIds);
    $stored = jg_marketing_stored_links_map($pdo, 'bill', $billIds);
    foreach ($billRows as $billId => $payments) {
        $set = $stored[$billId] ?? ['links' => [], 'exempt' => null];
        $total = (int) $payments[0]['total_amount'];
        $posted = array_filter($payments, static fn (array $payment): bool => (string) $payment['status'] === 'posted');
        [$parts] = jg_marketing_split_over_payments($set['links'], $total, array_column($posted, 'amount', 'payment_id'));
        foreach ($payments as $raw) {
            if ($raw['business_month'] < $fromMonth || $raw['business_month'] > $toMonth) continue;
            $id = (int) $raw['payment_id'];
            // A removed payment shows what it would have carried. It is not counted.
            $links = $parts[$id] ?? jg_marketing_split_over_payments($set['links'], $total, [$id => (int) $raw['amount']])[0][$id];
            $rows[] = ['links' => $links, 'entry_links' => $set['links'], 'exempt' => $set['exempt']]
                + $row($raw, 'billpay:' . $id, 'bill', $billId, $total, [$raw['bill_brand'], $raw['brand'], $raw['account_brand']]);
        }
    }
    usort($rows, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']) ?: strnatcmp($a['id'], $b['id']));
    return $rows;
}

/** @param array<int,int> $billIds @return array<int,list<array<string,mixed>>> all payments per bill, oldest first */
function jg_marketing_bill_payments(PDO $pdo, array $billIds): array
{
    $payments = [];
    foreach (array_chunk(array_map('intval', $billIds), 1000) as $chunk) {
        foreach ($pdo->query(
            'SELECT bp.id AS payment_id, bp.bill_id, bp.amount, t.transaction_date, t.business_month, t.status, t.brand,
                    b.category_id, c.name AS category_name, b.brand AS bill_brand, a.brand AS account_brand, b.channel, b.total_amount
             FROM accounting_bill_payments bp
             INNER JOIN accounting_transactions t ON t.id = bp.transaction_id
             INNER JOIN accounting_bills b ON b.id = bp.bill_id
             LEFT JOIN accounting_categories c ON c.id = b.category_id
             LEFT JOIN accounting_accounts a ON a.id = bp.account_id
             WHERE bp.bill_id IN (' . implode(',', $chunk) . ')
             ORDER BY t.transaction_date, t.id, bp.id'
        )->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $payments[(int) $row['bill_id']][] = $row;
        }
    }
    return $payments;
}

/**
 * Ad costs in Profit and Loss that still need a campaign: spend = allocated + exempt + unassigned.
 * One item per entry. A bill has one item, with the payments of the chosen month (or all of them without a month).
 * `months` counts every open entry, also the ones beyond the limit, so that each month can be found.
 * `other_costs` is the same for the other marketing costs, beside the ads. They can have a campaign, but do not need one.
 */
function jg_marketing_unmatched(PDO $pdo, ?string $month = null, int $limit = 500): array
{
    $rows = jg_marketing_cost_rows($pdo, $month ?? '2000-01', $month ?? '9999-12');
    return jg_marketing_open_costs($pdo, $rows, 'ad_cost', $limit) + ['other_costs' => jg_marketing_open_costs($pdo, $rows, 'marketing', $limit)];
}

/** The costs of one bucket that have no campaign yet, for jg_marketing_unmatched(). $rows come from jg_marketing_cost_rows(). */
function jg_marketing_open_costs(PDO $pdo, array $rows, string $bucket, int $limit): array
{
    $totals = ['spend' => 0, 'allocated' => 0, 'exempt' => 0, 'unassigned' => 0];
    $items = [];
    $months = [];
    foreach ($rows as $row) {
        if (!$row['counted'] || $row['bucket'] !== $bucket) continue;
        $linked = (int) array_sum($row['links']);
        $open = $row['amount'] - $linked;
        $totals['spend'] += $row['amount'];
        $totals['allocated'] += $linked;
        if ($row['exempt'] !== null) {
            $totals['exempt'] += $open;
            continue;
        }
        $totals['unassigned'] += $open;
        if ($open <= 0) continue;
        $key = $row['entity_type'] . ':' . $row['entity_id'];
        $months[$row['month']][$key] = true;
        $items[$key] ??= [
            'entity_type' => $row['entity_type'], 'entity_id' => $row['entity_id'], 'date' => $row['date'], 'month' => $row['month'],
            'label' => '', 'category' => $row['category'], 'brand' => $row['brand_name'], 'amount' => 0, 'allocated' => 0, 'unassigned' => 0,
            'reason' => $row['entry_links'] === [] ? 'No campaign was chosen.' : 'Only a part of it has a campaign.',
            'suggested' => null, 'entry_amount' => $row['entry_amount'],
        ];
        $items[$key] = ['date' => max($items[$key]['date'], $row['date']), 'month' => max($items[$key]['month'], $row['month']),
            'amount' => $items[$key]['amount'] + $row['amount'], 'allocated' => $items[$key]['allocated'] + $linked,
            'unassigned' => $items[$key]['unassigned'] + $open] + $items[$key];
    }
    usort($items, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']) ?: $b['entity_id'] <=> $a['entity_id']);
    $total = count($items);
    $items = jg_marketing_suggest(jg_marketing_label($pdo, array_slice($items, 0, $limit)), $pdo);
    return ['items' => array_map(static fn (array $item): array => array_diff_key($item, ['vendor_id' => 1, 'text' => 1]), $items),
        'totals' => $totals, 'more' => $total - count($items), 'months' => array_map(count(...), $months)];
}

/** Gives the items the words that staff know them by. For the screens of Accounting only, never for the feed. */
function jg_marketing_label(PDO $pdo, array $items): array
{
    foreach (['transaction', 'bill'] as $type) {
        $ids = array_column(array_filter($items, static fn (array $item): bool => $item['entity_type'] === $type), 'entity_id');
        if ($ids === []) continue;
        $words = [];
        foreach ($pdo->query($type === 'bill'
            ? 'SELECT b.id, b.vendor_id, cp.name AS vendor, b.bill_no AS number, b.notes, "" AS description FROM accounting_bills b
               LEFT JOIN accounting_counterparties cp ON cp.id = b.vendor_id WHERE b.id IN (' . implode(',', $ids) . ')'
            : 'SELECT t.id, t.counterparty_id AS vendor_id, cp.name AS vendor, COALESCE(NULLIF(t.invoice_no, ""), t.reference_no) AS number, t.notes, t.description
               FROM accounting_transactions t LEFT JOIN accounting_counterparties cp ON cp.id = t.counterparty_id WHERE t.id IN (' . implode(',', $ids) . ')'
        )->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $words[(int) $row['id']] = $row;
        }
        foreach ($items as $index => $item) {
            if ($item['entity_type'] !== $type) continue;
            $row = $words[$item['entity_id']] ?? [];
            $about = jg_marketing_text($row['description'] ?? '', 120) ?: jg_marketing_text($row['notes'] ?? '', 120);
            $items[$index]['label'] = implode(' · ', array_filter([jg_marketing_text($row['vendor'] ?? '', 120), jg_marketing_text($row['number'] ?? '', 60), $about])) ?: $item['category'];
            $items[$index]['vendor_id'] = (int) ($row['vendor_id'] ?? 0);
            $items[$index]['text'] = implode(' ', [$row['number'] ?? '', $row['description'] ?? '', $row['notes'] ?? '']);
        }
    }
    return $items;
}

/**
 * A campaign that probably fits. Only a suggestion: nothing is saved until somebody agrees.
 * First a code that is written in the entry, then the only campaign that ran on that day, then what the same vendor had last.
 */
function jg_marketing_suggest(array $items, PDO $pdo): array
{
    if ($items === []) return [];
    $campaigns = array_column(jg_marketing_campaigns($pdo), null, 'code');
    $lastByVendor = [];
    foreach ($pdo->query(
        'SELECT COALESCE(t.counterparty_id, b.vendor_id) AS vendor_id, x.campaign_code
         FROM accounting_campaign_allocations x
         LEFT JOIN accounting_transactions t ON x.entity_type = "transaction" AND t.id = x.entity_id
         LEFT JOIN accounting_bills b ON x.entity_type = "bill" AND b.id = x.entity_id
         ORDER BY COALESCE(t.transaction_date, b.issue_date), x.id'
    )->fetchAll(PDO::FETCH_ASSOC) as $row) {
        unset($lastByVendor[(int) $row['vendor_id']][(string) $row['campaign_code']]);
        $lastByVendor[(int) $row['vendor_id']][(string) $row['campaign_code']] = true; // the newest one is last
    }
    foreach ($items as $index => $item) {
        $brand = jg_marketing_brand_key($item['brand']);
        $fits = array_filter($campaigns, static fn (array $campaign): bool => $brand === '' || $campaign['brand_key'] === $brand);
        // Networks charge a few days late, so a campaign may have ended up to a week before the payment.
        $ran = array_filter($fits, static fn (array $campaign): bool => $campaign['status'] !== 'draft'
            && ($campaign['starts_on'] === null || $campaign['starts_on'] <= $item['date'])
            && ($campaign['ends_on'] === null || $campaign['ends_on'] >= (new DateTimeImmutable($item['date']))->modify('-7 days')->format('Y-m-d')));
        preg_match_all('/\b(?:ZERO|JG|ZFIT)-[0-9]{4,8}\b/i', $item['text'], $written);
        $guess = array_values(array_intersect(array_map('strtoupper', $written[0]), array_keys($fits)))[0] ?? null;
        if ($guess === null && count($ran) === 1) $guess = array_key_first($ran);
        if ($guess === null) $guess = array_values(array_intersect(array_reverse(array_keys($lastByVendor[$item['vendor_id']] ?? [])), array_keys($ran)))[0] ?? null;
        $items[$index]['suggested'] = $guess;
    }
    return $items;
}

// ---- Orders ----------------------------------------------------------------------------------------------------------

/**
 * People type order numbers by hand. Which of these texts are the number of an order that really exists, in any shop?
 * @param list<string> $numbers @return array<string,string> the number as the order has it, by the text in lower case
 */
function jg_marketing_known_orders(PDO $pdo, array $numbers): array
{
    $known = [];
    foreach (['website_orders', 'whatsapp_orders', 'dashboard_order_mirror'] as $table) {
        foreach (array_chunk($numbers, 500) as $chunk) {
            try {
                $stmt = $pdo->prepare("SELECT DISTINCT order_id FROM $table WHERE order_id IN (" . implode(',', array_fill(0, count($chunk), '?')) . ')');
                $stmt->execute($chunk);
            } catch (Throwable $error) {
                if (!jg_marketing_is_missing_table($error)) throw $error;
                break; // no order was ever saved there
            }
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $order) $known[strtolower((string) $order)] ??= (string) $order;
        }
    }
    return $known;
}
