<?php
declare(strict_types=1);

/* What the accounts page shows, and what its buttons do. accounts/index.php and api/accounts/ use it. */

require_once __DIR__ . '/auth.php';

/** A short name for a sign-in, so the page never sees the real one. */
function jg_staff_device_id(string $sid): string
{
    return substr(hash('sha256', 'device|' . $sid), 0, 16);
}

function jg_staff_devices(string $account, string $here = ''): array
{
    $rows = jg_staff_run('SELECT * FROM jg_staff_signins WHERE account_id=? AND ended_at IS NULL AND expires_at>? ORDER BY seen_at DESC', [$account, JgStaffPass::now()])->fetchAll();
    return array_map(static fn (array $row): array => [
        'id' => jg_staff_device_id($row['id']), 'name' => $row['device'], 'since' => (int) $row['created_at'], 'seen' => (int) $row['seen_at'],
        'until' => (int) $row['expires_at'], 'here' => $row['id'] === $here,
    ], $rows);
}

function jg_staff_end_device(string $account, mixed $device): void
{
    foreach (jg_staff_run('SELECT id FROM jg_staff_signins WHERE account_id=? AND ended_at IS NULL', [$account])->fetchAll() as $row) {
        if (is_string($device) && hash_equals(jg_staff_device_id($row['id']), $device)) {
            jg_staff_end_signin($row['id']);
            return;
        }
    }
    throw new JgStaffProblem('This device is signed out already.');
}

/** Who looks after the accounts: Masters all of them, Admins with that permission those of Staff. */
function jg_staff_manages(array $person): bool
{
    return $person['master'] || ($person['admin'] && isset($person['access']['team']));
}

function jg_staff_may_change(array $person, array $account): bool
{
    return $person['master'] || (jg_staff_manages($person) && jg_staff_tier($account) === 'staff');
}

function jg_staff_change_text(array $before, array $after): string
{
    $lines = [];
    foreach (jg_access_areas() as $id => $area) {
        if (($before[$id] ?? '') !== ($after[$id] ?? '')) $lines[] = ($area['app'] === 'marketing' ? 'Marketing ' : '') . $area['name'] . ': ' . (count($area['levels']) === 1 ? (isset($after[$id]) ? 'Yes' : 'No') : ($area['levels'][$after[$id] ?? ''] ?? 'No access'));
    }
    return implode(', ', $lines);
}

/** Everything the page needs. Who does not look after the accounts sees only the own one. */
function jg_staff_page_state(array $person): array
{
    $now = JgStaffPass::now();
    $me = jg_staff_account($person['id']);
    $apps = array_filter(jg_staff_apps(), static fn (array $app): bool => $app['shown'] ?? true);
    $areas = array_filter(jg_access_areas(), static fn (array $area): bool => isset($apps[$area['app']]));
    $state = [
        'now' => $now,
        'me' => ['id' => $person['id'], 'name' => $person['name'], 'master' => $person['master'], 'admin' => $person['admin'], 'access' => $person['access'], 'email' => (string) ($me['email'] ?? ''), 'until' => $person['until'], 'devices' => jg_staff_devices($person['id'], $person['sid'])],
        'apps' => array_values(array_map(static fn (string $id, array $app): array => ['id' => $id, 'name' => $app['name'], 'what' => $app['what'], 'url' => $id === 'executive' ? jg_access_home($person) : $app['url'], 'mine' => in_array($id, $person['apps'], true)], array_keys($apps), $apps)),
        'areas' => array_map(static fn (string $id, array $area): array => ['id' => $id, 'app' => $area['app'], 'name' => $area['name'], 'what' => $area['what'], 'with' => $area['with'] ?? '', 'from' => $area['from'] ?? '', 'tier' => $area['tier'] ?? '', 'levels' => array_map(static fn (string $level, string $label): array => [$level, $label, $area['ticks'][$level], $area['about'][$level]], array_keys($area['levels']), $area['levels'])], array_keys($areas), $areas),
        'on' => jg_staff_setting('mode') === 'on',
    ];
    if (!jg_staff_manages($person)) return $state;

    foreach ($state['apps'] as &$app) $app['asked'] = $app['id'] === 'executive' ? $now : (int) jg_staff_setting('asked-' . $app['id']);
    unset($app);
    $links = array_column(jg_staff_run('SELECT account_id, expires_at FROM jg_staff_links WHERE expires_at>?', [$now])->fetchAll(), 'expires_at', 'account_id');
    $state['people'] = array_map(static fn (array $row): array => [
        'id' => $row['id'], 'name' => $row['name'], 'email' => $row['email'], 'tier' => jg_staff_tier($row), 'access' => (object) jg_staff_levels($row), 'mine' => jg_staff_may_change($person, $row), 'ready' => $row['password'] !== null,
        'link' => (int) ($links[$row['id']] ?? 0), 'seen' => (int) $row['seen_at'], 'archived' => (int) $row['archived_at'], 'devices' => $row['archived_at'] === null ? jg_staff_devices($row['id']) : [],
    ], jg_staff_run('SELECT * FROM jg_staff_accounts ORDER BY name')->fetchAll());
    $state['store'] = array_map(static fn (array $row): array => ['id' => $row['id'], 'name' => $row['display_name'], 'shared' => jg_staff_looks_shared($row['id'], $row['display_name'])],
        array_values(array_filter(jg_staff_store_people(), static fn (array $row): bool => $row['id'] !== JG_STAFF_OWNER_EMPLOYEE)));
    $names = array_column($state['people'], 'name', 'id');
    $state['log'] = array_map(static fn (array $row): array => ['at' => (int) $row['at'], 'who' => $row['who'], 'what' => $row['what'], 'name' => $names[$row['account_id']] ?? $row['account_id'], 'detail' => $row['detail']],
        jg_staff_run('SELECT * FROM jg_staff_log ORDER BY at DESC LIMIT 40')->fetchAll());
    return $state;
}

/** Does what a button on the page asks for. Gives back what only this answer may show, such as a new link. */
function jg_staff_page_action(array $person, array $ask): array
{
    $action = (string) ($ask['action'] ?? '');
    if ($action === 'own-password') {
        $me = jg_staff_account($person['id']) ?? throw new JgStaffProblem('This account is gone.');
        $said = jg_staff_confirm([$me['id']], (string) ($ask['current'] ?? ''), $person['sid']);
        if ($said === 'wait') throw new JgStaffProblem('Too many wrong tries. Wait 15 minutes.');
        if ($said !== 'yes') throw new JgStaffProblem('The first field is not right.');
        jg_staff_set_password($me, $ask['password'] ?? null);
        return [];
    }
    if ($action === 'own-device') {
        jg_staff_end_device($person['id'], $ask['device'] ?? null);
        return [];
    }

    if (!jg_staff_manages($person)) throw new JgStaffProblem('Only Masters and Admins can do this.');
    $tier = jg_staff_tier(['tier' => $ask['tier'] ?? '']);
    if ($tier !== 'staff' && !$person['master']) throw new JgStaffProblem('Only a Master can make somebody Admin or Master.');
    if ($action === 'mode') {
        if (!$person['master']) throw new JgStaffProblem('Only a Master can do this.');
        $on = ($ask['on'] ?? null) === true;
        jg_staff_setting('mode', $on ? 'on' : 'old');
        JgStaffPass::remember(['mode' => $on ? 'on' : 'old', 'asked' => JgStaffPass::now()]);
        if ($on) foreach (jg_staff_masters() as $master) jg_staff_store_follow($master['id']);
        jg_staff_log($on ? 'switched-on' : 'switched-back', $person['id']);
        return [];
    }
    if ($action === 'bring-in') {
        if (!jg_access_has($person, [['store', 'pack']])) throw new JgStaffProblem('Only somebody with Store Ops can invite people to it.');
        $people = array_slice(array_filter((array) ($ask['emails'] ?? []), static fn (mixed $email): bool => is_string($email) && trim($email) !== ''), 0, 50, true);
        if ($people === []) throw new JgStaffProblem('Type at least one email address.');
        // Look at every address first, so one typing mistake does not leave half of the list done.
        $emails = array_map(static fn (string $email): string => jg_staff_read_email($email), $people);
        if (count(array_unique($emails)) !== count($emails)) throw new JgStaffProblem('Two people have the same email address.');
        $sent = [];
        foreach ($emails as $id => $email) $sent[] = jg_staff_invite(jg_staff_bring_in((string) $id, $email));
        return ['sent' => $sent];
    }
    if ($action === 'create') {
        $account = jg_staff_create($ask['name'] ?? null, $ask['email'] ?? null, $tier, jg_access_given_by($person, [], (array) ($ask['access'] ?? [])));
        return ['sent' => [jg_staff_invite($account)]];
    }

    $account = jg_staff_account((string) ($ask['id'] ?? ''));
    if ($account === null) throw new JgStaffProblem('This account is not here any more. Load the page again.');
    if (!jg_staff_may_change($person, $account)) throw new JgStaffProblem('Only a Master can change the account of ' . $account['name'] . '.');
    // Nobody takes the Master tier from themselves, so there is always one left.
    $self = $account['id'] === $person['id'];
    if ($self && $action === 'archive') throw new JgStaffProblem('This is your own account. Another Master can archive it.');
    if ($action === 'restore') {
        jg_staff_restore($account);
        return [];
    }
    if ($account['archived_at'] !== null) throw new JgStaffProblem('This account is archived. Restore it first.');
    switch ($action) {
        case 'save':
            $name = jg_staff_read_name($ask['name'] ?? null);
            if ($self) [$tier, $ask['access']] = [jg_staff_tier($account), jg_staff_levels($account)];
            // The ticks of a Master do nothing, so they stay as they were until that person is Admin or Staff again.
            elseif ($tier === 'master') $ask['access'] = jg_staff_levels($account);
            else $ask['access'] = jg_access_given_by($person, jg_staff_levels($account), (array) ($ask['access'] ?? []));
            $access = jg_staff_read_access($ask['access'], $tier);
            $email = jg_staff_read_email($ask['email'] ?? null, $account['id']);
            jg_staff_name_is_free($name, $account['id']);
            jg_staff_run('UPDATE jg_staff_accounts SET name=?, email=?, tier=?, access=? WHERE id=?', [$name, $email, $tier, $access, $account['id']]);
            jg_staff_store_follow($account['id']);
            if ($email !== $account['email']) {
                // A link that went to the address from before must not open anything.
                jg_staff_run('DELETE FROM jg_staff_links WHERE account_id=?', [$account['id']]);
                jg_staff_log('email', $account['id'], $email);
            }
            if ($name !== $account['name']) jg_staff_log('renamed', $account['id'], $account['name'] . ' → ' . $name);
            if ($tier !== $account['tier']) jg_staff_log('tier', $account['id'], ucfirst($tier));
            $changes = jg_staff_change_text(jg_staff_levels($account), jg_access_clean($ask['access'], $tier));
            if ($changes !== '') jg_staff_log('access', $account['id'], $changes);
            return [];
        case 'link':
            return ['sent' => [jg_staff_invite($account)]];
        case 'device':
            jg_staff_end_device($account['id'], $ask['device'] ?? null);
            jg_staff_log('signed-out', $account['id'], 'One device');
            return [];
        case 'sign-out':
            $count = jg_staff_end_all($account['id']);
            jg_staff_log('signed-out', $account['id'], $count . ($count === 1 ? ' device' : ' devices'));
            return [];
        case 'archive':
            jg_staff_archive($account);
            return [];
    }
    throw new JgStaffProblem('This button does nothing here. Load the page again.');
}
