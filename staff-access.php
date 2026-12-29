<?php
declare(strict_types=1);

/*
 * Access tiers: what somebody may see and do.
 *
 * Master: everything. Admin: everything except what is behind the Master passcode; invites Staff and sets their levels.
 * Staff: one level for each area below, and nothing where there is none. The accounts page shows this list, and
 * jg_access_guard() enforces it for every page and every API of Executive. The other dashboards get the levels with the
 * sign-in and look at their own area.
 */

/** Each area with its levels, from least to most. One more area is one more entry here, and its addresses below. */
function jg_access_areas(): array
{
    $view = ['read' => 'Look', 'edit' => 'Look and change'];
    return [
        'sales' => ['app' => 'executive', 'name' => 'Sales & orders', 'what' => 'Overview, orders, shipments, customers', 'levels' => $view],
        'products' => ['app' => 'executive', 'name' => 'Products & stock', 'what' => 'SKUs, costs, purchases, stock', 'levels' => $view],
        'finance' => ['app' => 'executive', 'name' => 'Finance', 'what' => 'Accounting, wallets, cash flow, profit', 'levels' => $view],
        'blogs' => ['app' => 'executive', 'name' => 'Blogs', 'what' => 'Articles on zerofoods.id', 'levels' => ['read' => 'Read', 'write' => 'Write drafts', 'publish' => 'Write and publish']],
        'growth' => ['app' => 'executive', 'name' => 'Ads & websites', 'what' => 'Shopee ads, campaigns, storefronts, affiliates', 'levels' => $view],
        'partners' => ['app' => 'executive', 'name' => 'Partners', 'what' => 'Partner sales, bills, stock orders', 'levels' => $view],
        'store' => ['app' => 'store', 'name' => 'Store Ops', 'what' => 'Orders, packing, shipments', 'levels' => ['pack' => 'Pack orders', 'lead' => 'Pack and take over orders']],
        'marketing' => ['app' => 'marketing', 'name' => 'Marketing', 'what' => 'Posts, campaigns, results', 'levels' => ['read' => 'Look', 'write' => 'Write drafts', 'publish' => 'Approve and publish', 'manage' => 'Manage everything']],
        'website' => ['app' => 'website', 'name' => 'Website admin', 'what' => 'Visits and affiliates of jenanggemi.com', 'levels' => $view],
    ];
}

/** Only areas and levels that exist. */
function jg_access_clean(mixed $access): array
{
    $clean = [];
    foreach (jg_access_areas() as $id => $area) {
        $level = is_array($access) ? ($access[$id] ?? '') : '';
        if (is_string($level) && isset($area['levels'][$level])) $clean[$id] = $level;
    }
    return $clean;
}

/** What Admins have: the top level everywhere. */
function jg_access_full(): array
{
    return array_map(static fn (array $area): string => (string) array_key_last($area['levels']), jg_access_areas());
}

function jg_access_apps(array $access): array
{
    return array_values(array_unique(array_map(static fn (string $id): string => jg_access_areas()[$id]['app'], array_keys($access))));
}

/* ---- What each address of Executive needs ---- */

const JG_ACCESS_ANY = [['any', '']];
const JG_ACCESS_ADMIN = [['admin', '']];

/** Pages, by their id in navigation-map.json. Without an entry the page belongs to the area it stands in there. */
function jg_access_page_need(array $page): array
{
    $area = match ($page['id']) {
        'blog', 'blog-preview' => 'blogs',
        'preferences', 'accounts' => 'any',
        'connections', 'api', 'activation' => 'admin',
        default => $page['area'] === 'overview' ? 'sales' : ($page['area'] === 'settings' ? 'admin' : $page['area']),
    };
    // A page that only makes something new is of no use to somebody who may not change anything.
    return [[$area, in_array($page['id'], ['direct-new', 'sku-new', 'expense-settings'], true) ? 'edit' : ($area === 'any' || $area === 'admin' ? '' : 'read')]];
}

/**
 * APIs: who may read (any of these areas is enough), and who may change something.
 * 'look' names actions (?action= in the address) that arrive as POST but change nothing.
 */
function jg_access_apis(): array
{
    return [
        'accounting' => [['finance'], 'finance'],
        'ad-monitor' => [['growth'], 'growth'],
        'ads' => [['growth'], 'growth'],
        'affiliates' => [['growth'], 'growth'],
        'analytics' => [['growth', 'sales'], 'growth'],
        'api-health' => [['admin'], 'admin'],
        'blogs' => [['blogs'], 'blogs'],
        'branch-tier' => [['partners', 'products', 'sales'], 'any'],
        'context' => [['sales'], 'sales'],
        'customer-profiles' => [['sales'], 'sales'],
        'daily-columns' => [['sales'], 'sales'],
        // Who enters the Master passcode there works with it in the shipment arrangements.
        'hard-set' => [['admin', 'sales'], 'admin', 'look' => ['unlock']],
        'inventory-recap' => [['products'], 'products'],
        'jenang-gemi-store' => [['growth', 'sales', 'products'], 'growth'],
        'jenang-gemi-website-orders' => [['sales'], 'sales'],
        'live' => [['growth', 'sales'], 'growth'],
        'marketplace-auth' => [['admin', 'sales'], 'admin'],
        'orders' => [['sales', 'products', 'finance'], 'sales'],
        'partner-billing' => [['partners'], 'partners'],
        'partner-db-status' => [['partners'], 'partners'],
        'partner-sales' => [['partners', 'finance'], 'partners'],
        'partner-stock' => [['partners'], 'partners'],
        'partners' => [['partners'], 'partners'],
        'product-costs' => [['products', 'finance'], 'products'],
        'product-purchases' => [['products', 'finance'], 'products'],
        'profit-loss' => [['finance'], 'finance'],
        'sales' => [['sales', 'products', 'finance'], 'sales', 'look' => ['refresh']],
        'settings' => [['growth', 'sales'], 'growth'],
        'shipment-arrangement' => [['sales'], 'sales'],
        'sku-db' => [['products'], 'products'],
        'store-ops' => [['sales'], 'sales'],
        'wallet' => [['finance'], 'finance', 'look' => ['sync_releases', 'sync_tiktok_withdrawals', 'refresh_tiktok_withdrawals']],
        'website-orders' => [['sales'], 'sales'],
        'whatsapp-orders' => [['sales'], 'sales'],
        'zero-commerce' => [['growth', 'sales', 'products'], 'growth'],
        'zero-store' => [['growth'], 'growth'],
        'zero-website-orders' => [['sales'], 'sales'],
    ];
}

/** Which level somebody needs for this request. Any one of the pairs is enough. Null: nobody has said, so only Admins. */
function jg_access_need(string $path, string $method, array $query): ?array
{
    require_once __DIR__ . '/navigation.php';
    $action = is_string($query['action'] ?? null) ? strtolower(trim($query['action'])) : '';
    $path = rtrim((string) preg_replace('~/index\.php$~', '/', $path), '/') . '/';
    $reads = in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
    if (preg_match('~^/api/([a-z0-9-]+)/~', $path, $found) === 1) {
        $rule = jg_access_apis()[$found[1]] ?? null;
        if ($rule === null) return null;
        if ($reads || in_array($action, $rule['look'] ?? [], true)) return array_map(static fn (string $area): array => [$area, 'read'], $rule[0]);
        // Who may write but not publish is told apart in api/blogs/ itself.
        return [[$rule[1], $rule[1] === 'blogs' ? 'write' : 'edit']];
    }
    if ($path === '/' || str_starts_with($path, '/accounts/') || str_starts_with($path, '/logout/') || str_starts_with($path, '/sku-db/logout/') || str_starts_with($path, '/assistant/oauth/')) return JG_ACCESS_ANY;
    $asked = $path === '/dashboard/' ? $path . '?view=' . jg_access_view(is_string($query['view'] ?? null) ? $query['view'] : 'overview') : $path;
    foreach (ed_navigation_map()['pages'] as $page) if ($page['href'] === $asked) return jg_access_page_need($page);
    return null;
}

/** The dashboard knows a few views under more than one name. navigation.php has the same list for the menu. */
function jg_access_view(string $view): string
{
    $view = strtolower(trim($view));
    return ['home' => 'campaigns', 'campaign' => 'campaigns', 'landing' => 'campaigns', 'landing-pages' => 'campaigns', 'ads' => 'ad-view', 'ad_view' => 'ad-view', 'shopee-ads' => 'ad-view', 'site' => 'website', 'inventory' => 'inventory-recap', 'inventory_recap' => 'inventory-recap', 'purchase' => 'purchase-order', 'purchase_order' => 'purchase-order'][$view] ?? $view;
}

/** Whether one of the pairs is fulfilled. */
function jg_access_has(?array $person, ?array $need): bool
{
    if ($person === null || $person['master'] || $person['admin']) return true;
    foreach ($need ?? [] as [$area, $level]) {
        if ($area === 'any' || ($area !== 'admin' && JgStaffPass::reaches($person['access'][$area] ?? '', $level))) return true;
    }
    return false;
}

/** Whether the person here may do this. Without personal accounts everybody inside may do everything, as before. */
function jg_access_may(string $area, string $level): bool
{
    return jg_access_has(JgStaffPass::person(), [[$area, $level]]);
}

/** The first page that is open for somebody. */
function jg_access_home(array $person): string
{
    require_once __DIR__ . '/navigation.php';
    foreach (ed_navigation_map()['pages'] as $page) {
        if (empty($page['parent']) && $page['id'] !== 'preferences' && $page['id'] !== 'accounts' && ($page['kind'] ?? '') !== 'action' && jg_access_has($person, jg_access_page_need($page))) return $page['href'];
    }
    return '/accounts/';
}

/** What access.js needs to show Staff only what is theirs on this page. */
function jg_access_for_page(array $person, array $page): array
{
    $closed = array_values(array_map(static fn (array $other): string => $other['href'], array_filter(ed_navigation_map()['pages'], static fn (array $other): bool => !jg_access_has($person, jg_access_page_need($other)))));
    $area = jg_access_page_need($page)[0][0];
    $look = $area !== 'any' && !jg_access_has($person, [[$area, $area === 'blogs' ? 'write' : 'edit']]);
    // The pages ask for some numbers in the background whether they show them or not. access.js spares the closed ones.
    $apis = array_keys(array_filter(jg_access_apis(), static fn (array $rule): bool => !jg_access_has($person, array_map(static fn (string $other): array => [$other, 'read'], $rule[0]))));
    return ['closed' => $closed, 'apis' => $apis, 'look' => $look];
}

/** Parts of a page that belong to another area than the page itself. */
function jg_access_parts(): array
{
    return [
        '[data-ad-monitor]' => [['growth', 'read']],
        '.ed-pref-devices' => [['growth', 'edit']],
        '.ed-pref-shopee' => JG_ACCESS_ADMIN,
        '.ed-pref-assistant' => JG_ACCESS_ADMIN,
        '.ed-pref-health' => JG_ACCESS_ADMIN,
    ];
}

/** Forms that stand open on a page. Buttons that change something are found by their word in access.js. */
const JG_ACCESS_FORMS = ['.admin-accounting-form', '[data-ad-view-action-form]', '.product-costs-default-form', '.admin-sku-tier-button', '.admin-sku-builder', '.admin-sku-apply-band', '.pp-map-form', '.sa-unlock-form', '.ed-ws-voucher-form', '[data-inventory-global-days-form]'];

/** The parts that this person does not get on this page, for a style sheet: they never appear, not even for a moment. */
function jg_access_hidden(array $person, array $page): array
{
    $hidden = array_keys(array_filter(jg_access_parts(), static fn (array $need): bool => !jg_access_has($person, $need)));
    return jg_access_for_page($person, $page)['look'] ? array_merge($hidden, JG_ACCESS_FORMS) : $hidden;
}

/** Runs for every request of somebody who is signed in. Returns only when the request may go on. */
function jg_access_guard(array $person): void
{
    if (PHP_SAPI === 'cli' || $person['master'] || $person['admin']) return;
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    // The file that really runs decides, not the way the address was written.
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script !== '' && str_ends_with($script, '/index.php')) $path = $script;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (jg_access_has($person, jg_access_need($path, $method, $_GET))) return;
    if (!str_contains($path, '/api/') && in_array($method, ['GET', 'HEAD'], true)) {
        $home = jg_access_home($person);
        JgStaffPass::go($home);
    }
    jg_access_refuse(in_array($method, ['GET', 'HEAD'], true) ? 'Your account does not have this area.' : 'Your access level does not allow this. Ask an Admin.');
}

function jg_access_refuse(string $text): never
{
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => false, 'error' => $text, 'message' => $text, 'access' => false], JSON_UNESCAPED_SLASHES);
    exit;
}
