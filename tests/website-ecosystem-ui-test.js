const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const expect = (condition, message) => {
  if (!condition) throw new Error(message);
};

const navigation = read('admin-nav.php');
const dashboard = read('dashboard/index.php');
const styles = read('admin.css');
const edPages = read('ed4/pages.css');
const script = read('admin.js');
const affiliateProgram = read('affiliate-program/index.php');
const ecosystemStyles = styles.slice(
  styles.indexOf('/* Website ecosystem hub:'),
  styles.indexOf('/* Sliding metric selectors', styles.indexOf('/* Website ecosystem hub:'))
);
const campaignPanel = dashboard.slice(
  dashboard.indexOf('data-view-panel="home"'),
  dashboard.indexOf('data-view-panel="ad-view"')
);
const sidebarSource = navigation.slice(
  navigation.indexOf('function render_admin_sidebar('),
  navigation.indexOf('function render_admin_mobile_sidebar_script(')
);
const websitePanel = dashboard.slice(
  dashboard.indexOf('data-view-panel="website"'),
  dashboard.indexOf('data-view-panel="hard-set"')
);

const navMap = JSON.parse(read('navigation-map.json'));
expect(['campaigns', 'affiliates', 'website'].every(id => navMap.pages.some(page => page.id === id && page.area === 'growth')), 'Campaigns, affiliates and storefronts must be grouped under Growth.');
// Websites board: the storefronts are sliding site tabs above Analytics / Items for sale / Discounts.
expect(websitePanel.includes('role="tablist" aria-label="Site"'), 'Websites must show the two storefronts as site tabs.');
expect(websitePanel.includes('data-website-tab="analytics"') && websitePanel.includes('data-website-tab="items"') && websitePanel.includes('data-website-tab="discounts"'), 'Each site must have its Analytics, Items for sale and Discounts tabs.');
expect(websitePanel.includes('href="../blog-builder/"'), 'Websites must link to Blog studio.');
expect(!websitePanel.includes('Live web operations'), 'Website ecosystem must not show a redundant live status.');
expect(websitePanel.includes('href="../dashboard/?view=campaigns"'), 'Website ecosystem must link to Campaigns.');
expect(websitePanel.includes('data-dashboard-view-link="home"'), 'Campaigns must retain same-page dashboard navigation.');
expect(websitePanel.includes('href="../affiliate-program/"'), 'Website ecosystem must link to Affiliates.');
expect(websitePanel.includes('data-website-open="jenang_gemi"'), 'Jenang Gemi website analytics destination must remain available.');
expect(websitePanel.includes('data-website-open="zero"'), 'ZERO website analytics destination must remain available.');
expect(edPages.includes('.ed-ws-sites') && edPages.includes('.ed-ws-link'), 'Site tabs and growth shortcuts must have dedicated visual styling.');
expect(!ecosystemStyles.includes('#78e09a'), 'Website ecosystem must not use the previous green status accent.');
expect(!ecosystemStyles.includes('rgba(9, 12, 17'), 'Website ecosystem cards must use neutral grayscale surfaces.');
expect(campaignPanel.includes('data-view-switch="website"'), 'Campaigns must provide a back button to Website.');
expect(affiliateProgram.includes('<h1>Affiliate performance</h1>') && !affiliateProgram.includes('g-crumb'), 'Affiliates must show the 4.0 board title without its own back caption (the shell provides Back).');
expect(affiliateProgram.includes('href="../affiliate-profiles/"'), 'Affiliates must link to the affiliate directory.');
expect(/@media \(max-width: 767px\) \{[^@]*\.ed-ws-sites/.test(edPages), 'Websites must include a compact phone layout for the site tabs.');
// Picking another site clears the tab, and an unknown tab falls back to the site's first one:
// Analytics for the two brand sites, Overview for the Zero Foods hub.
expect(script.includes("if (button.dataset.websiteOpen !== state.website.site) state.website.tab = '';") && script.includes('if (!tabs.includes(state.website.tab)) state.website.tab = tabs[0];'), 'Picking another site must open its first tab.');
expect(/jenang_gemi: \['analytics',/.test(script) && /\n\s+zero: \['analytics',/.test(script), 'Picking a brand site must open its Analytics, as on the board.');
expect(/zero_foods: \['hub_overview',/.test(script) && websitePanel.includes('data-website-open="zero_foods"'), 'The Zero Foods hub must be a site of its own and open on its overview.');
expect(edPages.includes(":root:not([data-admin-theme='light']) .ed-ws-logo.is-zero"), 'The black ZERO logo must be inverted on the dark theme only, so it stays readable in both.');

console.log('Website ecosystem UI checks passed.');
