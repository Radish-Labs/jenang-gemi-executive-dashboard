// A small Accounting API in memory for tests/accounting-campaigns-browser.cjs: the real pages, made-up money.
// It follows the campaign rules of api/accounting/index.php. Loopback only, no database, no live service.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');

const CATEGORIES = [
  [2, null, 'marketing', 'Marketing'], [3, null, 'operations', 'Operations'],
  [11, 2, 'meta-ads', 'Meta Ads'], [14, 2, 'tiktok-ads', 'TikTok Ads'], [17, 2, 'content-production', 'Content Production'], [25, 3, 'rent', 'Rent']
];
// On purpose not the category that sounds like it: only the Profit & loss setting says what ad spend is.
const AD_IDS = [11, 14];
const MARKETING_IDS = [17];
const CAMPAIGNS = [
  ['ZERO-0012', 'zero', 'ZERO', 'Ramadan syrup', 'active', '2026-12-01', '2027-02-15'],
  ['ZERO-0014', 'zero', 'ZERO', 'Zero Drops launch', 'active', '2026-11-10', '2027-01-10'],
  ['ZERO-0009', 'zero', 'ZERO', 'Independence day bundle', 'ended', '2026-08-01', '2026-08-31'],
  ['JG-0003', 'jenang-gemi', 'Jenang Gemi', 'Bubur for breakfast', 'active', '2026-12-05', '2027-01-20'],
  ['ZFIT-0001', 'zfit', 'ZFIT', 'Fiber syrup trial packs', 'paused', '2026-11-01', '2026-12-31']
].map(([code, brand_key, brand_name, name, status, starts_on, ends_on]) => ({ code, brand_key, brand_name, name, status, starts_on, ends_on }));
const BRAND_KEYS = { ZERO: 'zero', 'Jenang Gemi': 'jenang-gemi', ZFit: 'zfit' };
const NEEDED = 'Choose a campaign for this ad spend, or mark it as not for a campaign.';
const categoryName = (id) => CATEGORIES.find((category) => category[0] === Number(id))?.[3] || '';

class Refused extends Error {
  constructor(message, field = '') { super(message); this.field = field; }
}

const createStore = ({ campaigns = true } = {}) => {
  const store = { campaigns: campaigns ? CAMPAIGNS : [], transactions: [], bills: [], links: new Map(), marks: new Map(), posts: [], nextId: 100 };
  const key = (kind, id) => `${kind}:${id}`;
  const total = (kind, row) => Number(kind === 'bill' ? row.total_amount : row.amount);
  const stateOf = (kind, row) => {
    if (store.marks.has(key(kind, row.id))) return 'exempt';
    if (!AD_IDS.includes(Number(row.category_id)) && !(store.links.get(key(kind, row.id)) || []).length) return 'not_ads';
    const linked = (store.links.get(key(kind, row.id)) || []).reduce((sum, link) => sum + link.amount, 0);
    return linked === 0 ? 'none' : (linked < total(kind, row) ? 'part' : 'assigned');
  };
  const view = (kind, row) => ({
    ...row,
    category_name: categoryName(row.category_id),
    campaign_allocations: store.links.get(key(kind, row.id)) || [],
    campaign_state: stateOf(kind, row),
    campaign_note: store.marks.get(key(kind, row.id)) || ''
  });
  const link = (kind, row, body, needed) => {
    const list = typeof body.campaign_allocations === 'string' ? JSON.parse(body.campaign_allocations) : body.campaign_allocations;
    const exempt = typeof body.campaign_exempt === 'string' ? JSON.parse(body.campaign_exempt) : body.campaign_exempt;
    if (needed && store.campaigns.length && AD_IDS.includes(Number(row.category_id)) && !(list || []).length && !exempt) throw new Refused(NEEDED, 'campaign_allocations');
    if (!list && !exempt) return;
    const links = (list || []).map(({ campaign_code, amount }) => {
      const campaign = store.campaigns.find((item) => item.code === campaign_code);
      if (!campaign) throw new Refused(`Executive does not know campaign ${campaign_code}. Choose another one.`, 'campaign_allocations');
      const brand = BRAND_KEYS[row.brand];
      if (brand && brand !== campaign.brand_key) throw new Refused(`This entry is for ${row.brand}, but “${campaign.name}” is a campaign of ${campaign.brand_name}.`, 'campaign_allocations');
      return { campaign_code, campaign_name: campaign.name, brand_key: campaign.brand_key, amount: Number(amount) };
    });
    if (links.reduce((sum, item) => sum + item.amount, 0) > total(kind, row)) throw new Refused('The campaigns add up to more than this entry.', 'campaign_allocations');
    store.links.set(key(kind, row.id), links);
    if (exempt) store.marks.set(key(kind, row.id), String(exempt.note || '')); else store.marks.delete(key(kind, row.id));
  };
  const add = (kind, row, links = []) => {
    const saved = { id: store.nextId += 1, ...row };
    store[kind === 'bill' ? 'bills' : 'transactions'].push(saved);
    if (links.length) store.links.set(key(kind, saved.id), links);
    return saved;
  };
  const transaction = (date, amount, category, vendor, brand, extra = {}) => ({
    transaction_key: `txn-${date.replaceAll('-', '')}-${store.nextId}`, transaction_date: date, business_month: date.slice(0, 7), type: 'expense', direction: 'money_out', status: 'posted',
    account_id: 1, account_name: 'BCA Main', category_id: category, counterparty_name: vendor, brand, channel: 'Internal', amount, receipt_status: 'not_required', receipts: [], notes: '', reference_no: '', order_no: '', ...extra
  });
  const bill = (date, due, amount, category, vendor, brand, number, paid = 0) => ({
    bill_key: `bill-${number}`, bill_no: number, vendor_id: vendor.length, vendor_name: vendor, issue_date: date, due_date: due, business_month: date.slice(0, 7), category_id: category,
    expected_account_id: 1, brand, channel: 'Internal', total_amount: amount, paid_amount: paid, outstanding_amount: amount - paid, status: paid >= amount ? 'paid' : 'unpaid', receipt_status: 'not_required', notes: ''
  });
  Object.assign(store, { view, link, add, stateOf, total, transaction, bill });
  store.meta = add('transaction', transaction('2026-12-23', 1100000, 11, 'Meta Platforms', 'ZERO'));
  store.shared = add('transaction', transaction('2026-12-09', 2400000, 11, 'Meta Platforms', 'General / Shared'), [{ campaign_code: 'ZERO-0012', amount: 1500000 }]);
  store.assigned = add('transaction', transaction('2026-12-05', 650000, 14, 'TikTok Ads', 'Jenang Gemi'), [{ campaign_code: 'JG-0003', amount: 650000 }]);
  store.rent = add('transaction', transaction('2026-12-15', 3500000, 25, 'Bu Sari', 'General / Shared'));
  store.wallet = add('transaction', transaction('2026-11-19', 950000, 11, 'Shopee Ads', 'ZERO', { account_id: 4, account_name: 'Shopee Wallet - ZERO' }));
  store.openBill = add('bill', bill('2026-12-11', '2026-12-30', 1850000, 14, 'Kreatif Digital', 'Jenang Gemi', 'KD-121'));
  store.paidBill = add('bill', bill('2026-12-03', '2026-12-10', 5000000, 11, 'Kreatif Digital', 'ZERO', 'KD-118', 5000000));
  store.halfBill = add('bill', bill('2026-11-05', '2026-11-28', 4000000, 14, 'Studio Lestari', 'Jenang Gemi', 'SL-07', 1000000));
  return store;
};

const readAction = (store, params) => {
  const month = params.get('month') || '';
  const inMonth = (date) => !month || date.startsWith(month);
  const action = params.get('action');
  const ledgerRow = (kind, row) => ({ campaign_state: store.stateOf(kind, row), campaign_allocations: store.links.get(`${kind}:${row.id}`) || [], campaign_note: '' });
  switch (action) {
    case 'marketing_campaigns': return { campaigns: store.campaigns, ad_category_ids: AD_IDS, marketing_category_ids: MARKETING_IDS };
    case 'marketing_unmatched': {
      // Spend counts when it is paid. So a bill is here with its paid part, while its campaigns are for the whole bill.
      const openCosts = (ids) => {
        const all = [
          ...store.transactions.map((row) => ['transaction', row, row.transaction_date, row.counterparty_name, row.amount]),
          ...store.bills.map((row) => ['bill', row, row.due_date, `${row.vendor_name} · ${row.bill_no}`, row.paid_amount])
        ].filter(([, row, date, , paid]) => ids.includes(Number(row.category_id)) && row.status !== 'void' && paid > 0 && inMonth(date)).map(([kind, row, date, label, amount]) => {
          const linked = (store.links.get(`${kind}:${row.id}`) || []).reduce((sum, item) => sum + item.amount, 0);
          const allocated = Math.round((linked * amount) / store.total(kind, row));
          const exempt = store.stateOf(kind, row) === 'exempt' ? amount : 0;
          const fitting = store.campaigns.filter((campaign) => campaign.status === 'active' && campaign.brand_key === BRAND_KEYS[row.brand]);
          return { entity_type: kind, entity_id: row.id, date, month: date.slice(0, 7), label, category: categoryName(row.category_id), brand: row.brand, amount, allocated, exempt, unassigned: amount - allocated - exempt, reason: linked ? 'Only a part of it has a campaign.' : 'No campaign was chosen.', suggested: fitting[0]?.code || null, entry_amount: store.total(kind, row) };
        });
        const sum = (name) => all.reduce((carry, item) => carry + item[name], 0);
        const open = all.filter((item) => item.unassigned > 0).sort((a, b) => b.date.localeCompare(a.date));
        const shown = month ? open : open.slice(0, store.cut || 500);
        const months = {};
        open.forEach((item) => { months[item.month] = (months[item.month] || 0) + 1; });
        return { items: shown, more: open.length - shown.length, months, totals: { spend: sum('amount'), allocated: sum('allocated'), exempt: sum('exempt'), unassigned: sum('unassigned') } };
      };
      return { ...openCosts(AD_IDS), other_costs: openCosts(MARKETING_IDS) };
    }
    case 'marketing_order_known': return { known: ['ZEROWEB-1', 'ZEROWEB-2'].includes(String(params.get('order_no')).toUpperCase()) };
    case 'transactions': return { transactions: store.transactions.filter((row) => inMonth(row.transaction_date)).map((row) => store.view('transaction', row)) };
    case 'transaction': return { transaction: store.view('transaction', store.transactions.find((row) => row.id === Number(params.get('transaction_id')))) };
    case 'bills': return { bills: store.bills.filter((row) => row.status !== 'paid').map((row) => store.view('bill', row)) };
    case 'bill': return { bill: store.view('bill', store.bills.find((row) => row.id === Number(params.get('bill_id')))) };
    case 'activity_ledger': return { ledger: [
      ...store.transactions.filter((row) => inMonth(row.transaction_date)).map((row) => ({ id: `t${row.id}`, kind: 'transaction', entry_type: row.type, source_id: row.id, date: row.transaction_date, title: row.counterparty_name, subtitle: 'expense', account: row.account_name, category: categoryName(row.category_id), amount: row.amount, impact: 'cash_out', status: row.status, receipt_status: row.receipt_status, receipts: [], ...ledgerRow('transaction', row) })),
      ...store.bills.filter((row) => inMonth(row.issue_date)).map((row) => ({ id: `b${row.id}`, kind: 'bill', entry_type: 'bill', source_id: row.id, date: row.issue_date, title: row.vendor_name, subtitle: `Due ${row.due_date}`, account: '', category: categoryName(row.category_id), amount: row.total_amount, impact: 'obligation', status: row.status, receipts: [], ...ledgerRow('bill', row) }))
    ].sort((a, b) => b.date.localeCompare(a.date)) };
    case 'accounts': return { accounts: ['BCA Main', ...(store.newAccounts || [])].map((name, index) => ({ id: index + 1, name, type: 'bank', balance_class: 'bank', can_pay: 1, can_receive: 1 })) };
    case 'categories': return { categories: CATEGORIES.map(([id, parent_id, category_key, name]) => ({ id, parent_id, category_key, name, parent_name: categoryName(parent_id) || null, is_selectable: parent_id ? 1 : 0, is_active: 1, flow: 'expense' })) };
    case 'counterparties': return { counterparties: [{ id: 1, name: 'Meta Platforms' }] };
    case 'ui_preferences': return { preferences: { lists: {}, terms: {} } };
    case 'review_queue': return { review_queue: [] };
    case 'cash_flow': return { cash_flow: { daily: [] } };
    default: return { kpis: {}, liquid_assets: {} };
  }
};

const writeAction = (store, body) => {
  store.posts.push(body);
  const number = (value) => Number(String(value ?? '').replace(/[^0-9]/g, ''));
  const find = (kind, id) => (kind === 'bill' ? store.bills : store.transactions).find((row) => row.id === Number(id));
  if (body.action === 'save_campaign_allocations') {
    const row = find(body.entity_type, body.entity_id);
    store.link(body.entity_type, row, { campaign_allocations: body.allocations || [], campaign_exempt: body.no_campaign ? { note: body.note } : undefined }, false);
    return store.view(body.entity_type, row);
  }
  if (body.action === 'mark_bill_paid') {
    body.bill_allocations.forEach(({ bill_id, amount }) => {
      const row = find('bill', bill_id);
      row.paid_amount += amount;
      row.outstanding_amount -= amount;
      row.status = row.outstanding_amount > 0 ? 'partially_paid' : 'paid';
    });
    return {};
  }
  const kind = body.action.endsWith('bill') ? 'bill' : 'transaction';
  const creating = body.action.startsWith('create');
  const draft = creating
    ? (kind === 'bill' ? store.bill(body.issue_date, body.due_date, number(body.total_amount), Number(body.category_id), body.counterparty_name, body.brand, body.bill_no)
      : store.transaction(body.transaction_date, number(body.amount), Number(body.category_id), body.counterparty_name, body.brand))
    : { ...find(kind, body[`${kind}_id`]), category_id: Number(body.category_id), notes: body.notes, ...(body.amount ? { amount: number(body.amount) } : {}), ...(body.total_amount ? { total_amount: number(body.total_amount) } : {}) };
  if (!creating && draft.account_name?.includes('Wallet')) throw new Refused('Choose an account that can pay.', 'account_id'); // as the real one does
  if (creating) draft.id = store.nextId + 1;
  store.link(kind, draft, body, true);
  if (creating) return store.add(kind, draft);
  Object.assign(find(kind, draft.id), draft);
  return draft;
};

const start = async (options) => {
  const server = http.createServer(async (req, res) => {
    const url = new URL(req.url, 'http://localhost');
    const json = (value, status = 200) => { res.writeHead(status, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(value)); };
    if (url.pathname === '/api/accounting/') {
      const refuse = (error) => json({ ok: false, error: error.message, errors: [{ message: error.message, field: error.field }] }, 422);
      if (server.store.offline?.includes(url.searchParams.get('action'))) return json({ ok: false, error: 'Unknown Accounting action.', errors: [{ message: 'Unknown Accounting action.' }] }, 400);
      await server.store.hold?.[url.searchParams.get('action')]; // a test can make one answer late
      if (req.method === 'GET') return json({ ok: true, data: readAction(server.store, url.searchParams) });
      let raw = '';
      for await (const chunk of req) raw += chunk;
      try {
        const type = req.headers['content-type'] || '';
        const body = type.startsWith('multipart/')
          ? Object.fromEntries([...raw.matchAll(/name="([a-z_]+)"\r\n\r\n([\s\S]*?)\r\n--/g)].map((match) => [match[1], match[2]]))
          : JSON.parse(raw);
        return json({ ok: true, data: { result: writeAction(server.store, body) } }, 201);
      } catch (error) {
        if (error instanceof Refused) return refuse(error);
        throw error;
      }
    }
    if (url.pathname.startsWith('/api/')) return json({ ok: true, events: [], unpaid: { count: 0 } });
    const page = url.pathname.match(/^\/(profit-loss|accounting-campaigns)\/$/)?.[1];
    if (page) {
      const code = 'session_start(); $_SESSION["jg_admin_authenticated"]=true; $_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["REQUEST_URI"]="/".$argv[2]."/"; include $argv[1]."/".$argv[2]."/index.php";';
      res.writeHead(200, { 'Content-Type': 'text/html' });
      return res.end(execFileSync(process.env.PHP_BINARY || 'php', ['-r', code, root, page]));
    }
    const file = path.resolve(root, `.${url.pathname}`);
    const types = { '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.json': 'application/json', '.woff2': 'font/woff2' };
    if (!file.startsWith(root + path.sep) || !types[path.extname(file)] || !fs.existsSync(file)) { res.writeHead(404); return res.end(); }
    res.writeHead(200, { 'Content-Type': types[path.extname(file)] });
    return res.end(fs.readFileSync(file));
  });
  server.store = createStore(options);
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  server.base = `http://127.0.0.1:${server.address().port}`;
  return server;
};

module.exports = { start, createStore, AD_IDS, NEEDED };
