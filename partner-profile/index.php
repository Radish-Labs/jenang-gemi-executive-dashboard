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
                        <span class="ed-pill" data-partner-class-pill hidden>Class B</span>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../partner-sales/?code=<?php echo urlencode($partnerCode); ?>" data-partner-sales-link>Sales</a>
                            <a class="ed-frame-btn" href="../partner-stock-orders/?partner=<?php echo urlencode($partnerCode); ?>" data-partner-orders-link>Orders &amp; balance</a>
                            <a class="ed-frame-btn g-hide-phone" href="../partner-profiles/?copy=<?php echo urlencode($partnerCode); ?>#add" data-partner-copy-link>Copy as new</a>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>
                <main class="admin-layout partner-profile-page">
                    <p class="admin-form-error partner-profile-error" data-profile-error role="alert" hidden></p>
                    <div class="g-card g-profile-loading" data-profile-loading><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span></div>

                    <form class="partner-profile-editor g-profile-grid" id="partner-profile-form" data-profile-form hidden>
                        <input type="hidden" name="code">
                        <input type="hidden" name="partner_code">
                        <input type="hidden" name="notes">

                        <div class="g-stack">
                            <section class="g-card">
                                <div class="g-card-head"><div><h2>Partner details</h2></div></div>
                                <div class="g-form-grid">
                                    <label class="g-field"><span>Partner name</span><input type="text" name="name" maxlength="160" required></label>
                                    <label class="g-field"><span>Page slug</span><input type="text" name="partner_slug" maxlength="160" class="g-mono-input"><small><a class="g-quiet-link" href="https://partner.jenanggemi.com" target="_blank" rel="noopener" data-partner-portal-link><span data-note-url>partner.jenanggemi.com</span> <span aria-hidden="true">↗</span></a></small></label>
                                    <fieldset class="g-field is-span2">
                                        <legend>Class</legend>
                                        <div class="g-choice-cards">
                                            <label class="g-choice-card"><input type="radio" name="partner_class" value="A" data-partner-class><span><strong>Class A · dropshipper</strong><small>We ship to their customers</small></span></label>
                                            <label class="g-choice-card"><input type="radio" name="partner_class" value="B" data-partner-class><span><strong>Class B · stocks products</strong><small>They buy stock and sell it</small></span></label>
                                        </div>
                                    </fieldset>
                                    <label class="g-field"><span>Email</span><input type="email" name="contact_email" maxlength="190" placeholder="orders@partner.com"></label>
                                    <label class="g-field"><span>Phone</span><span class="g-icon-field"><input type="tel" name="contact_phone" maxlength="64" placeholder="+62 812 3456 7890"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17.5h2"/></svg></span></label>
                                    <label class="g-field is-span2"><span>Shipping address</span><textarea name="contact_address" maxlength="2000" rows="2" placeholder="Street, district, city, province and postal code"></textarea></label>
                                    <fieldset class="g-field is-span2" data-class-a-only>
                                        <legend>Billing period</legend>
                                        <div class="g-radio-seg"><label><input type="radio" name="billing_period_type" value="calendar_week"><span>Weekly (Mon–Sun)</span></label><label><input type="radio" name="billing_period_type" value="calendar_month"><span>Calendar month</span></label></div>
                                        <small>Changing this reorganizes unpaid orders into new bills.</small>
                                    </fieldset>
                                </div>
                            </section>

                            <section class="g-card">
                                <div class="g-card-head"><div><h2>Portal and pricing</h2><p>What the partner sees when they sign in</p></div></div>
                                <div class="g-form-grid">
                                    <div class="g-field">
                                        <span id="partner-portal-password-label">Portal password</span>
                                        <span class="g-icon-field">
                                            <input type="text" name="portal_password" maxlength="160" placeholder="••••••••" autocomplete="new-password" aria-labelledby="partner-portal-password-label" data-branch-protected-control disabled>
                                            <button type="button" class="g-field-icon partner-profile-branch-unlock" data-unlock-branch-tier aria-label="Unlock Branch-tier password controls" title="Unlock Branch-tier password controls"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></button>
                                            <button type="button" class="g-field-icon" data-generate-portal-password data-branch-protected-control aria-label="Generate portal password" title="Generate a new password" disabled hidden><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.2-8.2M16 7l2 2M14 9l2 2"/></svg></button>
                                        </span>
                                        <small data-note-password>Not configured</small>
                                    </div>
                                    <div class="g-field">
                                        <span>Reset</span>
                                        <button type="button" class="g-select-btn" data-create-password-reset-key><span>New reset key</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg></button>
                                    </div>
                                    <div class="g-field">
                                        <span>Partner discount</span>
                                        <button type="button" class="g-switch-btn partner-profile-switch" role="switch" aria-checked="false" data-partner-discount-toggle><span class="partner-profile-switch-track" aria-hidden="true"><span></span></span><span class="partner-profile-switch-label">Discount off</span></button>
                                    </div>
                                    <label class="g-field" data-partner-discount-card>
                                        <span>Discount</span>
                                        <span class="g-prefix-field"><b>%</b><input type="number" name="discount_percent" min="0" max="100" step="0.01" inputmode="decimal" value="0" disabled data-partner-discount-percent aria-label="Discount percentage"></span>
                                    </label>
                                </div>
                            </section>

                            <section class="g-card g-delete-strip">
                                <span>Deleting removes portal access. Orders and bills stay in the reports.</span>
                                <button type="button" class="ed-btn is-danger" data-delete-profile hidden>Delete partner</button>
                            </section>
                        </div>

                        <section class="g-sku-card partner-profile-sku-editor">
                            <div class="g-sku-head">
                                <div class="g-sku-title"><h2 data-partner-access-title>What this partner can order</h2><span data-partner-access-count>0 allowed</span></div>
                                <label class="g-search is-full"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="SKU, product or flavour" aria-label="Search SKU access" data-sku-search></label>
                                <div class="g-sku-tools" data-partner-bulk-toolbar>
                                    <button type="button" class="g-head-btn" data-toggle-all-visible>Allow all</button>
                                    <span class="g-grow"></span>
                                    <label class="g-prefix-field is-small"><b>Rp</b><input type="text" inputmode="numeric" autocomplete="off" placeholder="Price" aria-label="Price for ticked SKUs" data-partner-bulk-price></label>
                                    <button type="button" class="g-head-btn is-primary" data-apply-bulk-price disabled>Apply</button>
                                </div>
                            </div>
                            <div class="g-sku-list" role="list" data-sku-list>
                                <div class="partner-access-empty">Loading SKU records.</div>
                            </div>
                            <div class="g-sku-foot">
                                <span data-partner-selected-summary>0 SKUs shown</span>
                                <button type="submit" class="ed-btn is-primary" data-save-profile>Save profile</button>
                            </div>
                        </section>
                    </form>
                </main>
            </div>
        </div>
    </div>

    <div class="g-modal" data-branch-tier-modal hidden>
        <div class="g-modal-scrim" data-close-branch-tier-modal></div>
        <div class="g-modal-card partner-branch-tier-card" role="dialog" aria-modal="true" aria-labelledby="branch-tier-modal-title">
            <header class="g-dialog-head">
                <div><h2 id="branch-tier-modal-title">Unlock password controls</h2><p>For portal passwords and reset keys.</p></div>
                <button type="button" class="g-icon-close" data-close-branch-tier-modal aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </header>
            <form class="g-form partner-branch-tier-form" data-branch-tier-form autocomplete="on">
                <input type="hidden" name="username" value="<?php echo htmlspecialchars(jg_sku_branch_username(), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo jg_staff_password_owner(jg_sku_own_step('partners-passwords')); ?>
                <label class="g-field">
                    <span><?php echo jg_sku_password_label('partners-passwords'); ?></span>
                    <input name="branch_password" maxlength="255" <?php echo jg_staff_password_kind(jg_sku_own_step('partners-passwords')); ?> required data-branch-tier-password>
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
