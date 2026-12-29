<?php
declare(strict_types=1);

function ed_navigation_map(): array
{
    static $map;
    return $map ??= json_decode((string) file_get_contents(__DIR__ . '/navigation-map.json'), true, 512, JSON_THROW_ON_ERROR);
}
/** The map with only the pages that the person here may open (staff-access.php). */
function ed_navigation_own_map(): array
{
    $map = ed_navigation_map();
    if (!function_exists('jg_access_has') || ($person = JgStaffPass::person()) === null || $person['master']) return $map;
    $map['pages'] = array_values(array_filter($map['pages'], static fn (array $page): bool => jg_access_has($person, jg_access_page_need($page))));
    $areas = array_column($map['pages'], 'area');
    $map['areas'] = array_values(array_filter($map['areas'], static fn (array $area): bool => in_array($area['id'], $areas, true)));
    return $map;
}
function ed_navigation_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function ed_navigation_icon(string $key): string
{
    // The shell's own marks, drawn as on the 4.0 boards (Sidebar, Topbar, PageSearch); anything
    // else comes from the shared icon set.
    $board = [
        'area-overview' => '<path d="M4 13h6V4H4zM14 20h6v-9h-6zM14 4v4h6V4zM4 20h6v-3H4z"/>',
        'area-sales' => '<path d="M6 4h12v16l-3-2-3 2-3-2-3 2zM9 9h6M9 13h4"/>',
        'area-products' => '<path d="M12 4 20 8l-8 4-8-4zM4 12l8 4 8-4M4 16l8 4 8-4"/>',
        'area-finance' => '<path d="M5 7.5h12.5a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6.5A1.5 1.5 0 0 1 5.5 5H16M16 13.25h.01"/>',
        'area-growth' => '<path d="M4 18l5-5 3.5 3.5L20 9M15 9h5v5"/>',
        'area-partners' => '<path d="M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3.5 20a5.5 5.5 0 0 1 11 0M15.5 4.3a3.5 3.5 0 0 1 0 6.4M17.5 14.6a5.5 5.5 0 0 1 3 5.4"/>',
        'area-settings' => '<path d="M10.6 3.6a2.8 2.8 0 0 1 2.8 0l5 2.9a2.8 2.8 0 0 1 1.4 2.4v5.8a2.8 2.8 0 0 1-1.4 2.4l-5 2.9a2.8 2.8 0 0 1-2.8 0l-5-2.9a2.8 2.8 0 0 1-1.4-2.4V8.9a2.8 2.8 0 0 1 1.4-2.4zM14.5 12a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z"/>',
        'chevron' => '<path d="m10 8 4 4-4 4"/>',
        'panel' => '<rect x="4" y="5" width="16" height="14" rx="3.5"/><path d="M9.5 5v14"/><path class="ed-panel-shut" d="M16 10l-2 2 2 2"/><path class="ed-panel-open" d="M14 10l2 2-2 2"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
        'grid' => '<rect x="4" y="4" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="2"/>',
        'plus' => '<path d="M12 6v12M6 12h12"/>',
        'alert' => '<path d="M10.3 4.6 2.9 17.5A2 2 0 0 0 4.6 20.5h14.8a2 2 0 0 0 1.7-3L13.7 4.6a2 2 0 0 0-3.4 0z"/><path d="M12 10v4M12 17h.01"/>',
        'arrow' => '<path d="M5 12h13M13 6l6 6-6 6"/>',
        'back' => '<path d="M15 6l-6 6 6 6"/>',
        'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h10"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="9.5" rx="2.5"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/>',
        'store' => '<path d="M4 9h16l-1.2-4H5.2zM5 9v10h14V9M9 19v-5h6v5"/>',
    ];
    if (isset($board[$key])) return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $board[$key] . '</svg>';
    static $icons;
    $icons ??= json_decode((string) file_get_contents(__DIR__ . '/assets/navigation/icons.json'), true, 512, JSON_THROW_ON_ERROR);
    return $icons[$key] ?? $icons['home'];
}
function ed_navigation_current(): string
{
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/dashboard/'), PHP_URL_PATH) ?: '/dashboard/';
    $path = rtrim((string) preg_replace('~/index\.php$~', '/', $path), '/') . '/';
    $view = strtolower(trim((string) ($_GET['view'] ?? 'overview')));
    $aliases = ['home'=>'campaigns','campaign'=>'campaigns','landing'=>'campaigns','landing-pages'=>'campaigns','ads'=>'ad-view','ad_view'=>'ad-view','shopee-ads'=>'ad-view','site'=>'website','inventory'=>'inventory-recap','inventory_recap'=>'inventory-recap','purchase'=>'purchase-order','purchase_order'=>'purchase-order','cash-control'=>'accounting','cash_control'=>'accounting','profit_loss'=>'profit-loss','p&l'=>'profit-loss'];
    $view = $aliases[$view] ?? $view;
    if ($path === '/dashboard/' && $view === 'accounting') return 'accounting';
    if ($path === '/dashboard/' && $view === 'profit-loss') return 'pnl';
    foreach (ed_navigation_map()['pages'] as $page) {
        $sourcePath = parse_url($page['href'], PHP_URL_PATH);
        if ($sourcePath !== $path) continue;
        if ($path !== '/dashboard/' || parse_url($page['href'], PHP_URL_QUERY) === 'view=' . $view) return $page['id'];
    }
    return 'overview';
}
function ed_navigation_build_version(): string
{
    if (preg_match("/\\\$dashboardBuildVersion\\s*=\\s*'([^']+)'/", (string) @file_get_contents(__DIR__ . '/dashboard/index.php'), $m) === 1) return $m[1];
    return 'exec4.2.0';
}
function ed_navigation_group(array $area, array $map, array $root, bool $open): void
{
    $title = ed_navigation_escape($area['title']);
    echo '<div class="ed-group' . ($open ? ' is-open' : '') . '" data-ed-group="' . $area['id'] . '">';
    // A click on the area row (or its chevron) shows or hides the area's pages in place, as on the
    // Sidebar board; the row is still a real link to the area's landing page for a new tab.
    $landing = null;
    foreach ($map['pages'] as $candidate) {
        if ($candidate['id'] === ($area['landing'] ?? '')) { $landing = $candidate; break; }
        if ($candidate['area'] === $area['id'] && empty($candidate['parent'])) $landing ??= $candidate;
    }
    $landingHref = $landing['href'] ?? '/dashboard/?view=overview';
    // The phone menu (PhoneMenu board) draws some areas with their own marks.
    $phoneMarks = [
        'overview' => 'M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z',
        'sales' => 'M6 4h12v16H6zM9 8h6M9 12h6M9 16h4',
        'products' => 'M12 3 4 7.5v9L12 21l8-4.5v-9zM4 7.5 12 12l8-4.5M12 12v9',
        'growth' => 'M4 17l5-5 4 4 7-7M15 9h5v5',
        'partners' => 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c.6-3.5 3-5.5 6-5.5s5.4 2 6 5.5M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.8c1.7.7 2.8 2.4 3.2 5.2',
    ];
    $phoneMark = isset($phoneMarks[$area['id']]) ? '<svg class="ed-ph-mark" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $phoneMarks[$area['id']] . '"/></svg>' : '';
    echo '<div class="ed-group-head"><a class="ed-area' . ($open ? ' is-selected' : '') . '" href="' . ed_navigation_escape($landingHref) . '" data-ed-area="' . $area['id'] . '" title="' . $title . '" aria-controls="ed-section-' . $area['id'] . '"' . ($open ? ' aria-current="location"' : '') . '>' . ed_navigation_icon('area-' . $area['id']) . $phoneMark . '<span>' . $title . '</span><i class="ed-area-mark" aria-hidden="true"></i></a>';
    echo '<button type="button" class="ed-group-toggle" data-ed-group-toggle aria-expanded="' . ($open ? 'true' : 'false') . '" aria-controls="ed-section-' . $area['id'] . '" aria-label="' . $title . ' pages"><span class="ed-chev">' . ed_navigation_icon('chevron') . '</span></button></div>';
    echo '<div class="ed-group-pages" id="ed-section-' . $area['id'] . '" data-ed-section="' . $area['id'] . '" role="group" aria-label="' . $title . ' pages"><h2>' . $title . '</h2>';
    // An action (Create direct order) leads its area on its own, above a separator, as on the
    // Sidebar board; the remaining pages keep the map's order and sections.
    $items = array_values(array_filter($map['pages'], static fn(array $item): bool => $item['area'] === $area['id'] && empty($item['parent'])));
    usort($items, static fn(array $a, array $b): int => (int) (($b['kind'] ?? '') === 'action') <=> (int) (($a['kind'] ?? '') === 'action'));
    $section = null;
    foreach ($items as $item) {
        $sectionKey = ($item['kind'] ?? '') === 'action' ? 'action' : $item['section'];
        if ($section !== null && $sectionKey !== $section) echo '<span class="ed-gap" role="separator"></span>';
        $section = $sectionKey;
        $active = $root['id'] === $item['id'];
        $isAction = ($item['kind'] ?? '') === 'action';
        echo '<a class="ed-page' . ($isAction ? ' is-action' : '') . ($active ? ' is-current' : '') . '" href="' . ed_navigation_escape($item['href']) . '" data-ed-page="' . $item['id'] . '"' . ($active ? ' aria-current="page"' : '') . (!empty($item['view']) ? ' data-dashboard-view-link="' . ed_navigation_escape($item['view']) . '"' : '') . ($item['id'] === 'orders' ? ' data-dashboard-nav-section="orders" data-nav-label="All orders"' : ($item['id'] === 'ads' ? ' data-dashboard-nav-section="ad-view"' : '')) . ($item['id'] === 'inventory' ? ' data-menu-alert-item="inventory-recap"' : '') . '>' . ($isAction ? ed_navigation_icon('plus') : '') . '<span>' . ed_navigation_escape($item['title']) . '</span>' . ($item['id'] === 'orders' ? '<i class="admin-rail-unpaid-dot" aria-hidden="true"></i>' : '') . '</a>';
    }
    echo '</div></div>';
}
function render_executive_navigation(): void
{
    $map = ed_navigation_own_map();
    $pages = array_column(ed_navigation_map()['pages'], null, 'id');
    $current = ed_navigation_current();
    $page = $pages[$current];
    $root = $page;
    while (!empty($root['parent'])) $root = $pages[$root['parent']];
    $version = max(filemtime(__DIR__ . '/navigation.js'), filemtime(__DIR__ . '/navigation-map.json'));
    if (function_exists('ed4_head_rendered') && !ed4_head_rendered()) {
        require_once __DIR__ . '/ed4.php';
        ed4_stylesheets();
        ed4_transition_guard();
    }
    // The sidebar is a narrow icon rail below 1200px, or wherever the owner collapsed it.
    // Deciding before first paint keeps the page from shifting once navigation.js loads.
    echo '<script>try{document.documentElement.dataset.edNav=matchMedia("(max-width:1199px)").matches||localStorage.getItem("ed-nav-collapsed")==="1"?"rail":"full"}catch(e){}</script>';
    echo '<button type="button" class="admin-mobile-rail-toggle ed-mobile-toggle" data-admin-rail-toggle aria-controls="admin-rail-nav" aria-expanded="false" aria-label="Open navigation"><span class="ed-toggle-menu-icon">' . ed_navigation_icon('menu') . '</span><span class="ed-toggle-close-icon">' . ed_navigation_icon('close') . '</span></button>';
    echo '<div class="admin-mobile-rail-backdrop" data-admin-rail-backdrop hidden></div>';
    echo '<aside class="admin-rail ed-nav" id="admin-rail-nav" data-admin-rail data-ed-current="' . ed_navigation_escape($current) . '" aria-label="Executive Dashboard navigation">';
    echo '<div class="ed-nav-head"><a class="ed-brand" href="/dashboard/?view=overview" aria-label="Business overview"><span class="ed-brand-mark"><img src="/assets/admin-icons/executive-dashboard-favicon-dark.svg" alt="" width="24" height="24"></span><span class="ed-brand-copy"><strong>Executive</strong><small>Jenang Gemi · ZERO</small></span></a>';
    echo '<button type="button" class="ed-collapse" data-ed-collapse aria-controls="admin-rail-nav" aria-expanded="true" aria-label="Collapse sidebar">' . ed_navigation_icon('panel') . '</button>';
    // phones (PhoneMenu board): the colour-mode switch lives in the menu's header
    echo '<button type="button" class="ed-theme-btn ed-nav-theme" data-theme-toggle aria-label="Switch colour mode" title="Switch colour mode"><svg class="ed-theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg><svg class="ed-theme-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg></button></div>';
    echo '<div class="ed-navigation-columns"><button type="button" class="ed-search-open" data-ed-search-open aria-label="Find a page" title="Find a page">' . ed_navigation_icon('search') . '<span>Find a page</span><kbd data-ed-search-key>Ctrl /</kbd></button>';
    echo '<nav class="ed-areas" aria-label="Business areas">';
    foreach ($map['areas'] as $area) {
        if ($area['id'] === 'settings') continue;
        ed_navigation_group($area, $map, $root, $area['id'] === $page['area']);
    }
    echo '</nav></div>';
    echo '<div class="ed-nav-footer">';
    if (!function_exists('jg_access_may') || jg_access_may('growth', 'read')) echo '<a class="ed-budget-link" data-ed-budget-link href="/dashboard/?view=ad-view" data-dashboard-view-link="ad-view" title="Ad credit alert" hidden><i aria-hidden="true"></i><span><strong>Ad credit alert</strong><small data-ed-budget-who>Shopee ads · review budget</small></span></a>';
    echo '<span class="ed-foot-line" aria-hidden="true"></span>';
    foreach ($map['areas'] as $area) {
        if ($area['id'] === 'settings') ed_navigation_group($area, $map, $root, $area['id'] === $page['area']);
    }
    echo '<a class="ed-foot-link ed-launcher" href="/" title="Launch Pad">' . ed_navigation_icon('grid') . '<span>Launch Pad</span></a>';
    $person = class_exists('JgStaffPass', false) ? JgStaffPass::person() : null;
    $lock = $person === null ? 'Lock dashboard' : 'Sign out · ' . $person['name'];
    echo '<a class="ed-foot-link ed-lock" href="/logout/" title="' . ed_navigation_escape($lock) . '">' . ed_navigation_icon('lock') . '<span>' . ed_navigation_escape($lock) . '</span></a>';
    echo '<p class="ed-build">BUILD ' . ed_navigation_escape(strtoupper(ed_navigation_build_version())) . '</p>';
    echo '</div></aside>';
    // Record pages (a page with a parent in the map) get a back button beside the title and the
    // parent's name above it; navigation.js places them and keeps the parent's filters.
    echo '<div class="ed-page-tools" data-ed-page-tools><a class="ed-back" data-ed-back href="/dashboard/?view=overview" aria-label="Back">' . ed_navigation_icon('back') . '<span>Back</span></a></div>';
    echo '<div class="ed-budget-alert" data-ed-budget-alert role="alert" hidden><span class="ed-budget-icon" aria-hidden="true"><i></i>' . ed_navigation_icon('alert') . '</span><div><strong class="ed-wide">Ad budget needs attention</strong><span class="ed-wide" data-ed-budget-text>A Shopee ad account reached its credit threshold. Ads pause when it runs out.</span><strong class="ed-narrow" data-ed-budget-phone-title>Shopee ad credit low</strong><span class="ed-narrow" data-ed-budget-phone-text>Ads pause when credit runs out</span></div><a href="/dashboard/?view=ad-view" data-dashboard-view-link="ad-view"><span class="ed-wide">Review ad budget</span><span class="ed-narrow">Top up</span> ' . ed_navigation_icon('arrow') . '</a></div>';
    echo '<dialog class="ed-search" data-ed-search aria-label="Search"><div class="ed-search-head">' . ed_navigation_icon('search') . '<input type="search" data-ed-search-input aria-label="Search" placeholder="Find a page, or paste an order ID" autocomplete="off" spellcheck="false"><button type="button" class="ed-search-clear" data-ed-search-clear aria-label="Clear search" hidden>' . ed_navigation_icon('close') . '</button><button type="button" class="ed-search-esc" data-ed-search-close aria-label="Close search">esc</button></div><div class="ed-search-results" data-ed-search-results role="listbox" aria-label="Results"></div><footer><span><kbd>↑↓</kbd>Move</span><span><kbd>↵</kbd>Open</span><span class="ed-search-toggle-hint"><kbd data-ed-search-key>Ctrl /</kbd>Open or close search</span></footer></dialog>';
    echo '<script type="application/json" id="ed-navigation-map">' . json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
    echo '<script type="module" src="/navigation.js?v=' . $version . '"></script>';
    echo '<script type="module" src="/mobile.js?v=' . filemtime(__DIR__ . '/mobile.js') . '"></script>';
    render_admin_mobile_sidebar_script();
    if (!function_exists('jg_access_may') || jg_access_may('sales', 'read')) render_admin_unpaid_order_indicator_script();
    $person = class_exists('JgStaffPass', false) ? JgStaffPass::person() : null;
    if ($person !== null && !jg_access_has($person, null)) {
        $hidden = jg_access_hidden($person, $page);
        if ($hidden !== []) echo '<style>:is(' . implode(',', $hidden) . '){display:none!important}</style>';
        echo '<script type="application/json" id="ed-access">' . json_encode(jg_access_for_page($person, $page), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . '</script>';
        echo "<script>(()=>{const no=new Set(JSON.parse(document.getElementById('ed-access').textContent).apis),ask=window.fetch;window.fetch=function(to,how){const name=/\\/api\\/([a-z0-9-]+)\\//.exec(new URL(to&&to.url||to,location.href).pathname);return name&&no.has(name[1])?Promise.resolve(new Response('{\"ok\":false,\"access\":false,\"error\":\"Your account does not have this area.\"}',{status:403,headers:{'Content-Type':'application/json'}})):ask.call(this,to,how)}})()</script>";
        echo '<script type="module" src="/access.js?v=' . filemtime(__DIR__ . '/access.js') . '"></script>';
    }
}
