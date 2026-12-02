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
$storeOpsBaseUrl = rtrim(jg_dashboard_env_value('JG_STORE_OPS_BASE_URL') ?: (string) (jg_dashboard_load_local_config()['store_ops_base_url'] ?? 'https://store.jenanggemi.com'), '/');
$apiDocs = [
    ['API Ingest', 'GET', $ingestBaseUrl . '/', 'Root service identity and reachability.', 'ok, service'],
    ['API Ingest', 'GET', $ingestBaseUrl . '/health', 'Health probe for the ingest deployment.', 'ok, service'],
    ['Sales', 'GET', $ingestBaseUrl . '/sales/summary?year=YYYY&setup_token=[redacted]', 'Yearly marketplace rollup used by the executive overview.', 'months, months[].accounts, months[].platforms, accounts, platforms, products, totals'],
    ['Sales', 'GET', $ingestBaseUrl . '/sales/orders?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD&setup_token=[redacted]', 'Item-level marketplace orders for the Orders page.', 'timestamp, order_id, sku, quantity, net seller revenue, marketplace fees, contact fields'],
    ['Sales', 'GET', $ingestBaseUrl . '/sales/sync?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD&setup_token=[redacted]', 'Date-range backfill for all configured marketplace APIs.', 'sync.accounts[], stored order count, refreshed sales summary'],
    ['Sales', 'GET', $ingestBaseUrl . '/sales/recalculate?year=YYYY&setup_token=[redacted]', 'Retroactively rebuilds normalized revenue, items, and rollups from raw marketplace JSON already stored locally.', 'recalculate.scanned, recalculate.recalculated, months, totals'],
    ['Shopee', 'GET', $ingestBaseUrl . '/shopee/auth/status?account=ACCOUNT&setup_token=[redacted]', 'Shopee authorization status for a marketplace account.', 'status.shop_id, token flags, token expiry'],
    ['Shopee', 'GET', $ingestBaseUrl . '/shopee/orders/listed?account=ACCOUNT&setup_token=[redacted]', 'Listed Shopee orders currently used as order feed health.', 'orders[]'],
    ['Store Ops', 'GET', $storeOpsBaseUrl . '/api/orders/', 'Protected Store Ops orders route. A 401 still means the route exists.', 'Authenticated order payload'],
    ['Store Ops', 'GET', $storeOpsBaseUrl . '/store-home.js', 'Store Ops deployed frontend asset checked for live-order marker.', 'deployment marker only'],
    ['Dashboard Proxy', 'GET', '../api/sales/?year=YYYY', 'Authenticated dashboard proxy for sales summary plus SKU enrichment.', 'sales summary + products.syrup_flavors'],
    ['Dashboard Proxy', 'GET', '../api/api-health/?run=1', 'Runs all configured API and database probes.', 'summary, checks, failures'],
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

                <main class="admin-layout">
                    <section class="g-card g-sync-strip" aria-label="Unattended marketplace sync" data-marketplace-sync-status>
                        <div class="admin-note-card"><strong>24/7 sync</strong><span>Loading the latest unattended marketplace sync run.</span></div>
                    </section>

                    <div class="ed-row ed-row-2">
                        <section class="g-card">
                            <div class="g-card-head">
                                <div><h2>Backfill seller revenue</h2><p>Pull exact revenue for a date range</p></div>
                                <small data-backfill-status>Ready</small>
                            </div>
                            <div class="g-backfill-grid">
                                <label class="g-field" for="backfill-start-date"><span>Start date</span><input id="backfill-start-date" class="admin-date-input" type="date" data-backfill-start-date></label>
                                <label class="g-field" for="backfill-end-date"><span>End date</span><input id="backfill-end-date" class="admin-date-input" type="date" data-backfill-end-date></label>
                            </div>
                            <div class="admin-note-stack g-notes" data-backfill-output>
                                <div class="admin-note-card"><strong>Scope</strong><span>Runs API Ingest for Shopee and TikTok over these dates, then refreshes order rows and FIFO cost allocations.</span></div>
                            </div>
                            <div class="g-card-actions"><button type="button" class="ed-btn is-primary" data-backfill-run>Run backfill</button></div>
                        </section>

                        <section class="g-card">
                            <div class="g-card-head"><div><h2>WhatsApp webhook</h2><p>Paste these into Meta when connecting the WhatsApp Business number</p></div></div>
                            <dl class="g-kv">
                                <div><dt>Callback URL</dt><dd><code><?php echo htmlspecialchars($whatsappWebhookUrl, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="ed-btn is-quiet is-small" data-copy-value="<?php echo htmlspecialchars($whatsappWebhookUrl, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                                <div><dt>Config file</dt><dd><code><?php echo htmlspecialchars($configPath, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="ed-btn is-quiet is-small" data-copy-value="<?php echo htmlspecialchars($configPath, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                                <div><dt>Config keys</dt><dd><code>whatsapp_verify_token · whatsapp_app_secret · conversion_webhook_secret</code></dd><dd></dd></div>
                                <div><dt>Fallback webhook</dt><dd><code><?php echo htmlspecialchars($conversionWebhookUrl, ENT_QUOTES, 'UTF-8'); ?></code></dd><dd><button type="button" class="ed-btn is-quiet is-small" data-copy-value="<?php echo htmlspecialchars($conversionWebhookUrl, ENT_QUOTES, 'UTF-8'); ?>">Copy</button></dd></div>
                            </dl>
                        </section>
                    </div>

                    <section class="g-table-card">
                        <div class="g-table-head">
                            <div><h2>Known ingest and proxy APIs</h2><p>Ingest base <code><?php echo htmlspecialchars($ingestBaseUrl, ENT_QUOTES, 'UTF-8'); ?></code> from config · tokens are never shown · also watched by API health</p></div>
                            <span class="g-grow"></span>
                            <label class="g-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg><input type="search" placeholder="Area, path or field" aria-label="Filter APIs" data-api-filter></label>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack g-api-table">
                                <thead><tr><th scope="col">Area</th><th scope="col">Method</th><th scope="col">Endpoint</th><th scope="col">What it is for</th><th scope="col">Fields used</th></tr></thead>
                                <tbody data-api-rows>
                                    <?php foreach ($apiDocs as $apiDoc): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($apiDoc[0], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td class="g-cell-muted g-cell-mono"><?php echo htmlspecialchars($apiDoc[1], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><code class="g-wrap-code"><?php echo htmlspecialchars($apiDoc[2], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                        <td><?php echo htmlspecialchars($apiDoc[3], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="g-cell-fields"><?php echo htmlspecialchars($apiDoc[4], ENT_QUOTES, 'UTF-8'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr class="g-empty-row" data-api-empty hidden><td colspan="5"><div class="g-table-empty"><strong>No APIs match</strong><span>Try an area, a path or a field name.</span></div></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="g-table-foot"><span><?php echo count($apiDocs); ?> endpoints · the ingest service has no OpenAPI listing, so this list comes from config and code</span></div>
                    </section>

                    <section class="g-table-card">
                        <div class="g-table-head">
                            <div><h2>Overview formulas and sources</h2><p>From the sales audit block, so formula changes apply to stored orders without a new backfill</p></div>
                            <span class="g-grow"></span>
                            <span class="g-caption" data-calculation-audit-status>Loading audit</span>
                        </div>
                        <div class="g-table-scroll">
                            <table class="g-table is-stack g-audit-table">
                                <thead><tr><th scope="col">Metric</th><th scope="col">Now</th><th scope="col">Meaning</th><th scope="col">Formula</th><th scope="col">Source fields</th></tr></thead>
                                <tbody data-calculation-audit-metrics>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                    <tr class="g-skel-row"><td colspan="5"><span class="ed-skel"></span></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <details class="g-details">
                            <summary>Field provenance, raw integrity and API calls</summary>
                            <div class="g-details-grid">
                                <div class="admin-note-stack g-notes" data-financial-source-audit><div class="admin-note-card"><strong>JSON field provenance</strong><span>Loading marketplace revenue source paths.</span></div></div>
                                <div class="admin-note-stack g-notes" data-raw-integrity-audit><div class="admin-note-card"><strong>Raw integrity</strong><span>Loading raw JSON recompute deltas.</span></div></div>
                                <div class="admin-note-stack g-notes" data-calculation-audit-apis><div class="admin-note-card"><strong>Revenue source</strong><span>Seller-received money comes from API Ingest stored order facts and marketplace rollups, not customer-paid gross revenue.</span></div></div>
                            </div>
                            <p class="g-caption">Returned by <code>../api/sales/?year=<?php echo htmlspecialchars($dashboardPrefetchYear, ENT_QUOTES, 'UTF-8'); ?>&amp;refresh=1&amp;audit=1</code>.</p>
                        </details>
                    </section>

                    <div class="ed-row ed-row-2">
                        <section class="g-card">
                            <div class="g-card-head"><div><h2>Order code format</h2><p>Keep the code on the first line so it still matches when customers add text below</p></div></div>
                            <div class="g-code-parts">
                                <div><span>Source</span><strong>FB YT TK IG</strong></div>
                                <div><span>Product</span><strong>JGB JGJ</strong></div>
                                <div><span>Pack</span><strong>15 30 60</strong></div>
                                <div><span>Flavour</span><strong>OR KL VA GU</strong></div>
                            </div>
                            <dl class="g-kv is-compact">
                                <div><dt>Pattern</dt><dd><code>(FB|YT|TK|IG)(JGB|JGJ)(15|30|60)(OR|KL|VA|GU)</code></dd></div>
                                <div><dt>Example</dt><dd><code class="g-strong-code">YTJGB30GU</code></dd></div>
                            </dl>
                        </section>

                        <section class="g-card">
                            <div class="g-card-head"><div><h2>Test a WhatsApp message</h2><p>Check the parser before connecting Meta</p></div></div>
                            <div class="g-parser">
                                <label class="g-field"><span class="ed-sr">Incoming WhatsApp text</span><textarea id="message-test-input" class="admin-sandbox-textarea" spellcheck="false" rows="6">YTJGB30GU

Halo Admin Jenang Gemi, saya ingin order Jenang Gemi Bubur.
Rasa yang dipilih: Gula Aren
Paket yang dipilih: 30 Sachet</textarea></label>
                                <div class="admin-note-stack g-notes" data-parser-output>
                                    <div class="admin-note-card"><strong>Status</strong><span>Waiting for a test message.</span></div>
                                </div>
                            </div>
                            <div class="g-card-actions">
                                <button type="button" class="ed-btn is-primary" data-parser-run>Test parser</button>
                                <button type="button" class="ed-btn" data-parser-fill>Load example</button>
                            </div>
                        </section>
                    </div>
                </main>
            </div>
        </div>
    </div>
    <div class="g-toast" data-copy-toast role="status" aria-live="polite" hidden></div>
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
            const status = document.querySelector('[data-calculation-audit-status]');
            const metricsBody = document.querySelector('[data-calculation-audit-metrics]');
            const apiList = document.querySelector('[data-calculation-audit-apis]');
            const syncStatusNode = document.querySelector('[data-marketplace-sync-status]');
            const sourceAuditNode = document.querySelector('[data-financial-source-audit]');
            const rawIntegrityNode = document.querySelector('[data-raw-integrity-audit]');
            if (!status || !metricsBody || !apiList || !syncStatusNode || !sourceAuditNode || !rawIntegrityNode) return;

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char]));
            const listFields = (fields) => Array.isArray(fields) ? fields.map((field) => `<code>${escapeHtml(field)}</code>`).join(' ') : '';

            window.fetch('../api/sales/?year=<?php echo urlencode($dashboardPrefetchYear); ?>&refresh=1&audit=1', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            })
                .then((response) => response.json())
                .then((data) => {
                    const calculations = data && typeof data === 'object' ? data.calculations || {} : {};
                    const metrics = calculations.metrics || {};
                    const currentValues = calculations.current_values || {};
                    const apiCalls = Array.isArray(calculations.upstream_api_calls) ? calculations.upstream_api_calls : [];
                    const financialSources = Array.isArray(calculations.financial_source_summary) ? calculations.financial_source_summary : [];
                    const rawIntegrity = calculations.raw_integrity && typeof calculations.raw_integrity === 'object' ? calculations.raw_integrity : {};
                    const syncStatus = data && typeof data === 'object' && data.sync_status ? data.sync_status : {};
                    const formatIdr = (value) => `Rp${Number(value || 0).toLocaleString('id-ID')}`;
                    const formatMetricValue = (key, value) => ['revenue', 'net_revenue', 'gross_revenue', 'marketplace_fees', 'cogs', 'gross_profit', 'average_order_value'].includes(key)
                        ? formatIdr(value)
                        : Number(value || 0).toLocaleString('id-ID');
                    const componentsFor = (key) => {
                        const row = currentValues[key] || {};
                        const components = Array.isArray(row.components) ? row.components : [];
                        return components.map((component) => `<span class="admin-code-block">${escapeHtml(component.path || '')}: ${escapeHtml(formatMetricValue(key, component.value || 0))}</span>`).join(' ');
                    };
                    const metricRows = Object.entries(metrics).map(([key, metric]) => `
                        <tr>
                            <td><strong>${escapeHtml(key.replace(/_/g, ' '))}</strong></td>
                            <td>${escapeHtml(formatMetricValue(key, currentValues[key]?.value || 0))}</td>
                            <td>${escapeHtml(metric.definition || '')}</td>
                            <td>${escapeHtml(currentValues[key]?.formula || metric.formula || '')}</td>
                            <td>${componentsFor(key) || listFields(metric.dashboard_json_paths || metric.field_precedence || [])}</td>
                        </tr>
                    `).join('');
                    metricsBody.innerHTML = metricRows || '<tr><td colspan="5" class="admin-empty">No calculation metadata returned.</td></tr>';
                    apiList.innerHTML = apiCalls.map((api) => `
                        <div class="admin-note-card">
                            <strong>${escapeHtml(api.name || api.endpoint || 'API call')}</strong>
                            <span><span class="admin-code-block">${escapeHtml(api.method || 'GET')} ${escapeHtml(api.endpoint || '')}</span> ${escapeHtml(api.used_for || '')}</span>
                            <span>${listFields(api.json_paths || [])}</span>
                        </div>
                    `).join('') || '<div class="admin-note-card"><strong>API calls</strong><span>No API call metadata returned.</span></div>';
                    syncStatusNode.innerHTML = `
                        <div class="admin-note-card">
                            <strong>24/7 Sync</strong>
                            <span>${syncStatus.ok ? 'Fresh' : 'Needs attention'} • ${escapeHtml(syncStatus.message || 'No sync status returned.')}</span>
                            <span><span class="admin-code-block">mode: ${escapeHtml(syncStatus.mode || '-')}</span> <span class="admin-code-block">finished_at: ${escapeHtml(syncStatus.finished_at || '-')}</span> <span class="admin-code-block">age_seconds: ${escapeHtml(syncStatus.age_seconds ?? '-')}</span></span>
                        </div>
                        ${(Array.isArray(syncStatus.accounts) ? syncStatus.accounts : []).map((account) => `
                            <div class="admin-note-card">
                                <strong>${escapeHtml(account.platform || 'marketplace')} • ${escapeHtml(account.account_key || 'account')}</strong>
                                <span>${account.skipped
                                    ? `Skipped • ${escapeHtml(account.reason || 'Not configured.')}`
                                    : account.ok
                                        ? `Synced • ${escapeHtml(Number(account.fetched || 0).toLocaleString('id-ID'))} fetched • ${escapeHtml(Number(account.stored || 0).toLocaleString('id-ID'))} stored`
                                        : `Action required • ${escapeHtml(account.error || 'Marketplace sync failed.')}`}</span>
                            </div>
                        `).join('')}
                    `;
                    sourceAuditNode.innerHTML = financialSources.slice(0, 18).map((source) => `
                        <div class="admin-note-card">
                            <strong>${escapeHtml(source.metric || 'metric')} • ${escapeHtml(source.platform || 'platform')} / ${escapeHtml(source.account_key || 'account')}</strong>
                            <span><span class="admin-code-block">${escapeHtml(source.path || 'missing')}</span> ${escapeHtml(source.source || '')}</span>
                            <span>${escapeHtml(Number(source.orders || 0).toLocaleString('id-ID'))} orders • ${escapeHtml(formatMetricValue(source.metric || '', source.value || 0))}</span>
                        </div>
                    `).join('') || '<div class="admin-note-card"><strong>JSON Field Provenance</strong><span>No financial source rows returned yet. Run /sales/recalculate or wait for the next sync to populate raw-order provenance.</span></div>';
                    rawIntegrityNode.innerHTML = Object.entries(rawIntegrity).map(([metric, row]) => `
                        <div class="admin-note-card">
                            <strong>${escapeHtml(metric.replace(/_/g, ' '))}</strong>
                            <span><span class="admin-code-block">rollup: ${escapeHtml(formatMetricValue(metric, row.rollup_value || 0))}</span> <span class="admin-code-block">raw: ${escapeHtml(formatMetricValue(metric, row.raw_recomputed_value || 0))}</span> <span class="admin-code-block">delta: ${escapeHtml(formatMetricValue(metric, row.delta || 0))}</span></span>
                        </div>
                    `).join('') || '<div class="admin-note-card"><strong>Raw Integrity</strong><span>No raw integrity rows returned.</span></div>';
                    status.textContent = calculations.generated_at ? `Generated ${calculations.generated_at}` : 'Audit loaded';
                })
                .catch((error) => {
                    status.textContent = 'Audit unavailable';
                    metricsBody.innerHTML = `<tr><td colspan="5" class="admin-empty">${escapeHtml(error.message || 'Unable to load calculation audit.')}</td></tr>`;
                });
        })();

        (() => {
            const startDate = document.querySelector('[data-backfill-start-date]');
            const endDate = document.querySelector('[data-backfill-end-date]');
            const backfillButton = document.querySelector('[data-backfill-run]');
            const backfillStatus = document.querySelector('[data-backfill-status]');
            const backfillOutput = document.querySelector('[data-backfill-output]');
            const formatDate = (date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(date);
            if (startDate && endDate && backfillButton && backfillStatus && backfillOutput) {
                const today = new Date();
                const yesterday = new Date(today);
                yesterday.setDate(today.getDate() - 1);
                if (!startDate.value) startDate.value = formatDate(yesterday);
                if (!endDate.value) endDate.value = formatDate(today);

                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                }[char]));

                backfillButton.addEventListener('click', async () => {
                    const payload = {
                        start_date: startDate.value,
                        end_date: endDate.value
                    };
                    backfillButton.disabled = true;
                    backfillStatus.textContent = 'Running';
                    backfillOutput.innerHTML = '<div class="admin-note-card"><strong>Status</strong><span>Backfill is running. Shopee escrow detail can take a while.</span></div>';

                    try {
                        const response = await fetch('../api/orders/', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        const data = await response.json();
                        if (!response.ok || data.ok === false) {
                            throw new Error(data.message || data.error || 'Backfill failed.');
                        }
                        const orders = Array.isArray(data.orders) ? data.orders : [];
                        backfillStatus.textContent = 'Complete';
                        backfillOutput.innerHTML = `
                            <div class="admin-note-card">
                                <strong>Backfilled</strong>
                                <span>${orders.length} order item rows from ${escapeHtml(data.start_date)} to ${escapeHtml(data.end_date)}.</span>
                            </div>
                            <div class="admin-note-card">
                                <strong>Next</strong>
                                <span>Open the Executive Dashboard Orders page to inspect revenue, COGS, and FIFO PO allocations.</span>
                            </div>
                        `;
                    } catch (error) {
                        backfillStatus.textContent = 'Failed';
                        backfillOutput.innerHTML = `
                            <div class="admin-note-card">
                                <strong>Error</strong>
                                <span>${escapeHtml(error.message || 'Backfill failed.')}</span>
                            </div>
                        `;
                    } finally {
                        backfillButton.disabled = false;
                    }
                });
            }
        })();

        (() => {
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

            const render = (html) => {
                output.innerHTML = html;
            };

            const testParser = () => {
                const text = textarea.value.trim();
                const match = text.match(/\b(FB|YT|TK|IG)(JGB|JGJ)(15|30|60)(OR|KL|VA|GU)\b/i);

                if (!match) {
                    render(`
                        <div class="admin-note-card">
                            <strong>Status</strong>
                            <span>Code not found. The webhook would ignore this message until one of the expected order codes appears inside it.</span>
                        </div>
                    `);
                    return;
                }

                const sourceCode = match[1].toUpperCase();
                const productCode = match[2].toUpperCase();
                const packSize = match[3];
                const flavorCode = match[4].toUpperCase();
                const orderCode = match[0].toUpperCase();

                render(`
                    <div class="admin-note-card">
                        <strong>Status</strong>
                        <span>Matched successfully. This message would be stored as a real conversion.</span>
                    </div>
                    <div class="admin-note-card">
                        <strong>Order code</strong>
                        <span class="admin-code-block">${orderCode}</span>
                    </div>
                    <div class="admin-note-card">
                        <strong>Decoded</strong>
                        <span>${maps.source[sourceCode]} • ${maps.product[productCode]} • ${packSize} Sachet • ${maps.flavor[flavorCode]}</span>
                    </div>
                `);
            };

            runButton.addEventListener('click', testParser);
            document.querySelectorAll('[data-copy-value]').forEach((button) => button.addEventListener('click', async () => {
                const toast = document.querySelector('[data-copy-toast]');
                try { await navigator.clipboard.writeText(button.dataset.copyValue || ''); toast.textContent = 'Copied'; toast.classList.remove('is-error'); }
                catch (_error) { toast.textContent = 'Copy is not available in this browser'; toast.classList.add('is-error'); }
                toast.hidden = false;
                clearTimeout(toast.hideTimer);
                toast.hideTimer = setTimeout(() => { toast.hidden = true; }, 1800);
            }));
            const apiFilter = document.querySelector('[data-api-filter]');
            apiFilter?.addEventListener('input', () => {
                const term = apiFilter.value.trim().toLowerCase();
                let shown = 0;
                document.querySelectorAll('[data-api-rows] > tr:not([data-api-empty])').forEach((row) => {
                    const match = !term || row.textContent.toLowerCase().includes(term);
                    row.hidden = !match;
                    if (match) shown += 1;
                });
                document.querySelector('[data-api-empty]').hidden = shown > 0;
            });
            fillButton.addEventListener('click', () => {
                textarea.value = exampleMessage;
                testParser();
            });
        })();
    </script>
</body>
</html>
