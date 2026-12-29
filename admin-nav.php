<?php
declare(strict_types=1);

require_once __DIR__ . '/ed4.php';

function render_admin_initial_theme_script(): void
{
    echo <<<'HTML'
    <script>
        (() => {
            const key = 'jg-admin-theme';
            const normalizePreference = (theme) => {
                if (theme === 'minimal-white' || theme === 'classic-white' || theme === 'light') return 'light';
                if (theme === 'minimal-black' || theme === 'prism' || theme === 'dark') return 'dark';
                if (theme === 'system') return 'system';
                return 'dark';
            };
            const resolvePreference = (theme) => {
                const preference = normalizePreference(theme);
                if (preference !== 'system') return preference;
                return window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
            };
            try {
                const escapedKey = key.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const cookieMatch = document.cookie.match(new RegExp('(?:^|; )' + escapedKey + '=([^;]*)'));
                const cookieTheme = cookieMatch ? decodeURIComponent(cookieMatch[1]) : '';
                const preference = normalizePreference(window.localStorage.getItem(key) || cookieTheme);
                document.documentElement.dataset.adminTheme = resolvePreference(preference);
                document.documentElement.dataset.adminThemeMode = preference;
            } catch (_error) {
                document.documentElement.dataset.adminTheme = 'dark';
                document.documentElement.dataset.adminThemeMode = 'dark';
            }
        })();
    </script>

HTML;
}

function admin_quick_menu_definitions(): array
{
    return [
        'home' => [
            'href' => '../dashboard/?view=overview',
            'view' => 'overview',
            'icon' => 'home',
            'label' => 'Home',
            'description' => 'Executive sales overview',
        ],
        'daily' => [
            'href' => '../dashboard/?view=daily',
            'view' => 'daily',
            'icon' => 'calendar',
            'label' => 'Daily',
            'description' => 'Daily platform Qty and Rp',
        ],
        'orders' => [
            'href' => '../dashboard/?view=orders',
            'view' => 'orders',
            'icon' => 'orders',
            'label' => 'Orders',
            'description' => 'Order detail and fulfillment facts',
        ],
        'customers' => [
            'href' => '../customer-profiles/',
            'icon' => 'users',
            'label' => 'Repeat Customers',
            'description' => 'Cross-channel customer profiles and loyalty',
        ],
        'whatsapp-orders' => [
            'href' => '../whatsapp-orders/',
            'icon' => 'whatsapp',
            'label' => 'Direct Orders',
            'description' => 'Create WhatsApp and walk-in sales',
        ],
        'whatsapp-history' => [
            'href' => '../whatsapp-order-history/',
            'icon' => 'orders',
            'label' => 'Direct order history',
            'description' => 'Full direct-order ledger and details',
        ],
        'wallet' => [
            'href' => '../dashboard/?view=wallet',
            'view' => 'wallet',
            'icon' => 'wallet',
            'label' => 'Wallet',
            'description' => 'Marketplace wallet balances',
        ],
        'inventory-recap' => [
            'href' => '../dashboard/?view=inventory-recap',
            'view' => 'inventory-recap',
            'icon' => 'inventory-recap',
            'label' => 'Inventory Recap',
            'description' => 'Visual stock coverage by days left',
            'alert_key' => 'inventory-recap',
        ],
        'purchase-order' => [
            'href' => '../dashboard/?view=purchase-order',
            'view' => 'purchase-order',
            'icon' => 'purchase-order',
            'label' => 'Purchase Plan',
            'description' => 'Edit recommended stock and download PDF',
        ],
        'campaigns' => [
            'href' => '../dashboard/?view=campaigns',
            'view' => 'home',
            'icon' => 'campaigns',
            'label' => 'Campaigns',
            'description' => 'Landing-page analytics',
        ],
        'website' => [
            'href' => '../dashboard/?view=website',
            'view' => 'website',
            'icon' => 'website',
            'label' => 'Website',
            'description' => 'Storefront analytics and website controls',
        ],
        'ad-view' => [
            'href' => '../dashboard/?view=ad-view',
            'view' => 'ad-view',
            'icon' => 'rocket',
            'label' => 'Ad View',
            'description' => 'Shopee Ads comparison and actions',
        ],
        'back-dash' => [
            'href' => '../back-dash/',
            'icon' => 'back-dash',
            'label' => 'Back Dash',
            'description' => 'Marketplace control workspace',
        ],
        'context' => [
            'href' => '../dashboard/?view=context',
            'view' => 'context',
            'icon' => 'context',
            'label' => 'Context',
            'description' => 'Operational context and live signals',
        ],
        'hard-set' => [
            'href' => '../dashboard/?view=hard-set',
            'view' => 'hard-set',
            'icon' => 'hard-set',
            'label' => 'Hard Set',
            'description' => 'Website order cutover control',
        ],
        'blog-builder' => [
            'href' => '../blog-builder/',
            'icon' => 'blog',
            'label' => 'Blog Studio',
            'description' => 'Write, review, and schedule ZERO articles',
        ],
        'accounting' => [
            'href' => '../profit-loss/',
            'icon' => 'accounting',
            'label' => 'Accounting',
            'description' => 'Cash, bills, expenses, and manual finance control',
        ],
        'cash-flow' => [
            'href' => '../cash-flow/',
            'icon' => 'accounting',
            'label' => 'Cash Flow',
            'description' => 'Actual income received minus costs paid',
        ],
        'profit-loss' => [
            'href' => '../profit-and-loss/',
            'icon' => 'profit-loss',
            'label' => 'Profit & Loss',
            'description' => 'Revenue, COGS, expenses, and net profit',
        ],
        'settings' => [
            'href' => '../dashboard/?view=settings',
            'view' => 'settings',
            'icon' => 'settings',
            'label' => 'Settings',
            'description' => 'Appearance and lock controls',
        ],
        'affiliates' => [
            'href' => '../affiliate-program/',
            'icon' => 'affiliate',
            'label' => 'Affiliates',
            'description' => 'Affiliate performance control room',
        ],
        'affiliate-profiles' => [
            'href' => '../affiliate-profiles/',
            'icon' => 'users',
            'label' => 'Affiliate Profiles',
            'description' => 'Affiliate directory and edit area',
        ],
        'partners' => [
            'href' => '../partner-program/',
            'icon' => 'partner',
            'label' => 'Partners',
            'description' => 'Partner program management',
        ],
        'partner-profiles' => [
            'href' => '../partner-profiles/',
            'icon' => 'users',
            'label' => 'Partner Profiles',
            'description' => 'Partner registry and edit area',
        ],
        'api' => [
            'href' => '../api-health/',
            'icon' => 'api',
            'label' => 'API',
            'description' => 'Operational health checks',
        ],
        'sku-db' => [
            'href' => '../sku-db/',
            'icon' => 'sku',
            'label' => 'SKU DB',
            'description' => 'SKU source-of-truth records',
        ],
    ];
}

function admin_quick_menu_context_map(): array
{
    return [
        'overview' => ['whatsapp-orders', 'customers', 'whatsapp-history', 'inventory-recap', 'daily', 'orders', 'campaigns', 'ad-view', 'back-dash', 'context', 'settings'],
        'daily' => ['home', 'orders', 'campaigns', 'back-dash', 'context', 'settings'],
        'orders' => ['customers', 'whatsapp-orders', 'home', 'daily', 'campaigns', 'back-dash', 'context', 'settings'],
        'customers' => ['orders', 'whatsapp-orders', 'whatsapp-history', 'home', 'daily', 'settings'],
        'wallet' => ['home', 'orders', 'daily', 'back-dash', 'settings'],
        'inventory-recap' => ['purchase-order', 'home', 'orders', 'sku-db', 'settings'],
        'purchase-order' => ['inventory-recap', 'home', 'sku-db', 'settings'],
        'campaigns' => ['home', 'orders', 'ad-view', 'affiliates', 'back-dash', 'context', 'settings'],
        'ad-view' => ['home', 'campaigns', 'orders', 'back-dash', 'settings'],
        'back-dash' => ['home', 'context', 'hard-set', 'settings'],
        'context' => ['home', 'back-dash', 'settings'],
        'settings' => ['home', 'daily', 'orders', 'campaigns', 'context'],
        'affiliates' => ['home', 'affiliate-profiles', 'campaigns', 'daily', 'orders', 'settings'],
        'affiliate-profiles' => ['home', 'affiliates', 'campaigns', 'daily', 'orders', 'settings'],
        'hard-set' => ['home', 'settings'],
        'accounting' => ['cash-flow', 'home', 'profit-loss', 'orders', 'context', 'settings'],
        'cash-flow' => ['accounting', 'profit-loss', 'home', 'orders', 'context', 'settings'],
        'profit-loss' => ['home', 'accounting', 'orders', 'campaigns', 'context', 'settings'],
        'website' => ['blog-builder', 'home', 'daily', 'orders', 'campaigns', 'affiliates', 'settings'],
        'blog-builder' => ['home', 'campaigns', 'affiliates', 'website', 'settings'],
        'partners' => ['home', 'partner-profiles', 'daily', 'orders', 'campaigns', 'settings'],
        'api' => ['home', 'back-dash', 'context', 'hard-set', 'settings'],
        'sku-db' => ['home', 'daily', 'orders', 'back-dash', 'settings'],
        'partner-profiles' => ['home', 'partners', 'daily', 'orders', 'campaigns', 'settings'],
        'whatsapp-orders' => ['whatsapp-history', 'home', 'orders', 'daily', 'sku-db', 'settings'],
        'whatsapp-history' => ['whatsapp-orders', 'home', 'orders', 'daily', 'settings'],
    ];
}

function admin_normalize_quick_menu_context(string $context): string
{
    $normalized = strtolower(trim($context));
    $aliases = [
        '' => 'overview',
        'dashboard' => 'overview',
        'homepage' => 'overview',
        'home' => 'overview',
        'campaign' => 'campaigns',
        'campaigns-dashboard' => 'campaigns',
        'ads' => 'ad-view',
        'ad_view' => 'ad-view',
        'shopee-ads' => 'ad-view',
        'affiliate' => 'affiliates',
        'affiliate-program' => 'affiliates',
        'affiliate-profile' => 'affiliate-profiles',
        'partner' => 'partners',
        'partner-program' => 'partners',
        'partner-profile' => 'partner-profiles',
        'partner-sales' => 'partner-profiles',
        'sku' => 'sku-db',
        'api-health' => 'api',
        'accounting' => 'accounting',
        'cash-control' => 'accounting',
        'cash-flow' => 'cash-flow',
        'cash_flow' => 'cash-flow',
        'p&l' => 'profit-loss',
        'profit-and-loss' => 'profit-loss',
        'inventory' => 'inventory-recap',
        'inventory_recap' => 'inventory-recap',
        'inventory-recap' => 'inventory-recap',
        'purchase' => 'purchase-order',
        'purchase_order' => 'purchase-order',
        'purchase-order' => 'purchase-order',
        'whatsapp' => 'whatsapp-orders',
        'whatsapp-orders' => 'whatsapp-orders',
        'whatsapp-history' => 'whatsapp-history',
        'whatsapp-order-history' => 'whatsapp-history',
        'customers' => 'customers',
        'customer-profiles' => 'customers',
        'repeat-customers' => 'customers',
        'blog' => 'blog-builder',
        'blogs' => 'blog-builder',
        'blog-studio' => 'blog-builder',
    ];
    $context = $aliases[$normalized] ?? $normalized;

    return array_key_exists($context, admin_quick_menu_context_map()) ? $context : 'overview';
}

function admin_dashboard_view_menu_context(): string
{
    $requestedView = strtolower(trim((string) ($_GET['view'] ?? 'overview')));
    $aliases = [
        '' => 'overview',
        'overview' => 'overview',
        'executive' => 'overview',
        'homepage' => 'overview',
        'daily' => 'daily',
        'orders' => 'orders',
        'wallet' => 'wallet',
        'inventory' => 'inventory-recap',
        'inventory_recap' => 'inventory-recap',
        'inventory-recap' => 'inventory-recap',
        'home' => 'campaigns',
        'campaign' => 'campaigns',
        'campaigns' => 'campaigns',
        'ad-view' => 'ad-view',
        'ad_view' => 'ad-view',
        'ads' => 'ad-view',
        'shopee-ads' => 'ad-view',
        'context' => 'context',
        'open-context' => 'context',
        'website' => 'website',
        'accounting' => 'accounting',
        'cash-control' => 'accounting',
        'profit-loss' => 'profit-loss',
        'profit_loss' => 'profit-loss',
        'hardset' => 'hard-set',
        'hard-set' => 'hard-set',
        'settings' => 'settings',
    ];

    return $aliases[$requestedView] ?? 'overview';
}

function admin_current_menu_context(): string
{
    $path = strtolower((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
    if (str_contains($path, '/blog-builder/')) {
        return 'blog-builder';
    }
    if (str_contains($path, '/dashboard/')) {
        return admin_dashboard_view_menu_context();
    }
    if (str_contains($path, '/affiliate-profile/')) {
        return 'affiliate-profiles';
    }
    if (str_contains($path, '/affiliate-profiles/')) {
        return 'affiliate-profiles';
    }
    if (str_contains($path, '/affiliate-program/')) {
        return 'affiliates';
    }
    if (str_contains($path, '/partner-profile/')) {
        return 'partner-profiles';
    }
    if (str_contains($path, '/partner-sales/')) {
        return 'partner-profiles';
    }
    if (str_contains($path, '/partner-profiles/')) {
        return 'partner-profiles';
    }
    if (str_contains($path, '/partner-program/')) {
        return 'partners';
    }
    if (str_contains($path, '/whatsapp-order-history/') || str_contains($path, '/whatsapp-order/')) {
        return 'whatsapp-history';
    }
    if (str_contains($path, '/whatsapp-orders/')) {
        return 'whatsapp-orders';
    }
    if (str_contains($path, '/customer-profiles/')) {
        return 'customers';
    }
    if (str_contains($path, '/back-dash/')) {
        return 'back-dash';
    }
    if (str_contains($path, '/api-health/')) {
        return 'api';
    }
    if (str_contains($path, '/sku-db/')) {
        return 'sku-db';
    }
    if (str_contains($path, '/profit-and-loss/')) {
        return 'profit-loss';
    }
    if (str_contains($path, '/cash-flow/')) {
        return 'cash-flow';
    }
    if (str_contains($path, '/profit-loss/')) {
        return 'accounting';
    }

    return 'overview';
}

function admin_quick_menu_keys_for_context(string $context): array
{
    $context = admin_normalize_quick_menu_context($context);
    $contextMap = admin_quick_menu_context_map();

    return $contextMap[$context] ?? $contextMap['overview'];
}

function admin_favicon_assets(): array
{
    return [
        'home' => [
            'light' => '/assets/admin-icons/executive-dashboard-favicon-light.svg',
            'dark' => '/assets/admin-icons/executive-dashboard-favicon-dark.svg',
        ],
        'settings' => [
            'light' => '/assets/admin-icons/favicon-settings-light.svg',
            'dark' => '/assets/admin-icons/favicon-settings-dark.svg',
        ],
        'sku-db' => [
            'light' => '/assets/admin-icons/favicon-sku-db-light.svg',
            'dark' => '/assets/admin-icons/favicon-sku-db-dark.svg',
        ],
        'product-breakdowns' => [
            'light' => '/assets/admin-icons/favicon-product-breakdowns-light.svg',
            'dark' => '/assets/admin-icons/favicon-product-breakdowns-dark.svg',
        ],
        'api' => [
            'light' => '/assets/admin-icons/favicon-api-light.svg',
            'dark' => '/assets/admin-icons/favicon-api-dark.svg',
        ],
        'partners' => [
            'light' => '/assets/admin-icons/favicon-partners-light.svg',
            'dark' => '/assets/admin-icons/favicon-partners-dark.svg',
        ],
        'affiliates' => [
            'light' => '/assets/admin-icons/favicon-affiliates-light.svg',
            'dark' => '/assets/admin-icons/favicon-affiliates-dark.svg',
        ],
        'hard-set' => [
            'light' => '/assets/admin-icons/favicon-hard-set-light.svg',
            'dark' => '/assets/admin-icons/favicon-hard-set-dark.svg',
        ],
        'website' => [
            'light' => '/assets/admin-icons/favicon-website-light.svg',
            'dark' => '/assets/admin-icons/favicon-website-dark.svg',
        ],
        'campaigns' => [
            'light' => '/assets/admin-icons/favicon-campaigns-light.svg',
            'dark' => '/assets/admin-icons/favicon-campaigns-dark.svg',
        ],
        'ad-view' => [
            'light' => '/assets/admin-icons/favicon-ad-view-light.svg',
            'dark' => '/assets/admin-icons/favicon-ad-view-dark.svg',
        ],
        'orders' => [
            'light' => '/assets/admin-icons/favicon-orders-ops-light.svg',
            'dark' => '/assets/admin-icons/favicon-orders-ops-dark.svg',
        ],
        'whatsapp' => [
            'light' => '/assets/admin-icons/favicon-whatsapp-light.svg',
            'dark' => '/assets/admin-icons/favicon-whatsapp-dark.svg',
        ],
        'wallet' => [
            'light' => 'https://api.iconify.design/lucide:wallet.svg?color=%230f172a',
            'dark' => 'https://api.iconify.design/lucide:wallet.svg?color=%23ffffff',
        ],
        'inventory-recap' => [
            'light' => 'https://api.iconify.design/lucide:package-check.svg?color=%230f172a',
            'dark' => 'https://api.iconify.design/lucide:package-check.svg?color=%23ffffff',
        ],
        'purchase-order' => [
            'light' => 'https://api.iconify.design/lucide:clipboard-list.svg?color=%230f172a',
            'dark' => 'https://api.iconify.design/lucide:clipboard-list.svg?color=%23ffffff',
        ],
        'profit-loss' => [
            'light' => '/assets/admin-icons/favicon-profit-loss-light.svg',
            'dark' => '/assets/admin-icons/favicon-profit-loss-dark.svg',
        ],
        'accounting' => [
            'light' => '/assets/admin-icons/favicon-accounting-light.svg',
            'dark' => '/assets/admin-icons/favicon-accounting-dark.svg',
        ],
        'back-dash' => [
            'light' => '/assets/admin-icons/favicon-back-dash-light.svg',
            'dark' => '/assets/admin-icons/favicon-back-dash-dark.svg',
        ],
    ];
}

function admin_normalize_favicon_key(string $key): string
{
    $normalized = strtolower(trim($key));
    $aliases = [
        '' => 'home',
        'overview' => 'home',
        'homepage' => 'home',
        'dashboard' => 'home',
        'daily' => 'home',
        'context' => 'home',
        'store-ops' => 'orders',
        'ops' => 'orders',
        'wallets' => 'wallet',
        'inventory' => 'inventory-recap',
        'inventory_recap' => 'inventory-recap',
        'inventory-recap' => 'inventory-recap',
        'purchase' => 'purchase-order',
        'purchase_order' => 'purchase-order',
        'purchase-order' => 'purchase-order',
        'ads' => 'ad-view',
        'ad_view' => 'ad-view',
        'shopee-ads' => 'ad-view',
        'affiliate' => 'affiliates',
        'affiliate-program' => 'affiliates',
        'affiliate-profile' => 'affiliates',
        'affiliate-profiles' => 'affiliates',
        'partner' => 'partners',
        'partner-program' => 'partners',
        'partner-profile' => 'partners',
        'partner-sales' => 'partners',
        'partner-profiles' => 'partners',
        'api-health' => 'api',
        'sku' => 'sku-db',
        'product-breakdown' => 'product-breakdowns',
        'product-breakdowns' => 'product-breakdowns',
        'product-explorer' => 'product-breakdowns',
        'accounting' => 'accounting',
        'cash-control' => 'accounting',
        'cash-flow' => 'accounting',
        'cash_flow' => 'accounting',
        'p&l' => 'profit-loss',
        'profit-and-loss' => 'profit-loss',
        'customers' => 'affiliates',
        'customer-profiles' => 'affiliates',
        'blog' => 'website',
        'blogs' => 'website',
        'blog-builder' => 'website',
    ];
    $key = $aliases[$normalized] ?? $normalized;

    return array_key_exists($key, admin_favicon_assets()) ? $key : 'home';
}

function admin_dashboard_view_favicon_key(): string
{
    $requestedView = strtolower(trim((string) ($_GET['view'] ?? 'overview')));
    $aliases = [
        '' => 'home',
        'overview' => 'home',
        'executive' => 'home',
        'homepage' => 'home',
        'daily' => 'home',
        'orders' => 'orders',
        'store-ops' => 'orders',
        'wallet' => 'wallet',
        'inventory' => 'inventory-recap',
        'inventory_recap' => 'inventory-recap',
        'inventory-recap' => 'inventory-recap',
        'purchase' => 'purchase-order',
        'purchase_order' => 'purchase-order',
        'purchase-order' => 'purchase-order',
        'home' => 'campaigns',
        'campaign' => 'campaigns',
        'campaigns' => 'campaigns',
        'ad-view' => 'ad-view',
        'ad_view' => 'ad-view',
        'ads' => 'ad-view',
        'shopee-ads' => 'ad-view',
        'context' => 'home',
        'website' => 'website',
        'accounting' => 'accounting',
        'cash-control' => 'accounting',
        'profit-loss' => 'profit-loss',
        'profit_loss' => 'profit-loss',
        'hardset' => 'hard-set',
        'hard-set' => 'hard-set',
        'settings' => 'settings',
    ];

    return $aliases[$requestedView] ?? 'home';
}

function render_admin_favicons(string $pageKey = 'home'): void
{
    $assets = admin_favicon_assets()[admin_normalize_favicon_key($pageKey)] ?? admin_favicon_assets()['home'];
    echo '    <link rel="icon" type="image/svg+xml" href="' . htmlspecialchars($assets['light'], ENT_QUOTES, 'UTF-8') . '" media="(prefers-color-scheme: light)" data-admin-favicon="light">' . "\n";
    echo '    <link rel="icon" type="image/svg+xml" href="' . htmlspecialchars($assets['dark'], ENT_QUOTES, 'UTF-8') . '" media="(prefers-color-scheme: dark)" data-admin-favicon="dark">' . "\n";
}

function render_admin_sidebar(string $activeSection = ''): void
{
    require_once __DIR__ . '/navigation.php';
    render_executive_navigation();
}

function render_admin_unpaid_order_indicator_script(): void
{
    static $rendered = false;
    if ($rendered) return;
    $rendered = true;
    echo <<<'HTML'
<script>
(() => {
    const refresh = async () => {
        const links = document.querySelectorAll('[data-dashboard-nav-section="orders"]');
        if (!links.length) return;
        try {
            const response = await fetch('/api/whatsapp-orders/?action=unpaid_summary', {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const payload = await response.json();
            if (!response.ok || !payload.ok) return;
            const count = Math.max(0, Number(payload.unpaid?.count || 0));
            links.forEach((link) => {
                link.classList.toggle('has-unpaid-direct-order', count > 0);
                const baseLabel = link.getAttribute('data-nav-label') || 'Orders';
                link.setAttribute('aria-label', count > 0 ? `${baseLabel}, ${count} unpaid direct order${count === 1 ? '' : 's'}` : baseLabel);
                link.title = count > 0 ? `${count} unpaid WhatsApp or walk-in order${count === 1 ? '' : 's'}` : '';
            });
        } catch (_error) {
            // Keep navigation usable when the payment summary is temporarily unavailable.
        }
    };
    window.refreshDirectOrderUnpaidIndicator = refresh;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', refresh, { once: true });
    else refresh();
})();
</script>
HTML;
}

function render_admin_mobile_sidebar_script(): void
{
    static $rendered = false;
    if ($rendered) {
        return;
    }
    $rendered = true;
    echo <<<'HTML'
<script>
(() => {
    const bindAdminMobileSidebar = () => {
        const toggle = document.querySelector('[data-admin-rail-toggle]');
        const rail = document.querySelector('[data-admin-rail]');
        const backdrop = document.querySelector('[data-admin-rail-backdrop]');
        if (!toggle || !rail) return;

        const mobileQuery = window.matchMedia ? window.matchMedia('(max-width: 767px)') : null;
        const isMobile = () => !mobileQuery || mobileQuery.matches;
        const setOpen = (open) => {
            const shouldOpen = Boolean(open && isMobile());
            document.body.classList.toggle('admin-rail-open', shouldOpen);
            toggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            toggle.setAttribute('aria-label', shouldOpen ? 'Close admin side panel' : 'Open admin side panel');
            toggle.setAttribute('title', shouldOpen ? 'Close navigation' : 'Open navigation');
            if (backdrop) backdrop.hidden = !shouldOpen;
        };

        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            setOpen(toggle.getAttribute('aria-expanded') !== 'true');
        });
        backdrop?.addEventListener('click', () => setOpen(false));
        rail.addEventListener('click', (event) => {
            // An area row opens its pages in place; only a page link leaves the menu.
            const link = event.target instanceof Element ? event.target.closest('a:not([data-ed-area])') : null;
            if (link) setOpen(false);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') setOpen(false);
        });
        mobileQuery?.addEventListener?.('change', (event) => {
            if (!event.matches) setOpen(false);
        });
        setOpen(false);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindAdminMobileSidebar, { once: true });
    } else {
        bindAdminMobileSidebar();
    }
})();
</script>
HTML;
}

function render_admin_sidebar_item(array $item, string $activeSection): void
{
    $isActive = $activeSection === strtolower((string) ($item['key'] ?? ''));
    $className = 'admin-rail-link' . ($isActive ? ' is-active' : '');
    $attributes = [
        'class="' . $className . '"',
        'href="' . htmlspecialchars((string) ($item['href'] ?? '../dashboard/'), ENT_QUOTES, 'UTF-8') . '"',
        'aria-label="' . htmlspecialchars((string) ($item['aria'] ?? ''), ENT_QUOTES, 'UTF-8') . '"',
        'data-nav-label="' . htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES, 'UTF-8') . '"',
        'data-dashboard-nav-section="' . htmlspecialchars((string) ($item['key'] ?? ''), ENT_QUOTES, 'UTF-8') . '"',
    ];

    $view = trim((string) ($item['view'] ?? ''));
    if ($view !== '') {
        $attributes[] = 'data-dashboard-view-link="' . htmlspecialchars($view, ENT_QUOTES, 'UTF-8') . '"';
    }
    if ($isActive) {
        $attributes[] = 'aria-current="page"';
    }

    $iconClass = htmlspecialchars((string) ($item['icon'] ?? 'admin-rail-icon-home'), ENT_QUOTES, 'UTF-8');
    $label = htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES, 'UTF-8');

    echo '<a ' . implode(' ', $attributes) . '>';
    $iconText = htmlspecialchars((string) ($item['icon_text'] ?? ''), ENT_QUOTES, 'UTF-8');
    $iconSvg = (string) ($item['icon_svg'] ?? '');
    echo '<span class="admin-rail-icon ' . $iconClass . '" aria-hidden="true">';
    if ($iconSvg !== '') {
        echo $iconSvg;
    } else {
        echo '<span>' . $iconText . '</span>';
    }
    echo '</span>';
    if (strtolower((string) ($item['key'] ?? '')) === 'orders') {
        echo '<i class="admin-rail-unpaid-dot" aria-hidden="true"></i>';
    }
    echo '<span class="admin-rail-link-text">' . $label . '</span>';
    echo '</a>';
}

function render_admin_topbar_actions(string $menuContext = ''): void
{
    echo '<div class="admin-topbar-actions" data-admin-home-chrome>';
    render_admin_topbar_action_buttons($menuContext);
    echo '</div>';
}

function render_admin_topbar_action_buttons(string $menuContext = ''): void
{
    echo '<div class="admin-search-shell admin-search-shell-topbar" data-dashboard-search-shell data-admin-chrome data-website-orders-endpoint="../api/website-orders/">';
    echo '<div class="admin-search-surface" aria-hidden="true">';
    echo '<div class="admin-search-surface-glow"></div>';
    echo '<div class="admin-search-topline"></div>';
    echo '</div>';
    echo '<div class="admin-search-sweep" aria-hidden="true"></div>';
    echo '<button type="button" class="admin-search-icon-button" data-dashboard-search-open aria-label="Open dashboard search" aria-expanded="false">';
    echo '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4.5 4.5"/></svg>';
    echo '</button>';
    echo '<form class="admin-search-form" data-dashboard-search-form role="search" aria-label="Search Executive Dashboard">';
    echo '<input type="search" class="admin-search-input" data-dashboard-search-input placeholder="Search" autocomplete="off">';
    echo '</form>';
    echo '<button type="button" class="admin-search-close-button" data-dashboard-search-close aria-label="Close dashboard search">';
    echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    echo '</button>';
    echo '<div class="admin-search-focus-ring" aria-hidden="true"></div>';
    echo '<div class="admin-search-results" data-dashboard-search-results hidden></div>';
    echo '</div>';

    if (!function_exists('jg_access_may') || jg_access_may('partners', 'read') || jg_access_may('sales', 'read')) {
    echo '<button type="button" class="admin-notification-button" data-billing-notification-toggle data-billing-endpoint="/api/partner-billing/" aria-label="Open partner notifications" aria-expanded="false">';
    echo '<span class="admin-notification-button-icon">';
    echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>';
    echo '<span data-billing-notification-count hidden>0</span>';
    echo '</span>';
    echo '<span class="admin-notification-button-copy"><strong>Notifications</strong><small data-billing-notification-summary>No notifications</small></span>';
    echo '</button>';
    }
    render_admin_theme_button();
}

// One colour-mode switch in every top bar: a moon in dark mode, a sun in light mode (Topbar board; CSS picks).
function render_admin_theme_button(): void
{
    echo '<button type="button" class="ed-frame-btn is-icon ed-theme-btn" data-theme-toggle aria-label="Switch colour mode" title="Switch colour mode">';
    echo '<svg class="ed-theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg>';
    echo '<svg class="ed-theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>';
    echo '</button>';
}

function render_admin_topbar_menu_items(string $menuContext): void
{
    $definitions = admin_quick_menu_definitions();
    foreach (admin_quick_menu_keys_for_context($menuContext) as $key) {
        if (!isset($definitions[$key])) {
            continue;
        }
        render_admin_topbar_menu_item($definitions[$key]);
    }
}

function render_admin_dashboard_topbar_menu_items(string $initialContext = ''): void
{
    $initialContext = admin_normalize_quick_menu_context($initialContext);
    $definitions = admin_quick_menu_definitions();
    $contextMap = admin_quick_menu_context_map();
    $orderedKeys = admin_quick_menu_keys_for_context($initialContext);
    foreach ($contextMap as $keys) {
        foreach ($keys as $key) {
            if (!in_array($key, $orderedKeys, true)) {
                $orderedKeys[] = $key;
            }
        }
    }

    foreach ($orderedKeys as $key) {
        if (!isset($definitions[$key])) {
            continue;
        }
        $contexts = [];
        foreach ($contextMap as $context => $keys) {
            if (in_array($key, $keys, true)) {
                $contexts[] = $context;
            }
        }
        render_admin_topbar_menu_item($definitions[$key], [
            'as_button' => isset($definitions[$key]['view']),
            'hidden' => !in_array($initialContext, $contexts, true),
            'attributes' => [
                'data-quick-menu-key' => $key,
                'data-quick-menu-contexts' => implode(' ', $contexts),
            ],
        ]);
    }
}

function render_admin_topbar_menu_item(array $item, array $options = []): void
{
    $asButton = (bool) ($options['as_button'] ?? false);
    $href = htmlspecialchars((string) ($item['href'] ?? '../dashboard/?view=overview'), ENT_QUOTES, 'UTF-8');
    $label = htmlspecialchars((string) ($item['label'] ?? ''), ENT_QUOTES, 'UTF-8');
    $description = htmlspecialchars((string) ($item['description'] ?? ''), ENT_QUOTES, 'UTF-8');
    $view = trim((string) ($item['view'] ?? ''));
    $alertKey = trim((string) ($item['alert_key'] ?? ''));
    $viewAttribute = $view !== '' && !$asButton
        ? ' data-dashboard-view-link="' . htmlspecialchars($view, ENT_QUOTES, 'UTF-8') . '"'
        : '';
    $attributes = $options['attributes'] ?? [];
    $extraAttributes = [];
    foreach ($attributes as $name => $value) {
        $extraAttributes[] = htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8') . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
    }
    if (!empty($options['hidden'])) {
        $extraAttributes[] = 'hidden';
    }
    if ($alertKey !== '') {
        $extraAttributes[] = 'data-menu-alert-item="' . htmlspecialchars($alertKey, ENT_QUOTES, 'UTF-8') . '"';
    }

    if ($asButton) {
        $buttonView = $view !== '' ? $view : 'overview';
        echo '<button type="button" class="admin-menu-item" data-view-switch="' . htmlspecialchars($buttonView, ENT_QUOTES, 'UTF-8') . '" ' . implode(' ', $extraAttributes) . '>';
    } else {
        echo '<a class="admin-menu-item admin-link-btn" href="' . $href . '"' . $viewAttribute . ($extraAttributes ? ' ' . implode(' ', $extraAttributes) : '') . '>';
    }
    echo '<span class="admin-menu-icon" aria-hidden="true">' . admin_topbar_menu_icon((string) ($item['icon'] ?? 'home')) . '</span>';
    if ($alertKey !== '') {
        echo '<i class="admin-menu-alert-dot" aria-hidden="true"></i>';
    }
    echo '<span><strong>' . $label . '</strong><small>' . $description . '</small></span>';
    echo $asButton ? '</button>' : '</a>';
}

function admin_topbar_menu_icon(string $icon): string
{
    $icons = [
        'home' => '<svg viewBox="0 0 24 24"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
        'calendar' => '<svg viewBox="0 0 24 24"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="M8 14h.01"/><path d="M12 14h.01"/><path d="M16 14h.01"/><path d="M8 18h.01"/><path d="M12 18h.01"/><path d="M16 18h.01"/></svg>',
        'orders' => '<svg viewBox="0 0 24 24"><path d="M13 16H8"/><path d="M14 8H8"/><path d="M16 12H8"/><path d="M4 3a1 1 0 0 1 1-1 1.3 1.3 0 0 1 .7.2l.933.6a1.3 1.3 0 0 0 1.4 0l.934-.6a1.3 1.3 0 0 1 1.4 0l.933.6a1.3 1.3 0 0 0 1.4 0l.933-.6a1.3 1.3 0 0 1 1.4 0l.934.6a1.3 1.3 0 0 0 1.4 0l.933-.6A1.3 1.3 0 0 1 19 2a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1 1.3 1.3 0 0 1-.7-.2l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.934.6a1.3 1.3 0 0 1-1.4 0l-.933-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-1.4 0l-.934-.6a1.3 1.3 0 0 0-1.4 0l-.933.6a1.3 1.3 0 0 1-.7.2 1 1 0 0 1-1-1z"/></svg>',
        'whatsapp' => '<span class="admin-whatsapp-icon" aria-hidden="true"></span>',
        'wallet' => '<img src="https://cdn.jsdelivr.net/npm/lucide-static@0.468.0/icons/wallet.svg" alt="" width="21" height="21" loading="lazy" referrerpolicy="no-referrer">',
        'accounting' => '<svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M7 9.5h.01M17 14.5h.01"/></svg>',
        'inventory-recap' => '<svg viewBox="0 0 24 24"><path d="M16 16h6"/><path d="m19 13 3 3-3 3"/><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><path d="M3.29 7 12 12l8.71-5"/><path d="M12 22V12"/></svg>',
        'purchase-order' => '<svg viewBox="0 0 24 24"><rect width="16" height="18" x="4" y="3" rx="2"/><path d="M9 3v3h6V3"/><path d="M8 11h8M8 15h5"/></svg>',
        'campaigns' => '<svg viewBox="0 0 24 24"><path d="M11 6a13 13 0 0 0 8.4-2.8A1 1 0 0 1 21 4v12a1 1 0 0 1-1.6.8A13 13 0 0 0 11 14H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2z"/><path d="M6 14a12 12 0 0 0 2.4 7.2 2 2 0 0 0 3.2-2.4A8 8 0 0 1 10 14"/><path d="M8 6v8"/></svg>',
        'rocket' => '<svg viewBox="0 0 24 24"><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09"/><path d="M9 12a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.4 22.4 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 .05 5 .05"/></svg>',
        'profit-loss' => '<svg viewBox="0 0 24 24"><path d="M12 16v5"/><path d="M16 14.639V21"/><path d="M20 10.656V21"/><path d="m22 3-8.646 8.646a.5.5 0 0 1-.708 0L9.354 8.354a.5.5 0 0 0-.707 0L2 15"/><path d="M4 18.463V21"/><path d="M8 14.656V21"/></svg>',
        'back-dash' => '<svg viewBox="0 0 24 24"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>',
        'context' => '<svg viewBox="0 0 24 24"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>',
        'website' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/></svg>',
        'blog' => '<svg viewBox="0 0 24 24"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M5 3h9l5 5v13H5z"/><path d="M8 13h8M8 17h6"/></svg>',
        'hard-set' => '<svg viewBox="0 0 24 24"><path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.77.04"/></svg>',
        'affiliate' => '<svg viewBox="0 0 24 24"><path d="M18 18.72a9 9 0 0 0 3-6.72 9 9 0 1 0-18 0 9 9 0 0 0 3 6.72"/><path d="M7 20c1.2-2 2.9-3 5-3s3.8 1 5 3"/><circle cx="12" cy="10" r="3"/></svg>',
        'users' => '<svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'partner' => '<svg viewBox="0 0 24 24"><path d="m11 17 2 2a2.8 2.8 0 0 0 4 0l3-3a2.8 2.8 0 0 0 0-4l-1-1"/><path d="m13 7-2-2a2.8 2.8 0 0 0-4 0L4 8a2.8 2.8 0 0 0 0 4l1 1"/><path d="m8 12 8-8"/><path d="m16 12-8 8"/></svg>',
        'api' => '<svg viewBox="0 0 24 24"><path d="M22 12h-4"/><path d="M6 12H2"/><path d="M12 6V2"/><path d="M12 22v-4"/><circle cx="12" cy="12" r="4"/><path d="m16.24 7.76 2.83-2.83"/><path d="m4.93 19.07 2.83-2.83"/><path d="m16.24 16.24 2.83 2.83"/><path d="M4.93 4.93 7.76 7.76"/></svg>',
        'sku' => '<svg viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path d="M4 11v6c0 1.66 3.58 3 8 3s8-1.34 8-3v-6"/></svg>',
        'settings' => '<svg viewBox="0 0 24 24"><path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 0 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1A2 2 0 0 1 4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.6-1H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.3 7A2 2 0 1 1 7.1 4.2l.1.1a1.7 1.7 0 0 0 1.9.3A1.7 1.7 0 0 0 10 3V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1A2 2 0 1 1 19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.1a2 2 0 0 1 0 4H21a1.7 1.7 0 0 0-1.6 1z"/></svg>',
        'theme' => '<svg viewBox="0 0 24 24"><path d="M12 3a6.5 6.5 0 1 0 9 9 8 8 0 1 1-9-9z"/></svg>',
        'lock' => '<svg viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    ];

    return $icons[$icon] ?? $icons['home'];
}

// Phone tab bar for standalone pages (the dashboard renders its own, which switches views in place).
// Every page that draws the shell's notification drawer gets it, from the same call.
function render_admin_mobile_tabbar(): void
{
    // The four tabs of the phone boards; every other page is in the menu (the button left of the title).
    require_once __DIR__ . '/navigation.php';
    $current = ed_navigation_current();
    $area = (array_column(ed_navigation_map()['pages'], 'area', 'id')[$current] ?? '');
    $tabs = [
        ['overview', '/dashboard/?view=overview', 'Overview', '<path d="M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z"/>', $area === 'overview'],
        ['orders', '/dashboard/?view=orders', 'Orders', '<path d="M6 4h12v16H6zM9 8h6M9 12h6M9 16h4"/>', $area === 'sales' && $current !== 'direct-new'],
        ['new-order', '/whatsapp-orders/', 'New order', '<path d="M12 6v12M6 12h12"/>', $current === 'direct-new'],
        ['money', '/profit-loss/', 'Money', '<path d="M5 7.5h12.5a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6.5A1.5 1.5 0 0 1 5.5 5H16M16 13.25h.01"/>', $area === 'finance'],
    ];
    $open = array_column(ed_navigation_own_map()['pages'], 'href');
    $tabs = array_values(array_filter($tabs, static fn (array $tab): bool => in_array($tab[1], $open, true)));
    if ($tabs === []) return;
    echo '<nav class="admin-mobile-tabbar" aria-label="Main" data-ed-tabs="' . count($tabs) . '">';
    foreach ($tabs as [$key, $href, $label, $icon, $active]) {
        echo '<a class="admin-mobile-tab' . ($active ? ' is-active' : '') . '" href="' . $href . '" data-ed-tab="' . $key . '"' . ($active ? ' aria-current="page"' : '') . '><svg viewBox="0 0 24 24" aria-hidden="true">' . $icon . '</svg><span>' . $label . '</span></a>';
    }
    echo '</nav>';
}

function render_admin_notification_drawer(): void
{
    render_admin_mobile_tabbar();
    echo '<aside class="admin-notification-drawer admin-partner-billing-drawer" data-billing-notification-drawer role="dialog" aria-label="Notifications" aria-hidden="true">';
    echo '<div class="admin-notification-head">';
    echo '<div class="admin-notification-head-main">';
    echo '<button type="button" class="admin-notification-round-btn admin-notification-back" data-billing-notification-back aria-label="Back to notifications" hidden>';
    echo '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
    echo '</button>';
    echo '<span class="admin-notification-store-icon" aria-hidden="true">';
    echo '<svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>';
    echo '</span>';
    echo '<div><h2>Notifications</h2><p class="admin-notification-mode" data-billing-notification-mode>Partner activity requiring attention</p></div>';
    echo '</div>';
    echo '<button type="button" class="admin-orders-icon-btn" data-billing-notification-close aria-label="Close notifications"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    echo '</div>';
    echo '<div class="admin-notification-list admin-partner-billing-list" data-billing-notification-list aria-live="polite"><p class="admin-empty">Loading notifications...</p></div>';
    echo '</aside>';
    echo '<div class="admin-notification-backdrop" data-billing-notification-backdrop hidden></div>';
}

function render_admin_chrome_script(string $prefix = '../'): void
{
    $version = (string) @filemtime(__DIR__ . '/admin-chrome.js');
    $src = $prefix . 'admin-chrome.js?v=' . rawurlencode($version ?: '1');
    echo '<script type="module" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></script>';
    $billingVersion = (string) @filemtime(__DIR__ . '/partner-billing-notifications.js');
    $billingSrc = $prefix . 'partner-billing-notifications.js?v=' . rawurlencode($billingVersion ?: '1');
    echo '<script type="module" src="' . htmlspecialchars($billingSrc, ENT_QUOTES, 'UTF-8') . '"></script>';
}
