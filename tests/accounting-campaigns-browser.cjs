// Campaigns on ad spend, in a real browser: the entry form, bills, details and activity of Accounting, and the page
// "Ads without a campaign" with the other marketing costs below. The pages are the real ones, the API is tests/fixtures/accounting-campaigns.cjs.
//   PLAYWRIGHT_MODULE and CHROMIUM_PATH say where they are when they are not in the usual place.
const assert = require('node:assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const { start, AD_IDS, NEEDED } = require('./fixtures/accounting-campaigns.cjs');

const DESKTOP = { width: 1440, height: 1000 };
const PHONE = { width: 390, height: 844 };
const servers = [];
let browser;

const visit = async (options, viewport = DESKTOP) => {
  const server = await start(options);
  servers.push(server);
  const context = await browser.newContext({ viewport, timezoneId: 'Asia/Jakarta', isMobile: viewport.width < 768, hasTouch: viewport.width < 768 });
  const page = await context.newPage();
  page.setDefaultTimeout(10000);
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  await page.route('**/*', (route) => (route.request().url().startsWith(server.base) ? route.continue() : route.abort()));
  await page.clock.setFixedTime(new Date('2026-12-28T05:00:00Z'));
  const { store } = server;
  const accounting = async (query = '') => {
    await page.goto(`${server.base}/profit-loss/${query}`);
    await page.locator('.admin-accounting-ledger-row').first().waitFor();
    await page.waitForTimeout(250);
  };
  const openPage = async (query = '') => {
    await page.goto(`${server.base}/accounting-campaigns/${query}`);
    await page.waitForFunction(() => !document.querySelector('.fin-ledger-skeleton') || !document.querySelector('[data-campaigns-connect]').hidden);
  };
  const posts = (action) => store.posts.filter((body) => !action || body.action === action);
  const links = (kind, row) => Object.fromEntries((store.links.get(`${kind}:${row.id}`) || []).map((link) => [link.campaign_code, link.amount]));
  return { page, store, errors, accounting, openPage, posts, links, base: server.base };
};

const form = (page) => page.locator('#accounting-entry');
const chooseCategory = async (scope, id) => {
  const box = scope.locator('[data-accounting-category-combobox]').first();
  await box.locator('[data-accounting-category-trigger]').click();
  await box.locator(`[data-accounting-category-option="${id}"]`).click();
};
const chooseBrand = (page, name) => form(page).locator('[data-accounting-seg="brand"] button', { hasText: name }).click();
const chooseCampaign = async (page, host, words, row = null) => {
  const trigger = (row === null ? host : host.locator(`[data-campaign-row="${row}"]`)).locator('[data-campaign-trigger]').first();
  await trigger.click();
  await page.keyboard.type(words);
  await page.keyboard.press('Enter');
};
const fillExpense = async (page, amount) => {
  await form(page).locator('[data-accounting-amount]').fill(String(amount));
  await form(page).locator('[data-accounting-account-select]').first().selectOption('1');
  await form(page).locator('[name="counterparty_name"]').fill('Meta Platforms');
};
const text = async (locator) => (await locator.innerText()).replace(/\s+/g, ' ').trim();
const until = async (check, message) => {
  for (let tries = 0; tries < 80; tries += 1) {
    if (await check()) return;
    await new Promise((resolve) => setTimeout(resolve, 50));
  }
  assert.fail(message);
};
// Marketing that is not ads: a creator, a bill of an agency that is half paid and has a campaign for a part, and gifts.
const otherCosts = (store) => ({
  creator: store.add('transaction', store.transaction('2026-12-14', 61000, 17, 'Rara Kitchen', 'ZERO')),
  agency: store.add('bill', store.bill('2026-12-01', '2026-12-10', 3000000, 17, 'Creator Collective', 'General / Shared', 'CC-19', 1500000), [{ campaign_code: 'ZERO-0012', amount: 1000000 }]),
  gifts: store.add('transaction', store.transaction('2026-10-08', 320000, 17, 'Budi Santoso', 'Jenang Gemi'))
});
const noSideways = (page, name) => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
  .then((extra) => assert.ok(extra <= 0, `${name} is ${extra}px wider than the screen.`));

const tests = {
  'the Campaign part follows the Profit & loss setting of the category': async () => {
    const { page, accounting, errors } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    assert.equal(await host.isVisible(), false, 'Nothing before a category is chosen.');
    for (const id of AD_IDS) {
      await chooseCategory(form(page), id);
      assert.equal(await host.isVisible(), true);
      assert.doesNotMatch(await text(host), /Optional/);
    }
    await chooseCategory(form(page), 17);
    assert.match(await text(host), /Optional/, 'Marketing costs may have a campaign, and need none.');
    await chooseCategory(form(page), 25);
    assert.equal(await host.isVisible(), false, 'Rent has no campaign.');
    assert.deepEqual(errors, []);
  },

  'an expense for ads needs a campaign, and the keyboard is enough to choose it': async () => {
    const { page, accounting, posts, store } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    await chooseCategory(form(page), 11);
    await chooseBrand(page, 'ZERO');
    await fillExpense(page, 1250000);
    await form(page).locator('[data-accounting-save]').click();
    assert.equal(await host.locator('[data-campaign-error]').innerText(), NEEDED);
    assert.equal(await page.evaluate(() => document.activeElement.hasAttribute('data-campaign-trigger')), true, 'The next thing to do has the focus.');
    assert.equal(posts().length, 0, 'Nothing was sent.');

    await page.keyboard.type('zero'); // the first letter opens the list
    const offered = await host.locator('[data-campaign-option]').evaluateAll((nodes) => nodes.map((node) => node.dataset.campaignOption));
    assert.deepEqual(offered, ['ZERO-0012', 'ZERO-0014', 'ZERO-0009'], 'Only campaigns of the brand.');
    await page.keyboard.press('Escape');
    await page.keyboard.type('drops');
    await page.keyboard.press('Enter');
    assert.match(await text(host), /Zero Drops launch ZERO-0014/);
    assert.equal(posts().length, 0, 'Enter in the list chooses and does not save the form.');
    assert.equal(await host.locator('[data-campaign-error]').isVisible(), false);
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('create_transaction').length === 1, 'The expense was not sent.');
    assert.deepEqual(posts()[0].campaign_allocations, [{ campaign_code: 'ZERO-0014', amount: 1250000 }]);
    assert.equal(posts()[0].campaign_exempt, undefined);
    assert.equal(store.transactions.at(-1).amount, 1250000);
  },

  'a split: evenly, typed, in percent, and it follows the amount': async () => {
    const { page, accounting, posts } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    const amounts = () => host.locator('[data-campaign-amount]').evaluateAll((nodes) => nodes.map((node) => node.value));
    const rest = () => text(host.locator('[data-campaign-rest]'));
    await chooseCategory(form(page), 14);
    await chooseBrand(page, 'Shared');
    await fillExpense(page, 1000001);
    await host.locator('[data-campaign-mode="split"]').click();
    await chooseCampaign(page, host, 'ramadan', 0);
    await page.keyboard.press('Enter'); // the focus went to the next empty row
    await page.keyboard.type('bubur');
    await page.keyboard.press('Enter');
    assert.deepEqual(await amounts(), ['500.001', '500.000'], 'Evenly, and not one rupiah is lost.');
    await host.locator('[data-campaign-add]').click();
    await page.keyboard.type('fiber');
    await page.keyboard.press('Enter');
    assert.deepEqual(await amounts(), ['333.334', '333.334', '333.333']);
    assert.equal(await rest(), 'Everything is assigned');

    await form(page).locator('[data-accounting-amount]').fill('2000000');
    assert.deepEqual(await amounts(), ['666.667', '666.667', '666.666'], 'A split that covers everything follows a new amount.');
    await host.locator('[data-campaign-row="0"] [data-campaign-amount]').fill('100000');
    assert.equal(await rest(), 'Not assigned Rp 566.667');
    await host.locator('[data-campaign-row="0"] [data-campaign-amount]').fill('9000000');
    assert.match(await rest(), /^Too much/);
    await form(page).locator('[data-accounting-save]').click();
    assert.match(await host.locator('[data-campaign-error]').innerText(), /more than the amount/);
    assert.equal(posts().length, 0);

    await host.locator('[data-campaign-row="2"] [data-campaign-remove]').click();
    await host.locator('[data-campaign-unit="percent"]').click();
    await host.locator('[data-campaign-row="0"] [data-campaign-amount]').fill('33,3');
    await host.locator('[data-campaign-row="1"] [data-campaign-amount]').fill('50');
    assert.equal(await rest(), 'Not assigned Rp 334.000');
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('create_transaction').length === 1, 'The split was not sent.');
    assert.deepEqual(posts()[0].campaign_allocations, [{ campaign_code: 'ZERO-0012', amount: 666000 }, { campaign_code: 'JG-0003', amount: 1000000 }], 'The rest may stay open.');
  },

  'another brand clears a campaign that does not fit, and says so': async () => {
    const { page, accounting } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    await chooseCategory(form(page), 11);
    await chooseCampaign(page, host, 'ramadan');
    await chooseBrand(page, 'ZERO');
    assert.match(await text(host), /Ramadan syrup/, 'It fits, so it stays.');
    await chooseBrand(page, 'Jenang Gemi');
    assert.equal(await host.locator('[data-campaign-note]').innerText(), 'Cleared Ramadan syrup: it does not belong to Jenang Gemi.');
    assert.match(await text(host), /Choose campaign/);
  },

  'the campaigns may arrive first, and a refresh keeps what is typed': async () => {
    const { page, store, base } = await visit();
    let release;
    store.hold = { activity_ledger: new Promise((resolve) => { release = resolve; }) };
    await page.goto(`${base}/profit-loss/`);
    await page.waitForFunction(() => document.querySelector('[data-accounting-ledger-impact] option[value="no_campaign"]'));
    assert.equal(await page.locator('.fin-ledger-skeleton').isVisible(), true, 'Still loading is not the same as no entries.');
    release();
    await page.locator('.admin-accounting-ledger-row').first().waitFor();
    const host = page.locator('[data-accounting-campaign]');
    await chooseCategory(form(page), 11);
    await chooseBrand(page, 'ZERO');
    await fillExpense(page, 400000);
    await chooseCampaign(page, host, 'ramadan');
    await Promise.all([
      page.waitForResponse((response) => response.url().includes('action=activity_ledger') && response.url().includes('2026-11')),
      page.locator('[data-accounting-month-select]').selectOption('2026-11')
    ]);
    await page.waitForTimeout(300);
    assert.match(await text(host), /Ramadan syrup ZERO-0012/);
    assert.equal(await form(page).locator('[data-accounting-amount]').inputValue(), '400.000');
  },

  'what is typed while the page loads or refreshes stays, and is what gets saved': async () => {
    const { page, store, base, posts } = await visit();
    const host = page.locator('[data-accounting-campaign]');
    const entry = () => form(page).locator('form').evaluate((node) => Object.fromEntries(['category_id', 'brand', 'amount', 'account_id', 'counterparty_name'].map((name) => [name, node.elements[name].value])));
    const category = () => text(form(page).locator('[data-accounting-category-label]').first());
    const slowly = () => { let release; store.hold = { activity_ledger: new Promise((resolve) => { release = resolve; }) }; return release; };
    const arrived = async (release) => {
      const answer = page.waitForResponse((response) => response.url().includes('action=activity_ledger'));
      release();
      await answer;
      await page.waitForTimeout(300);
    };
    const save = async (count) => {
      await form(page).locator('[data-accounting-save]').click();
      await until(() => posts('create_transaction').length === count, 'The expense was not sent.');
      return posts('create_transaction').at(-1);
    };

    let release = slowly();
    await page.goto(`${base}/profit-loss/`);
    await form(page).locator('[data-accounting-account-select] option[value="1"]').first().waitFor({ state: 'attached' });
    await chooseCategory(form(page), 25);
    await fillExpense(page, 111000);
    await arrived(release);
    assert.deepEqual(await entry(), { category_id: '25', brand: 'General / Shared', amount: '111.000', account_id: '1', counterparty_name: 'Meta Platforms' }, 'Typed while the page was loading.');
    release = slowly();
    assert.equal((await save(1)).category_id, '25');

    await until(async () => (await entry()).amount === '', 'The form was not made empty for the next entry.');
    await chooseCategory(form(page), 11);
    await chooseBrand(page, 'ZERO');
    await fillExpense(page, 400000);
    await chooseCampaign(page, host, 'ramadan');
    await arrived(release);
    assert.deepEqual(await entry(), { category_id: '11', brand: 'ZERO', amount: '400.000', account_id: '1', counterparty_name: 'Meta Platforms' }, 'Typed while the page was refreshing after the first entry.');
    assert.equal(await category(), 'Marketing - Meta Ads', 'The field says what is saved.');
    assert.equal(await text(form(page).locator('[data-accounting-seg="brand"] [aria-checked="true"]')), 'ZERO');
    assert.match(await text(host), /Ramadan syrup ZERO-0012/);
    const saved = await save(2);
    assert.equal(saved.category_id, '11');
    assert.equal(saved.brand, 'ZERO');
    assert.deepEqual(saved.campaign_allocations, [{ campaign_code: 'ZERO-0012', amount: 400000 }]);
  },

  'a refresh keeps a new account that was chosen, and the total of a bill payment follows the open bills': async () => {
    const { page, store, accounting, posts } = await visit();
    const month = async (value) => {
      await Promise.all([
        page.waitForResponse((response) => response.url().includes('action=activity_ledger') && response.url().includes(value)),
        page.locator('[data-accounting-month-select]').selectOption(value)
      ]);
      await page.waitForTimeout(300);
    };
    await accounting();
    await month('2026-11'); // kept by the browser with the accounts of this moment
    await month('2026-12');
    store.newAccounts = ['BCA Payroll'];
    await chooseCategory(form(page), 25);
    await fillExpense(page, 90000);
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('create_transaction').length === 1, 'The expense was not sent.');
    await form(page).locator('[data-accounting-account-select] option[value="2"]').first().waitFor({ state: 'attached' });
    await form(page).locator('[data-accounting-account-select]').first().selectOption('2');
    await month('2026-11');
    assert.equal(await form(page).locator('[data-accounting-account-select]').first().inputValue(), '2', 'The older list of that month does not know the account yet.');

    const second = store.add('bill', store.bill('2026-12-12', '2026-12-31', 500000, 14, 'Kreatif Digital', 'Jenang Gemi', 'KD-130'));
    await month('2026-12');
    await page.locator('[data-accounting-mode-select]').selectOption('pay_bill');
    await form(page).locator('[data-accounting-bill-trigger]').click();
    await form(page).locator(`[data-accounting-bill-option="${store.openBill.id}"]`).check();
    await form(page).locator(`[data-accounting-bill-option="${second.id}"]`).check();
    assert.equal(await form(page).locator('[data-accounting-amount]').inputValue(), '2.350.000');
    Object.assign(second, { paid_amount: 500000, outstanding_amount: 0, status: 'paid' }); // by somebody else
    await month('2026-10');
    assert.equal(await form(page).locator('[data-accounting-amount]').inputValue(), '1.850.000');
  },

  'a bill can be marked as not for a campaign, with a reason': async () => {
    const { page, accounting, posts } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    await page.locator('[data-accounting-mode-select]').selectOption('bill_received');
    await chooseCategory(form(page), 11);
    await form(page).locator('[data-accounting-amount]').fill('330000');
    await form(page).locator('[name="counterparty_name"]').fill('Google Asia Pacific');
    await form(page).locator('[name="due_date"]').fill('2027-01-15');
    await host.locator('[data-campaign-mode="none"]').click();
    await form(page).locator('[data-accounting-save]').click();
    assert.match(await host.locator('[data-campaign-error]').innerText(), /short reason/);
    await host.getByText('Tax or fee').click();
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('create_bill').length === 1, 'The bill was not sent.');
    assert.deepEqual(posts()[0].campaign_exempt, { note: 'Tax or fee' });
    assert.equal(posts()[0].campaign_allocations, undefined);
  },

  'a refusal of the server is shown at the campaign, and the entry stays as typed': async () => {
    const { page, accounting, store, posts } = await visit();
    await accounting();
    const host = page.locator('[data-accounting-campaign]');
    await chooseCategory(form(page), 11);
    await fillExpense(page, 500000);
    await chooseCampaign(page, host, 'ramadan');
    store.campaigns = store.campaigns.filter((campaign) => campaign.code !== 'ZERO-0012');
    await form(page).locator('[data-accounting-save]').click();
    await until(() => host.locator('[data-campaign-error]').isVisible(), 'The refusal is not shown.');
    assert.match(await host.locator('[data-campaign-error]').innerText(), /does not know campaign ZERO-0012/);
    assert.equal(await form(page).locator('[data-accounting-amount]').inputValue(), '500.000');
    assert.equal(posts('create_transaction').length, 1);
    assert.equal(store.transactions.some((row) => row.amount === 500000), false);
  },

  'paying a bill puts the campaign on the bill first': async () => {
    const { page, accounting, posts, store, links } = await visit();
    await accounting();
    await page.locator('[data-accounting-mode-select]').selectOption('pay_bill');
    await form(page).locator('[data-accounting-bill-trigger]').click();
    await form(page).locator(`[data-accounting-bill-option="${store.openBill.id}"]`).check();
    await form(page).locator('[data-accounting-bill-trigger]').click();
    const host = page.locator('[data-accounting-bill-campaigns]');
    assert.match(await text(host), /Campaign for KD-121/);
    await form(page).locator('[data-accounting-account-select]').first().selectOption('1');
    await chooseCampaign(page, host, 'bubur');
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('mark_bill_paid').length === 1, 'The bill was not paid.');
    assert.deepEqual(posts().map((body) => body.action), ['save_campaign_allocations', 'mark_bill_paid']);
    assert.deepEqual(links('bill', store.openBill), { 'JG-0003': 1850000 });
    assert.equal(store.openBill.status, 'paid');
  },

  'paying a bill without touching its campaign sends only the payment': async () => {
    const { page, accounting, posts, store } = await visit();
    await accounting();
    await page.locator('[data-accounting-mode-select]').selectOption('pay_bill');
    await form(page).locator('[data-accounting-bill-trigger]').click();
    await form(page).locator(`[data-accounting-bill-option="${store.openBill.id}"]`).check();
    await form(page).locator('[data-accounting-bill-trigger]').click();
    await form(page).locator('[data-accounting-account-select]').first().selectOption('1');
    await form(page).locator('[data-accounting-save]').click();
    await until(() => posts('mark_bill_paid').length === 1, 'The bill was not paid.');
    assert.equal(posts().length, 1);
  },

  'details: campaigns, the open rest, and rows that cannot be edited': async () => {
    const { page, accounting, posts, store, links } = await visit();
    const block = page.locator('[data-accounting-drawer-campaign]');
    const now = block.locator('[data-accounting-campaign-now]');
    const open = async (key) => { await accounting(`?open=${key}`); await block.waitFor(); };

    await open(`transaction:${store.shared.id}`);
    assert.equal(await text(now), 'Ramadan syrup ZERO-0012 Rp 1.500.000 Not assigned Rp 900.000');

    for (const [key, row, words, expected] of [
      [`bill:${store.paidBill.id}`, store.paidBill, 'drops', { 'ZERO-0014': 5000000 }],
      [`transaction:${store.wallet.id}`, store.wallet, 'drops', { 'ZERO-0014': 950000 }]
    ]) {
      await open(key);
      assert.equal(await text(now), 'This ad spend has no campaign yet.');
      await block.locator('[data-accounting-campaign-edit]').click();
      await chooseCampaign(page, block, words);
      await block.locator('[data-accounting-campaign-save]').click();
      await until(() => Object.keys(links(key.split(':')[0], row)).length, `${key} was not saved.`);
      assert.deepEqual(links(key.split(':')[0], row), expected);
      await until(async () => /Zero Drops launch/.test(await text(now)), 'The details still show the old state.');
    }
    assert.ok(posts().every((body) => body.action === 'save_campaign_allocations'), 'The entries themselves were not edited.');
  },

  'a correction asks for the missing campaign, and rent does not need one': async () => {
    const { page, accounting, posts, store } = await visit();
    const drawer = page.locator('[data-accounting-drawer]');
    const block = page.locator('[data-accounting-drawer-campaign]');
    await accounting(`?open=transaction:${store.meta.id}`);
    await block.waitFor();
    await drawer.locator('[name="notes"]').fill('Checked');
    await drawer.locator('button[type="submit"]').click();
    assert.equal(await block.locator('[data-campaign-error]').innerText(), NEEDED);
    assert.equal(posts().length, 0);
    await chooseCategory(drawer, 25);
    assert.equal(await block.isVisible(), false);
    await chooseCategory(drawer, 11);
    await chooseCampaign(page, block, 'ramadan');
    await drawer.locator('button[type="submit"]').click();
    await until(() => posts('update_transaction').length === 1, 'The correction was not sent.');
    assert.deepEqual(posts()[0].campaign_allocations, [{ campaign_code: 'ZERO-0012', amount: 1100000 }]);
    assert.equal(posts()[0].notes, 'Checked');
  },

  'a refund asks for its order up front, other entries keep it among the details': async () => {
    const { page, accounting, errors } = await visit();
    await accounting();
    const order = form(page).locator('[name="order_no"]');
    const mode = (name) => page.locator('[data-accounting-mode-select]').selectOption(name);
    assert.equal(await order.isVisible(), false);
    await mode('customer_refund');
    assert.equal(await order.isVisible(), true, 'The order number is not hidden for a refund.');
    assert.match(await text(order.locator('xpath=ancestor::label')), /^Order number/);
    await order.fill('ZERO-1');
    if (process.env.PICTURES) await page.screenshot({ path: `${process.env.PICTURES}/refund.png` });
    await mode('expense_paid');
    assert.equal(await order.isVisible(), false, 'Back among the details.');
    assert.equal(await order.inputValue(), 'ZERO-1');
    assert.equal(await form(page).locator('[name="order_no"]').count(), 1);
    assert.deepEqual(errors, []);
  },

  'a refund for an order that nobody knows is said before it is saved': async () => {
    const { page, store, accounting, posts, errors } = await visit();
    await accounting();
    const asked = [];
    page.on('request', (request) => { if (request.url().includes('marketing_order_known')) asked.push(new URL(request.url()).searchParams.get('order_no')); });
    const problem = form(page).locator('[data-accounting-form-error]');
    const fill = async (mode, order) => {
      await page.locator('[data-accounting-mode-select]').selectOption(mode);
      await chooseCategory(form(page), 25);
      await fillExpense(page, 45000);
      await form(page).locator('[name="order_no"]').evaluate((input, value) => { input.value = value; }, order);
    };
    const save = async (count) => {
      await form(page).locator('[data-accounting-save]').click();
      await until(async () => (await text(page.locator('[data-accounting-form-status]'))) !== 'Saving...' && posts('create_transaction').length === count, `${count} entries should be sent.`);
      await page.waitForTimeout(150);
      return posts('create_transaction').at(-1)?.order_no;
    };
    await fill('customer_refund', '#ZEROWEB-1');
    await save(0);
    assert.equal(await problem.innerText(), 'No website, WhatsApp or marketplace order has the number #ZEROWEB-1. Correct it, or save again to keep it.');
    assert.equal(await page.evaluate(() => document.activeElement.name), 'order_no', 'The number can be corrected at once.');
    await page.keyboard.press('Home');
    await page.keyboard.press('Delete');
    assert.equal(await save(1), 'ZEROWEB-1');
    await fill('customer_refund', 'OLD-7');
    await save(1);
    assert.equal(await save(2), 'OLD-7', 'An order can be older than Executive, so the second press keeps the number.');
    await fill('customer_refund', '');
    await save(3);
    await fill('expense_paid', 'OLD-8');
    await save(4);
    assert.deepEqual(asked, ['#ZEROWEB-1', 'ZEROWEB-1', 'OLD-7'], 'Only the number of a refund is looked up.');
    store.offline = ['marketing_order_known'];
    await fill('customer_refund', 'OLD-9');
    assert.equal(await save(5), 'OLD-9', 'Without an answer the refund is saved.');

    const refund = store.add('transaction', store.transaction('2026-12-20', 45000, 25, 'Customer', 'ZERO', { type: 'refund', order_no: 'OLD-10' }));
    store.offline = [];
    await accounting(`?open=transaction:${refund.id}`);
    const drawer = page.locator('[data-accounting-drawer]');
    const correct = async (field, value, count) => {
      await drawer.locator(`[name="${field}"]`).evaluate((input, next) => { input.closest('details')?.setAttribute('open', ''); input.value = next; }, value);
      await drawer.locator('button[type="submit"]').click();
      await until(() => posts('update_transaction').length === count, `${count} corrections should be sent.`);
      await page.waitForTimeout(150);
    };
    await correct('order_no', 'OLD-11', 0);
    assert.match(await drawer.locator('[data-accounting-edit-error]').innerText(), /has the number OLD-11\. Correct it, or save again to keep it\./);
    await correct('order_no', 'OLD-11', 1);
    assert.equal(posts('update_transaction')[0].order_no, 'OLD-11');
    await accounting(`?open=transaction:${refund.id}`);
    await correct('notes', 'Only a note', 2);
    assert.deepEqual(asked.slice(3), ['OLD-9', 'OLD-11'], 'A number that stays as it is needs no second look.');
    assert.deepEqual(errors, []);
  },

  'the activity marks ad spend without a campaign and can show only that': async () => {
    const { page, accounting, store } = await visit();
    await accounting();
    const marked = page.locator('[data-accounting-campaign-open]');
    const ids = () => marked.evaluateAll((nodes) => nodes.map((node) => node.dataset.accountingCampaignOpen).sort());
    const expected = [`bill:${store.openBill.id}`, `bill:${store.paidBill.id}`, `transaction:${store.meta.id}`, `transaction:${store.shared.id}`].sort();
    assert.deepEqual(await ids(), expected, 'Assigned ads and rent have no marker.');
    assert.equal(await page.locator(`[data-accounting-campaign-open="transaction:${store.shared.id}"]`).innerText(), 'part without campaign');
    await page.locator('[data-accounting-ledger-impact]').selectOption('no_campaign');
    assert.equal(await page.locator('.admin-accounting-ledger-row').count(), expected.length);
    await page.locator(`[data-accounting-campaign-open="transaction:${store.meta.id}"]`).click();
    const block = page.locator('[data-accounting-drawer-campaign]');
    await until(() => block.locator('[data-campaign-trigger]').first().isVisible(), 'The marker opens the choice.');
    await chooseCampaign(page, block, 'ramadan');
    await block.locator('[data-accounting-campaign-save]').click();
    await until(async () => (await ids()).length === expected.length - 1, 'The marker stayed after saving.');
  },

  'the page: totals, one press for a suggestion, and undo': async () => {
    const { page, openPage, store, links, posts, errors } = await visit();
    await openPage();
    const total = (name) => page.locator(`[data-campaigns-total="${name}"]`).getAttribute('title');
    // 1.100.000 + 2.400.000 + 650.000 + 950.000 of expenses, 5.000.000 + 1.000.000 paid on bills. The unpaid bill is not spend yet.
    assert.equal(await total('spend'), 'Rp 11.100.000');
    assert.equal(await total('allocated'), 'Rp 2.150.000');
    assert.equal(await total('unassigned'), 'Rp 8.950.000');
    assert.match(await page.locator('[data-campaigns-board]').innerText(), /Topping up an ad wallet is not ad spend/);
    const row = page.locator(`[data-campaigns-row="transaction:${store.meta.id}"]`);
    await row.locator('[data-campaigns-accept]').click();
    await row.waitFor({ state: 'detached' });
    assert.deepEqual(links('transaction', store.meta), { 'ZERO-0012': 1100000 });
    assert.equal(await total('unassigned'), 'Rp 7.850.000');
    assert.equal(await page.evaluate(() => Boolean(document.activeElement.closest('[data-campaigns-row]'))), true, 'The next charge is ready for Enter.');
    await page.getByRole('button', { name: 'Undo' }).click();
    await row.waitFor();
    assert.deepEqual(links('transaction', store.meta), {});
    await until(async () => (await total('unassigned')) === 'Rp 8.950.000', 'Undo did not bring the totals back.');
    assert.ok(posts().every((body) => body.action === 'save_campaign_allocations'));
    assert.deepEqual(errors, []);
  },

  'the page: quick presses are all saved, and the refresh afterwards keeps the place': async () => {
    const { page, openPage, store, links, posts } = await visit();
    await openPage();
    const accept = (kind, row) => page.locator(`[data-campaigns-row="${kind}:${row.id}"] [data-campaigns-accept]`);
    let release;
    store.hold = { transaction: new Promise((resolve) => { release = resolve; }) }; // the first one takes a while
    await accept('transaction', store.meta).press('Enter');
    await accept('transaction', store.meta).press('Enter');
    await accept('transaction', store.wallet).click();
    release();
    await until(() => Object.keys(links('transaction', store.wallet)).length === 1, 'The second press was lost.');
    assert.deepEqual(links('transaction', store.meta), { 'ZERO-0012': 1100000 });
    assert.equal(posts().length, 2, 'Pressing the same one twice saves once.');
    await page.locator('[data-campaigns-month]').selectOption('2026-12');
    await accept('bill', store.paidBill).focus();
    await page.waitForResponse((response) => response.url().includes('action=marketing_campaigns')); // the quiet refresh
    await page.waitForTimeout(200);
    assert.equal(await page.evaluate(() => document.activeElement.closest('[data-campaigns-row]')?.dataset.campaignsRow), `bill:${store.paidBill.id}`, 'The refresh took the focus away.');
    assert.match(await text(page.locator('.fin-campaigns-month').first()), /Assigned Rp 3\.250\.000/);
  },

  'the page: a refused charge stays, and the reason stays readable': async () => {
    const { page, openPage, store } = await visit();
    await openPage();
    for (const [kind, row] of [['transaction', store.meta], ['transaction', store.wallet]]) await page.locator(`[data-campaigns-row="${kind}:${row.id}"] [data-campaigns-pick]`).check();
    store.meta.brand = 'Jenang Gemi'; // somebody else changed it meanwhile
    await page.locator('[data-campaigns-bulk-accept]').click();
    const note = page.locator('[data-campaigns-bulk-note]');
    await until(async () => /1 charge not saved\. This entry is for Jenang Gemi/.test(await note.innerText()), 'The refusal is not shown.');
    await page.waitForResponse((response) => response.url().includes('action=marketing_campaigns'));
    await page.waitForTimeout(200);
    assert.match(await note.innerText(), /1 charge not saved/, 'It went away with the refresh.');
    assert.equal(await page.locator('[data-campaigns-bulk-count]').innerText(), '1 charge selected');
  },

  'the page: an older month works when the full list is cut off': async () => {
    const { page, openPage, store, links } = await visit();
    store.cut = 2; // the server lists only the newest ones when no month is asked for
    await openPage();
    assert.match(await page.locator('[data-campaigns-meta]').innerText(), /3 older ones follow/);
    await page.goto(`${page.url()}?month=2026-11`);
    const row = page.locator(`[data-campaigns-row="transaction:${store.wallet.id}"]`);
    await row.locator('[data-campaigns-accept]').click();
    await row.waitFor({ state: 'detached' });
    assert.deepEqual(links('transaction', store.wallet), { 'ZERO-0012': 950000 });
  },

  'the page: every month with open charges can be chosen, also when the list does not reach it': async () => {
    const { page, openPage, store } = await visit();
    store.cut = 2;
    await openPage();
    const months = async () => (await page.locator('[data-campaigns-month] option').allInnerTexts()).join(' / ');
    const rows = page.locator('[data-campaigns-row]');
    const late = () => { let release; store.hold = { marketing_unmatched: new Promise((resolve) => { release = resolve; }) }; return release; };
    assert.equal(await months(), 'All months / December 2026 · 3 open / November 2026 · 2 open');

    let release = late();
    await page.locator('[data-campaigns-month]').selectOption('2026-11');
    assert.equal(await page.locator('.fin-ledger-skeleton').count(), 1, 'It is not known yet what is in that month.');
    release();
    await rows.first().waitFor();
    assert.equal(await rows.count(), 2);
    release = late();
    await page.locator(`[data-campaigns-row="transaction:${store.wallet.id}"] [data-campaigns-accept]`).click();
    await until(async () => /November 2026 · 1 open/.test(await months()), 'The month still counts a charge that has a campaign now.');
    release();

    await openPage();
    store.offline = ['marketing_unmatched'];
    await page.locator('[data-campaigns-month]').selectOption('2026-11');
    await page.getByText('This month did not load').waitFor();
    assert.equal(await page.locator('[data-campaigns-month]').inputValue(), 'all', 'It must not look as if nothing is open there.');
    store.offline = [];
    await page.locator('[data-campaigns-month]').selectOption('2026-11');
    await page.locator(`[data-campaigns-row="bill:${store.halfBill.id}"]`).waitFor();
    assert.equal(await rows.count(), 1);
  },

  'the page: what somebody else settled meanwhile stays, and nobody is told otherwise': async () => {
    const { page, openPage, store, links, posts } = await visit();
    const row = (kind, entry) => page.locator(`[data-campaigns-row="${kind}:${entry.id}"]`);
    const give = (kind, entry, code, amount) => store.links.set(`${kind}:${entry.id}`, [{ campaign_code: code, amount }]);
    const dialog = page.locator('[data-campaigns-dialog]');
    const note = page.locator('[data-campaigns-bulk-note]');
    await openPage();
    give('transaction', store.meta, 'ZERO-0014', 1100000);
    await row('transaction', store.meta).locator('[data-campaigns-accept]').click();
    await page.getByText('Somebody already gave this charge a campaign. The list is loading again.').waitFor();
    assert.equal(await page.getByText('Assigned to', { exact: false }).count(), 0, 'It was not assigned to the suggestion.');
    await row('transaction', store.meta).waitFor({ state: 'detached' });
    store.marks.set(`transaction:${store.wallet.id}`, 'A test');
    await row('transaction', store.wallet).locator('[data-campaigns-accept]').click();
    await page.getByText('Somebody already marked this charge as not for a campaign. The list is loading again.').waitFor();
    await row('transaction', store.wallet).waitFor({ state: 'detached' });
    assert.equal(posts().length, 0, 'Nothing was sent.');

    // Several at once: the others are still saved.
    store.links.clear();
    store.marks.clear();
    await openPage();
    for (const entry of [store.meta, store.wallet]) await row('transaction', entry).locator('[data-campaigns-pick]').check();
    await page.locator('[data-campaigns-bulk-assign]').click();
    await chooseCampaign(page, dialog, 'ramadan');
    give('transaction', store.meta, 'ZERO-0014', 1100000);
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(async () => /1 charge not saved\. Somebody already gave this charge a campaign\./.test(await note.innerText()), 'It must say that one was not saved.');
    assert.deepEqual([links('transaction', store.meta), links('transaction', store.wallet)], [{ 'ZERO-0014': 1100000 }, { 'ZERO-0012': 950000 }]);

    store.links.clear();
    await openPage();
    for (const entry of [store.meta, store.wallet]) await row('transaction', entry).locator('[data-campaigns-pick]').check();
    await page.locator('[data-campaigns-bulk-none]').click();
    await dialog.getByText('Before campaigns').click();
    give('transaction', store.meta, 'ZERO-0014', 200000);
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(async () => /1 charge not saved\. Somebody already gave this charge a campaign\./.test(await note.innerText()), 'A part that has a campaign now must not lose it.');
    assert.deepEqual([links('transaction', store.meta), [...store.marks.keys()]], [{ 'ZERO-0014': 200000 }, [`transaction:${store.wallet.id}`]]);
  },

  'the page: a suggestion only takes the open rest, also of a bill that is partly paid': async () => {
    const { page, openPage, store, links } = await visit();
    store.links.set(`bill:${store.halfBill.id}`, [{ campaign_code: 'JG-0003', amount: 1000000 }]);
    await openPage();
    const row = page.locator(`[data-campaigns-row="bill:${store.halfBill.id}"]`);
    assert.match(await text(row), /Rp 750\.000 left of Rp 1\.000\.000/, 'The list shows what was paid.');
    await row.locator('[data-campaigns-choose]').click();
    const dialog = page.locator('[data-campaigns-dialog]');
    await dialog.waitFor();
    assert.match(await text(dialog), /whole bill Rp 4\.000\.000/, 'The choice is for the whole bill.');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    await row.locator('[data-campaigns-accept]').click();
    await row.waitFor({ state: 'detached' });
    assert.deepEqual(links('bill', store.halfBill), { 'JG-0003': 4000000 });
  },

  'the page: several charges at once': async () => {
    const { page, openPage, store, links } = await visit();
    await openPage();
    const pick = (kind, row) => page.locator(`[data-campaigns-row="${kind}:${row.id}"] [data-campaigns-pick]`).check();
    const bulk = page.locator('[data-campaigns-bulk]');
    const dialog = page.locator('[data-campaigns-dialog]');
    assert.equal(await bulk.isVisible(), false);
    await pick('transaction', store.meta);
    await pick('bill', store.halfBill);
    assert.equal(await page.locator('[data-campaigns-bulk-assign]').isDisabled(), true, 'ZERO and Jenang Gemi have no campaign in common.');
    await page.locator('[data-campaigns-bulk-clear]').click();
    assert.equal(await bulk.isVisible(), false);

    await pick('transaction', store.meta);
    await pick('transaction', store.wallet);
    await page.locator('[data-campaigns-bulk-assign]').click();
    await dialog.locator('[data-campaign-mode="split"]').click();
    await chooseCampaign(page, dialog, 'ramadan', 0);
    await chooseCampaign(page, dialog, 'drops', 1);
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(() => Object.keys(links('transaction', store.wallet)).length === 2, 'Both charges should be split.');
    assert.deepEqual(links('transaction', store.meta), { 'ZERO-0012': 550000, 'ZERO-0014': 550000 });
    assert.deepEqual(links('transaction', store.wallet), { 'ZERO-0012': 475000, 'ZERO-0014': 475000 });
  },

  'the page: not for a campaign, search, a month and the empty state': async () => {
    const { page, openPage, store } = await visit();
    await openPage('?month=2026-11');
    assert.equal(await page.locator('[data-campaigns-month]').inputValue(), '2026-11');
    assert.equal(await page.locator('[data-campaigns-row]').count(), 2);
    await page.locator('[data-campaigns-search]').fill('shopee');
    assert.equal(await page.locator('[data-campaigns-row]').count(), 1);
    await page.locator('[data-campaigns-search]').fill('nothing like this');
    assert.match(await text(page.locator('[data-campaigns-body]')), /No ad charge matches/);
    await page.locator('[data-campaigns-search]').fill('');
    await page.locator('[data-campaigns-pick-all]').check();
    await page.locator('[data-campaigns-bulk-none]').click();
    const dialog = page.locator('[data-campaigns-dialog]');
    await dialog.getByText('Before campaigns').click();
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(async () => /Every ad charge in November 2026 has a campaign/.test(await text(page.locator('[data-campaigns-body]'))), 'The month should be done.');
    assert.equal(store.marks.get(`transaction:${store.wallet.id}`), 'Before campaigns');
    assert.equal(store.marks.get(`bill:${store.halfBill.id}`), 'Before campaigns');
    await page.locator('[data-campaigns-all-months]').click();
    assert.equal(await page.locator('[data-campaigns-row]').count(), 3);
  },

  'the page: the figures of a month add up': async () => {
    const { page, openPage, store } = await visit();
    await openPage('?month=2026-11');
    const line = async () => Object.fromEntries((await page.locator('.fin-campaigns-month p > span').evaluateAll((nodes) => nodes.map((node) => [node.firstChild.textContent.trim(), Number(node.querySelector('b').textContent.replace(/\D/g, ''))]))));
    await until(async () => 'Ad spend' in await line(), 'The month has no figures.');
    assert.equal('Not for a campaign' in await line(), false, 'Nothing of it is marked yet.');
    await page.locator(`[data-campaigns-row="transaction:${store.wallet.id}"] [data-campaigns-pick]`).check();
    await page.locator('[data-campaigns-bulk-none]').click();
    const dialog = page.locator('[data-campaigns-dialog]');
    await dialog.getByText('Before campaigns').click();
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(async () => (await line())['Not for a campaign'] === store.wallet.amount, 'The marked charge is missing in the figures.');
    const now = await line();
    assert.equal(now['Ad spend'], now.Assigned + now['Not for a campaign'] + now['Without a campaign']);
  },

  'the page: other marketing costs are a part of their own below the ads, with the same rows and Undo': async () => {
    const { page, openPage, store, links, errors } = await visit();
    const part = page.locator('[data-campaigns-other-board]');
    const dialog = page.locator('[data-campaigns-dialog]');
    const row = (entry, kind = 'transaction') => part.locator(`[data-campaigns-row="${kind}:${entry.id}"]`);
    const undo = () => page.getByRole('button', { name: 'Undo' }).last().click();
    const aboutAds = async () => [await page.locator('[data-campaigns-total]').evaluateAll((nodes) => nodes.map((node) => node.title)),
      await page.locator('[data-campaigns-count]').innerText(), await page.locator('[data-campaigns-board] [data-campaigns-row]').count()];
    const months = async () => (await page.locator('[data-campaigns-month] option').allInnerTexts()).join(' / ');
    await openPage();
    assert.equal(await part.isVisible(), false, 'There is no such cost, so the part is not there.');
    const before = await aboutAds();
    assert.equal(await months(), 'All months / December 2026 · 3 open / November 2026 · 2 open');

    const { creator, agency, gifts } = otherCosts(store);
    const reads = [];
    page.on('request', (request) => { const { searchParams } = new URL(request.url()); if (searchParams.get('action') === 'marketing_unmatched') reads.push(searchParams.get('month') || 'all'); });
    await openPage();
    assert.match(await text(part), /^Other marketing costs A campaign is optional here\. A cost without one counts for its brand only\./);
    assert.deepEqual(await part.locator('[data-campaigns-row]').evaluateAll((nodes) => nodes.map((node) => node.dataset.campaignsRow)), [`transaction:${creator.id}`, `bill:${agency.id}`, `transaction:${gifts.id}`]);
    assert.match(await text(row(agency, 'bill')), /Rp 1\.000\.000 left of Rp 1\.500\.000/, 'The same rows as above.');
    await until(async () => /Costs Rp 1\.561\.000 Assigned Rp 500\.000 Without a campaign Rp 1\.061\.000/.test(await text(part)), 'The month has figures of its own.');
    assert.match(await text(part), /3 costs in 2 months · Rp 1\.381\.000$/);
    assert.deepEqual(reads.sort(), ['2026-10', '2026-11', '2026-12', 'all'], 'A month is read once for both parts.');
    assert.deepEqual(await aboutAds(), before, 'The figures above speak about ads only.');
    const monthsNow = 'All months / December 2026 · 3 open / November 2026 · 2 open / October 2026';
    assert.equal(await months(), monthsNow, 'The numbers too, and every month can be chosen.');

    await row(creator).locator('[data-campaigns-accept]').press('Enter');
    await row(creator).waitFor({ state: 'detached' });
    assert.deepEqual(links('transaction', creator), { 'ZERO-0012': 61000 });
    assert.equal(await months(), monthsNow);
    assert.equal(await page.evaluate(() => document.activeElement.closest('[data-campaigns-row]')?.dataset.campaignsRow), `bill:${agency.id}`, 'The next cost is ready for Enter.');
    await undo();
    await row(creator).waitFor();
    assert.deepEqual(links('transaction', creator), {});

    await row(creator).locator('[data-campaigns-choose]').click();
    await dialog.locator('[data-campaign-mode="split"]').click();
    await chooseCampaign(page, dialog, 'ramadan', 0);
    await chooseCampaign(page, dialog, 'drops', 1);
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await row(creator).waitFor({ state: 'detached' });
    assert.deepEqual(links('transaction', creator), { 'ZERO-0012': 30500, 'ZERO-0014': 30500 }, 'Divided over two campaigns.');

    await row(gifts).locator('[data-campaigns-choose]').click();
    await dialog.locator('[data-campaigns-dialog-save]').click();
    assert.equal(await dialog.locator('[data-campaign-error]').innerText(), 'Choose a campaign for this cost, or mark it as not for a campaign.');
    await dialog.locator('[data-campaign-mode="none"]').click();
    await dialog.locator('[data-campaign-reason]').fill('Gifts for friends');
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await row(gifts).waitFor({ state: 'detached' });
    assert.equal(store.marks.get(`transaction:${gifts.id}`), 'Gifts for friends');
    assert.deepEqual(await aboutAds(), before, 'And they stay as they are, whatever happens below.');
    await undo();
    await row(gifts).waitFor();
    assert.equal(store.marks.size, 0);
    store.links.set(`transaction:${gifts.id}`, [{ campaign_code: 'JG-0003', amount: 320000 }]); // somebody else was faster
    await row(gifts).locator('[data-campaigns-accept]').click();
    await page.getByText('Somebody already gave this cost a campaign. The list is loading again.').waitFor();
    await row(gifts).waitFor({ state: 'detached' });
    assert.deepEqual(errors, []);
  },

  'the page: the month, the search and the selection work for both parts': async () => {
    const { page, openPage, store, links } = await visit();
    const { creator, agency, gifts } = otherCosts(store);
    const part = page.locator('[data-campaigns-other-board]');
    const dialog = page.locator('[data-campaigns-dialog]');
    const ads = page.locator('[data-campaigns-board] [data-campaigns-row]');
    const costs = part.locator('[data-campaigns-row]');
    const search = page.locator('[data-campaigns-search]');
    const selected = page.locator('[data-campaigns-bulk-count]');
    const pick = (entry) => page.locator(`[data-campaigns-row="transaction:${entry.id}"] [data-campaigns-pick]`).check();
    await openPage('?month=2026-10');
    assert.deepEqual([await ads.count(), await costs.count()], [0, 1], 'Only the gifts were in October.');
    await page.locator('[data-campaigns-month]').selectOption('2026-11');
    assert.deepEqual([await ads.count(), await part.isVisible()], [2, false]);
    await page.locator('[data-campaigns-month]').selectOption('all');
    await search.fill('rara');
    assert.deepEqual([await ads.count(), await costs.count()], [0, 1]);
    assert.match(await text(page.locator('[data-campaigns-body]')), /No ad charge matches Look below, under Other marketing costs\./);
    await search.fill('shopee');
    assert.deepEqual([await ads.count(), await part.isVisible()], [1, false]);
    await search.fill('');
    assert.deepEqual([await ads.count(), await costs.count()], [5, 3]);

    // One campaign for an ad charge and a cost of the same brand.
    await pick(store.meta);
    assert.equal(await selected.innerText(), '1 charge selected');
    await pick(creator);
    assert.equal(await selected.innerText(), '2 costs selected');
    await page.locator('[data-campaigns-bulk-assign]').click();
    await chooseCampaign(page, dialog, 'drops');
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await until(() => Object.keys(links('transaction', creator)).length === 1, 'The cost has no campaign.');
    assert.deepEqual([links('transaction', store.meta), links('transaction', creator)], [{ 'ZERO-0014': 1100000 }, { 'ZERO-0014': 61000 }]);

    // Everything below at once. A part of the bill has a campaign, so it stays. Without the bill the part is gone.
    await part.locator('[data-campaigns-other-pick-all]').check();
    assert.equal(await selected.innerText(), '2 costs selected');
    await page.locator('[data-campaigns-bulk-none]').click();
    await dialog.getByText('Before campaigns').click();
    await dialog.locator('[data-campaigns-dialog-save]').click();
    await page.getByText('1 cost not changed: a part already has a campaign.').waitFor();
    assert.deepEqual([[...store.marks.keys()], await costs.count(), await ads.count()], [[`transaction:${gifts.id}`], 1, 4], 'The ads are not touched.');
    store.links.set(`bill:${agency.id}`, [{ campaign_code: 'JG-0003', amount: 3000000 }]); // somebody else did it meanwhile
    await page.locator('[data-campaigns-refresh]').click();
    await part.waitFor({ state: 'hidden' });
    assert.equal(await ads.count(), 4);
  },

  'the page: each part has pages of its own': async () => {
    const { page, openPage, store } = await visit();
    for (let day = 1; day <= 28; day += 1) store.add('transaction', store.transaction(`2026-12-${String(day).padStart(2, '0')}`, day * 1000, 17, `Creator ${day}`, 'ZERO'));
    await openPage();
    const part = page.locator('[data-campaigns-other-board]');
    assert.equal(await page.locator('[data-campaigns-pager]').isVisible(), false, 'Five ad charges fit on one page.');
    assert.equal(await part.locator('[data-campaigns-row]').count(), 25);
    await part.getByRole('button', { name: 'Next page' }).click();
    assert.equal(await part.locator('[data-campaigns-row]').count(), 3);
    assert.equal(await part.locator('[data-campaigns-other-page-text]').innerText(), '2 / 2');
    assert.equal(await page.locator('[data-campaigns-board] [data-campaigns-row]').count(), 5, 'The ads stay where they are.');
  },

  'without a campaign list nothing is new, except one line on the new page': async () => {
    for (const options of [{ campaigns: false }, {}]) {
      const { page, accounting, openPage, posts, store, errors } = await visit(options);
      otherCosts(store);
      if (options.campaigns !== false) store.offline = ['marketing_campaigns', 'marketing_unmatched']; // the API from before
      await accounting(`?open=transaction:${store.meta.id}`);
      assert.equal(await page.locator('[data-accounting-drawer-campaign]').isVisible(), false);
      await page.keyboard.press('Escape');
      await accounting();
      assert.equal(await page.locator('[data-accounting-campaign-open]').count(), 0);
      assert.deepEqual(await page.locator('[data-accounting-ledger-impact] option').evaluateAll((nodes) => nodes.map((node) => node.value)), ['all', 'cash_in', 'cash_out', 'obligation', 'transfer']);
      assert.equal(await page.locator('[data-accounting-campaigns-link]').isVisible(), false);
      await chooseCategory(form(page), 11);
      assert.equal(await page.locator('[data-accounting-campaign]').isVisible(), false);
      await fillExpense(page, 200000);
      await form(page).locator('[data-accounting-save]').click();
      await until(() => posts('create_transaction').length === 1, 'An expense saves as before.');
      assert.equal('campaign_allocations' in posts()[0] || 'campaign_exempt' in posts()[0], false, 'And the request is the one from before.');
      await page.locator('[data-accounting-mode-select]').selectOption('customer_refund');
      await chooseCategory(form(page), 25);
      await fillExpense(page, 45000);
      await form(page).locator('[name="order_no"]').fill('OLD-7');
      await form(page).locator('[data-accounting-save]').click();
      await until(() => posts('create_transaction').length === 2, 'The number of a refund is not questioned.');
      await openPage();
      assert.match(await page.locator('[data-campaigns-connect]').innerText(), /Connect Executive in Marketing, under Connections/);
      assert.equal(await page.locator('[data-campaigns-board], [data-campaigns-other-board]').filter({ visible: true }).count(), 0);
      assert.deepEqual(errors, []);
    }
  },

  'on a phone everything fits': async () => {
    const { page, accounting, openPage, store } = await visit({}, PHONE);
    await accounting();
    await chooseCategory(form(page), 11);
    const host = page.locator('[data-accounting-campaign]');
    await host.locator('[data-campaign-mode="split"]').click();
    await host.locator('[data-campaign-row="0"] [data-campaign-trigger]').click();
    const menu = await host.locator('.fin-campaign-menu').boundingBox();
    assert.ok(menu.x >= 0 && menu.x + menu.width <= PHONE.width, 'The list of campaigns leaves the screen.');
    await noSideways(page, 'Accounting');
    otherCosts(store);
    await openPage();
    assert.equal(await page.locator('[data-campaigns-other-board]').isVisible(), true);
    await noSideways(page, 'The page');
    await page.locator(`[data-campaigns-row="transaction:${store.meta.id}"] [data-campaigns-pick]`).check();
    const button = await page.locator('[data-campaigns-bulk-assign]').boundingBox();
    const reached = await page.evaluate(({ x, y }) => Boolean(document.elementFromPoint(x, y)?.closest('[data-campaigns-bulk-assign]')), { x: button.x + button.width / 2, y: button.y + button.height / 2 });
    assert.equal(reached, true, 'The bar for several charges is covered.');
  }
};

(async () => {
  browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || undefined });
  let failed = 0;
  try {
    for (const [name, run] of Object.entries(tests)) {
      if (process.argv[2] && !name.includes(process.argv[2])) continue;
      try {
        await run();
        console.log(`ok - ${name}`);
      } catch (error) {
        failed += 1;
        console.error(`not ok - ${name}\n${error.stack}`);
      }
    }
  } finally {
    await browser.close();
    servers.forEach((server) => { server.closeAllConnections(); server.close(); });
  }
  if (failed) process.exitCode = 1;
  else console.log('accounting-campaigns-browser: ok');
})();
