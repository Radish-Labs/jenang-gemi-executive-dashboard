<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';
require_once dirname(__DIR__) . '/accounting-bootstrap.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/');
    exit;
}

$categoryId = filter_var($_GET['category_id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
$detail = null;
$loadError = '';
try {
    if ($categoryId !== false && (int) $categoryId > 0) {
        $pdo = analyticsDb();
        jg_accounting_ensure_schema($pdo);
        $detail = jg_accounting_category_guidance($pdo, (int) $categoryId);
    }
} catch (Throwable) {
    $loadError = 'The category guide could not be loaded right now.';
}
$hasRequest = $categoryId !== false && $categoryId !== null && (int) $categoryId > 0;
if ($detail === null && $loadError === '' && $hasRequest) {
    http_response_code(404);
    $loadError = 'That accounting category was not found.';
}

$category = is_array($detail['category'] ?? null) ? $detail['category'] : [];
$guidance = is_array($detail['guidance'] ?? null) ? $detail['guidance'] : [];
$name = trim((string) ($category['name'] ?? 'Category guide')) ?: 'Category guide';
$parentName = trim((string) ($category['parent_name'] ?? 'General')) ?: 'General';
$code = trim((string) ($guidance['account_code'] ?? ''));
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$guideJsVersion = (string) @filemtime(__DIR__ . '/category-guide.js');
$flowLabel = (($category['flow'] ?? 'expense') === 'income') ? 'Money in' : ((($category['flow'] ?? '') === 'transfer') ? 'Transfer' : 'Money out');
$entryBlockedReason = $category !== [] ? jg_accounting_category_entry_block_reason($category) : '';
$canUseInEntry = $category !== [] && $entryBlockedReason === '';

function jg_category_guide_text(mixed $value): string
{
    return htmlspecialchars(trim((string) $value), ENT_QUOTES, 'UTF-8');
}

function jg_category_guide_references(string $references): void
{
    foreach (preg_split('/\R/u', trim($references)) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = array_map('trim', explode('|', $line, 2));
        $label = $parts[0] ?: 'Reference';
        $url = $parts[1] ?? '';
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            echo '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer"><span>'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span><small>'
                . htmlspecialchars((string) parse_url($url, PHP_URL_HOST), ENT_QUOTES, 'UTF-8') . '</small><b aria-hidden="true">↗</b></a>';
        } else {
            echo '<p><span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>'
                . ($url !== '' ? '<small>' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</small>' : '') . '</p>';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo jg_category_guide_text($name); ?> | Accounting category guide</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('accounting'); ?>
    <?php ed4_head([], ['ed4/pages-finance.css']); ?>
</head>
<body class="admin-body is-dashboard is-executive-dashboard is-accounting">
<div class="admin-app admin-app-suite admin-category-guide-page" data-category-guide data-category-endpoint="../api/accounting/" data-category-id="<?php echo (int) ($category['id'] ?? 0); ?>" data-category-parent-id="<?php echo (int) ($category['parent_id'] ?? 0); ?>" data-category-flow="<?php echo jg_category_guide_text($category['flow'] ?? ''); ?>">
    <div class="admin-shell">
        <?php render_admin_sidebar('accounting'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar admin-accounting-topbar admin-finance-page-head">
                <div class="admin-topbar-brand">
                    <a class="admin-category-guide-back" href="../profit-loss/">← Accounting</a>
                    <h1>Category guide</h1>
                </div>
                <?php render_admin_topbar_actions('accounting'); ?>
            </header>

            <main class="admin-category-guide fin-page fin-guide">
                <label class="fin-guide-search">
                    <span class="fin-sr">Find a category</span>
                    <input type="search" autocomplete="off" placeholder="Find a category, like “kardus” or “gaji”" data-category-guide-search>
                </label>

                <div class="fin-guide-browser">
                    <nav class="fin-guide-columns" aria-label="Browse categories">
                        <section class="fin-guide-column" aria-labelledby="fin-guide-flow-title"><h2 id="fin-guide-flow-title">1 · In or out</h2><div data-category-guide-flows><p class="fin-guide-loading">Loading…</p></div></section>
                        <section class="fin-guide-column" aria-labelledby="fin-guide-group-title"><h2 id="fin-guide-group-title">2 · Big group</h2><div data-category-guide-groups></div></section>
                        <section class="fin-guide-column" aria-labelledby="fin-guide-category-title"><h2 id="fin-guide-category-title" data-category-guide-leaf-title>3 · Exact category</h2><div data-category-guide-leaves></div></section>
                    </nav>

                    <?php if ($loadError !== ''): ?>
                        <section class="admin-category-guide-error fin-guide-detail">
                            <h2><?php echo jg_category_guide_text($loadError); ?></h2>
                            <p>Choose a category on the left, or return to Accounting and try the category information icon again.</p>
                        </section>
                    <?php elseif ($detail === null): ?>
                        <section class="fin-guide-detail is-empty">
                            <h2>Choose a category</h2>
                            <p>Pick money in or out, then a big group, then the exact category to see what it means, when to use it and what proof to keep.</p>
                        </section>
                    <?php else: ?>
                        <section class="admin-category-guide-hero fin-guide-detail" aria-labelledby="fin-guide-name">
                            <span class="fin-guide-code"><?php echo $code !== '' ? jg_category_guide_text($code) : 'No account code'; ?></span>
                            <h2 id="fin-guide-name"><?php echo jg_category_guide_text($name); ?></h2>
                            <p><?php echo jg_category_guide_text($guidance['hover_summary'] ?? ''); ?></p>
                            <dl>
                                <div><dt>Where it sits</dt><dd><?php echo jg_category_guide_text($flowLabel . ' › ' . $parentName); ?></dd></div>
                                <div><dt>Use it for</dt><dd><?php echo jg_category_guide_text($guidance['when_to_use'] ?? ''); ?></dd></div>
                                <div><dt>Not for</dt><dd><?php echo jg_category_guide_text($guidance['when_not_to_use'] ?? ''); ?></dd></div>
                                <div><dt>Reporting type</dt><dd><?php echo jg_category_guide_text(str_replace('_', ' ', (string) ($category['type'] ?? 'other'))); ?></dd></div>
                                <div><dt>Guidance</dt><dd><?php echo !empty($guidance['is_customized']) ? 'Accountant edited' : 'Researched default'; ?></dd></div>
                            </dl>
                            <div class="fin-guide-actions">
                                <?php if ($canUseInEntry): ?>
                                    <a class="admin-primary-btn" href="../profit-loss/?entry_category=<?php echo (int) ($category['id'] ?? 0); ?>#accounting-entry">Use in a new entry</a>
                                <?php else: ?>
                                    <button type="button" class="admin-primary-btn" disabled title="<?php echo jg_category_guide_text($entryBlockedReason); ?>">Use in a new entry</button>
                                <?php endif; ?>
                                <a class="admin-ghost-btn" href="../profit-and-loss/expense-settings/">Change how it counts</a>
                                <a class="admin-ghost-btn" href="../profit-loss/?settings=categories&amp;category_id=<?php echo (int) ($category['id'] ?? 0); ?>">Edit guidance</a>
                            </div>
                            <?php if (!$canUseInEntry): ?><p class="fin-guide-note"><?php echo jg_category_guide_text($entryBlockedReason); ?></p><?php endif; ?>
                        </section>
                    <?php endif; ?>
                </div>

                <?php if ($loadError === '' && $detail !== null): ?>
                    <div class="admin-category-guide-grid">
                        <article class="admin-category-guide-card is-wide"><h3>What it is and what it means</h3><p><?php echo jg_category_guide_text($guidance['definition'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card is-wide"><h3>Real-world classification examples</h3><p><?php echo jg_category_guide_text($guidance['examples'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card"><h3>Documents to keep</h3><p><?php echo jg_category_guide_text($guidance['documentation'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card"><h3>Accounting treatment</h3><p><?php echo jg_category_guide_text($guidance['accounting_treatment'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card"><h3>Tax and legal review</h3><p><?php echo jg_category_guide_text($guidance['tax_legal_notes'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card"><h3>Controls and reviewer checks</h3><p><?php echo jg_category_guide_text($guidance['controls'] ?? ''); ?></p></article>
                        <article class="admin-category-guide-card is-wide"><h3>References and governing documents</h3><div class="admin-category-guide-references"><?php jg_category_guide_references((string) ($guidance['references'] ?? '')); ?></div></article>
                    </div>

                    <aside class="admin-category-guide-disclaimer">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
                        <div><strong>Internal code, practical guidance</strong><p>The code identifies Jenang Gemi’s own chart of accounts. It is not assumed to have the same meaning in another company or government chart. Tax and employment notes are review prompts, not a substitute for advice on the specific transaction.</p></div>
                    </aside>

                    <footer class="admin-category-guide-footer">
                        <div><strong>See something outdated?</strong><p>Edit every section in Accounting → Settings → Categories. Changes update both this page and the hover explanation.</p></div>
                        <a class="admin-ghost-btn" href="../profit-loss/?settings=categories&amp;category_id=<?php echo (int) ($category['id'] ?? 0); ?>">Open Accounting settings</a>
                    </footer>
                <?php endif; ?>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script('../'); ?>
<script type="module" src="./category-guide.js?v=<?php echo urlencode($guideJsVersion ?: '1'); ?>"></script>
</body>
</html>
