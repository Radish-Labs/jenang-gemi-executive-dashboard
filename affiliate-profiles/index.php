<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$profilesJsVersion = (string) @filemtime(dirname(__DIR__) . '/affiliate-profiles.js');
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Affiliate Profiles | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('affiliate-profiles'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth">
    <div class="admin-app admin-app-suite" data-affiliate-profiles data-affiliates-endpoint="../api/affiliates/" data-analytics-endpoint="../api/analytics/" data-live-endpoint="../api/live/">
        <div class="admin-shell">
            <?php render_admin_sidebar('website'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1>Affiliate directory</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../affiliate-program/">Performance</a>
                            <button type="button" class="ed-frame-btn is-primary" data-open-affiliate-modal><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6v12M6 12h12"/></svg><span>Add affiliate</span></button>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout">
                    <label class="g-search is-wide">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>
                        <input type="search" data-affiliate-search placeholder="Name, code, platform or product" aria-label="Search affiliates">
                    </label>
                    <section class="g-affiliate-grid" data-affiliate-list aria-live="polite">
                        <div class="g-affiliate-card is-skeleton"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></div>
                        <div class="g-affiliate-card is-skeleton"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></div>
                        <div class="g-affiliate-card is-skeleton"><span class="ed-skel"></span><span class="ed-skel"></span><span class="ed-skel"></span></div>
                    </section>
                </main>
            </div>
        </div>
    </div>

    <div class="g-modal" data-affiliate-modal hidden>
        <div class="g-modal-scrim" data-close-affiliate-modal></div>
        <div class="g-modal-card" role="dialog" aria-modal="true" aria-labelledby="affiliate-modal-title">
            <header class="g-dialog-head">
                <div><h2 id="affiliate-modal-title">Add an affiliate</h2><p>Landing pages are made for each platform you tick, with the affiliate's code in the link.</p></div>
                <button type="button" class="g-icon-close" data-close-affiliate-modal aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
            </header>
            <form class="g-form" data-affiliate-form>
                <label class="g-field">
                    <span>Affiliate name</span>
                    <input type="text" name="name" maxlength="120" placeholder="e.g. Rina Sulistyo" required autocomplete="off">
                </label>
                <fieldset class="g-field">
                    <legend>Platforms</legend>
                    <div class="g-chip-row"><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="youtube"><span>YouTube</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="facebook"><span>Facebook</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="instagram"><span>Instagram</span></label><label class="g-check-chip"><input type="checkbox" name="platforms[]" value="tiktok"><span>TikTok</span></label></div>
                </fieldset>
                <fieldset class="g-field">
                    <legend>Products</legend>
                    <div class="g-chip-row"><label class="g-check-chip"><input type="checkbox" name="products[]" value="bubur"><span>Bubur</span></label><label class="g-check-chip"><input type="checkbox" name="products[]" value="jamu"><span>Jamu</span></label></div>
                </fieldset>
                <p class="admin-form-error" data-affiliate-form-error role="alert" hidden></p>
                <div class="g-dialog-foot">
                    <button type="button" class="ed-btn is-quiet" data-close-affiliate-modal>Cancel</button>
                    <button type="submit" class="ed-btn is-primary">Create affiliate</button>
                </div>
            </form>
        </div>
    </div>

    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script type="module" src="../affiliate-profiles.js?v=<?php echo urlencode($profilesJsVersion ?: '1'); ?>"></script>
</body>
</html>
