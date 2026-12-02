const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const html = fs.readFileSync(path.join(root, 'dashboard/index.php'), 'utf8');
const js = fs.readFileSync(path.join(root, 'admin.js'), 'utf8');
const css = fs.readFileSync(path.join(root, 'admin.css'), 'utf8');
const chromeJs = fs.readFileSync(path.join(root, 'admin-chrome.js'), 'utf8');

const kpiIndex = html.indexOf('class="admin-ad-view-kpis"');
const chartIndex = html.indexOf('class="admin-panel admin-ad-view-trend-panel"');
const workspaceIndex = html.indexOf('class="admin-ad-view-workspace"');
const liveAdsIndex = html.indexOf('class="admin-panel admin-ad-view-live-panel"');
const detailIndex = html.indexOf('class="admin-panel admin-ad-view-detail-panel"');
const chartSurfaceIndex = html.indexOf('class="admin-chart-surface"', chartIndex);
assert(liveAdsIndex > workspaceIndex && chartIndex > liveAdsIndex, 'The selected-ad chart must sit beside the Live Ads list.');
assert(kpiIndex > chartIndex && chartSurfaceIndex > kpiIndex, 'The seven KPI controls must sit inside and on top of the chart.');
assert(detailIndex > chartSurfaceIndex, 'Profitability must follow the Live Ads and chart workspace.');

for (const metric of ['impressions', 'clicks', 'broad_orders', 'broad_items', 'expense', 'net_revenue', 'net_roas']) {
  assert(html.includes(`data-ad-view-summary-metric="${metric}"`), `Missing selectable ${metric} KPI card.`);
}
assert(!html.includes('Find a live ad'), 'The obsolete live-ad search must stay removed.');
assert(!html.includes('Setup tools'), 'The obsolete setup tools must stay removed.');
assert(html.includes('data-ad-view-timeframe="today"'), 'Today must be an explicit Ad View timeframe.');
assert(js.includes("startDate: getDateKeyForTimezone()"), 'Ad View must initialize on today.');
assert(js.includes("selectedMetrics.length >= 4"), 'The chart must enforce its four-metric limit.');
assert(js.includes("row.campaign_key === state.adView.selectedCampaignKey"), 'KPIs and chart data must follow the selected campaign.');
assert(js.includes('admin-ad-view-credit-breakdown'), 'Ad balances must share one compact breakdown card.');
assert(html.includes('data-ad-view-credit-alert-dialog'), 'Ad credit must provide a settings popup for per-account alert triggers.');
for (const account of ['jenang-gemi-shopee', 'zero-shopee', 'zfit-shopee']) {
  assert(html.includes(`name="${account}"`), `Missing credit alert trigger for ${account}.`);
}
assert(js.includes("action: 'save_credit_alerts'"), 'Credit alert triggers must persist through the Ad View API.');
assert(js.includes('account.credit_alert_active'), 'Ad credit balances must use their server-calculated alert state.');
assert(js.includes("[data-dashboard-nav-section=\"ad-view\"]"), 'The Ad View sidebar icon must receive the low-credit state.');
assert(chromeJs.includes('action=credit_alert_status'), 'Shared admin pages must also refresh the Ad View sidebar alert.');
assert(css.includes('admin-ad-credit-alert-flash'), 'Low-credit balances and the sidebar icon must flash repeatedly.');
assert(!js.includes('<section class="admin-ad-view-shopee-metrics">'), 'Selected-ad details must not repeat the seven Shopee metrics.');
assert(js.includes('AD_VIEW_AUTO_SYNC_INTERVAL_MS = 5 * 60 * 1000'), 'Ad View must automatically sync every five minutes.');
assert(js.includes('AD_VIEW_ATTRIBUTION_REFRESH_DAYS = 8'), 'Ad View must refresh Shopee’s trailing attribution window.');
assert(js.includes('state.adView.startDate < trailingAttributionStart'), 'Background sync must include visible prior days that Shopee can re-attribute.');
assert(!js.includes('const syncStartDate = background ? today : state.adView.startDate'), 'Background sync must not refresh only today.');
assert(js.includes('scheduleAdViewAutoSync();'), 'Loading Ad View must schedule a background Shopee sync.');
assert(js.includes("AD_VIEW_PREFERENCES_STORAGE_KEY = 'jg-dashboard-ad-view-preferences-v1'"), 'Ad View must use a versioned browser-local preference record.');
assert(js.includes('const adViewPreferences = readAdViewPreferences();'), 'Ad View must restore saved preferences before initializing state.');
for (const preference of ['account', 'timeframe', 'startDate', 'endDate', 'selectedMetrics', 'compareA', 'compareB', 'selectedCampaignKey']) {
  assert(js.includes(`${preference}: state.adView.${preference}`), `Ad View must persist ${preference}.`);
}
assert(js.includes('persistAdViewPreferences();'), 'Ad View control changes must save their state for hard refreshes.');
assert(js.includes('estimateAdViewQuarterHourMetrics'), 'Hourly Shopee data must be presented in quarter-hour hover intervals.');
assert(js.includes('Math.round(hourlyTotal * (factorBefore + factor))'), 'Quarter-hour count estimates must use cumulative allocation.');
assert(js.includes('- Math.round(hourlyTotal * factorBefore)'), 'Quarter-hour count buckets must not duplicate an hourly integer total.');
for (let hourlyTotal = 0; hourlyTotal <= 25; hourlyTotal += 1) {
  const buckets = [0, 1, 2, 3].map((quarter) => (
    Math.round(hourlyTotal * ((quarter + 1) / 4))
    - Math.round(hourlyTotal * (quarter / 4))
  ));
  assert.equal(buckets.reduce((sum, value) => sum + value, 0), hourlyTotal, `Quarter-hour buckets must preserve an hourly total of ${hourlyTotal}.`);
}
{
  // ShopeeAds board (Chart, kind line): straight segments from point to point, so adjacent zero-count
  // buckets stay on the baseline and nothing overshoots it.
  const start = js.indexOf('const drawAdViewMetricChart');
  const body = js.slice(start, js.indexOf('const renderAdViewKpis', start));
  assert(body.includes('else ctx.lineTo(x, y);') && !body.includes('bezierCurveTo('), 'Ad View trends must be straight segments, as the board draws them, so zero buckets stay on the baseline without overshoot.');
  assert(body.includes('const valueY = (metric, value) => padding.top + chartHeight - ((value / maxByMetric[metric]) * chartHeight);'), 'A zero value must sit exactly on the plot baseline.');
}
assert(js.includes("'<small>15 min estimate</small>'"), 'Estimated 15-minute values must disclose their hourly source without a verbose tooltip.');
assert(js.includes('currentHourBlockMinutes / elapsedHourMinutes'), 'The active quarter-hour block must use its share of the elapsed hour.');
assert(js.includes('minute / elapsedHourMinutes'), 'Quarter-hour count allocation must track the preceding share of the hour.');
assert(!js.includes('Number.isFinite(row.startPosition)'), 'Quarter-hour resets must not be drawn as separate spike curves.');
const adChartStart = js.indexOf('const drawAdViewMetricChart');
const adChartEnd = js.indexOf('const renderAdViewKpis', adChartStart);
assert(adChartStart >= 0 && adChartEnd > adChartStart, 'The Ad View chart renderer must exist.');
assert(js.slice(adChartStart, adChartEnd).includes('metricPoints:'), 'Each Ad View hover interval must carry its own metric markers.');
assert(js.includes('const marks = point.metricPoints || point.columnPoints'), 'Hover markers are drawn on the chart overlay for the hovered interval only.');
assert(js.slice(adChartStart, adChartEnd).includes("chartRendererState.set(canvas, () => drawAdViewMetricChart(canvas, rows, selectedMetrics))"), 'Hover markers come from the latest chart rows: every redraw stores fresh hover points.');
assert(js.includes('ctx.arc(point.x, mark.y, 4.5, 0, Math.PI * 2)'), 'The hovered interval must be marked directly on each current curve.');
assert(!js.includes('tooltipLabel: `${state.adView.startDate}'), 'Quarter-hour tooltips must not repeat the already-selected date.');
assert(js.includes("result.cac = result.broad_items > 0 ? result.expense / result.broad_items : 0"), 'CAC must use attributed units sold.');
assert(js.includes('Ad cost ÷ attributed units sold'), 'The CAC card must explain its unit-based calculation.');
assert(js.includes("net_revenue: 'Net revenue received'"), 'Ad View must use seller-received net revenue.');
assert(js.includes('result.net_roas = result.net_revenue_available'), 'Ad View ROAS must use seller-received net revenue.');
assert(!html.includes('data-ad-view-summary-metric="broad_gmv"'), 'Shopee sale value must not be a headline Ad View metric.');
assert(html.includes('Shopee-attributed sales × the actual seller net-to-gross ratio'), 'Ad View must explain its order-backed net revenue estimate.');

console.log('Ad View UI tests passed.');
