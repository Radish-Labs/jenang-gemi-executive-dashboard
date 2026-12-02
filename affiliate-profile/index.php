<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$affiliateCode = strtoupper(trim((string) ($_GET['code'] ?? '')));
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$profileJsVersion = (string) @filemtime(dirname(__DIR__) . '/affiliate-profile.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Affiliate Profile | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('affiliate-profile'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth">
    <div class="admin-app admin-app-suite" data-affiliate-profile data-affiliates-endpoint="../api/affiliates/" data-analytics-endpoint="../api/analytics/" data-affiliate-code="<?php echo htmlspecialchars($affiliateCode, ENT_QUOTES); ?>">
        <div class="admin-shell">
            <?php render_admin_sidebar('website'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <a class="g-back admin-back-icon-link" href="../affiliate-profiles/" aria-label="Back to affiliate directory" title="Back to affiliate directory"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
                        <div class="admin-topbar-brand g-titlestack"><a class="g-crumb" href="../affiliate-profiles/">Affiliate directory</a><h1 data-profile-title>Affiliate</h1></div>
                        <span class="ed-pill" data-profile-status hidden>Active</span>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../affiliate-program/">Performance</a>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout">
                    <div class="ed-row g-row-profile">
                        <section class="g-card">
                            <div class="g-card-head"><div><h2>Profile</h2><p>Links are used to credit visits to this affiliate</p></div></div>
                            <form class="g-form g-form-grid" data-profile-form>
                                <label class="g-field is-span2">
                                    <span>Affiliate name</span>
                                    <input type="text" name="name" maxlength="120" required autocomplete="off">
                                </label>
                                <fieldset class="g-field is-span2" data-platform-grid>
                                    <legend>Platforms</legend>
                                    <div class="g-chip-row"><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="tiktok"><span>TikTok</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="instagram"><span>Instagram</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="youtube"><span>YouTube</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="facebook"><span>Facebook</span></label></div>
                                    <small>Each ticked platform gets its own landing page.</small>
                                </fieldset>
                                <div class="g-field" data-product-grid>
                                    <span id="affiliate-bubur-label">Bubur page</span>
                                    <label class="g-switch-field"><input type="checkbox" role="switch" name="products[]" value="bubur" aria-labelledby="affiliate-bubur-label"><span class="g-switch-state" data-on="Bubur · on" data-off="Bubur · off">Bubur · off</span></label>
                                </div>
                                <div class="g-field">
                                    <span id="affiliate-jamu-label">Jamu page</span>
                                    <label class="g-switch-field"><input type="checkbox" role="switch" name="products[]" value="jamu" aria-labelledby="affiliate-jamu-label"><span class="g-switch-state" data-on="Jamu · on" data-off="Jamu · off">Jamu · off</span></label>
                                </div>
                                <p class="admin-form-error is-span2" data-profile-error role="alert" hidden></p>
                                <div class="g-dialog-foot is-span2">
                                    <button type="button" class="ed-btn" data-profile-reset>Cancel</button>
                                    <button type="submit" class="ed-btn is-primary">Save profile</button>
                                </div>
                            </form>
                        </section>
                        <div class="g-stack">
                            <section class="g-card">
                                <div class="g-card-head"><div><h2>Landing pages</h2><p data-profile-urls-sub>Share these links; visits and checkouts count for this affiliate</p></div></div>
                                <div class="g-url-list" data-profile-urls>
                                    <span class="ed-skel g-skel-line"></span><span class="ed-skel g-skel-line"></span>
                                </div>
                            </section>
                            <section class="g-card">
                                <div class="g-card-head g-danger-head"><div><h2>Remove this affiliate</h2><p>Links stop crediting visits. Past checkouts stay in the reports.</p></div></div>
                                <button type="button" class="ed-btn is-danger g-full" data-delete-affiliate>Delete affiliate</button>
                            </section>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../affiliate-profile.js?v=<?php echo urlencode($profileJsVersion ?: '1'); ?>"></script>
</body>
</html>
