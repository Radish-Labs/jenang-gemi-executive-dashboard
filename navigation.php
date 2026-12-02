<?php
declare(strict_types=1);

function ed_navigation_map(): array
{
    static $map;
    return $map ??= json_decode((string) file_get_contents(__DIR__ . '/navigation-map.json'), true, 512, JSON_THROW_ON_ERROR);
}
function ed_navigation_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function ed_navigation_icon(string $key): string
{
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
    return 'exec4.0.0';
}
function ed_navigation_group(array $area, array $map, array $root, bool $open): void
{
    $title = ed_navigation_escape($area['title']);
    echo '<div class="ed-group' . ($open ? ' is-open' : '') . '" data-ed-group="' . $area['id'] . '">';
    // The area name is a link to the area's landing page; the chevron beside it shows or hides the
    // area's pages in place without navigating.
    $landing = null;
    foreach ($map['pages'] as $candidate) {
        if ($candidate['id'] === ($area['landing'] ?? '')) { $landing = $candidate; break; }
    }
    $landingHref = $landing['href'] ?? '/dashboard/?view=overview';
    echo '<div class="ed-group-head"><a class="ed-area' . ($open ? ' is-selected' : '') . '" href="' . ed_navigation_escape($landingHref) . '" data-ed-area="' . $area['id'] . '" title="' . $title . '"' . ($open ? ' aria-current="location"' : '') . (!empty($landing['view']) ? ' data-dashboard-view-link="' . ed_navigation_escape($landing['view']) . '"' : '') . '>' . ed_navigation_icon($area['icon']) . '<span>' . $title . '</span><i class="ed-area-mark" aria-hidden="true"></i></a>';
    echo '<button type="button" class="ed-group-toggle" data-ed-group-toggle aria-expanded="' . ($open ? 'true' : 'false') . '" aria-controls="ed-section-' . $area['id'] . '" aria-label="' . $title . ' pages"><span class="ed-chev">' . ed_navigation_icon('chevron') . '</span></button></div>';
    echo '<div class="ed-group-pages" id="ed-section-' . $area['id'] . '" data-ed-section="' . $area['id'] . '" role="group" aria-label="' . $title . ' pages"><h2>' . $title . '</h2>';
    $section = null;
    foreach ($map['pages'] as $item) {
        if ($item['area'] !== $area['id'] || !empty($item['parent'])) continue;
        if ($section !== null && $item['section'] !== $section) echo '<span class="ed-gap" role="separator"></span>';
        $section = $item['section'];
        $active = $root['id'] === $item['id'];
        $isAction = ($item['kind'] ?? '') === 'action';
        echo '<a class="ed-page' . ($isAction ? ' is-action' : '') . ($active ? ' is-current' : '') . '" href="' . ed_navigation_escape($item['href']) . '" data-ed-page="' . $item['id'] . '"' . ($active ? ' aria-current="page"' : '') . (!empty($item['view']) ? ' data-dashboard-view-link="' . ed_navigation_escape($item['view']) . '"' : '') . ($item['id'] === 'orders' ? ' data-dashboard-nav-section="orders" data-nav-label="All orders"' : ($item['id'] === 'ads' ? ' data-dashboard-nav-section="ad-view"' : '')) . ($item['id'] === 'inventory' ? ' data-menu-alert-item="inventory-recap"' : '') . '>' . ($isAction ? ed_navigation_icon('plus') : '') . '<span>' . ed_navigation_escape($item['title']) . '</span>' . ($item['id'] === 'orders' ? '<i class="admin-rail-unpaid-dot" aria-hidden="true"></i>' : '') . '</a>';
    }
    echo '</div></div>';
}
function render_executive_navigation(): void
{
    $map = ed_navigation_map();
    $pages = array_column($map['pages'], null, 'id');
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
    echo '<button type="button" class="ed-collapse" data-ed-collapse aria-controls="admin-rail-nav" aria-expanded="true" aria-label="Collapse sidebar">' . ed_navigation_icon('panel') . '</button></div>';
    echo '<div class="ed-navigation-columns"><button type="button" class="ed-search-open" data-ed-search-open aria-label="Find a page" title="Find a page">' . ed_navigation_icon('search') . '<span>Find a page</span><kbd data-ed-search-key>Ctrl /</kbd></button>';
    echo '<nav class="ed-areas" aria-label="Business areas">';
    foreach ($map['areas'] as $area) {
        if ($area['id'] === 'settings') continue;
        ed_navigation_group($area, $map, $root, $area['id'] === $page['area']);
    }
    echo '</nav></div>';
    echo '<div class="ed-nav-footer">';
    echo '<a class="ed-budget-link" data-ed-budget-link href="/dashboard/?view=ad-view" data-dashboard-view-link="ad-view" hidden><i aria-hidden="true"></i><span><strong>Ad credit alert</strong><small>Review the ad budget</small></span></a>';
    echo '<span class="ed-foot-line" aria-hidden="true"></span>';
    foreach ($map['areas'] as $area) {
        if ($area['id'] === 'settings') ed_navigation_group($area, $map, $root, $area['id'] === $page['area']);
    }
    echo '<a class="ed-foot-link ed-launcher" href="/" title="Launch Pad">' . ed_navigation_icon('grid') . '<span>Launch Pad</span></a>';
    echo '<a class="ed-foot-link ed-lock" href="/logout/" title="Lock dashboard"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2.5"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg><span>Lock dashboard</span></a>';
    echo '<p class="ed-build">BUILD ' . ed_navigation_escape(strtoupper(ed_navigation_build_version())) . '</p>';
    echo '</div></aside>';
    echo '<div class="ed-page-tools" data-ed-page-tools><a class="ed-back" data-ed-back href="/dashboard/?view=overview" aria-label="Back">' . ed_navigation_icon('arrow') . '<span>Back</span></a></div>';
    echo '<div class="ed-budget-alert" data-ed-budget-alert role="alert" hidden><span class="ed-budget-icon" aria-hidden="true"><i></i>' . ed_navigation_icon('alert') . '</span><div><strong>Ad budget needs attention</strong><span data-ed-budget-text>One or more Shopee accounts reached the credit threshold. Ads pause when it runs out.</span></div><a href="/dashboard/?view=ad-view" data-dashboard-view-link="ad-view">Review ad budget ' . ed_navigation_icon('arrow') . '</a></div>';
    echo '<dialog class="ed-search" data-ed-search aria-label="Find a dashboard page"><div class="ed-search-head">' . ed_navigation_icon('search') . '<input type="search" data-ed-search-input aria-label="Search pages" placeholder="Page name, report or task"><button type="button" data-ed-search-close aria-label="Close page search">' . ed_navigation_icon('close') . '</button></div><div class="ed-search-results" data-ed-search-results></div><footer><span><kbd>↑</kbd><kbd>↓</kbd> move</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></footer></dialog>';
    echo '<script type="application/json" id="ed-navigation-map">' . json_encode($map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>';
    echo '<script type="module" src="/navigation.js?v=' . $version . '"></script>';
    echo '<script type="module" src="/mobile.js?v=' . filemtime(__DIR__ . '/mobile.js') . '"></script>';
    render_admin_mobile_sidebar_script();
    render_admin_unpaid_order_indicator_script();
}
