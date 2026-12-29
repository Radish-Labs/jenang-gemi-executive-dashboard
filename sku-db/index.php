<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/sku-auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

$hasError = false;
$tierError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $skuAction = (string) ($_POST['sku_action'] ?? '');
    if ($skuAction === 'switch_admin') {
        jg_sku_switch_to_admin_version();
        header('Location: ./');
        exit;
    } elseif ($skuAction === 'unlock_branch_tier') {
        if (jg_sku_unlock_branch_tier((string) ($_POST['branch_key'] ?? ''))) {
            header('Location: ./');
            exit;
        }
        $tierError = true;
    } else {
        $submittedUsername = (string) ($_POST['username'] ?? '');
        $submittedPassword = (string) ($_POST['password'] ?? '');
        if (jg_sku_attempt_login($submittedUsername, $submittedPassword)) {
            header('Location: ./');
            exit;
        }
        $hasError = true;
    }
}

$isAuthenticated = jg_sku_is_authenticated();
$isBranch = jg_sku_is_branch();
$personal = jg_staff_in_use();
$createView = isset($_GET['create']);
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$skuJsVersion = (string) @filemtime(dirname(__DIR__) . '/sku-db.js');
$skuBarcodeJsVersion = (string) @filemtime(dirname(__DIR__) . '/sku-barcode.js');
$pageBuildVersion = 'sku1.00.01';
$icon = static fn (string $path): string => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg>';
$iconDownload = $icon('<path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19.5h14"/>');
$iconPlus = $icon('<path d="M12 5v14M5 12h14"/>');
$iconBack = $icon('<path d="M15 6l-6 6 6 6"/>');
$iconMoon = $icon('<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>');
$iconSearch = $icon('<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>');
$iconBox = $icon('<path d="M4.5 7.5 12 3.8l7.5 3.7v9L12 20.2l-7.5-3.7v-9ZM4.8 7.7l7.2 3.6 7.2-3.6M12 11.3v8.5"/>');
$iconClose = $icon('<path d="M6 6l12 12M18 6 6 18"/>');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo $createView ? 'Create SKU' : 'Jenang Gemi SKU Database'; ?></title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('sku-db'); ?>
    <?php ed4_head([], ['ed4/pages-products.css']); ?>
</head>
<body class="admin-body ed-prod pp-sku<?php echo $isAuthenticated ? ' is-dashboard' : ' is-login'; ?><?php echo $createView ? ' is-create' : ''; ?>">
<div class="admin-build-badge" aria-label="Dashboard build version">
    Build <?php echo htmlspecialchars($pageBuildVersion, ENT_QUOTES); ?>
</div>
<?php if (!$isAuthenticated): ?>
    <main class="admin-login-shell ed-signin">
        <canvas class="ed-signin-field" data-ed-signin-field aria-hidden="true"></canvas>
        <section class="ed-signin-card admin-sku-login-card">
            <div class="ed-signin-intro admin-login-brand">
                <span class="ed-signin-mark" aria-hidden="true"><?php echo $iconBox; ?></span>
                <div>
                    <h1>SKU<br>database</h1>
                    <p>Admin users build and push validated SKUs directly. New mappings have to be approved.</p>
                </div>
                <a class="ed-signin-back" href="/dashboard/"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>Executive Dashboard</a>
            </div>
            <form method="post" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2>Sign in to the SKU database</h2>
                <label class="ed-signin-label" for="sku_username">Username</label>
                <input id="sku_username" autocomplete="username" autocapitalize="none" spellcheck="false" name="username" type="text" maxlength="160" placeholder="Username" required autofocus>
                <label class="ed-signin-label" for="sku_password">Password</label>
                <span class="ed-signin-code<?php echo $hasError ? ' is-invalid' : ''; ?>">
                    <input id="sku_password" autocomplete="current-password" name="password" type="password" maxlength="255" placeholder="Enter password" required<?php echo $hasError ? ' aria-invalid="true" aria-describedby="sku-login-error"' : ''; ?>>
                    <button type="button" class="ed-signin-eye" data-ed-signin-eye aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg></button>
                </span>
                <p class="admin-login-error" id="sku-login-error" role="alert"><?php echo $hasError ? 'Username or password is not valid for SKU access.' : ''; ?></p>
                <button type="submit" class="admin-primary-btn">Access SKU Database</button>
            </form>
        </section>
        <span class="ed-signin-build">Build <?php echo htmlspecialchars($pageBuildVersion, ENT_QUOTES); ?></span>
        <script type="module" src="/ed4/signin.js?v=<?php echo urlencode(ed4_version('ed4/signin.js')); ?>"></script>
    </main>
<?php else: ?>
    <div
        class="admin-app admin-app-suite"
        data-sku-db
        data-sku-role="<?php echo $isBranch ? 'branch' : 'requester'; ?>"
        data-sku-username="<?php echo htmlspecialchars(jg_sku_session_username(), ENT_QUOTES); ?>"
        data-sku-db-endpoint="../api/sku-db/"
    >
        <div class="admin-shell">
            <?php render_admin_sidebar('sku'); ?>

            <div class="admin-shell-main admin-sku-shell-main">
                <header class="admin-topbar admin-sku-topbar">
                    <div class="admin-topbar-left">
                        <?php if ($createView): ?>
                            <a class="pp-back" href="./" aria-label="Back to SKU database" title="Back to SKU database"><?php echo $iconBack; ?></a>
                            <div class="admin-topbar-brand">
                                <a href="./">SKU database</a>
                                <h1>Create SKU</h1>
                            </div>
                        <?php else: ?>
                            <div class="admin-topbar-brand">
                                <h1>SKU database</h1>
                            </div>
                            <div class="admin-sku-tierbar pp-tierbar" aria-label="SKU database access tier">
                                <?php if ($isBranch): ?>
                                    <form method="post" class="admin-sku-tier-form">
                                        <input type="hidden" name="sku_action" value="switch_admin">
                                        <button type="submit" class="admin-sku-tier-button pp-tier is-branch" aria-current="page" title="<?php echo $personal ? 'You can approve here. Tap to rest it.' : 'Branch tier is unlocked. Switch back to Admin.'; ?>"><?php echo $personal ? 'Approving: on' : 'Branch'; ?></button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="admin-sku-tier-button pp-tier" data-branch-tier-open aria-haspopup="dialog" title="<?php echo $personal ? 'Turn on approving' : 'Unlock the Branch tier'; ?>"><?php echo $personal ? 'Approving: off' : 'Admin'; ?></button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <?php if (!$createView): ?>
                            <button type="button" class="ed-frame-btn admin-download-pdf-btn" data-download-approved-live-pdf disabled><?php echo $iconDownload; ?><span>Export PDF</span></button>
                            <a class="ed-frame-btn is-primary" href="./?create=1"><?php echo $iconPlus; ?><span>Create SKU</span></a>
                        <?php endif; ?>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout admin-sku-layout">
                    <div class="pp-sku-catalog" data-sku-catalog-view<?php echo $createView ? ' hidden' : ''; ?>>
                        <section class="ed-kpis pp-kpis" aria-label="Catalog summary">
                            <article class="ed-kpi">
                                <span class="ed-kpi-label">Active SKUs</span>
                                <strong class="ed-kpi-value" data-sku-count>0</strong>
                                <span class="ed-kpi-meta" data-sku-kpi-brands>Loading…</span>
                            </article>
                            <article class="ed-kpi" data-sku-kpi-low-card>
                                <span class="ed-kpi-label"><i class="pp-dot" aria-hidden="true"></i>Below trigger</span>
                                <strong class="ed-kpi-value" data-sku-kpi-low>0</strong>
                                <span class="ed-kpi-meta" data-sku-kpi-low-meta>Stock at or under its trigger</span>
                            </article>
                            <article class="ed-kpi">
                                <span class="ed-kpi-label">Missing shipping size</span>
                                <strong class="ed-kpi-value" data-sku-kpi-ship>0</strong>
                                <span class="ed-kpi-meta">Needed for website checkout</span>
                            </article>
                            <article class="ed-kpi">
                                <span class="ed-kpi-label">Stock value</span>
                                <strong class="ed-kpi-value" data-sku-kpi-value>Rp0</strong>
                                <span class="ed-kpi-meta">At current COGS</span>
                            </article>
                        </section>

                        <section class="pp-card pp-table-card admin-sku-table-shell" aria-label="SKU database">
                            <div class="pp-card-head">
                                <div class="pp-seg" role="tablist" aria-label="SKU database sections">
                                    <button type="button" role="tab" id="sku-tab-catalog" aria-controls="sku-panel-catalog" aria-selected="true" data-sku-tab="catalog">Catalog <span class="pp-count" data-sku-tab-count="catalog">0</span></button>
                                    <button type="button" role="tab" id="sku-tab-requests" aria-controls="sku-panel-requests" aria-selected="false" tabindex="-1" data-sku-tab="requests"><?php echo $isBranch ? 'Approvals' : '<span><span class="pp-tab-long">Mapping r</span><span class="pp-tab-short">R</span>equests</span>'; ?> <span class="pp-count" data-sku-tab-count="requests">0</span></button>
                                    <button type="button" role="tab" id="sku-tab-mappings" aria-controls="sku-panel-mappings" aria-selected="false" tabindex="-1" data-sku-tab="mappings">Mappings <span class="pp-count" data-sku-tab-count="mappings">0</span></button>
                                    <button type="button" role="tab" id="sku-tab-hidden" aria-controls="sku-panel-hidden" aria-selected="false" tabindex="-1" data-sku-tab="hidden">Hidden <span class="pp-count" data-sku-tab-count="hidden">0</span></button>
                                </div>
                                <div class="pp-toolbar admin-sku-filter-strip" data-sku-catalog-tools>
                                    <label class="pp-search">
                                        <?php echo $iconSearch; ?>
                                        <input type="search" data-sku-search placeholder="SKU, tag, brand, product" aria-label="Search SKUs by SKU, tag, brand or product">
                                    </label>
                                    <label class="pp-filter"><span>Brand</span><select class="admin-select" data-filter-brand aria-label="Brand"></select></label>
                                    <label class="pp-filter"><span>Product</span><select class="admin-select" data-filter-product aria-label="Product"></select></label>
                                    <label class="pp-filter"><span>Flavour</span><select class="admin-select" data-filter-flavor aria-label="Flavour"></select></label>
                                    <label class="pp-filter"><span>Unit</span><select class="admin-select" data-filter-unit aria-label="Unit"></select></label>
                                </div>
                            </div>

                            <div class="pp-tabpanel" id="sku-panel-catalog" role="tabpanel" aria-labelledby="sku-tab-catalog" data-sku-panel="catalog">
                                <div class="admin-table-wrap admin-sku-table-wrap pp-table-wrap">
                                    <table class="admin-table admin-sku-data-table pp-table">
                                        <thead>
                                        <tr>
                                            <th scope="col">SKU</th>
                                            <th scope="col">Tag</th>
                                            <th scope="col">Brand</th>
                                            <th scope="col">Product</th>
                                            <th scope="col">Flavour</th>
                                            <th scope="col">Volume</th>
                                            <th scope="col" class="is-num">Astra</th>
                                            <th scope="col">Shipping</th>
                                            <th scope="col" class="is-num">Stock</th>
                                            <th scope="col" class="is-num">Trigger</th>
                                            <th scope="col" class="is-num">COGS</th>
                                            <th scope="col" class="is-num">Sale</th>
                                            <th scope="col"><span class="ed-sr">Actions</span></th>
                                        </tr>
                                        </thead>
                                        <tbody data-sku-table-body>
                                        <tr><td colspan="13" class="pp-table-empty"><span class="ed-spin" aria-hidden="true"></span> Loading SKUs…</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="pp-card-foot">
                                    <span><span data-sku-visible-count>0</span> of <span data-sku-total-count>0</span> SKUs</span>
                                    <span class="pp-grow"></span>
                                    <span class="pp-pager" data-sku-pager hidden>
                                        <button type="button" class="pp-page-btn" data-sku-page-prev aria-label="Previous page" disabled><?php echo $icon('<path d="M15 6l-6 6 6 6"/>'); ?></button>
                                        <span data-sku-page-text>1 / 1</span>
                                        <button type="button" class="pp-page-btn" data-sku-page-next aria-label="Next page"><?php echo $icon('<path d="m9 6 6 6-6 6"/>'); ?></button>
                                    </span>
                                </div>
                            </div>

                            <div class="pp-tabpanel" id="sku-panel-requests" role="tabpanel" aria-labelledby="sku-tab-requests" data-sku-panel="requests" hidden>
                                <div class="admin-request-stack pp-requests" data-request-list>
                                    <p class="admin-empty"><?php echo $isBranch ? 'No requests yet.' : 'You have not submitted any mapping requests yet.'; ?></p>
                                </div>
                                <p class="admin-form-error pp-panel-error" data-request-error hidden></p>
                            </div>

                            <div class="pp-tabpanel" id="sku-panel-hidden" role="tabpanel" aria-labelledby="sku-tab-hidden" data-sku-panel="hidden" hidden>
                                <p class="pp-panel-note admin-muted-copy">Hidden SKUs are out of the catalog and every order or purchase picker, but their orders, purchases, stock and COGS history are kept.<?php echo $isBranch ? ' Restore one to bring it back exactly as it was.' : ''; ?></p>
                                <div class="admin-request-stack pp-requests" data-hidden-sku-list>
                                    <p class="admin-empty">No hidden SKUs.</p>
                                </div>
                                <p class="admin-form-error pp-panel-error" data-hidden-sku-error hidden></p>
                            </div>

                            <div class="pp-tabpanel" id="sku-panel-mappings" role="tabpanel" aria-labelledby="sku-tab-mappings" data-sku-panel="mappings" hidden>
                                <p class="pp-panel-note admin-muted-copy"><?php echo $isBranch ? 'Add a mapping and it is ready in the SKU builder straight away. Flavours and products can be removed while no SKU uses them.' : 'Request any missing mapping here. Branch approval is required before it becomes available in the SKU builder.'; ?></p>
                                <div class="pp-map-grid admin-sku-master-create-grid">
                                    <section class="pp-map">
                                        <form class="admin-sku-mini-form pp-map-form" data-add-brand-form>
                                            <label class="pp-map-label" for="sku-map-brand">New brand</label>
                                            <div class="pp-map-row">
                                                <input id="sku-map-brand" type="text" name="name" maxlength="120" placeholder="Brand name" required>
                                                <button type="submit" class="admin-sku-add-btn"><?php echo $isBranch ? 'Add' : 'Request'; ?></button>
                                            </div>
                                        </form>
                                        <div data-brand-list class="pp-chips admin-sku-token-list" aria-label="Brands"></div>
                                    </section>
                                    <section class="pp-map">
                                        <form class="admin-sku-mini-form pp-map-form" data-add-unit-form>
                                            <label class="pp-map-label" for="sku-map-unit">New unit</label>
                                            <div class="pp-map-row">
                                                <input id="sku-map-unit" type="text" name="name" maxlength="120" placeholder="Like sachet or ml" required>
                                                <button type="submit" class="admin-sku-add-btn"><?php echo $isBranch ? 'Add' : 'Request'; ?></button>
                                            </div>
                                        </form>
                                        <div data-unit-list class="pp-chips admin-sku-token-list" aria-label="Units"></div>
                                    </section>
                                    <section class="pp-map">
                                        <form class="admin-sku-mini-form pp-map-form" data-add-flavor-form>
                                            <span class="pp-map-label">Brand and flavour</span>
                                            <div class="pp-map-row">
                                                <select class="admin-select" name="brand_id" data-brand-select required aria-label="Brand for the new flavour"></select>
                                                <input type="text" name="name" maxlength="120" placeholder="Flavour, like Pandan" required aria-label="New flavour">
                                                <button type="submit" class="admin-sku-add-btn"><?php echo $isBranch ? 'Add' : 'Request'; ?></button>
                                            </div>
                                        </form>
                                        <div data-flavor-list class="pp-chip-groups admin-sku-master-stack" aria-label="Flavours by brand"></div>
                                    </section>
                                    <section class="pp-map">
                                        <form class="admin-sku-mini-form pp-map-form" data-add-product-form>
                                            <span class="pp-map-label">Brand and product</span>
                                            <div class="pp-map-row">
                                                <select class="admin-select" name="brand_id" data-brand-select required aria-label="Brand for the new product"></select>
                                                <input type="text" name="name" maxlength="120" placeholder="Product, like Bubur" required aria-label="New product">
                                                <button type="submit" class="admin-sku-add-btn"><?php echo $isBranch ? 'Add' : 'Request'; ?></button>
                                            </div>
                                        </form>
                                        <div data-product-list class="pp-chip-groups admin-sku-master-stack" aria-label="Products by brand"></div>
                                    </section>
                                </div>
                                <p class="admin-form-error pp-panel-error" data-master-form-error hidden></p>
                            </div>
                        </section>
                    </div>

                    <div class="pp-create admin-sku-workbench" data-sku-create-view aria-label="Create a SKU"<?php echo $createView ? '' : ' hidden'; ?>>
                        <div class="pp-create-main">
                            <form class="pp-card pp-form-card admin-sku-builder" id="sku-setup-form" data-setup-form>
                                <div class="pp-form-head">
                                    <h2>What is it?</h2>
                                    <p>The SKU number is built from these choices</p>
                                </div>
                                <div class="pp-fields is-2">
                                    <label class="pp-field"><span>Brand</span><select class="admin-select" name="brand_id" data-sku-brand-select required></select></label>
                                    <label class="pp-field"><span>Product</span><select class="admin-select" name="product_id" data-product-select required></select></label>
                                    <label class="pp-field"><span>Flavour</span><select class="admin-select" name="flavor_id" data-flavor-select required></select></label>
                                    <label class="pp-field"><span>Unit</span><select class="admin-select" name="unit_id" data-unit-select required></select></label>
                                    <label class="pp-field"><span>Volume</span><input type="text" name="volume" inputmode="decimal" placeholder="500" required class="is-mono"><small>Whole or one decimal, like 15 or 15.2</small></label>
                                    <label class="pp-field"><span>ASTRA</span><input type="number" name="astra" min="0.01" step="0.01" placeholder="15" required class="is-mono"><small>The base stock unit this size draws from</small></label>
                                    <label class="pp-field is-wide admin-sku-builder-tag"><span>Tag</span><input type="text" name="tag" maxlength="50" placeholder="SYRUP_MATCHA_500" required class="is-mono"><small>Shown on pick lists and labels</small></label>
                                </div>
                                <p class="admin-form-error" data-setup-error hidden></p>
                            </form>

                            <form class="pp-card pp-form-card admin-sku-apply-band" id="sku-apply-form" data-apply-form data-apply-panel>
                                <div class="pp-form-head">
                                    <h2>Stock and money</h2>
                                </div>
                                <div class="pp-fields is-4">
                                    <label class="pp-field"><span>COGS</span><span class="pp-affix"><b>Rp</b><input type="text" name="cogs" inputmode="decimal" autocomplete="off" placeholder="0" class="is-mono" data-rupiah-input></span></label>
                                    <label class="pp-field"><span>Sale price</span><span class="pp-affix"><b>Rp</b><input type="text" name="sale_price" inputmode="decimal" autocomplete="off" placeholder="0" class="is-mono" data-rupiah-input></span></label>
                                    <label class="pp-field"><span>Stock trigger</span><input type="number" name="stock_trigger" min="0" step="1" placeholder="20" required class="is-mono"><small>Warn when stock falls below</small></label>
                                    <label class="pp-field"><span>Starting stock</span><input type="number" name="starting_stock" min="0" step="1" placeholder="100" required class="is-mono"></label>
                                </div>
                                <p class="admin-form-error" data-apply-error hidden></p>
                            </form>

                            <section class="pp-card pp-form-card" aria-labelledby="sku-shipping-title">
                                <div class="pp-form-head">
                                    <h2 id="sku-shipping-title">Shipping size</h2>
                                    <p>Used for courier rates on the websites</p>
                                </div>
                                <div class="pp-fields is-4">
                                    <label class="pp-field"><span>Length</span><span class="pp-affix"><b>cm</b><input form="sku-setup-form" type="number" name="package_length_cm" min="0.01" step="0.01" placeholder="24"></span></label>
                                    <label class="pp-field"><span>Width</span><span class="pp-affix"><b>cm</b><input form="sku-setup-form" type="number" name="package_width_cm" min="0.01" step="0.01" placeholder="16"></span></label>
                                    <label class="pp-field"><span>Height</span><span class="pp-affix"><b>cm</b><input form="sku-setup-form" type="number" name="package_height_cm" min="0.01" step="0.01" placeholder="8"></span></label>
                                    <label class="pp-field"><span>Weight</span><span class="pp-affix"><b>g</b><input form="sku-setup-form" type="number" name="astra_weight_grams" min="1" step="1" placeholder="Inherit" title="Packed weight of the base SKU; sizes on the same ASTRA inherit it"></span></label>
                                </div>
                            </section>
                        </div>

                        <aside class="pp-card pp-create-summary" aria-label="New SKU summary">
                            <h2>New SKU</h2>
                            <div class="pp-barcode admin-sku-preview-surface">
                                <div class="pp-barcode-art" data-sku-create-barcode aria-hidden="true"></div>
                                <strong class="pp-barcode-code" data-sku-preview>------------</strong>
                            </div>
                            <dl class="pp-summary-list">
                                <dt>Tag</dt><dd class="is-mono" data-sku-create-tag>—</dd>
                                <dt>Name</dt><dd data-sku-create-name>—</dd>
                                <dt>Margin</dt><dd data-sku-create-margin>—</dd>
                            </dl>
                            <div class="pp-create-actions">
                                <a class="admin-ghost-btn" href="./">Cancel</a>
                                <button type="submit" form="sku-apply-form" class="admin-primary-btn" data-sku-create-submit>Create SKU</button>
                            </div>
                        </aside>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <?php if (!$isBranch): ?>
        <div class="admin-modal-shell" data-branch-tier-modal<?php echo $tierError ? '' : ' hidden'; ?>>
            <div class="admin-modal-backdrop" data-close-branch-tier-modal></div>
            <div class="admin-modal-card pp-dialog is-narrow" role="dialog" aria-modal="true" aria-labelledby="sku-tier-title">
                <div class="admin-modal-head">
                    <div>
                        <h3 id="sku-tier-title"><?php echo $personal ? 'Turn on approving' : 'Unlock Branch tier'; ?></h3>
                        <p>For approving mappings, hiding or restoring SKUs and changing locked fields.<?php echo $personal && !jg_sku_own_step('products-approve') ? ' With the password of a Master it stays on for 12 hours.' : ''; ?></p>
                    </div>
                    <span class="pp-tier-switch" aria-hidden="true"><span><?php echo $personal ? 'Off' : 'Admin'; ?></span><span class="is-on"><?php echo $personal ? 'On' : 'Branch'; ?></span></span>
                </div>
                <form method="post" class="admin-sku-form-grid pp-form-grid" autocomplete="on">
                    <input type="hidden" name="username" value="<?php echo htmlspecialchars(jg_sku_branch_username(), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="sku_action" value="unlock_branch_tier">
                    <?php echo jg_staff_password_owner(jg_sku_own_step('products-approve')); ?>
                    <label class="admin-sku-full-span">
                        <span><?php echo jg_sku_password_label('products-approve'); ?></span>
                        <input name="branch_key" maxlength="255" <?php echo jg_staff_password_kind(jg_sku_own_step('products-approve')); ?> placeholder="<?php echo jg_sku_password_label('products-approve'); ?>" required data-branch-tier-key<?php echo $tierError ? ' aria-invalid="true"' : ''; ?>>
                    </label>
                    <p class="admin-form-error admin-sku-full-span" data-branch-tier-error<?php echo $tierError ? '' : ' hidden'; ?>><?php echo jg_sku_password_problem('products-approve'); ?></p>
                    <div class="admin-sku-actions">
                        <button type="submit" class="admin-primary-btn">Unlock</button>
                        <button type="button" class="admin-ghost-btn" data-close-branch-tier-modal>Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="admin-modal-shell" data-barcode-modal hidden>
        <div class="admin-modal-backdrop" data-close-barcode-modal></div>
        <div class="admin-modal-card admin-barcode-modal-card pp-dialog is-narrow" role="dialog" aria-modal="true" aria-labelledby="sku-barcode-title">
            <div class="admin-modal-head admin-barcode-modal-head">
                <div>
                    <h3 id="sku-barcode-title" data-barcode-modal-title>Barcode</h3>
                    <p data-barcode-modal-summary>Select a live SKU to preview its barcode.</p>
                </div>
            </div>
            <div class="pp-barcode-preview" data-barcode-preview aria-live="polite"></div>
            <div class="pp-dialog-field">
                <span class="pp-label" id="sku-barcode-shape">Shape</span>
                <div class="admin-barcode-style-grid pp-seg is-fill" role="radiogroup" aria-labelledby="sku-barcode-shape" data-barcode-style-list></div>
            </div>
            <div class="admin-sku-actions admin-barcode-modal-actions">
                <button type="button" class="admin-primary-btn admin-barcode-download-button" data-download-selected-barcode>
                    <span>Download SVG</span>
                </button>
                <button type="button" class="admin-ghost-btn" data-close-barcode-modal>Close</button>
            </div>
        </div>
    </div>

    <div class="admin-modal-shell" data-cogs-modal hidden>
        <div class="admin-modal-backdrop" data-close-cogs-modal></div>
        <div class="admin-modal-card admin-cogs-editor pp-dialog is-wide" role="dialog" aria-modal="true" aria-labelledby="cogs-editor-title">
            <div class="admin-cogs-editor-head admin-modal-head">
                <div>
                    <h3 id="cogs-editor-title">Set COGS</h3>
                    <p>Choose the cost, timing, and exact SKUs this update should cover.</p>
                </div>
                <button type="button" class="admin-cogs-close ed-icon-btn" data-close-cogs-modal aria-label="Close COGS editor"><?php echo $iconClose; ?></button>
            </div>
            <form class="admin-cogs-editor-form" data-cogs-form>
                <input type="hidden" name="sku">
                <input type="hidden" name="old_price">

                <div class="admin-cogs-context pp-facts" aria-label="Selected SKU group">
                    <div><span>Source SKU</span><strong data-cogs-source-sku>—</strong></div>
                    <div><span>Product family</span><strong data-cogs-product>—</strong></div>
                    <div><span>Volume</span><strong data-cogs-volume>—</strong></div>
                </div>

                <div class="admin-cogs-workspace">
                    <div class="admin-cogs-main-column">
                        <section class="admin-cogs-step-card">
                            <div class="admin-cogs-step-head">
                                <span class="admin-cogs-step-number">1</span>
                                <div><strong>Set the new unit cost</strong><small>For this selling size; linked ASTRA sizes scale automatically</small></div>
                            </div>
                            <div class="admin-cogs-price-flow">
                                <div class="admin-cogs-current-price">
                                    <span>Current COGS</span>
                                    <strong data-cogs-current-price>Rp0</strong>
                                </div>
                                <span class="admin-cogs-price-arrow" aria-hidden="true">→</span>
                                <label class="admin-cogs-new-price">
                                    <span>New COGS</span>
                                    <span class="admin-cogs-money-input pp-affix"><b>Rp</b><input type="number" name="new_price" min="0" step="0.01" inputmode="decimal" required></span>
                                </label>
                                <span class="admin-cogs-delta" data-cogs-delta>No change</span>
                            </div>
                        </section>

                        <section class="admin-cogs-step-card admin-cogs-batch-panel">
                            <div class="admin-cogs-step-head admin-cogs-batch-head">
                                <span class="admin-cogs-step-number">2</span>
                                <div><strong>Choose matching variants</strong><small data-cogs-batch-count>0 SKUs selected</small></div>
                                <div class="admin-cogs-batch-tools">
                                    <button type="button" class="ed-btn is-small is-quiet" data-cogs-select-all>Select all</button>
                                    <button type="button" class="ed-btn is-small is-quiet" data-cogs-clear-all>Clear</button>
                                </div>
                            </div>
                            <div class="admin-cogs-batch-header" aria-hidden="true">
                                <span></span><span>SKU</span><span>Item</span><span>Current</span>
                            </div>
                            <div class="admin-cogs-batch-list" data-cogs-batch-list></div>
                            <p class="admin-cogs-linked-note">Every selected variant also updates its linked sizes using Volume ÷ ASTRA.</p>
                        </section>
                    </div>

                    <aside class="admin-cogs-side-column">
                        <section class="admin-cogs-step-card admin-cogs-timing-card">
                            <div class="admin-cogs-step-head">
                                <span class="admin-cogs-step-number">3</span>
                                <div><strong>Choose when it applies</strong><small>Calendar-quarter controls</small></div>
                            </div>
                            <fieldset class="admin-cogs-mode-panel pp-options">
                                <legend class="admin-sr-only">COGS effective period</legend>
                                <label class="admin-cogs-mode-option pp-option">
                                    <input type="radio" name="change_mode" value="quarterly" checked>
                                    <span><strong>Next quarter</strong><small data-cogs-quarter-copy>Begins at the next quarter boundary.</small></span>
                                </label>
                                <?php if ($isBranch): ?>
                                    <label class="admin-cogs-mode-option admin-cogs-mode-option-danger pp-option is-danger">
                                        <input type="radio" name="change_mode" value="retroactive">
                                        <span><strong>Fully retroactive</strong><small>Needs approval. Recalculates from the beginning.</small></span>
                                    </label>
                                <?php endif; ?>
                            </fieldset>
                        </section>

                        <section class="admin-cogs-review" aria-live="polite">
                            <div class="admin-cogs-review-head"><span>Review change</span><strong data-cogs-review-mode>Next quarter</strong></div>
                            <dl>
                                <div><dt>New COGS</dt><dd data-cogs-review-price>Rp0</dd></div>
                                <div><dt>ASTRA base cost</dt><dd data-cogs-review-base>Rp0</dd></div>
                                <div><dt>Affected SKUs</dt><dd data-cogs-review-selection>0 selected</dd></div>
                                <div><dt>Effective</dt><dd data-cogs-review-effective>—</dd></div>
                            </dl>
                            <p class="admin-cogs-impact" data-cogs-impact></p>
                            <?php if ($isBranch): ?>
                                <label class="admin-cogs-retro-confirm" data-cogs-retro-confirm-wrap hidden>
                                    <input type="checkbox" data-cogs-retro-confirm>
                                    <span>I understand this rewrites historical COGS for every selected SKU.</span>
                                </label>
                            <?php endif; ?>
                        </section>
                    </aside>
                </div>

                <div class="admin-cogs-footer">
                    <p class="admin-form-error" data-cogs-error hidden></p>
                    <div class="admin-cogs-footer-actions">
                        <button type="button" class="admin-ghost-btn" data-close-cogs-modal>Cancel</button>
                        <button type="submit" class="admin-primary-btn" data-cogs-submit>Schedule for next quarter</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="admin-modal-shell" data-sale-price-modal hidden>
        <div class="admin-modal-backdrop" data-close-sale-price-modal></div>
        <div class="admin-modal-card pp-dialog is-narrow" role="dialog" aria-modal="true" aria-labelledby="sku-sale-title">
            <div class="admin-modal-head">
                <div>
                    <h3 id="sku-sale-title" data-sale-price-title>Change sale price</h3>
                    <p>The website and direct orders use this price.</p>
                </div>
            </div>
            <form class="admin-sku-form-grid pp-form-grid" data-sale-price-form>
                <input type="hidden" name="sku">
                <label class="pp-fact">
                    <span>SKU</span>
                    <input type="text" name="sku_display" readonly>
                </label>
                <label>
                    <span>Sale price</span>
                    <span class="pp-affix"><b>Rp</b><input type="number" name="sale_price" min="0" step="0.01" required></span>
                </label>
                <div class="admin-sku-actions">
                    <button type="submit" class="admin-primary-btn">Save sale price</button>
                    <button type="button" class="admin-ghost-btn" data-close-sale-price-modal>Cancel</button>
                </div>
            </form>
            <p class="admin-form-error" data-sale-price-error hidden></p>
        </div>
    </div>

    <div class="admin-modal-shell" data-product-name-modal hidden>
        <div class="admin-modal-backdrop" data-close-product-name-modal></div>
        <div class="admin-modal-card pp-dialog" role="dialog" aria-modal="true" aria-labelledby="sku-name-title">
            <div class="admin-modal-head">
                <div>
                    <h3 id="sku-name-title">Product name</h3>
                    <p>A readable name for lists, labels and receipts. The SKU itself does not change.</p>
                </div>
            </div>
            <form class="admin-sku-form-grid pp-form-grid is-3" data-product-name-form>
                <input type="hidden" name="sku">
                <label class="pp-fact">
                    <span>Brand</span>
                    <input type="text" name="brand_display" readonly>
                </label>
                <label class="pp-fact">
                    <span>Flavour</span>
                    <input type="text" name="flavor_display" readonly>
                </label>
                <label class="pp-fact">
                    <span>Product</span>
                    <input type="text" name="base_product_name" readonly>
                </label>
                <label class="admin-sku-full-span">
                    <span>Product name</span>
                    <input type="text" name="product_name" maxlength="160" placeholder="Type readable product name" required>
                </label>
                <div class="admin-sku-actions">
                    <button type="submit" class="admin-primary-btn">Save product name</button>
                    <button type="button" class="admin-ghost-btn" data-close-product-name-modal>Cancel</button>
                </div>
            </form>
            <p class="admin-form-error" data-product-name-error hidden></p>
        </div>
    </div>

    <?php if ($isBranch): ?>
        <div class="admin-modal-shell" data-astra-modal hidden>
            <div class="admin-modal-backdrop" data-close-astra-modal></div>
            <div class="admin-modal-card pp-dialog is-narrow" role="dialog" aria-modal="true" aria-labelledby="sku-astra-title">
                <div class="admin-modal-head">
                    <div>
                        <h3 id="sku-astra-title">ASTRA</h3>
                        <p>The base stock unit this SKU draws from.</p>
                    </div>
                </div>
                <form class="admin-sku-form-grid pp-form-grid" data-astra-form>
                    <input type="hidden" name="sku">
                    <label class="pp-fact">
                        <span>SKU</span>
                        <input type="text" name="sku_display" readonly>
                    </label>
                    <label class="pp-fact">
                        <span>Volume</span>
                        <input type="text" name="volume_display" readonly>
                    </label>
                    <label class="admin-sku-full-span">
                        <span>ASTRA</span>
                        <input type="number" name="astra" min="0.01" step="0.01" required>
                    </label>
                    <div class="admin-sku-actions">
                        <button type="submit" class="admin-primary-btn">Save ASTRA</button>
                        <button type="button" class="admin-ghost-btn" data-close-astra-modal>Cancel</button>
                    </div>
                </form>
                <p class="admin-form-error" data-astra-error hidden></p>
            </div>
        </div>
    <?php endif; ?>

    <div class="admin-modal-shell" data-shipping-modal hidden>
            <div class="admin-modal-backdrop" data-close-shipping-modal></div>
            <div class="admin-modal-card pp-dialog" role="dialog" aria-modal="true" aria-labelledby="sku-shipping-dialog-title">
                <div class="admin-modal-head">
                    <div>
                        <h3 id="sku-shipping-dialog-title" data-shipping-title>Shipping profile</h3>
                        <p data-shipping-sub>Weight is shared with SKUs on the same ASTRA</p>
                    </div>
                </div>
                <form class="admin-sku-form-grid pp-form-grid is-3" data-shipping-form>
                    <input type="hidden" name="sku">
                    <div class="pp-facts admin-sku-full-span" hidden>
                        <label class="pp-fact">
                            <span>SKU</span>
                            <input type="text" name="sku_display" readonly>
                        </label>
                        <label class="pp-fact">
                            <span>Base SKU</span>
                            <input type="text" name="base_sku_display" readonly>
                        </label>
                        <label class="pp-fact">
                            <span>SKU volume</span>
                            <input type="text" name="volume_display" readonly>
                        </label>
                        <label class="pp-fact">
                            <span>ASTRA</span>
                            <input type="text" name="astra_display" readonly>
                        </label>
                    </div>
                    <label class="admin-sku-full-span">
                        <span>Packed weight of the base SKU</span>
                        <span class="pp-affix is-suffix"><b>g</b><input type="number" name="astra_weight_grams" min="1" step="1" required></span>
                    </label>
                    <label class="admin-sku-full-span pp-fact is-inline">
                        <span>This SKU weighs</span>
                        <input type="text" name="unit_weight_display" readonly>
                    </label>
                    <label>
                        <span>Length</span>
                        <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_length_cm" min="0.01" step="0.01"></span>
                    </label>
                    <label>
                        <span>Width</span>
                        <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_width_cm" min="0.01" step="0.01"></span>
                    </label>
                    <label>
                        <span>Height</span>
                        <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_height_cm" min="0.01" step="0.01"></span>
                    </label>
                    <div class="admin-sku-actions">
                        <button type="submit" class="admin-primary-btn">Save shipping</button>
                        <button type="button" class="admin-ghost-btn" data-close-shipping-modal>Cancel</button>
                    </div>
                </form>
                <p class="admin-form-error" data-shipping-error hidden></p>
            </div>
    </div>

    <div class="admin-modal-shell" data-inventory-modal hidden>
        <div class="admin-modal-backdrop" data-close-inventory-modal></div>
        <div class="admin-modal-card pp-dialog" role="dialog" aria-modal="true" aria-labelledby="sku-inventory-title">
            <div class="admin-modal-head">
                <div>
                    <h3 id="sku-inventory-title" data-inventory-title>Inventory</h3>
                    <p data-inventory-sub>Change real inventory stock.</p>
                </div>
            </div>
            <form class="admin-sku-form-grid pp-form-grid" data-inventory-form>
                <input type="hidden" name="sku">
                <div class="pp-facts admin-sku-full-span" hidden>
                    <label class="pp-fact">
                        <span>SKU</span>
                        <input type="text" name="sku_display" readonly>
                    </label>
                    <label class="pp-fact">
                        <span>Base stock SKU</span>
                        <input type="text" name="base_stock_sku_display" readonly>
                    </label>
                    <label class="pp-fact">
                        <span>Sellable now</span>
                        <input type="number" name="current_stock_display" min="0" step="1" readonly>
                    </label>
                    <label class="pp-fact">
                        <span>Base stock units</span>
                        <input type="number" name="base_stock_display" min="0" step="1" readonly>
                    </label>
                </div>
                <div class="admin-sku-full-span pp-seg is-fill" role="radiogroup" aria-label="Change type" data-inventory-modes>
                    <button type="button" role="radio" aria-checked="false" data-inventory-mode="set_total">Set</button>
                    <button type="button" role="radio" aria-checked="true" data-inventory-mode="add_stock">Add</button>
                    <button type="button" role="radio" aria-checked="false" data-inventory-mode="subtract_stock">Subtract</button>
                </div>
                <label class="ed-sr">
                    <span>Change type</span>
                    <select class="admin-select" name="inventory_action" data-inventory-action required tabindex="-1">
                        <option value="set_total">Set base stock</option>
                        <option value="add_stock">Add base stock</option>
                        <option value="subtract_stock">Subtract base stock</option>
                    </select>
                </label>
                <label class="pp-inventory-qty">
                    <span>New base stock</span>
                    <input type="number" name="new_stock" min="0" step="1" required>
                </label>
                <label class="pp-inventory-qty" data-inventory-add-wrap hidden>
                    <span>Units to add</span>
                    <input type="number" name="quantity_to_add" min="1" step="1">
                </label>
                <label class="pp-inventory-qty" data-inventory-subtract-wrap hidden>
                    <span>Units to subtract</span>
                    <input type="number" name="quantity_to_subtract" min="1" step="1">
                </label>
                <label data-inventory-po-wrap hidden>
                    <span>PO number</span>
                    <input type="text" name="po_number" maxlength="80" placeholder="e.g. P01411" class="is-mono">
                </label>
                <p class="pp-after admin-sku-full-span" data-inventory-after-line><span>After saving</span><b data-inventory-after>—</b></p>
                <div class="admin-sku-actions">
                    <button type="submit" class="admin-primary-btn">Save inventory change</button>
                    <button type="button" class="admin-ghost-btn" data-close-inventory-modal>Cancel</button>
                </div>
            </form>
            <p class="admin-form-error" data-inventory-error hidden></p>
        </div>
    </div>

    <?php if ($isBranch): ?>
        <div class="admin-modal-shell" data-delete-modal hidden>
            <div class="admin-modal-backdrop" data-close-delete-modal></div>
            <div class="admin-modal-card admin-delete-modal-card pp-dialog is-narrow" role="alertdialog" aria-modal="true" aria-labelledby="sku-delete-title" aria-describedby="sku-delete-summary">
                <div class="admin-modal-head">
                    <div>
                        <h3 id="sku-delete-title" data-delete-title>Confirm removal</h3>
                        <p id="sku-delete-summary" data-delete-summary>Waiting for selection</p>
                    </div>
                </div>
                <form class="admin-sku-form-grid admin-delete-form-grid pp-form-grid" data-delete-form>
                    <input type="hidden" name="username" value="<?php echo htmlspecialchars(jg_sku_branch_username(), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo jg_staff_password_owner(jg_sku_own_step('products-approve')); ?>
                    <label class="admin-sku-full-span">
                        <span><?php echo jg_sku_password_label('products-approve'); ?></span>
                        <input name="password" maxlength="255" placeholder="Enter password" <?php echo jg_staff_password_kind(jg_sku_own_step('products-approve')); ?> required>
                    </label>
                    <div class="admin-sku-actions">
                        <button type="submit" class="admin-danger-btn" data-delete-submit>Delete</button>
                        <button type="button" class="admin-ghost-btn" data-close-delete-modal>Cancel</button>
                    </div>
                </form>
                <p class="admin-form-error" data-delete-error hidden></p>
            </div>
        </div>

        <div class="admin-modal-shell" data-approval-modal hidden>
            <div class="admin-modal-backdrop" data-close-approval-modal></div>
            <div class="admin-modal-card pp-dialog" role="dialog" aria-modal="true" aria-labelledby="sku-approve-title">
                <div class="admin-modal-head">
                    <div>
                        <h3 id="sku-approve-title" data-approval-summary>Approve request</h3>
                        <p data-approval-requester>Requester</p>
                    </div>
                </div>
                <form class="admin-sku-form-grid pp-form-grid" data-approval-form>
                    <input type="hidden" name="request_id">
                    <label>
                        <span>TAG</span>
                        <input type="text" name="tag" maxlength="50" placeholder="ZERO_MATCHA_500" required class="is-mono">
                    </label>
                    <label>
                        <span>Starting stock</span>
                        <input type="number" name="starting_stock" min="0" step="1" required>
                    </label>
                    <label>
                        <span>Starting stock trigger</span>
                        <input type="number" name="stock_trigger" min="0" step="1" required>
                    </label>
                    <label>
                        <span>ASTRA</span>
                        <input type="number" name="astra" min="0.01" step="0.01" required>
                    </label>
                    <label class="admin-sku-full-span">
                        <span>Packed weight</span>
                        <span class="pp-affix is-suffix"><b>g</b><input type="number" name="astra_weight_grams" min="1" step="1" required></span>
                    </label>
                    <div class="admin-sku-full-span pp-form-grid is-3 pp-subgrid">
                        <label>
                            <span>Length · optional</span>
                            <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_length_cm" min="0.01" step="0.01"></span>
                        </label>
                        <label>
                            <span>Width · optional</span>
                            <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_width_cm" min="0.01" step="0.01"></span>
                        </label>
                        <label>
                            <span>Height · optional</span>
                            <span class="pp-affix is-suffix"><b>cm</b><input type="number" name="package_height_cm" min="0.01" step="0.01"></span>
                        </label>
                    </div>
                    <label>
                        <span>Opening COGS · optional</span>
                        <span class="pp-affix"><b>Rp</b><input type="number" name="cogs" min="0" step="0.01" placeholder="Add later"></span>
                    </label>
                    <label>
                        <span>Sale price · optional</span>
                        <span class="pp-affix"><b>Rp</b><input type="number" name="sale_price" min="0" step="0.01" placeholder="Add later"></span>
                    </label>
                    <label class="admin-sku-full-span">
                        <span>Decision note</span>
                        <input type="text" name="decision_notes" maxlength="500" placeholder="Visible to the requester">
                    </label>
                    <div class="admin-sku-actions">
                        <button type="submit" class="admin-primary-btn">Approve and create SKU</button>
                        <button type="button" class="admin-ghost-btn" data-close-approval-modal>Cancel</button>
                    </div>
                </form>
                <p class="admin-form-error" data-approval-error hidden></p>
            </div>
        </div>
    <?php endif; ?>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script src="../sku-barcode.js?v=<?php echo urlencode($skuBarcodeJsVersion ?: '1'); ?>" defer></script>
    <script src="../sku-db.js?v=<?php echo urlencode($skuJsVersion ?: '1'); ?>" defer></script>
<?php endif; ?>
</body>
</html>
