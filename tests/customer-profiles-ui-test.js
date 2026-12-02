const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const page = fs.readFileSync(path.join(root, 'customer-profiles/index.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'customer-profiles/customer-profiles.js'), 'utf8');
const directPage = fs.readFileSync(path.join(root, 'whatsapp-orders/index.php'), 'utf8');
const directScript = fs.readFileSync(path.join(root, 'whatsapp-orders.js'), 'utf8');
const ordersPage = fs.readFileSync(path.join(root, 'dashboard/index.php'), 'utf8');
const dashboardScript = fs.readFileSync(path.join(root, 'admin.js'), 'utf8');
const navigation = fs.readFileSync(path.join(root, 'admin-nav.php'), 'utf8');
const sidebarSource = navigation.slice(navigation.indexOf('function render_admin_sidebar('), navigation.indexOf('function render_admin_sidebar_item('));

const expect = (condition, message) => { if (!condition) throw new Error(message); };

expect(['new', 'returning', 'loyal', 'champion'].every((key) => page.includes(`data-profile-segment-kpi="${key}"`)), 'Customer Profiles tiles are the four segments (Customers board).');
expect(page.includes('Where customers come back') && page.includes('New and returning customers'), 'Customer Profiles shows the board\'s two charts.');
expect(!page.includes('customer-profiles-hero') && page.includes('customer-profiles-toolbar'), 'Customer Profiles must open as a compact internal tool without a marketing hero card.');
expect(page.includes('data-profile-search') && page.includes('data-profile-segment-filter') && page.includes('data-profile-channel-filter'), 'Customer directory must be searchable and filterable.');
expect(script.includes('filteredProfiles') && script.includes('repeatOnly'), 'Customer profile filters must drive the directory.');
expect(directPage.includes('name="sales_channel"') && directPage.includes('value="walk_in"'), 'Direct Orders must expose WhatsApp and walk-in channel selection.');
expect(directScript.includes("state.salesChannel === 'walk_in'") && directScript.includes('Complete walk-in sale'), 'Walk-in order entry must remove shipping requirements and expose a completion action.');
expect(ordersPage.includes('<h3>All orders</h3>') && ordersPage.includes('Loading marketplace, partner, WhatsApp, website, and walk-in orders'), 'All Orders must retain its unified all-channel scope.');
expect(ordersPage.includes('data-customer-lifecycle') && ordersPage.includes('href="../customer-profiles/"'), 'The homepage must expose a clickable Customer Lifecycle chart linked to Customer Profiles.');
expect(ordersPage.includes('Customers grouped by their distinct order count'), 'The homepage lifecycle chart must state that its grain is customer orders.');
expect(dashboardScript.includes('lifecycle_chart') && dashboardScript.includes('profiled_orders') && dashboardScript.includes('item rows are collapsed first'), 'The homepage chart must render the order-grain lifecycle payload and explain the denominator.');
// 4.0 Main board: the card is "Repeat orders · Share from returning customers", with monthly bars.
expect(ordersPage.includes('data-repeat-order-chart') && ordersPage.includes('Repeat orders') && ordersPage.includes('Share from returning customers'), 'The homepage must place a monthly repeat-customer order chart beside Customer Lifecycle.');
expect(dashboardScript.includes('repeat_order_trend') && dashboardScript.includes('repeat_customer_orders') && dashboardScript.includes('identified marketplace orders this month are repeat'), 'The repeat-order chart must show marketplace-only monthly trend data and the current-month numerator and denominator.');
expect(ordersPage.includes('Shopee, TikTok and Tokopedia orders with a known buyer') && ordersPage.includes('partner, website, WhatsApp and walk-in orders are excluded'), 'The repeat-order chart must explain its marketplace allowlist, exclusions, and stable-identity denominator.');
expect(JSON.parse(fs.readFileSync(path.join(root, 'navigation-map.json'), 'utf8')).pages.some(page => page.id === 'customers' && page.area === 'sales'), 'Customer profiles must be discoverable in Sales.');

console.log('customer profiles UI tests passed');
