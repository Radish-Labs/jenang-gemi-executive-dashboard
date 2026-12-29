<?php
declare(strict_types=1);

/* The accounts for all Zero Foods Dashboards: sign-in, 90 days, archive, invitations, tiers and levels. */

ini_set('session.use_cookies', '0');
$GLOBALS['jg_staff_test_db'] = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$root = dirname(__DIR__);
require $root . '/auth.php';
require $root . '/navigation.php';
require $root . '/staff-accounts-page.php';
$memory = sys_get_temp_dir() . '/jg-staff-test-' . getmypid() . '.php';
register_shutdown_function(static fn () => @unlink($memory));

function staff_expect(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function staff_refused(callable $work, string $part, string $message): void
{
    try {
        $work();
    } catch (JgStaffProblem $problem) {
        staff_expect(str_contains($problem->getMessage(), $part), $message . ': ' . $problem->getMessage());
        return;
    }
    throw new RuntimeException($message . ': was allowed');
}
$dashboard = static function (string $app) use ($memory): void {
    JgStaffPass::configure(['app' => $app, 'memory' => $memory, 'session' => 'jg_admin_start_session', 'ask' => 'jg_staff_service', 'fresh' => 0]);
};
$dashboard('executive');

// Before the set-up nothing changes for anybody.
staff_expect(!jg_staff_installed() && JgStaffPass::mode() === 'old', 'Without a set-up the old login has to stay');
staff_expect(jg_access_may('finance', 'edit'), 'In the old login everybody inside may do everything, as before');
staff_expect(jg_staff_machine_pass('website') === '', 'Without a set-up there is no machine pass');

jg_staff_schema(jg_staff_db());
jg_staff_new_key();
jg_staff_setting('nobody', password_hash('x', PASSWORD_DEFAULT, ['cost' => 4]));
$now = time();
jg_staff_run('INSERT INTO jg_staff_accounts (id, email, name, employee, tier, access, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', ['ratna', 'owner@example.test', 'Ratna', JG_STAFF_OWNER_EMPLOYEE, 'master', '{}', $now]);
$master = jg_staff_person(jg_staff_account('ratna')) + ['sid' => '', 'until' => 0];
staff_expect(jg_staff_ready() && $master['master'] && $master['name'] === 'Ratna' && $master['access'] === jg_access_full(), 'A Master is a person with the Master tier');

// Invitations: an email address belongs to one person, and the link works once.
$rina = jg_staff_create('Rina', ' Rina@Example.test ', 'staff', ['marketing-zero' => 'write', 'marketing-zfit-profit' => 'read', 'finance' => 'steal', 'nonsense' => 'read']);
staff_expect($rina['email'] === 'rina@example.test' && jg_staff_levels($rina) === ['marketing-zero' => 'write'], 'Only levels that exist are saved');
staff_refused(static fn () => jg_staff_create('Other', 'rina@example.test', 'staff', ['blogs' => 'read']), 'belongs to Rina', 'One email address for two people');
staff_refused(static fn () => jg_staff_create('Empty', 'empty@example.test', 'staff', []), 'at least one access level', 'Staff without any level');
$link = jg_staff_link('rina');
staff_expect((jg_staff_link_account($link)['id'] ?? '') === 'rina' && jg_staff_link_account($link . 'x') === null, 'The login link belongs to Rina');
staff_refused(static fn () => jg_staff_set_password($rina, 'rina1234'), 'easy to guess', 'Name as password');
staff_refused(static fn () => jg_staff_set_password($rina, '17081990'), 'easy to guess', 'Birthday as password');
jg_staff_set_password($rina, 'hujan di sore');
staff_expect(jg_staff_link_account($link) === null, 'After the password is chosen the link is dead');
$rina = jg_staff_account('rina');

// Marketing: each brand has its own permissions, and profit goes only with a brand that somebody has.
staff_expect(jg_access_clean(['marketing-zero' => 'write', 'marketing-zero-profit' => 'read', 'marketing-jenang-gemi-profit' => 'read']) === ['marketing-zero' => 'write', 'marketing-zero-profit' => 'read'], 'Profit without the brand');
foreach (jg_access_areas() as $id => $area) staff_expect(array_keys($area['levels']) === array_keys($area['ticks']) && array_keys($area['levels']) === array_keys($area['about']), 'Every level needs its tick and its explanation: ' . $id);

// Email and password, and an end to guessing that does not lock the own browser out.
$stranger = ['browser' => '', 'people' => []];
staff_expect(jg_staff_check_login('RINA@example.test', 'hujan di sore', '1.1.1.1', $stranger)['id'] === 'rina', 'Email and password open the account');
for ($i = 0; $i < 10; $i++) staff_refused(static fn () => jg_staff_check_login('rina@example.test', 'guess', '2.2.2.2', $stranger), 'not right', 'Wrong password');
staff_refused(static fn () => jg_staff_check_login('rina@example.test', 'hujan di sore', '2.2.2.2', $stranger), 'Too many wrong tries', 'The eleventh try');
staff_expect(jg_staff_check_login('rina@example.test', 'hujan di sore', '2.2.2.2', ['browser' => 'b', 'people' => ['rina']])['id'] === 'rina', 'A browser that knows Rina still gets in');

// One sign-in, 90 days, the same end everywhere.
$sid = str_repeat('a', 64);
jg_staff_run('INSERT INTO jg_staff_signins (id, account_id, device, created_at, seen_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)', [$sid, 'rina', 'Test', $now, $now, $now + JgStaffPass::LIFE]);
staff_expect(JgStaffPass::LIFE === 90 * 86400, 'A sign-in lasts 90 days');
$verifier = 'secret-of-the-browser';
$code = jg_staff_code('marketing', $sid, hash('sha256', $verifier));
$ask = static fn (array $fields, string $app = 'marketing'): array => jg_staff_service(['app' => $app] + $fields);
staff_expect($ask(['op' => 'exchange', 'code' => $code, 'verifier' => $verifier], 'store')['status'] === 403, 'A code for Marketing opens nothing in Store Ops');
$answer = $ask(['op' => 'exchange', 'code' => $code, 'verifier' => $verifier]);
staff_expect($answer['status'] === 200 && $answer['body']['until'] === $now + JgStaffPass::LIFE && $answer['body']['person']['access'] === ['marketing-zero' => 'write'], 'Marketing gets a pass with the same end and the levels');
staff_expect($ask(['op' => 'exchange', 'code' => $code, 'verifier' => $verifier])['status'] === 403, 'A code works once');
$pass = $answer['body']['pass'];
staff_expect($ask(['op' => 'check', 'pass' => $pass])['body']['active'] === true, 'The pass counts');
staff_expect($ask(['op' => 'check', 'pass' => $pass], 'store')['status'] === 403, 'A pass for Marketing is none for Store Ops');
staff_expect($ask(['op' => 'check', 'pass' => substr($pass, 0, -4) . 'AAAA'])['status'] === 403, 'A changed pass is refused');
$code = jg_staff_code('store', $sid, hash('sha256', $verifier));
staff_expect($ask(['op' => 'exchange', 'code' => $code, 'verifier' => $verifier], 'store')['status'] === 403, 'Rina has no Store Ops');

// From Staff to Admin with the same account, and back.
$save = static fn (array $who, string $id, string $tier, array $access): array => jg_staff_page_action($who, ['action' => 'save', 'id' => $id, 'name' => jg_staff_account($id)['name'], 'email' => jg_staff_account($id)['email'], 'tier' => $tier, 'access' => $access]);
$save($master, 'rina', 'staff', ['marketing-zero' => 'write', 'team' => 'manage', 'settings' => 'manage']);
staff_expect(jg_staff_levels(jg_staff_account('rina')) === ['marketing-zero' => 'write'], 'Staff cannot get what only the Admin tier unlocks');
$save($master, 'rina', 'admin', ['marketing-zero' => 'write', 'blogs' => 'publish', 'team' => 'manage', 'settings' => 'manage']);
$person = $ask(['op' => 'check', 'pass' => $pass])['body']['person'];
staff_expect($person['admin'] && !$person['master'] && $person['access'] === ['blogs' => 'publish', 'marketing-zero' => 'write', 'team' => 'manage', 'settings' => 'manage'] && $person['apps'] === ['executive', 'marketing'], 'The same pass now belongs to an Admin, with the same ticks and two more');
$admin = $person + ['sid' => '', 'until' => 0];
staff_refused(static fn () => $save($admin, 'rina', 'staff', ['blogs' => 'read']), 'Only a Master can change', 'An Admin changes an Admin');
$plain = ['access' => ['blogs' => 'publish']] + $admin;
staff_expect(!jg_staff_manages($plain) && !isset(jg_staff_page_state($plain)['people']), 'Without that tick an Admin does not see the accounts of others');
staff_refused(static fn () => jg_staff_page_action($plain, ['action' => 'link', 'id' => 'rina']), 'Only Masters and Admins', 'An Admin without that tick');
staff_refused(static fn () => jg_staff_page_action($admin, ['action' => 'bring-in', 'emails' => ['deo' => 'deo@example.test']]), 'Only somebody with Store Ops', 'An Admin without Store Ops invites people to it');
staff_refused(static fn () => jg_staff_page_action($admin, ['action' => 'mode', 'on' => true]), 'Only a Master', 'An Admin uses the switch');
staff_refused(static fn () => jg_staff_page_action($admin, ['action' => 'create', 'name' => 'Budi', 'email' => 'budi@example.test', 'tier' => 'admin']), 'Only a Master can make', 'An Admin makes an Admin');
staff_refused(static fn () => $save($admin, 'ratna', 'staff', ['blogs' => 'read']), 'Only a Master can change', 'An Admin changes a Master');
jg_staff_page_action($admin, ['action' => 'create', 'name' => 'Budi', 'email' => 'budi@example.test', 'access' => ['blogs' => 'write']]);
$save($admin, 'budi', 'staff', ['blogs' => 'publish']);
staff_expect(jg_staff_levels(jg_staff_account('budi')) === ['blogs' => 'publish'], 'An Admin changes the levels of Staff');
$budi = jg_staff_person(jg_staff_account('budi')) + ['sid' => '', 'until' => 0];
staff_refused(static fn () => $save($budi, 'budi', 'admin', []), 'Only Masters and Admins', 'Staff raise the own level');
$save($master, 'rina', 'staff', ['marketing-zero' => 'write']);
staff_expect($ask(['op' => 'check', 'pass' => $pass])['body']['person']['access'] === ['marketing-zero' => 'write'], 'Back to Staff');

// Master is a tier: several people can have it, each with their own password, and one of them always stays.
jg_staff_set_password(jg_staff_account('ratna'), 'kopi susu gula aren');
staff_refused(static fn () => jg_staff_page_action($master, ['action' => 'archive', 'id' => 'ratna']), 'your own account', 'A Master archives the own account');
$save($master, 'ratna', 'staff', ['blogs' => 'read']);
staff_expect(jg_staff_tier(jg_staff_account('ratna')) === 'master', 'Nobody takes the Master tier from themselves');
staff_expect($ask(['op' => 'confirm', 'pass' => $pass, 'passcode' => 'hujan di sore'])['body']['confirmed'] === 'yes' && $ask(['op' => 'confirm', 'pass' => $pass, 'passcode' => 'kopi susu gula aren'])['body']['confirmed'] === 'no', 'A step is confirmed with the own password only');
$save($master, 'rina', 'master', []);
$person = $ask(['op' => 'check', 'pass' => $pass])['body']['person'];
staff_expect($person['master'] && !$person['admin'] && $person['name'] === 'Rina' && count(jg_staff_masters()) === 2, 'The same account of Rina has the Master tier now');
$second = $person + ['sid' => '', 'until' => 0];
$save($second, 'ratna', 'admin', ['blogs' => 'read']);
staff_refused(static fn () => jg_staff_archive(jg_staff_account('rina')), 'the only Master', 'The last Master goes to the archive');
$save($second, 'ratna', 'master', []);
$save($master, 'rina', 'staff', ['marketing-zero' => 'write']);

// The website's admin pages are not online, so the accounts page offers only what somebody can open.
$state = jg_staff_page_state($master);
staff_expect(array_column($state['apps'], 'id') === ['executive', 'store', 'marketing'] && !in_array('website', array_column($state['areas'], 'id'), true) && jg_staff_app_names(jg_staff_account('ratna')) === 'Executive, Store Ops, Marketing', 'No door to a page that is not there');

// A trusted step is a tick of its own. Nobody has to become a Master for it, and nobody gives one that they do not have.
staff_expect(jg_access_clean(['store-remove' => 'allow']) === [] && jg_access_clean(['store' => 'pack', 'store-remove' => 'allow']) === ['store' => 'pack', 'store-remove' => 'allow'], 'Removing orders goes with Store Ops');
staff_expect(jg_access_clean(['products' => 'read', 'products-approve' => 'allow']) === ['products' => 'read'] && isset(jg_access_clean(['products' => 'edit', 'products-approve' => 'allow'])['products-approve']), 'Whoever approves SKUs may also change them');
$levels = static fn (string $id): array => jg_staff_person(jg_staff_account($id))['access'];
$save($master, 'budi', 'staff', ['store' => 'pack', 'store-remove' => 'allow']);
staff_expect($levels('budi') === ['store' => 'pack', 'store-remove' => 'allow'] && jg_staff_tier(jg_staff_account('budi')) === 'staff', 'Staff can remove orders without being a Master');
$save($master, 'rina', 'admin', ['store' => 'lead', 'products' => 'edit', 'team' => 'manage']);
$admin = jg_staff_person(jg_staff_account('rina')) + ['sid' => '', 'until' => 0];
staff_expect(!jg_access_has($admin, [['products-approve', 'allow']]) && jg_access_has($admin, [['products', 'edit']]) && !jg_access_has($admin, [['finance', 'read']]), 'An Admin has what is ticked, and nothing else');
$save($admin, 'budi', 'staff', ['store' => 'lead', 'products' => 'edit', 'products-approve' => 'allow', 'finance' => 'read', 'team' => 'manage']);
staff_expect($levels('budi') === ['products' => 'edit', 'store' => 'lead', 'store-remove' => 'allow'], 'An Admin neither gives nor takes away what they do not have');
$save($master, 'budi', 'staff', ['finance' => 'edit', 'store' => 'lead']);
$save($admin, 'budi', 'staff', ['finance' => 'read', 'store' => 'pack']);
staff_expect($levels('budi') === ['finance' => 'edit', 'store' => 'pack'], 'also not a part of it');
$save($master, 'budi', 'staff', ['store' => 'pack', 'store-remove' => 'allow']);
$save($master, 'rina', 'admin', ['store' => 'pack', 'store-remove' => 'allow', 'blogs' => 'publish', 'team' => 'manage']);
$admin = jg_staff_person(jg_staff_account('rina')) + ['sid' => '', 'until' => 0];
$save($admin, 'budi', 'staff', ['blogs' => 'publish', 'store' => 'pack']);
staff_expect($levels('budi') === ['blogs' => 'publish', 'store' => 'pack'], 'With the tick an Admin may give it or take it away');
$save($master, 'rina', 'master', []);
$save($master, 'rina', 'admin', jg_staff_levels(jg_staff_account('rina')));
staff_expect($levels('rina') === $admin['access'], 'The ticks from before are still there after the Master tier');
$save($master, 'rina', 'staff', ['marketing-zero' => 'write']);

// Archive ends it at once, and Restore does not bring an old sign-in back.
$watch = jg_staff_watch('marketing', 'rina');
staff_expect($ask(['op' => 'check', 'watch' => $watch])['body']['active'] === true, 'Work without a browser goes on');
jg_staff_archive(jg_staff_account('rina'));
staff_expect($ask(['op' => 'check', 'pass' => $pass])['body']['active'] === false && $ask(['op' => 'check', 'watch' => $watch])['body']['active'] === false, 'Archived: every pass is over');
staff_refused(static fn () => jg_staff_check_login('rina@example.test', 'hujan di sore', '3.3.3.3', $stranger), 'archived', 'An archived person signs in');
jg_staff_restore(jg_staff_account('rina'));
staff_expect($ask(['op' => 'check', 'pass' => $pass])['body']['active'] === false, 'A restored person signs in again');

// A machine pass is good for two minutes and for one dashboard.
$dashboard('website');
JgStaffPass::remember(['key' => jg_staff_setting('public-key')]);
staff_expect(JgStaffPass::caller(jg_staff_machine_pass('website'), 'website') === 'manage' && JgStaffPass::caller(jg_staff_machine_pass('store'), 'website') === '' && JgStaffPass::caller('x', 'website') === '' && JgStaffPass::caller('', 'website') === '', 'Only a pass for the website opens the website');
staff_expect(JgStaffPass::caller(jg_staff_sign(['kind' => 'machine', 'app' => 'website', 'exp' => $now - 1]), 'website') === '', 'An old machine pass is over');

// A person's pass that the website admin hands on: the level of today, not the one from the sign-in, and nothing after the archive.
$save($master, 'budi', 'staff', ['website' => 'edit']);
$sid = str_repeat('b', 64);
jg_staff_run('INSERT INTO jg_staff_signins (id, account_id, device, created_at, seen_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)', [$sid, 'budi', 'Test', $now, $now, $now + JgStaffPass::LIFE]);
$pass = $ask(['op' => 'exchange', 'code' => jg_staff_code('website', $sid, hash('sha256', $verifier)), 'verifier' => $verifier], 'website')['body']['pass'];
staff_expect(JgStaffPass::caller($pass, 'website') === 'edit', 'The website knows what Budi may do');
$save($master, 'budi', 'staff', ['website' => 'read']);
staff_expect(JgStaffPass::caller($pass, 'website') === 'read', 'A lower level counts for old passes too');
jg_staff_archive(jg_staff_account('budi'));
staff_expect(JgStaffPass::caller($pass, 'website') === '', 'Archived: the website refuses the pass');

// Tiers and levels: every page and every API of Executive has its place, and nothing new is open by accident.
foreach (glob($root . '/api/*/index.php') as $file) {
    $name = basename(dirname($file));
    if (!str_contains((string) file_get_contents($file), 'jg_admin_') || in_array($name, ['accounts', 'staff-login'], true)) continue;
    staff_expect(isset(jg_access_apis()[$name]), 'staff-access.php does not say who may use api/' . $name);
}
$areas = array_merge(array_keys(jg_access_areas()), ['any']);
foreach (jg_access_apis() as $name => $rule) staff_expect(array_diff([...$rule[0], $rule[1]], $areas) === [], 'Unknown area for api/' . $name);
$who = static fn (array $access): array => ['master' => false, 'admin' => false, 'access' => $access];
$may = static fn (array $access, string $address, string $method = 'GET'): bool => jg_access_has($who($access), jg_access_need((string) parse_url($address, PHP_URL_PATH), $method, (static function () use ($address): array { parse_str((string) parse_url($address, PHP_URL_QUERY), $query); return $query; })()));
foreach (ed_navigation_map()['pages'] as $page) {
    staff_expect(in_array(jg_access_page_need($page)[0][0], $areas, true), 'Unknown area for the page ' . $page['id']);
    staff_expect($may([], $page['href']) === in_array($page['id'], ['preferences', 'accounts'], true), 'Without a level only the own settings are open: ' . $page['id']);
    staff_expect($may(jg_access_full(), $page['href']), 'With every tick every page is open: ' . $page['id']);
}
foreach ([
    [['blogs' => 'read'], '/blog-builder/', 'GET', true], [['blogs' => 'read'], '/api/blogs/?action=list', 'GET', true], [['blogs' => 'read'], '/api/blogs/?action=save', 'POST', false],
    [['blogs' => 'write'], '/api/blogs/?action=save', 'POST', true], [['blogs' => 'publish'], '/dashboard/', 'GET', false], [['blogs' => 'publish'], '/api/orders/', 'GET', false],
    [['sales' => 'read'], '/dashboard/', 'GET', true], [['sales' => 'read'], '/dashboard/?view=wallet', 'GET', false], [['sales' => 'read'], '/api/whatsapp-orders/', 'POST', false], [['sales' => 'edit'], '/api/whatsapp-orders/', 'POST', true],
    [['growth' => 'read'], '/dashboard/index.php?view=ads', 'GET', true], [['finance' => 'read'], '/api/wallet/?action=sync_releases', 'POST', true], [['finance' => 'read'], '/api/wallet/?action=set_balance', 'POST', false],
    [['finance' => 'edit'], '/api/sku-db/', 'POST', false], [['products' => 'edit'], '/api/hard-set/?action=activate', 'POST', false], [['products' => 'edit'], '/api/something-new/', 'GET', false], [['products' => 'edit'], '/dashboard/?view=something-new', 'GET', false],
    [['products' => 'edit'], '/api-health/', 'GET', false], [['settings' => 'manage'], '/api-health/', 'GET', true], [['settings' => 'manage'], '/api/marketplace-auth/', 'POST', true], [['settings' => 'manage'], '/dashboard/', 'GET', false], [['settings' => 'manage'], '/assistant/settings/', 'GET', true], [['sales' => 'edit'], '/assistant/settings/', 'GET', false],
] as [$access, $address, $method, $expected]) {
    staff_expect($may($access, $address, $method) === $expected, json_encode($access) . ' ' . $method . ' ' . $address . ' should be ' . ($expected ? 'open' : 'closed'));
}
staff_expect(jg_access_home($who(['blogs' => 'read'])) === '/blog-builder/' && jg_access_home($who(['marketing-zfit' => 'read'])) === '/accounts/', 'Everybody starts on a page that is open');
echo "Staff accounts, tiers and levels: ok\n";
