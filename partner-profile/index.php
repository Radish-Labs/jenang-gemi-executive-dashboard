<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/sku-auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$partnerCode = trim((string) ($_GET['code'] ?? ''));
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$partnerAccessCssVersion = (string) @filemtime(dirname(__DIR__) . '/partner-access.css');
$profileJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-profile.js');
$adminJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-admin.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Partner Profile | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('partner-profile'); ?>
    <?php ed4_head(['partner-access.css'], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-partner-page">
    <div class="admin-app admin-app-suite" data-partner-profile data-partners-endpoint="../api/partners/" data-branch-tier-endpoint="../api/branch-tier/" data-partner-code="<?php echo htmlspecialchars($partnerCode, ENT_QUOTES); ?>">
        <div class="admin-shell">
            <?php render_admin_sidebar('partner'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <a class="g-back admin-back-icon-link" href="../partner-profiles/" aria-label="Back to partner directory" title="Back to partner directory"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
                        <div class="admin-topbar-brand g-titlestack"><a class="g-crumb" href="../partner-profiles/">Partner directory</a><h1 data-partner-name>Partner</h1></div>
                        <span class="ed-pill g-code-pill" data-partner-code-badge><?php echo htmlspecialchars($partnerCode !== '' ? $partnerCode : 'Partner', ENT_QUOTES); ?></span>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../partner-sales/?code=<?php echo urlencode($partnerCode); ?>" data-partner-sales-link>Sales</a>
                            <a class="ed-frame-btn g-hide-phone" href="https://partner.jenanggemi.com" target="_blank" rel="noopener" data-partner-portal-link>Open portal <span aria-hidden="true">↗</span></a>
                            <button type="submit" form="partner-profile-form" class="ed-frame-btn is-primary" data-save-profile>Save profile</button>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>
                <main class="admin-layout partner-profile-page">
                    <p class="admin-form-error partner-profile-error" data-profile-error role="alert" hidden></p>
                    <div class="g-card g-profile-loading" data-profile-loading><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span></div>

                    <form class="partner-profile-editor" id="partner-profile-form" data-profile-form hidden>
                        <input type="hidden" name="code">

                        <section class="partner-profile-stat-grid">
                            <article class="partner-profile-stat partner-profile-code-card">
                                <span>Partner code</span>
                                <div class="partner-profile-code-row">
                                    <input type="text" name="partner_code" maxlength="64" required>
                                    <button type="button" class="ed-btn is-small partner-profile-icon-btn" data-copy-partner-code aria-label="Copy partner code">Copy</button>
                                    <button type="button" class="ed-btn is-small partner-profile-icon-btn" data-regenerate-partner-code aria-label="Generate new partner code">New</button>
                                </div>
                            </article>
                            <article class="partner-profile-stat">
                                <span>Access</span>
                                <strong data-partner-access-count>0</strong>
                                <small>backend SKU links selected</small>
                            </article>
                            <article class="partner-profile-stat">
                                <span>Products</span>
                                <strong data-partner-product-count>0</strong>
                                <small data-partner-brand-count>across 0 brands</small>
                            </article>
                        </section>

                        <section class="partner-profile-workspace">
                            <aside class="partner-profile-panel partner-profile-left-rail">
                                <section class="partner-profile-section">
                                    <div class="partner-profile-panel-head">
                                        <span>Profile settings</span>
                                    </div>
                                    <div class="partner-profile-field-stack">
                                        <label>
                                            <span>Partner name</span>
                                            <input type="text" name="name" maxlength="160" required>
                                        </label>
                                        <label>
                                            <span>Partner page slug</span>
                                            <input type="text" name="partner_slug" maxlength="160">
                                        </label>
                                        <label>
                                            <span>Partner class</span>
                                            <select name="partner_class" data-partner-class>
                                                <option value="B">Class B · stocks products</option>
                                                <option value="A">Class A · dropshipper</option>
                                            </select>
                                            <small>Class B prepays from a balance. Class A is billed for dropship sales.</small>
                                        </label>
                                        <label>
                                            <span>Email address</span>
                                            <input type="email" name="contact_email" maxlength="190" placeholder="orders@partner.com">
                                        </label>
                                        <label>
                                            <span>Phone number</span>
                                            <input type="tel" name="contact_phone" maxlength="64" placeholder="+62 812 3456 7890">
                                        </label>
                                        <label>
                                            <span>Full shipping address</span>
                                            <textarea name="contact_address" maxlength="2000" rows="4" placeholder="Street, district, city, province and postal code"></textarea>
                                        </label>
                                        <label data-class-a-only>
                                            <span>Billing period</span>
                                            <select name="billing_period_type">
                                                <option value="calendar_week">Calendar Week (Monday–Sunday)</option>
                                                <option value="calendar_month">Calendar Month</option>
                                            </select>
                                            <small>Changing this automatically reorganizes unpaid orders into new POs.</small>
                                        </label>
                                        <label>
                                            <span>Portal password</span>
                                            <div class="partner-profile-password-row">
                                                <input type="text" name="portal_password" maxlength="160" placeholder="Unlock Branch-tier access" autocomplete="new-password" data-branch-protected-control disabled>
                                                <button type="button" class="partner-profile-icon-btn" data-generate-portal-password data-branch-protected-control aria-label="Generate portal password" disabled>Key</button>
                                                <button type="button" class="partner-profile-branch-unlock" data-unlock-branch-tier aria-label="Unlock Branch-tier password controls" title="Unlock Branch-tier password controls">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4m-5 4v2"/><circle cx="12" cy="15" r="1"/></svg>
                                                </button>
                                            </div>
                                            <button type="button" class="ed-btn is-small" data-create-password-reset-key data-branch-protected-control disabled>Create one-time reset key</button>
                                            <small data-note-password>Not configured</small>
                                        </label>
                                        <label>
                                            <span>Notes</span>
                                            <input type="text" name="notes" maxlength="300" placeholder="Internal note">
                                        </label>
                                    </div>
                                </section>

                                <section class="partner-profile-section">
                                    <div class="partner-profile-panel-head">
                                        <span>Pricing strategy</span>
                                    </div>
                                    <div class="partner-profile-discount-card" data-partner-discount-card>
                                        <div class="partner-profile-discount-heading">
                                            <div>
                                                <strong>Partner discount</strong>
                                                <span data-partner-discount-status>Custom SKU pricing</span>
                                            </div>
                                            <button type="button" class="partner-profile-switch" role="switch" aria-checked="false" data-partner-discount-toggle>
                                                <span class="partner-profile-switch-track" aria-hidden="true"><span></span></span>
                                                <span class="partner-profile-switch-label">Off</span>
                                            </button>
                                        </div>
                                        <label class="partner-profile-discount-input">
                                            <span>Discount percentage</span>
                                            <span class="partner-profile-percent-field">
                                                <input type="number" name="discount_percent" min="0" max="100" step="0.01" inputmode="decimal" value="0" disabled data-partner-discount-percent>
                                                <strong>%</strong>
                                            </span>
                                        </label>
                                        <small>When enabled, every approved SKU uses this discount against its current sale price. Custom prices are kept for later.</small>
                                    </div>
                                </section>

                                <section class="partner-profile-section">
                                    <div class="partner-profile-panel-head">
                                        <span>Brand filter</span>
                                    </div>
                                    <div class="partner-profile-filter-list" data-brand-filter-list>
                                        <div class="partner-access-empty">Loading brands.</div>
                                    </div>
                                </section>
                            </aside>

                            <section class="partner-profile-panel partner-profile-sku-editor">
                                <div class="partner-profile-sku-head">
                                    <div>
                                        <span>Approved SKU access</span>
                                        <h3>Select what this partner can order</h3>
                                    </div>
                                    <label class="partner-profile-search">
                                        <span>Search SKU access</span>
                                        <input type="search" placeholder="Search SKU, product, flavor" data-sku-search>
                                    </label>
                                </div>

                                <div class="partner-profile-bulk-toolbar" data-partner-bulk-toolbar>
                                    <div class="partner-profile-bulk-copy">
                                        <strong>Bulk price editor</strong>
                                        <span data-partner-bulk-summary>Select SKUs to edit their prices together.</span>
                                    </div>
                                    <div class="partner-profile-bulk-actions">
                                        <button type="button" class="ed-btn is-small partner-profile-toggle-all" data-toggle-all-visible>Toggle All</button>
                                        <label class="partner-profile-bulk-price">
                                            <span>Set selected price</span>
                                            <input type="number" min="0" step="100" inputmode="decimal" placeholder="Rp 0" data-partner-bulk-price>
                                        </label>
                                        <button type="button" class="ed-btn is-primary is-small" data-apply-bulk-price disabled>Apply</button>
                                    </div>
                                </div>

                                <div class="partner-profile-sku-layout">
                                    <nav class="partner-profile-product-list" data-product-filter-list>
                                        <div class="partner-access-empty">Select a brand filter.</div>
                                    </nav>
                                    <div class="partner-profile-sku-table-shell">
                                        <div class="partner-profile-sku-table-head">
                                            <span></span>
                                            <span>SKU</span>
                                            <span>Variant</span>
                                            <span>Unit</span>
                                            <span>Partner price</span>
                                        </div>
                                        <div class="partner-profile-sku-list" data-sku-list>
                                            <div class="partner-access-empty">Loading SKU records.</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="partner-profile-editor-footer">
                                    <span data-partner-selected-summary>Product toggles select all matching SKUs.</span>
                                    <button type="button" class="ed-btn is-quiet is-small" data-clear-selection>Clear selection</button>
                                </div>
                            </section>

                            <aside class="partner-profile-panel partner-profile-selected-rail">
                                <div class="partner-profile-panel-head partner-profile-selected-head">
                                    <div>
                                        <span>Selected access</span>
                                        <strong data-partner-selected-count>0</strong>
                                    </div>
                                    <small>backend SKU links</small>
                                </div>

                                <div class="partner-profile-selected-list" data-partner-selected-skus>
                                    <div class="partner-access-empty">Selected SKU links will show here.</div>
                                </div>

                                <div class="partner-profile-selected-footer">
                                    <div class="partner-profile-summary-lines">
                                        <span>Brands <strong data-partner-brand-summary>0</strong></span>
                                        <span>Products <strong data-partner-product-summary>0</strong></span>
                                        <span>Selected SKUs <strong data-partner-sku-summary>0</strong></span>
                                    </div>
                                    <span class="partner-profile-portal-note" data-note-url>Partner URL pending</span>
                                    <button type="submit" class="ed-btn is-primary" data-save-profile>Save profile</button>
                                    <a class="ed-btn" href="https://partner.jenanggemi.com" target="_blank" rel="noopener" data-partner-portal-link>Open partner portal</a>
                                    <button type="button" class="ed-btn is-danger" data-delete-profile hidden>Delete partner</button>
                                </div>
                            </aside>
                        </section>

                        <div class="partner-profile-toast" data-profile-toast hidden>
                            <strong>Profile saved</strong>
                            <span>Partner access and pricing updated.</span>
                        </div>
                    </form>
                </main>
            </div>
        </div>
    </div>

    <div class="g-modal" data-branch-tier-modal hidden>
        <div class="g-modal-scrim" data-close-branch-tier-modal></div>
        <div class="g-modal-card partner-branch-tier-card" role="dialog" aria-modal="true" aria-labelledby="branch-tier-modal-title">
            <header class="g-dialog-head">
                <div><h2 id="branch-tier-modal-title">Unlock password controls</h2><p>Portal passwords and reset keys need the Branch tier password.</p></div>
                <button type="button" class="g-icon-close" data-close-branch-tier-modal aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </header>
            <form class="g-form partner-branch-tier-form" data-branch-tier-form autocomplete="on">
                <input type="text" name="username" autocomplete="username" value="<?php echo htmlspecialchars(jg_sku_branch_username(), ENT_QUOTES, 'UTF-8'); ?>" hidden>
                <label class="g-field">
                    <span>Branch tier password</span>
                    <input type="password" name="branch_password" maxlength="255" autocomplete="current-password" required data-branch-tier-password>
                </label>
                <p class="admin-form-error" data-branch-tier-error hidden></p>
                <div class="g-dialog-foot">
                    <button type="button" class="ed-btn is-quiet" data-close-branch-tier-modal>Cancel</button>
                    <button type="submit" class="ed-btn is-primary">Unlock</button>
                </div>
            </form>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../partner-admin.js?v=<?php echo urlencode($adminJsVersion ?: '1'); ?>"></script>
    <script type="module" src="../partner-profile.js?v=<?php echo urlencode($profileJsVersion ?: '1'); ?>"></script>
</body>
</html>
