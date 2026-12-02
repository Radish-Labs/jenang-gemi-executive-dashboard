<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/admin-nav.php';
jg_admin_require_auth();

$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
$dashboardPrefetchYear = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y');
$whatsappWebhookUrl = 'https://jenanggemi.com/whatsapp-webhook.php';
$conversionWebhookUrl = 'https://jenanggemi.com/conversion-webhook.php';
$configPath = '/public_html/whatsapp-config.local.php';
$ingestBaseUrl = jg_dashboard_marketplace_api_base_url();
$ingestBaseLabel = preg_replace('#^https?://#', '', rtrim($ingestBaseUrl, '/'));
// Paths only (the ingest base is named above the table); tokens are never shown.
$apiDocs = [
    ['API Ingest', 'GET', '/', 'Service identity and reachability', 'ok, service'],
    ['API Ingest', 'GET', '/health', 'Health probe for the ingest deployment', 'ok, service'],
    ['Sales', 'GET', '/sales/summary?year=', 'Yearly rollup for the overview', 'months, accounts, totals'],
    ['Sales', 'GET', '/sales/orders?start_date&end_date', 'Item-level orders for All orders', 'order_id, sku, net revenue'],
    ['Sales', 'GET', '/sales/sync?start_date&end_date', 'Date-range backfill for every API', 'sync.accounts, stored'],
    ['Sales', 'GET', '/sales/recalculate?year=', 'Rebuilds rollups from stored raw JSON', 'scanned, recalculated'],
    ['Shopee', 'GET', '/shopee/auth/status?account=', 'Shopee authorization for one account', 'shop_id, token expiry'],
    ['Shopee', 'GET', '/shopee/orders/listed?account=', 'Listed orders, used as feed health', 'orders'],
    ['Store Ops', 'GET', '/api/orders/', 'Protected orders route; 401 means it exists', 'order payload'],
    ['Store Ops', 'GET', '/store-home.js', 'Deployed frontend, checked for the live marker', 'deployment marker'],
    ['Dashboard', 'GET', '../api/sales/?year=', 'Proxy for the sales summary with SKU details', 'summary, syrup_flavors'],
    ['Dashboard', 'GET', '../api/api-health/?run=1', 'Runs every API and database probe', 'summary, checks, failures'],
];
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>API Ingest Workspace | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('back-dash'); ?>
    <link rel="prefetch" href="../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>" as="fetch">
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
</head>
<body class="admin-body is-dashboard ed-growth">
    <div class="admin-app admin-app-suite admin-app-lab">
        <div class="admin-shell">
            <?php render_admin_sidebar('back-dash'); ?>

            <div class="admin-shell-main">
                <header class="admin-topbar">
                    <div class="admin-topbar-left g-titletab">
                        <div class="admin-topbar-brand"><h1>Marketplace connections</h1></div>
                    </div>
                    <div class="admin-topbar-actions" data-admin-home-chrome>
                        <div class="g-top-actions">
                            <a class="ed-frame-btn" href="../api-health/">API health</a>
                        </div>
                        <?php render_admin_topbar_action_buttons(); ?>
                    </div>
                </header>

                <main class="admin-layout g-connections">
                    <section class="g-card g-sync-strip" aria-label="Unattended marketplace sync" data-marketplace-sync-status>
                        <span class="g-sync-state"><i aria-hidden="true"></i>24/7 sync</span><span class="g-sync-note">Loading the latest unattended run…</span>
                    </section>

                    <section class="g-card g-col-5 g-backfill">
                        <div class="g-card-head">
                            <div><h2>Backfill seller revenue</h2><p>Pull exact revenue for a date range</p></div>
                            <small data-backfill-status>Ready</small>
                        </div>
                        <div class="g-backfill-grid">
                            <label class="g-field" for="backfill-start-date"><span>Start date</span><span class="g-date-field"><span class="g-date-text" data-date-text>–</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><input id="backfill-start-date" class="g-date-native" type="date" data-backfill-start-date></span></label>
                            <label class="g-field" for="backfill-end-date"><span>End date</span><span class="g-date-field"><span class="g-date-text" data-date-text>–</span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5.5h12a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7.5a2 2 0 0 1 2-2zM4 10h16M8.5 3.5v4M15.5 3.5v4"/></svg><input id="backfill-end-date" class="g-date-native" type="date" data-backfill-end-date></span></label>
                        </div>
                        <div class="g-progress" data-backfill-progress hidden role="status"><span>Backfill running · Shopee escrow detail can take a while</span><i><b></b></i></div>
                        <p class="g-info-note" data-backfill-output><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM12 11v5M12 8h.01"/></svg><span>Runs API Ingest for Shopee and TikTok over these dates, then refreshes order rows and FIFO cost allocations.</span></p>
                        <div class="g-card-actions"><button type="button" class="ed-btn is-primary" data-backfill-run>Run backfill</button></div>
                    </section>

                    <section class="g-card g-col-7">
                        <div class="g-card-head"><div><h2>WhatsApp webhook</h2><p>Paste these into Meta when connecting the WhatsApp Business number</p></div></div>
                        <dl class="g-kv g-hook">
                            <div><dt>Callback URL</dt><dd><code><?php echo htmlspecialchars($whatsappWebhookUrl, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="g-copy-btn is-small" data-copy-value="<?php echo htmlspecialchars($whatsappWebhookUrl, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                            <div><dt>Config file</dt><dd><code><?php echo htmlspecialchars($configPath, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="g-copy-btn is-small" data-copy-value="<?php echo htmlspecialchars($configPath, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                            <div><dt>Config keys</dt><dd><code>whatsapp_verify_token · whatsapp_app_secret · conversion_webhook_secret</code></dd><dd></dd></div>
                            <div><dt>Fallback webhook</dt><dd><code><?php echo htmlspecialchars($conversionWebhookUrl, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="g-copy-btn is-small" data-copy-value="<?php echo htmlspecialchars($conversionWebhookUrl, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                        </dl>
                    </section>

                    <section class="g-table-card g-col-12">
                        <div class="g-table-head">
                            <div><h2>Known ingest and proxy APIs</h2><p>Ingest base <?php echo htmlspecialchars($ingestBaseLabel, ENT_QUOTES, 'UTF-8'); ?> from config · tokens are never shown · also watched by API health</p></div>
                            <span class="g-grow"></span>
                            <label class="g-search is-220"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Area, path or field" aria-label="Area, path or field" data-api-filter></label>
                        </div>
                        <div class="g-table-scroll g-api-scroll">
                            <table class="g-table is-stack g-api-table">
                                <thead><tr><th scope="col" class="g-w-118">Area</th><th scope="col" class="g-w-70">Method</th><th scope="col" class="g-w-300">Path</th><th scope="col">What it is for</th><th scope="col">Fields used</th></tr></thead>
                                <tbody data-api-rows>
                                    <?php foreach ($apiDocs as $apiDoc): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($apiDoc[0], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td class="g-cell-muted"><?php echo htmlspecialchars($apiDoc[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="g-cell-mono g-wrap-code"><?php echo htmlspecialchars($apiDoc[2], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($apiDoc[3], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="g-cell-mono g-cell-muted g-cell-fields"><?php echo htmlspecialchars($apiDoc[4], ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr class="g-empty-row" data-api-empty hidden><td colspan="5"><div class="g-table-empty"><strong>No APIs match</strong><span>Try an area, a path or a field name.</span></div></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span><?php echo count($apiDocs); ?> endpoints · the ingest service has no OpenAPI listing, so this list comes from config and code</span></div>
                    </section>

                    <section class="g-table-card g-col-12">
                        <div class="g-table-head">
                            <div><h2>Overview formulas and sources</h2><p>From the sales audit block, so formula changes apply to stored orders without a new backfill</p></div>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack g-audit-table">
                                <thead><tr><th scope="col" class="g-w-150">Metric</th><th scope="col">Meaning</th><th scope="col" class="g-w-290">Formula</th><th scope="col" class="g-w-200">Source</th><th scope="col" class="is-num g-w-110">Now</th></tr></thead>
                                <tbody data-calculation-audit-metrics>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span data-calculation-audit-status>Loading audit</span></div>
                    </section>

                    <section class="g-card g-col-5">
                        <div class="g-card-head"><div><h2>Order code format</h2><p>Keep the code on the first line so it still matches when customers add text below</p></div></div>
                        <div class="g-code-parts">
                            <div><span>Source</span><strong>YT</strong><small>FB YT TK IG</small></div>
                            <div><span>Product</span><strong>JGB</strong><small>JGB JGJ</small></div>
                            <div><span>Pack</span><strong>30</strong><small>15 30 60</small></div>
                            <div><span>Flavour</span><strong>GU</strong><small>OR KL VA GU</small></div>
                        </div>
                        <div class="g-code-example">Example<b>YTJGB30GU</b></div>
                    </section>

                    <section class="g-card g-col-7">
                        <div class="g-card-head"><div><h2>Test a WhatsApp message</h2><p>Check the parser before connecting Meta</p></div></div>
                        <div class="g-parser">
                            <label class="g-field"><span class="ed-sr">Incoming WhatsApp text</span><textarea id="message-test-input" class="admin-sandbox-textarea" spellcheck="false" rows="5">YTJGB30GU
Halo Admin Jenang Gemi, saya ingin order Jenang Gemi Bubur.
Rasa yang dipilih: Gula Aren
Paket yang dipilih: 30 Sachet</textarea></label>
                            <div class="g-parse-result" data-parser-output role="status" aria-live="polite"><strong><i aria-hidden="true"></i>Waiting for a test</strong></div>
                        </div>
                        <div class="g-card-actions">
                            <button type="button" class="ed-btn is-primary" data-parser-run>Test parser</button>
                            <button type="button" class="ed-btn" data-parser-fill>Load example</button>
                        </div>
                    </section>
                </main>
            </div>
        </div>
    </div>
    <?php render_admin_notification_drawer(); ?>
    <?php render_admin_chrome_script(); ?>
    <script>
        (() => {
            window.addEventListener('load', () => {
                window.fetch('../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                }).catch(() => {});
            }, { once: true });
        })();

        (() => {
            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
            const zone = { timeZone: 'Asia/Jakarta' };
            const clock = (date) => new Intl.DateTimeFormat('en-GB', { ...zone, hour: '2-digit', minute: '2-digit', hour12: false }).format(date).replace(':', '.');

            /* ---------- 24/7 sync strip and the formulas table, from the sales audit block ---------- */
            const status = document.querySelector('[data-calculation-audit-status]');
            const metricsBody = document.querySelector('[data-calculation-audit-metrics]');
            const syncStatusNode = document.querySelector('[data-marketplace-sync-status]');
            const METRIC_NAMES = { revenue: 'Revenue', gross_revenue: 'Gross revenue', net_revenue: 'Net seller revenue', orders: 'Orders', items: 'Items', average_order_value: 'Average order', marketplace_fees: 'Marketplace fees', cogs: 'Cost of goods', gross_profit: 'Gross profit' };
            const MONEY = ['revenue', 'net_revenue', 'gross_revenue', 'marketplace_fees', 'cogs', 'gross_profit', 'average_order_value'];
            // Compact Rupiah from Rp 1M (Rp 612.4M), full below it (Rp 25.392); counts in id-ID (24.118).
            const metricValue = (key, value) => {
                const n = Number(value || 0);
                if (!MONEY.includes(key)) return n.toLocaleString('id-ID');
                const abs = Math.abs(n);
                if (abs >= 1e9) return `Rp ${(n / 1e9).toFixed(abs >= 1e11 ? 0 : 1)}B`;
                if (abs >= 1e6) return `Rp ${(n / 1e6).toFixed(abs >= 1e8 ? 0 : 1)}M`;
                return `Rp ${Math.round(n).toLocaleString('id-ID')}`;
            };
            if (status && metricsBody && syncStatusNode) {
                window.fetch('../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>&refresh=1&audit=1', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                    .then((response) => response.json())
                    .then((data) => {
                        const calculations = data && typeof data === 'object' ? data.calculations || {} : {};
                        const metrics = calculations.metrics || {};
                        const currentValues = calculations.current_values || {};
                        const sync = data && typeof data === 'object' && data.sync_status ? data.sync_status : {};
                        const accounts = Array.isArray(sync.accounts) ? sync.accounts : [];
                        const stored = accounts.reduce((sum, account) => sum + Number(account.stored || 0), 0);
                        const failing = accounts.filter((account) => !account.ok && !account.skipped);
                        // finished_at arrives as ISO 8601 (often UTC, "+00:00"); show the Jakarta wall time.
                        const finishedDate = /[zZ]|[+-]\d\d:?\d\d$/.test(String(sync.finished_at || '')) ? new Date(sync.finished_at) : null;
                        const finished = finishedDate && !Number.isNaN(finishedDate.getTime())
                            ? new Intl.DateTimeFormat('en-GB', { ...zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).format(finishedDate)
                            : (String(sync.finished_at || '').match(/\d{2}:\d{2}:\d{2}/)?.[0] || '–');
                        const chip = (key, value) => `<span class="g-sync-chip">${escapeHtml(key)}<b>${escapeHtml(value)}</b></span>`;
                        const healthy = Boolean(sync.ok) && !failing.length;
                        syncStatusNode.innerHTML = `
                            <span class="g-sync-state${healthy ? '' : ' is-bad'}"><i aria-hidden="true"></i>${healthy ? '24/7 sync is running' : '24/7 sync needs attention'}</span>
                            <span class="g-sync-note">${escapeHtml(sync.message || 'No sync status returned.')}${accounts.length ? ` · ${accounts.length} account${accounts.length === 1 ? '' : 's'}` : ''}${stored ? ` · ${stored.toLocaleString('id-ID')} orders stored` : ''}${failing.length ? ` · <span class="is-bad-text">${failing.map((account) => escapeHtml(account.account_key || account.platform)).join(', ')} failed</span>` : ''}</span>
                            <span class="g-sync-chips">${chip('mode', sync.mode || '–')}${chip('finished_at', finished)}${chip('age', sync.age_seconds === undefined || sync.age_seconds === null ? '–' : `${Number(sync.age_seconds).toLocaleString('id-ID')} s`)}</span>`;
                        const rows = Object.entries(metrics).map(([key, metric]) => `
                            <tr>
                                <td><strong>${escapeHtml(METRIC_NAMES[key] || key.replace(/_/g, ' '))}</strong></td>
                                <td>${escapeHtml(metric.definition || '')}</td>
                                <td class="g-cell-mono">${escapeHtml(currentValues[key]?.formula || metric.formula || '')}</td>
                                <td class="g-cell-mono g-cell-muted g-wrap-code">${escapeHtml((metric.dashboard_json_paths || metric.field_precedence || []).join(', '))}</td>
                                <td class="is-num" data-label="Now">${escapeHtml(metricValue(key, currentValues[key]?.value || 0))}</td>
                            </tr>`).join('');
                        metricsBody.innerHTML = rows || '<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty"><strong>No formulas returned</strong><span>The sales audit block came back empty.</span></div></td></tr>';
                        const generated = calculations.generated_at ? new Date(String(calculations.generated_at).replace(' ', 'T') + (/[zZ]|[+-]\d\d:?\d\d$/.test(calculations.generated_at) ? '' : '+07:00')) : new Date();
                        status.textContent = `Audit loaded ${Number.isNaN(generated.getTime()) ? clock(new Date()) : clock(generated)} WIB`;
                    })
                    .catch((error) => {
                        status.textContent = 'Audit unavailable';
                        syncStatusNode.innerHTML = '<span class="g-sync-state is-bad"><i aria-hidden="true"></i>24/7 sync status unavailable</span>';
                        metricsBody.innerHTML = `<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty is-error"><strong>The audit could not load</strong><span>${escapeHtml(error.message || 'Unable to load calculation audit.')}</span></div></td></tr>`;
                    });
            }

            /* ---------- backfill: date fields read "01 Nov 2026" and open the native picker ---------- */
            const startDate = document.querySelector('[data-backfill-start-date]');
            const endDate = document.querySelector('[data-backfill-end-date]');
            const backfillButton = document.querySelector('[data-backfill-run]');
            const backfillStatus = document.querySelector('[data-backfill-status]');
            const backfillOutput = document.querySelector('[data-backfill-output]');
            const backfillProgress = document.querySelector('[data-backfill-progress]');
            const isoDay = (date) => new Intl.DateTimeFormat('en-CA', zone).format(date);
            const showDate = (input) => {
                const text = input.closest('.g-date-field')?.querySelector('[data-date-text]');
                if (!text) return;
                const date = input.value ? new Date(`${input.value}T00:00:00Z`) : null;
                text.textContent = date ? new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(date).replace('Sept', 'Sep') : 'Pick a date';
            };
            [startDate, endDate].forEach((input) => {
                if (!input) return;
                input.addEventListener('change', () => showDate(input));
                input.addEventListener('click', () => { try { input.showPicker?.(); } catch (_) { /* older browsers open their own picker */ } });
            });
            const setNote = (html, tone = '') => {
                backfillOutput.className = `g-info-note${tone ? ` ${tone}` : ''}`;
                backfillOutput.querySelector('span').innerHTML = html;
            };
            if (startDate && endDate && backfillButton && backfillStatus && backfillOutput) {
                const today = new Date();
                if (!startDate.value) startDate.value = isoDay(new Date(today.getTime() - 864e5));
                if (!endDate.value) endDate.value = isoDay(today);
                showDate(startDate);
                showDate(endDate);
                backfillButton.addEventListener('click', async () => {
                    backfillButton.disabled = true;
                    backfillButton.textContent = 'Running…';
                    backfillStatus.textContent = 'Running';
                    backfillStatus.className = 'is-warn-text';
                    if (backfillProgress) backfillProgress.hidden = false;
                    try {
                        const response = await fetch('../api/orders/', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ start_date: startDate.value, end_date: endDate.value }) });
                        const data = await response.json();
                        if (!response.ok || data.ok === false) throw new Error(data.message || data.error || 'Backfill failed.');
                        const orders = Array.isArray(data.orders) ? data.orders : [];
                        backfillStatus.textContent = 'Complete';
                        backfillStatus.className = 'is-good-text';
                        setNote(`Backfilled ${orders.length.toLocaleString('id-ID')} order item rows from ${escapeHtml(data.start_date)} to ${escapeHtml(data.end_date)}. Open All orders to check revenue, cost of goods and FIFO allocations.`);
                    } catch (error) {
                        backfillStatus.textContent = 'Failed';
                        backfillStatus.className = 'is-bad-text';
                        setNote(escapeHtml(error.message || 'Backfill failed.'), 'is-error');
                    } finally {
                        backfillButton.disabled = false;
                        backfillButton.textContent = 'Run backfill';
                        if (backfillProgress) backfillProgress.hidden = true;
                    }
                });
            }

            /* ---------- copy buttons: the label says Copied for a moment ---------- */
            document.querySelectorAll('[data-copy-value]').forEach((button) => button.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(button.dataset.copyValue || ''); button.textContent = 'Copied'; }
                catch (_error) { button.textContent = 'Copy failed'; }
                clearTimeout(button.resetTimer);
                button.resetTimer = setTimeout(() => { button.textContent = 'Copy'; }, 1600);
            }));

            /* ---------- API filter ---------- */
            const apiFilter = document.querySelector('[data-api-filter]');
            apiFilter?.addEventListener('input', () => {
                const term = apiFilter.value.trim().toLowerCase();
                let shown = 0;
                document.querySelectorAll('[data-api-rows] > tr:not([data-api-empty])').forEach((row) => {
                    const match = !term || row.textContent.toLowerCase().includes(term);
                    row.hidden = !match;
                    if (match) shown += 1;
                });
                const empty = document.querySelector('[data-api-empty]');
                empty.hidden = shown > 0;
                empty.querySelector('strong').textContent = `Nothing matches “${apiFilter.value.trim()}”`;
            });

            /* ---------- WhatsApp parser ---------- */
            const textarea = document.getElementById('message-test-input');
            const output = document.querySelector('[data-parser-output]');
            const runButton = document.querySelector('[data-parser-run]');
            const fillButton = document.querySelector('[data-parser-fill]');
            if (!textarea || !output || !runButton || !fillButton) return;
            const exampleMessage = `YTJGB30GU
Halo Admin Jenang Gemi, saya ingin order Jenang Gemi Bubur.
Rasa yang dipilih: Gula Aren
Paket yang dipilih: 30 Sachet`;
            const maps = {
                source: { FB: 'Facebook', YT: 'YouTube', TK: 'TikTok', IG: 'Instagram' },
                product: { JGB: 'Jenang Gemi Bubur', JGJ: 'Jenang Gemi Jamu' },
                flavor: { OR: 'Original', KL: 'Klepon', VA: 'Vanilla', GU: 'Gula Aren' }
            };
            const testParser = () => {
                const match = textarea.value.trim().match(/\b(FB|YT|TK|IG)(JGB|JGJ)(15|30|60)(OR|KL|VA|GU)\b/i);
                if (!match) {
                    output.className = 'g-parse-result is-bad';
                    output.innerHTML = '<strong><i aria-hidden="true"></i>No order code found</strong><span>The webhook would ignore this message until one of the order codes appears in it.</span>';
                    return;
                }
                const code = match[0].toUpperCase();
                const row = (key, value) => `<span class="g-parse-row">${key}<b>${escapeHtml(value)}</b></span>`;
                output.className = 'g-parse-result is-good';
                output.innerHTML = `<strong><i aria-hidden="true"></i>Matched ${escapeHtml(code)}</strong>${row('Source', maps.source[match[1].toUpperCase()])}${row('Product', maps.product[match[2].toUpperCase()])}${row('Pack', `${match[3]} sachets`)}${row('Flavour', maps.flavor[match[4].toUpperCase()])}`;
            };
            runButton.addEventListener('click', testParser);
            textarea.addEventListener('input', () => { output.className = 'g-parse-result'; output.innerHTML = '<strong><i aria-hidden="true"></i>Waiting for a test</strong>'; });
            fillButton.addEventListener('click', () => { textarea.value = exampleMessage; testParser(); });
            testParser();
        })();
    </script>
</body>
</html>
