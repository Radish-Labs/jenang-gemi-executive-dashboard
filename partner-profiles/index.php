<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$partnerAccessCssVersion = (string) @filemtime(dirname(__DIR__) . '/partner-access.css');
$profilesJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-profiles.js');
$adminJsVersion = (string) @filemtime(dirname(__DIR__) . '/partner-admin.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Partner Profiles | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('partner-profiles'); ?>
    <?php ed4_head(['partner-access.css'], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth g-partner-page">
    <div class="admin-app admin-app-suite" data-partner-profiles data-partners-endpoint="../api/partners/" data-sales-endpoint="../api/partner-sales/">
        <div class="admin-shell">
            <?php render_admin_sidebar('partner'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1>Partner directory</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../partner-program/">Program overview</a>
                            <button type="button" class="ed-frame-btn is-primary partner-add-button" data-open-partner-modal><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg><span>Add partner</span></button>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>
                <main class="admin-layout partner-profiles-page">
                    <section class="g-table-card partner-directory-shell">
                        <div class="g-table-head">
                            <div class="ed-seg g-tabs" role="group" aria-label="Filter by class">
                                <button type="button" class="is-active" aria-pressed="true" data-partner-class-filter="all" style="min-width:64px">All <b data-partner-class-count="all">0</b></button>
                                <button type="button" aria-pressed="false" data-partner-class-filter="B" style="min-width:132px">Stock partners <b data-partner-class-count="B">0</b></button>
                                <button type="button" aria-pressed="false" data-partner-class-filter="A" style="min-width:118px">Dropshippers <b data-partner-class-count="A">0</b></button>
                            </div>
                            <span class="g-grow"></span>
                            <label class="g-search is-300"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Name, code, brand, SKU" aria-label="Name, code, brand, SKU" data-partner-search></label>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack partner-directory-table">
                                <thead data-partner-head><tr><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="name">Partner</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="code">Code</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="cls">Class</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="billing">Billing</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="skus">SKUs</button></th><th scope="col" class="is-num" aria-sort="none"><button type="button" class="g-th" data-sort="owed">Balance</button></th><th scope="col" aria-sort="none"><button type="button" class="g-th" data-sort="last">Last order</button></th><th scope="col"><span class="ed-sr">Open</span></th></tr></thead>
                                <tbody class="partner-directory-list" data-partner-list><tr class="g-skel-row"><td colspan="8"><span class="ed-skel"></span></td></tr><tr class="g-skel-row"><td colspan="8"><span class="ed-skel"></span></td></tr></tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span data-partner-foot></span><span class="ed-sr" data-partner-count>0</span><span class="g-grow"></span><div class="g-pager" data-partner-pager hidden><button type="button" class="g-page-btn" data-partner-page="-1" aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></button><span data-partner-page-text>1 / 1</span><button type="button" class="g-page-btn" data-partner-page="1" aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button></div></div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <div class="g-modal" data-partner-modal hidden>
        <div class="g-modal-scrim" data-close-partner-modal></div>
        <div class="g-modal-card is-xl partner-create-modal" role="dialog" aria-modal="true" aria-labelledby="partner-modal-title">
            <div class="g-dialog-head partner-create-header">
                <div class="partner-create-title">
                    <h2 id="partner-modal-title">Add partner · <span data-partner-preview-name>New partner</span></h2>
                    <p>Pick their brands first, then the products and SKUs they may order, then check prices.</p>
                </div>
                <div class="partner-create-status">
                    <span class="ed-pill" data-partner-create-stage>Brand</span>
                    <span class="ed-pill" data-partner-create-ready>0 SKUs</span>
                </div>
                <button type="button" class="g-icon-close" data-close-partner-modal aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </div>
            <form class="admin-affiliate-form partner-create-form" data-partner-form>
                <div class="partner-create-workspace">
                    <aside class="partner-create-sidebar">
                        <section class="partner-create-panel partner-create-panel-profile">
                            <div class="partner-create-panel-head">
                                <span>01</span>
                                <strong>Profile</strong>
                            </div>
                            <div class="partner-create-field-grid">
                                <label>
                                    <span>Partner class</span>
                                    <select name="partner_class" required>
                                        <option value="B" selected>Class B · stocks products</option>
                                        <option value="A">Class A · dropshipper</option>
                                    </select>
                                </label>
                                <label>
                                    <span>Name</span>
                                    <input type="text" name="name" maxlength="160" placeholder="Baggos" required data-partner-name-input>
                                </label>
                                <label>
                                    <span>Slug</span>
                                    <input type="text" name="partner_slug" maxlength="160" placeholder="baggosmedia" data-partner-slug-input>
                                </label>
                                <label>
                                    <span>Password</span>
                                    <div class="admin-inline-input">
                                        <input type="text" name="portal_password" maxlength="160" placeholder="Auto-generated" autocomplete="new-password" required data-partner-password-input>
                                        <button type="button" class="ed-btn is-small" data-generate-portal-password>Generate</button>
                                    </div>
                                </label>
                                <label>
                                    <span>Notes</span>
                                    <input type="text" name="notes" maxlength="300" placeholder="Optional">
                                </label>
                                <label>
                                    <span>Email address</span>
                                    <input type="email" name="contact_email" maxlength="190" placeholder="orders@partner.com">
                                </label>
                                <label>
                                    <span>Phone number</span>
                                    <input type="tel" name="contact_phone" maxlength="64" placeholder="+62 812 3456 7890">
                                </label>
                                <label class="partner-create-field-wide">
                                    <span>Full shipping address</span>
                                    <textarea name="contact_address" maxlength="2000" rows="3" placeholder="Street, district, city, province and postal code"></textarea>
                                </label>
                            </div>
                            <div class="partner-create-preview">
                                <span>Portal</span>
                                <strong data-partner-preview-slug>/</strong>
                                <small data-partner-preview-password>Password pending</small>
                            </div>
                        </section>
                    </aside>

                    <section class="partner-create-access" data-partner-access-shell>
                        <div class="partner-access-steps" data-partner-steps>
                            <article class="partner-access-step is-active" data-partner-step-indicator="brands">
                                <span class="partner-access-step-index">01</span>
                                <strong>Brand</strong>
                            </article>
                            <article class="partner-access-step" data-partner-step-indicator="products">
                                <span class="partner-access-step-index">02</span>
                                <strong>Access</strong>
                            </article>
                        </div>

                        <section class="partner-access-card partner-create-access-card" data-partner-step-panel="brands">
                            <div class="partner-access-card-head">
                                <div>
                                    <span class="partner-access-question-index">Brands</span>
                                </div>
                            </div>
                            <label class="partner-access-search">
                                <span>Search brands</span>
                                <input type="search" placeholder="Filter brands" data-brand-search>
                            </label>
                            <div class="partner-access-choice-grid" data-brand-choice-grid>
                                <div class="partner-access-empty">Loading brands.</div>
                            </div>
                            <div class="partner-access-actions">
                                <button type="button" class="ed-btn is-primary" data-partner-next-step="products">Continue to products</button>
                            </div>
                        </section>

                        <section class="partner-access-card partner-create-access-card" data-partner-step-panel="products" hidden>
                            <div class="partner-access-card-head">
                                <div>
                                    <span class="partner-access-question-index">Products / SKUs</span>
                                </div>
                            </div>
                            <label class="partner-access-search">
                                <span>Search products</span>
                                <input type="search" placeholder="Filter products" data-product-search>
                            </label>
                            <div class="partner-access-choice-grid" data-product-choice-grid>
                                <div class="partner-access-empty">Select a brand.</div>
                            </div>
                            <div class="partner-access-actions">
                                <button type="button" class="ed-btn is-quiet admin-back-icon-button" data-partner-prev-step="brands" aria-label="Back to brand selection" title="Back to brand selection">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg><span>Brands</span>
                                </button>
                            </div>
                        </section>
                    </section>

                    <aside class="partner-create-review">
                        <section class="partner-create-panel">
                            <div class="partner-create-panel-head">
                                <span>03</span>
                                <strong>Review</strong>
                            </div>
                            <div class="partner-access-summary">
                                <div class="partner-access-summary-grid">
                                    <article class="partner-access-summary-card">
                                        <span>Brands</span>
                                        <strong data-partner-brand-summary>0</strong>
                                    </article>
                                    <article class="partner-access-summary-card">
                                        <span>Products</span>
                                        <strong data-partner-product-summary>0</strong>
                                    </article>
                                    <article class="partner-access-summary-card">
                                        <span>SKU links</span>
                                        <strong data-partner-sku-summary>0</strong>
                                    </article>
                                </div>
                                <div class="partner-access-tag-list partner-create-sku-review" data-partner-selected-skus>
                                    <div class="partner-access-empty">No SKU links.</div>
                                </div>
                            </div>
                        </section>

                        <section class="partner-create-panel partner-pricing-editor">
                            <div class="partner-create-panel-head">
                                <span>04</span>
                                <strong>Pricing</strong>
                            </div>
                            <div class="partner-pricing-list" data-partner-pricing-list>
                                <div class="partner-access-empty">No prices.</div>
                            </div>
                        </section>
                    </aside>
                </div>

                <div class="partner-create-footer">
                    <div class="admin-form-error" data-partner-form-error hidden></div>
                    <div class="g-dialog-foot">
                        <button type="button" class="ed-btn is-quiet" data-close-partner-modal>Cancel</button>
                        <button type="submit" class="ed-btn is-primary" data-partner-gated-action>Create partner</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../partner-admin.js?v=<?php echo urlencode($adminJsVersion ?: '1'); ?>"></script>
    <script type="module" src="../partner-profiles.js?v=<?php echo urlencode($profilesJsVersion ?: '1'); ?>"></script>
</body>
</html>
