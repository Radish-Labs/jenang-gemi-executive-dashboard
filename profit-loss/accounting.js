const root = document.querySelector('[data-accounting-page]');

if (root) {
  const DASHBOARD_TIMEZONE = 'Asia/Jakarta';
  const endpoint = root.dataset.accountingEndpoint || '../api/accounting/';
  const ACCOUNTING_CACHE_PREFIX = 'jg-accounting-page-cache-v7';
  const ACCOUNTING_LOOKUPS_CACHE_KEY = 'jg-accounting-lookups-cache-v4';
  const ACCOUNTING_CAMPAIGNS_CACHE_KEY = 'jg-accounting-campaigns-cache-v1';
  const ACCOUNTING_CACHE_MAX_AGE_MS = 12 * 60 * 60 * 1000;
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
  const formatCurrency = (value) => `Rp ${Math.round(Number(value) || 0).toLocaleString('id-ID')}`;
  const formatDateParts = (date = new Date(), timezone = DASHBOARD_TIMEZONE) => {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: timezone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit'
    }).formatToParts(date).reduce((carry, part) => {
      carry[part.type] = part.value;
      return carry;
    }, {});
    return {
      year: parts.year || String(date.getFullYear()),
      month: parts.month || String(date.getMonth() + 1).padStart(2, '0'),
      day: parts.day || String(date.getDate()).padStart(2, '0')
    };
  };
  const getDateString = (date = new Date()) => {
    const parts = formatDateParts(date);
    return `${parts.year}-${parts.month}-${parts.day}`;
  };
  const getMonthKey = (date = new Date()) => {
    const parts = formatDateParts(date);
    return `${parts.year}-${parts.month}`;
  };
  const validMonthKey = (value) => /^\d{4}-\d{2}$/.test(String(value || ''));
  const defaultPreferences = {
    lists: {
      entry_types: [['expense_paid', 'Expense paid'], ['bill_received', 'Bill received'], ['pay_bill', 'Bill paid'], ['customer_refund', 'Customer refund paid'], ['transfer', 'Money transferred'], ['manual_income', 'Other money received']],
      brands: ['General / Shared', 'ZERO', 'Jenang Gemi', 'ZFit', 'Superfoods', 'Other'].map((value) => [value, value]),
      channels: ['Internal', 'Shopee', 'TikTok', 'Tokopedia', 'Website', 'WhatsApp', 'Offline', 'Partner', 'Distributor', 'Reseller', 'Dropship', 'Ads', 'Production', 'Fulfillment'].map((value) => [value, value]),
      payment_methods: ['Bank Transfer', 'Cash', 'QRIS', 'E-wallet', 'Card', 'Other'].map((value) => [value, value]),
      receipt_statuses: [['missing', 'Missing'], ['attached', 'Attached'], ['not_required', 'Not required']],
      income_types: [['manual_income', 'Offline customer payment'], ['manual_income', 'Website/manual invoice payment'], ['owner_injection', 'Owner injection'], ['loan_received', 'Loan received'], ['refund', 'Refund/reimbursement received'], ['manual_income', 'Other income']]
    },
    terms: {
      liquid_assets: 'Liquid assets', available_now: 'Available now', expected: 'Expected', going_out: 'Going out', scheduled_outflow: 'Scheduled to go out', projected_after_bills: 'After scheduled bills', daily_entry: 'Daily entry', activity_ledger: 'Activity ledger', vendor_source: 'Vendor or source', paid_from: 'Paid from', category: 'Category', amount: 'Amount', brand: 'Brand', channel: 'Channel', payment_method: 'Payment Method', receipt_status: 'Receipt', notes: 'Notes'
    }
  };
  // 4.0 board wording. A term still saved with the wording before 4.0 is the old default, not a choice: use the new one.
  const legacyTerms = { scheduled_outflow: 'Scheduled outflow', projected_after_bills: 'Projected after bills', vendor_source: 'Vendor / Source', paid_from: 'Paid From Account', receipt_status: 'Receipt Status' };
  const withBoardTerms = (terms) => {
    Object.entries(legacyTerms).forEach(([key, legacy]) => { if (terms[key] === legacy) terms[key] = defaultPreferences.terms[key]; });
    return terms;
  };
  Object.keys(defaultPreferences.lists).forEach((key) => {
    defaultPreferences.lists[key] = defaultPreferences.lists[key].map(([value, label]) => ({ value, label, active: true }));
  });
  const parseMonth = (monthKey) => {
    const [yearRaw, monthRaw] = String(monthKey || getMonthKey()).split('-');
    const year = Number(yearRaw);
    const month = Number(monthRaw);
    const safeYear = Number.isFinite(year) ? year : Number(getMonthKey().slice(0, 4));
    const safeMonth = Number.isFinite(month) ? Math.max(1, Math.min(12, month)) : Number(getMonthKey().slice(5, 7));
    const endDay = new Date(Date.UTC(safeYear, safeMonth, 0)).getUTCDate();
    return {
      year: safeYear,
      month: safeMonth,
      start: `${safeYear}-${String(safeMonth).padStart(2, '0')}-01`,
      end: `${safeYear}-${String(safeMonth).padStart(2, '0')}-${String(endDay).padStart(2, '0')}`
    };
  };
  const requestJson = async (url, options = {}) => {
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json', ...(options.headers || {}) },
      ...options
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) {
      const detail = Array.isArray(payload.errors) ? payload.errors[0] : null;
      const error = new Error(detail?.message || payload.error || `HTTP ${response.status}`);
      error.field = String(detail?.field || '');
      throw error;
    }
    return payload;
  };

  const readCacheEntry = (key, maxAgeMs = ACCOUNTING_CACHE_MAX_AGE_MS) => {
    try {
      const raw = window.localStorage.getItem(key);
      if (!raw) return null;
      const entry = JSON.parse(raw);
      const savedAt = Number(entry?.savedAt || 0);
      if (!entry || !entry.data || !savedAt) return null;
      if (maxAgeMs > 0 && Date.now() - savedAt > maxAgeMs) return null;
      return { data: entry.data, savedAt };
    } catch (_error) {
      return null;
    }
  };

  const writeCacheEntry = (key, data) => {
    try {
      window.localStorage.setItem(key, JSON.stringify({ savedAt: Date.now(), data }));
    } catch (_error) {
      try {
        window.localStorage.removeItem(key);
      } catch (_removeError) {
        // Storage can be unavailable in private browsing or strict browser modes.
      }
    }
  };

  const state = {
    month: getMonthKey(),
    range: 'this_month',
    mode: 'expense_paid',
    insightTab: 'category',
    summary: null,
    bills: [],
    transactions: [],
    ledger: [],
    reviewQueue: [],
    cashFlow: null,
    accounts: [],
    categories: [],
    categorySettingsFlow: 'expense',
    categorySettingsParentId: '',
    categorySettingsCategoryId: '',
    categorySettingsMode: 'browse',
    counterparties: [],
    lookupsLoaded: false,
    cashHistory: [],
    cashHistorySummary: {},
    cashHistoryLoaded: false,
    cashHistoryScope: 'all',
    partnerBills: null,
    partnerBillsRequest: 0,
    partnerBillsScope: 'due',
    ledgerImpact: 'all',
    ledgerSearch: '',
    ledgerPage: 1,
    ledgerSort: { key: 'date', dir: -1 },
    ledgerExpanded: false,
    flowWeeks: null,
    flowWeeksError: false,
    highlightedLedgerId: '',
    billAllocations: {},
    campaigns: [],
    adCategoryIds: [],
    marketingCategoryIds: [],
    preferences: JSON.parse(JSON.stringify(defaultPreferences))
  };
  let lookupRequestId = 0;

  const refs = {
    view: root.querySelector('[data-accounting-view]'),
    status: root.querySelector('[data-accounting-status]'),
    monthInput: root.querySelector('[data-accounting-month-select]'),
    ledgerImpact: root.querySelector('[data-accounting-ledger-impact]'),
    ledgerSearch: root.querySelector('[data-accounting-ledger-search]'),
    ledgerClear: root.querySelector('[data-accounting-ledger-clear]'),
    dateFrom: root.querySelector('[data-accounting-date-from]'),
    dateTo: root.querySelector('[data-accounting-date-to]'),
    rangeButtons: root.querySelectorAll('[data-accounting-range]'),
    openModeButtons: root.querySelectorAll('[data-accounting-open-mode]'),
    exportButton: root.querySelector('[data-accounting-export]'),
    cashRecordsExportButton: root.querySelector('[data-accounting-cash-records-export]'),
    pembukuanExportButtons: [...root.querySelectorAll('[data-accounting-pembukuan-export]')],
    settingsButton: root.querySelector('[data-accounting-settings]'),
    kpis: {
      liquidAssets: root.querySelector('[data-accounting-kpi="liquid-assets"]'),
      projectedAfterBills: root.querySelector('[data-accounting-kpi="projected-after-bills"]'),
      availableNow: root.querySelector('[data-accounting-kpi="available-now"]'),
      expectedTotal: root.querySelector('[data-accounting-kpi="expected-total"]'),
      scheduledOutflowCard: root.querySelector('[data-accounting-kpi="scheduled-outflow-card"]'),
      overdue: root.querySelector('[data-accounting-kpi="overdue"]'),
      expenses: root.querySelector('[data-accounting-kpi="expenses"]'),
      safeCash: root.querySelector('[data-accounting-kpi="safe-cash"]'),
      pendingReview: root.querySelector('[data-accounting-kpi="pending-review"]'),
      projectedShort: root.querySelector('[data-accounting-kpi-short="projected-after-bills"]')
    },
    safeCashCard: root.querySelector('[data-accounting-safe-cash-card]'),
    cashHistoryOpenButtons: root.querySelectorAll('[data-accounting-cash-history-open]'),
    cashHistory: root.querySelector('[data-accounting-cash-history]'),
    cashHistoryCard: root.querySelector('.admin-accounting-cash-history-card'),
    cashHistoryCloseButtons: root.querySelectorAll('[data-accounting-cash-history-close]'),
    cashHistoryBody: root.querySelector('[data-accounting-cash-history-body]'),
    cashHistoryBalanceClass: root.querySelector('[data-accounting-cash-history-balance-class]'),
    cashHistoryAccount: root.querySelector('[data-accounting-cash-history-account]'),
    cashHistoryDirection: root.querySelector('[data-accounting-cash-history-direction]'),
    cashHistoryCount: root.querySelector('[data-accounting-cash-history-count]'),
    cashHistoryCurrentLabel: root.querySelector('[data-accounting-cash-history-current-label]'),
    cashHistoryCurrent: root.querySelector('[data-accounting-cash-history-current]'),
    cashHistoryAdded: root.querySelector('[data-accounting-cash-history-added]'),
    cashHistorySubtracted: root.querySelector('[data-accounting-cash-history-subtracted]'),
    cashHistoryNote: root.querySelector('[data-accounting-cash-history-note]'),
    cashHistoryTitle: root.querySelector('[data-accounting-cash-history-title]'),
    cashHistoryCopy: root.querySelector('[data-accounting-cash-history-copy]'),
    pulseBank: root.querySelector('[data-accounting-pulse-bank]'),
    pulseCash: root.querySelector('[data-accounting-pulse-cash]'),
    reconciliationCopy: root.querySelector('[data-accounting-reconciliation-copy]'),
    liquidityAssetsBar: root.querySelector('[data-accounting-liquidity-assets-bar]'),
    liquidityBrackets: root.querySelector('[data-accounting-liquidity-brackets]'),
    walletList: root.querySelector('[data-accounting-wallet-list]'),
    marketplaceOpen: root.querySelector('[data-accounting-marketplace-open]'),
    partnerBillsOpenButtons: root.querySelectorAll('[data-accounting-partner-bills-open]'),
    billsOpenButtons: root.querySelectorAll('[data-accounting-bills-open]'),
    breakdown: root.querySelector('[data-accounting-breakdown]'),
    breakdownCard: root.querySelector('.admin-accounting-breakdown-card'),
    breakdownCloseButtons: root.querySelectorAll('[data-accounting-breakdown-close]'),
    breakdownKicker: root.querySelector('[data-accounting-breakdown-kicker]'),
    breakdownTitle: root.querySelector('[data-accounting-breakdown-title]'),
    breakdownCopy: root.querySelector('[data-accounting-breakdown-copy]'),
    breakdownBody: root.querySelector('[data-accounting-breakdown-body]'),
    reconcile: root.querySelector('[data-accounting-reconcile]'),
    reconcileCard: root.querySelector('.admin-accounting-reconcile-card'),
    reconcileOpenButtons: root.querySelectorAll('[data-accounting-reconcile-open]'),
    reconcileCloseButtons: root.querySelectorAll('[data-accounting-reconcile-close]'),
    reconcileForm: root.querySelector('[data-accounting-reconcile-form]'),
    reconcileAccount: root.querySelector('[data-accounting-reconcile-account]'),
    reconcileAmount: root.querySelector('[data-accounting-reconcile-amount]'),
    reconcileError: root.querySelector('[data-accounting-reconcile-error]'),
    reconcileTitle: root.querySelector('[data-accounting-reconcile-title]'),
    reconcileCopy: root.querySelector('[data-accounting-reconcile-copy]'),
    accountSettings: root.querySelector('[data-accounting-account-settings]'),
    accountSettingsCard: root.querySelector('.admin-accounting-account-settings-card'),
    accountSettingsCloseButtons: root.querySelectorAll('[data-accounting-account-settings-close]'),
    accountList: root.querySelector('[data-accounting-account-list]'),
    accountForm: root.querySelector('[data-accounting-account-form]'),
    accountNew: root.querySelector('[data-accounting-account-new]'),
    accountError: root.querySelector('[data-accounting-account-error]'),
    settingsTabs: root.querySelectorAll('[data-accounting-settings-tab]'),
    settingsPanels: root.querySelectorAll('[data-accounting-settings-panel]'),
    categorySettings: root.querySelector('[data-accounting-category-settings]'),
    optionSettings: root.querySelector('[data-accounting-option-settings]'),
    termSettings: root.querySelector('[data-accounting-term-settings]'),
    preferenceForms: root.querySelectorAll('[data-accounting-preferences-form]'),
    alerts: root.querySelector('[data-accounting-alerts]'),
    form: root.querySelector('[data-accounting-form]'),
    formStatus: root.querySelector('[data-accounting-form-status]'),
    formError: root.querySelector('[data-accounting-form-error]'),
    modeButtons: root.querySelectorAll('[data-accounting-quick-mode]'),
    modeSelect: root.querySelector('[data-accounting-mode-select]'),
    modeField: root.querySelector('[data-accounting-mode-field]'),
    modeHelper: root.querySelector('[data-accounting-mode-helper]'),
    marketplaceWarning: root.querySelector('[data-accounting-marketplace-warning]'),
    dateInput: root.querySelector('[data-accounting-date]'),
    issueDateInput: root.querySelector('[data-accounting-issue-date]'),
    amountInput: root.querySelector('[data-accounting-amount]'),
    transferFeeInput: root.querySelector('[name="transfer_fee_amount"]'),
    accountSelect: root.querySelector('[data-accounting-account-select]'),
    toAccountSelect: root.querySelector('[data-accounting-to-account-select]'),
    categoryCombobox: root.querySelector('[data-accounting-category-combobox]'),
    categoryValue: root.querySelector('[data-accounting-category-value]'),
    counterpartyInput: root.querySelector('[data-accounting-counterparty-input]'),
    counterpartyOptions: root.querySelector('[data-accounting-counterparty-options]'),
    billPicker: root.querySelector('[data-accounting-bill-picker]'),
    billTrigger: root.querySelector('[data-accounting-bill-trigger]'),
    billMenu: root.querySelector('[data-accounting-bill-menu]'),
    billLabel: root.querySelector('[data-accounting-bill-label]'),
    billResults: root.querySelector('[data-accounting-bill-results]'),
    campaignField: root.querySelector('[data-accounting-campaign]'),
    billCampaigns: root.querySelector('[data-accounting-bill-campaigns]'),
    campaignsLink: root.querySelector('[data-accounting-campaigns-link]'),
    brandSelect: root.querySelector('[data-accounting-brand-select]'),
    channelSelect: root.querySelector('[data-accounting-channel-select]'),
    incomeType: root.querySelector('[data-accounting-income-type]'),
    paymentMethod: root.querySelector('[name="payment_method"]'),
    receiptStatus: root.querySelector('[name="receipt_status"]'),
    receiptUrl: root.querySelector('[name="receipt_url"]'),
    receiptDetails: root.querySelectorAll('[data-accounting-receipt-detail]'),
    moreSummary: root.querySelector('[data-accounting-more-summary]'),
    receiptUpload: root.querySelector('[data-accounting-receipt-upload]'),
    receiptFile: root.querySelector('[data-accounting-receipt-file]'),
    receiptSelection: root.querySelector('[data-accounting-receipt-selection]'),
    billsBody: root.querySelector('[data-accounting-bills-body]'),
    transactionsBody: root.querySelector('[data-accounting-transactions-body]'),
    ledgerBody: root.querySelector('[data-accounting-ledger-body]'),
    reviewBody: root.querySelector('[data-accounting-review-body]'),
    billsMeta: root.querySelector('[data-accounting-bills-meta]'),
    ledgerMeta: root.querySelector('[data-accounting-ledger-meta]'),
    ledgerPager: root.querySelector('[data-accounting-ledger-pager]'),
    ledgerPageText: root.querySelector('[data-accounting-ledger-page-text]'),
    ledgerSortHeads: root.querySelectorAll('[data-accounting-ledger-sort]'),
    ledgerAll: root.querySelector('[data-accounting-ledger-all]'),
    ledgerTotal: root.querySelector('[data-accounting-ledger-total]'),
    ledgerSection: root.querySelector('#accounting-ledger'),
    reviewPanel: root.querySelector('#accounting-review'),
    reviewOpen: root.querySelector('[data-accounting-review-open]'),
    reviewCountShort: root.querySelector('[data-accounting-review-count-short]'),
    availableNote: root.querySelector('[data-accounting-available-note]'),
    cashFlowChart: root.querySelector('[data-accounting-cash-flow-chart]'),
    cashFlowPlot: root.querySelector('[data-accounting-cash-flow-plot]'),
    cashFlowState: root.querySelector('[data-accounting-cash-flow-state]'),
    receiptPick: root.querySelector('[data-accounting-receipt-pick]'),
    entrySegs: root.querySelectorAll('[data-accounting-seg]'),
    reviewCount: root.querySelector('[data-accounting-review-count]'),
    monthlySummary: root.querySelector('[data-accounting-monthly-summary]'),
    cashFlowLink: root.querySelector('[data-accounting-cash-flow-link]'),
    cashFlowNet: root.querySelector('[data-accounting-cash-flow-net]'),
    cashFlowIncome: root.querySelector('[data-accounting-cash-flow-income]'),
    cashFlowCost: root.querySelector('[data-accounting-cash-flow-cost]'),
    cashFlowIncomeBar: root.querySelector('[data-accounting-cash-flow-income-bar]'),
    cashFlowCostBar: root.querySelector('[data-accounting-cash-flow-cost-bar]'),
    cashFlowCount: root.querySelector('[data-accounting-cash-flow-count]'),
    cashFlowDays: root.querySelector('[data-accounting-cash-flow-days]'),
    insightTabs: root.querySelectorAll('[data-accounting-insight-tab]'),
    insights: root.querySelector('[data-accounting-insights]'),
    drawer: root.querySelector('[data-accounting-drawer]'),
    drawerCloseButtons: root.querySelectorAll('[data-accounting-drawer-close]'),
    drawerKicker: root.querySelector('[data-accounting-drawer-kicker]'),
    drawerTitle: root.querySelector('[data-accounting-drawer-title]'),
    drawerBody: root.querySelector('[data-accounting-drawer-body]'),
    removal: root.querySelector('[data-accounting-removal]'),
    removalCard: root.querySelector('.admin-accounting-removal-card'),
    removalCloseButtons: root.querySelectorAll('[data-accounting-removal-close]'),
    removalForm: root.querySelector('[data-accounting-removal-form]'),
    removalSummary: root.querySelector('[data-accounting-removal-summary]'),
    removalImpact: root.querySelector('[data-accounting-removal-impact]'),
    removalPhrase: root.querySelector('[data-accounting-removal-phrase]'),
    removalError: root.querySelector('[data-accounting-removal-error]'),
    removalSubmit: root.querySelector('[data-accounting-removal-submit]'),
    receiptModal: root.querySelector('[data-accounting-receipt-modal]'),
    receiptCard: root.querySelector('.admin-accounting-receipt-card'),
    receiptCloseButtons: root.querySelectorAll('[data-accounting-receipt-close]'),
    receiptPreview: root.querySelector('[data-accounting-receipt-preview]'),
    receiptLoading: root.querySelector('[data-accounting-receipt-loading]'),
    receiptImage: root.querySelector('[data-accounting-receipt-image]'),
    receiptPdf: root.querySelector('[data-accounting-receipt-pdf]'),
    receiptTitle: root.querySelector('[data-accounting-receipt-title]'),
    receiptNewTab: root.querySelector('[data-accounting-receipt-new-tab]'),
    receiptCount: root.querySelector('[data-accounting-receipt-count]'),
    receiptList: root.querySelector('[data-accounting-receipt-list]'),
    receiptNav: root.querySelector('[data-accounting-receipt-nav]'),
    receiptPosition: root.querySelector('[data-accounting-receipt-position]'),
    receiptPrevious: root.querySelector('[data-accounting-receipt-previous]'),
    receiptNext: root.querySelector('[data-accounting-receipt-next]'),
    receiptAdd: root.querySelector('[data-accounting-receipt-add]'),
    receiptManagement: root.querySelector('[data-accounting-receipt-management]'),
    receiptManagementCloseButtons: root.querySelectorAll('[data-accounting-receipt-management-close]'),
    receiptManagementForm: root.querySelector('[data-accounting-receipt-management-form]'),
    receiptManagementTitle: root.querySelector('[data-accounting-receipt-management-title]'),
    receiptManagementCopy: root.querySelector('[data-accounting-receipt-management-copy]'),
    receiptManagementReplacement: root.querySelector('[data-accounting-receipt-replacement]'),
    receiptManagementReplacementFile: root.querySelector('[data-accounting-receipt-replacement-file]'),
    receiptManagementError: root.querySelector('[data-accounting-receipt-management-error]'),
    receiptManagementSubmit: root.querySelector('[data-accounting-receipt-management-submit]')
  };

  const buildUrl = (action, options = {}) => {
    const params = new URLSearchParams({
      action,
      month: options.month || state.month
    });
    [
      'date_from',
      'date_to',
      'due_from',
      'due_to',
      'status',
      'type',
      'search',
      'include_voided',
      'review_status',
      'brand',
      'channel',
      'order_no',
      'transaction_id',
      'bill_id',
      'format',
      'limit'
    ].forEach((key) => {
      if (options[key]) params.set(key, options[key]);
    });
    if (options.cacheBust) params.set('_ts', String(Date.now()));
    return `${endpoint}?${params.toString()}`;
  };

  const lastMonthKey = () => {
    const range = parseMonth(state.month);
    const date = new Date(Date.UTC(range.year, range.month - 2, 1));
    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
  };

  const rangeOptions = () => {
    const range = parseMonth(state.month);
    if (state.range === 'last_month') {
      const previousMonth = lastMonthKey();
      const previous = parseMonth(previousMonth);
      return { month: previousMonth, date_from: previous.start, date_to: previous.end };
    }
    if (state.range === 'ytd') {
      return { month: state.month, date_from: `${range.year}-01-01`, date_to: range.end };
    }
    if (state.range === 'custom') {
      return {
        month: state.month,
        date_from: refs.dateFrom?.value || '',
        date_to: refs.dateTo?.value || ''
      };
    }
    return { month: state.month };
  };

  const accountingCacheKey = (options = rangeOptions()) => {
    const params = new URLSearchParams({
      range: state.range,
      month: options.month || state.month,
      date_from: options.date_from || '',
      date_to: options.date_to || ''
    });
    return `${ACCOUNTING_CACHE_PREFIX}:${params.toString()}`;
  };

  const getLookupPayload = () => ({
    accounts: state.accounts,
    categories: state.categories,
    counterparties: state.counterparties,
    preferences: state.preferences
  });

  const applyLookupsPayload = (payload, { renderControls = true } = {}) => {
    if (!payload || !Array.isArray(payload.accounts) || !Array.isArray(payload.categories) || !Array.isArray(payload.counterparties)) {
      return false;
    }
    state.accounts = payload.accounts;
    state.categories = payload.categories;
    state.counterparties = payload.counterparties;
    if (payload.preferences && typeof payload.preferences === 'object') {
      state.preferences = {
        lists: { ...defaultPreferences.lists, ...(payload.preferences.lists || {}) },
        terms: withBoardTerms({ ...defaultPreferences.terms, ...(payload.preferences.terms || {}) })
      };
    }
    state.lookupsLoaded = true;
    if (renderControls) renderLookups();
    return true;
  };

  const applyAccountingPayload = (payload, renderOptions = {}) => {
    state.summary = payload?.summary || {};
    state.bills = Array.isArray(payload?.bills) ? payload.bills : [];
    state.transactions = Array.isArray(payload?.transactions) ? payload.transactions : [];
    state.ledger = Array.isArray(payload?.ledger) ? payload.ledger : [];
    state.reviewQueue = Array.isArray(payload?.reviewQueue) ? payload.reviewQueue : [];
    state.cashFlow = payload?.cashFlow || null;
    applyLookupsPayload(payload?.lookups, { renderControls: false });
    render(renderOptions);
  };

  const amountInputToRaw = (value) => String(value || '').replace(/[^0-9]/g, '');
  const normalizeAmountInput = (value) => {
    const raw = amountInputToRaw(value);
    return raw ? formatCurrency(raw) : '';
  };
  // The entry's Amount field shows "Rp" as a fixed prefix (board), so its value is the number alone.
  const amountDigits = (value) => {
    const raw = amountInputToRaw(value);
    return raw ? Math.round(Number(raw)).toLocaleString('id-ID') : '';
  };
  const statusClass = (status) => `admin-accounting-chip admin-accounting-chip-${String(status || 'unknown').toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
  const option = (value, label, selected = false) => `<option value="${escapeHtml(String(value))}"${selected ? ' selected' : ''}>${escapeHtml(label)}</option>`;

  const modeConfig = {
    expense_paid: {
      helper: 'Money out from a business account.',
      action: 'create_transaction',
      type: 'expense',
      direction: 'money_out',
      shown: ['transaction_date', 'account_id', 'category_id', 'counterparty']
    },
    bill_received: {
      helper: 'Supplier invoice saved before payment.',
      action: 'create_bill',
      shown: ['issue_date', 'due_date', 'category_id', 'counterparty', 'bill_no']
    },
    pay_bill: {
      helper: 'Payment against an open bill.',
      action: 'mark_bill_paid',
      shown: ['transaction_date', 'bill_id', 'account_id']
    },
    customer_refund: {
      helper: 'Money returned to a customer. Add the order number or reference so it can be traced.',
      action: 'create_transaction',
      type: 'refund',
      direction: 'money_out',
      shown: ['transaction_date', 'account_id', 'category_id', 'counterparty']
    },
    transfer: {
      helper: 'Internal movement between accounts.',
      action: 'create_transaction',
      type: 'transfer',
      direction: 'internal_transfer',
      shown: ['transaction_date', 'account_id', 'to_account_id', 'transfer_fee_amount', 'category_id']
    },
    manual_income: {
      helper: 'Non-marketplace money in.',
      action: 'create_transaction',
      type: 'manual_income',
      direction: 'money_in',
      shown: ['transaction_date', 'account_id', 'category_id', 'counterparty', 'income_type'],
      warning: true
    }
  };

  // The shared toast (admin-chrome.js, Dialogs board).
  const showToast = (message, isError = false) => {
    window.edToast?.({ title: message, tone: isError === 'info' ? 'info' : (isError ? 'error' : 'success') });
  };

  const safeReceiptUrl = (value) => {
    const raw = String(value || '').trim();
    if (!raw) return '';
    try {
      const parsed = new URL(raw, window.location.origin);
      return ['http:', 'https:'].includes(parsed.protocol) ? parsed.href : '';
    } catch (_error) {
      return '';
    }
  };

  const receiptItems = (record) => {
    const items = (Array.isArray(record?.receipts) ? record.receipts : [])
      .map((receipt) => ({
        ...receipt,
        url: safeReceiptUrl(receipt?.url || '')
      }))
      .filter((receipt) => receipt.url);
    if (items.length) return items;
    const fallbackUrl = safeReceiptUrl(record?.receipt_url || record?.attachment_url || '');
    return fallbackUrl ? [{ url: fallbackUrl, name: record?.receipt_name || 'Receipt' }] : [];
  };

  const receiptButtonsMarkup = (record, compact = false) => {
    const items = receiptItems(record);
    const directOrderId = record?.receipt_entity_type === 'direct_order'
      ? Number(record?.receipt_entity_id || record?.source_id || 0)
      : 0;
    if (!items.length && directOrderId < 1) return '';
    const galleryItems = items.map((receipt, index) => ({
      url: receipt.url,
      name: receipt.name || `Receipt ${index + 1}`
    }));
    const transactionId = String(record?.kind || '') === 'transaction' || record?.transaction_key
      ? Number(record?.source_id || record?.id || 0)
      : 0;
    const countLabel = `${items.length} ${items.length === 1 ? 'receipt' : 'receipts'}`;
    return `<div class="admin-accounting-receipt-links${compact ? ' is-compact' : ''}">
      ${items.length ? `<button type="button" class="admin-accounting-review-receipt" data-accounting-receipt-open="${escapeHtml(items[0].url)}" data-accounting-receipt-name="${escapeHtml(galleryItems[0].name)}" data-accounting-receipt-items="${escapeHtml(encodeURIComponent(JSON.stringify(galleryItems)))}" data-accounting-receipt-transaction-id="${transactionId}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4.5c-5.2 0-9.2 4.1-10.5 7.5C2.8 15.4 6.8 19.5 12 19.5s9.2-4.1 10.5-7.5C21.2 8.6 17.2 4.5 12 4.5Zm0 12.2a4.7 4.7 0 1 1 0-9.4 4.7 4.7 0 0 1 0 9.4Zm0-2.4a2.3 2.3 0 1 0 0-4.6 2.3 2.3 0 0 0 0 4.6Z"/></svg>
        <span>Review ${escapeHtml(countLabel)}</span><small>Open gallery</small>
      </button>` : ''}
      ${directOrderId > 0 && items.length < 5 ? `<button type="button" class="admin-accounting-review-receipt" data-accounting-direct-order-receipt-add="${directOrderId}" data-accounting-receipt-capacity="${5 - items.length}">
        <span>+ ${items.length ? 'Add another receipt' : 'Add receipt'}</span><small>${5 - items.length} ${5 - items.length === 1 ? 'slot' : 'slots'} left</small>
      </button>` : ''}
    </div>`;
  };

  const receiptManagementMarkup = (record) => {
    const items = receiptItems(record);
    if (!items.length) return '';
    return `<div class="admin-accounting-receipt-management-list">${items.map((receipt, index) => `
      <div>
        <span><strong>${escapeHtml(receipt.name || `Receipt ${index + 1}`)}</strong><small>Protected proof ${index + 1} of ${items.length}</small></span>
        <span>
          <button type="button" class="admin-soft-btn" data-accounting-receipt-manage="replace" data-accounting-receipt-id="${Number(receipt.id)}" data-accounting-receipt-transaction-id="${Number(record?.id || 0)}" data-accounting-receipt-name="${escapeHtml(receipt.name || `Receipt ${index + 1}`)}">Replace</button>
          <button type="button" class="admin-danger-btn" data-accounting-receipt-manage="delete" data-accounting-receipt-id="${Number(receipt.id)}" data-accounting-receipt-transaction-id="${Number(record?.id || 0)}" data-accounting-receipt-name="${escapeHtml(receipt.name || `Receipt ${index + 1}`)}">Delete</button>
        </span>
      </div>
    `).join('')}</div>`;
  };

  const selectedReceiptPreviewUrls = new WeakMap();
  const receiptFilesBeforeBrowse = new WeakMap();

  const clearSelectedReceiptPreviews = (input, container) => {
    (selectedReceiptPreviewUrls.get(input) || []).forEach((url) => URL.revokeObjectURL(url));
    selectedReceiptPreviewUrls.delete(input);
    if (container instanceof HTMLElement) {
      container.replaceChildren();
      container.hidden = true;
    }
  };

  const formatFileSize = (bytes) => {
    const size = Number(bytes || 0);
    if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
  };

  const renderReceiptSelection = (input, container) => {
    if (!(input instanceof HTMLInputElement) || !(container instanceof HTMLElement)) return;
    clearSelectedReceiptPreviews(input, container);
    const files = Array.from(input.files || []);
    if (!files.length) return;
    const capacity = Math.max(1, Number(input.dataset.accountingReceiptCapacity || 5));
    const previewUrls = [];
    const cards = files.map((file, index) => {
      const isImage = String(file.type || '').startsWith('image/');
      const previewUrl = isImage ? URL.createObjectURL(file) : '';
      if (previewUrl) previewUrls.push(previewUrl);
      return `
        <article class="admin-accounting-receipt-selection-card">
          <span class="admin-accounting-receipt-selection-preview${previewUrl ? ' has-image' : ''}">
            ${previewUrl ? `<img src="${escapeHtml(previewUrl)}" alt="">` : '<b>PDF</b>'}
          </span>
          <span class="admin-accounting-receipt-selection-copy">
            <strong title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</strong>
            <small>${escapeHtml(formatFileSize(file.size))} · ready to upload</small>
          </span>
          <button type="button" data-accounting-receipt-remove="${index}" aria-label="Remove ${escapeHtml(file.name)}">×</button>
        </article>
      `;
    });
    selectedReceiptPreviewUrls.set(input, previewUrls);
    container.innerHTML = `
      <div class="admin-accounting-receipt-selection-head">
        <strong>${files.length} of ${capacity} ${capacity === 1 ? 'file' : 'files'} selected</strong>
        <span>All listed files will be saved with this payment.</span>
      </div>
      <div class="admin-accounting-receipt-selection-grid">${cards.join('')}</div>
    `;
    container.hidden = false;
  };

  const removeSelectedReceipt = (input, index, container) => {
    if (!(input instanceof HTMLInputElement) || !Number.isInteger(index)) return;
    const transfer = new DataTransfer();
    Array.from(input.files || []).forEach((file, fileIndex) => {
      if (fileIndex !== index) transfer.items.add(file);
    });
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  };

  const mergeReceiptFileSelection = (input) => {
    if (!(input instanceof HTMLInputElement) || !input.multiple) return;
    const previousFiles = receiptFilesBeforeBrowse.get(input) || [];
    receiptFilesBeforeBrowse.delete(input);
    if (!previousFiles.length) return;
    const combined = [...previousFiles, ...Array.from(input.files || [])];
    const uniqueFiles = combined.filter((file, index) => combined.findIndex((candidate) => (
      candidate.name === file.name
      && candidate.size === file.size
      && candidate.lastModified === file.lastModified
    )) === index);
    const transfer = new DataTransfer();
    uniqueFiles.forEach((file) => transfer.items.add(file));
    input.files = transfer.files;
  };

  const validateReceiptFiles = (input, capacity = 5) => {
    const files = Array.from(input?.files || []);
    if (files.length > capacity) {
      input.value = '';
      showToast(`Choose no more than ${capacity} proof-of-payment file${capacity === 1 ? '' : 's'}.`, true);
      return false;
    }
    if (files.some((file) => file.size > 10 * 1024 * 1024)) {
      input.value = '';
      showToast('Each proof-of-payment file must be 10 MB or smaller.', true);
      return false;
    }
    return true;
  };

  const chooseDirectOrderReceipts = (button) => {
    if (!(button instanceof HTMLButtonElement)) return;
    const directOrderId = Number(button.dataset.accountingDirectOrderReceiptAdd || 0);
    const capacity = Math.max(0, Number(button.dataset.accountingReceiptCapacity || 0));
    if (!Number.isInteger(directOrderId) || directOrderId < 1 || capacity < 1) return;
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'application/pdf,image/png,image/jpeg,image/webp';
    input.multiple = true;
    input.hidden = true;
    input.addEventListener('change', async () => {
      const receiptFiles = Array.from(input.files || []);
      if (!receiptFiles.length || !validateReceiptFiles(input, capacity)) {
        input.remove();
        return;
      }
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      try {
        const body = new FormData();
        body.set('action', 'attach_direct_order_receipts');
        body.set('direct_order_id', String(directOrderId));
        receiptFiles.forEach((file) => body.append('receipt_files[]', file, file.name));
        await requestJson(endpoint, { method: 'POST', body });
        showToast(`${receiptFiles.length} ${receiptFiles.length === 1 ? 'receipt' : 'receipts'} attached to the direct order.`);
        await loadSafely(true);
      } catch (error) {
        showToast(error?.message || 'Unable to attach the receipt to this direct order.', true);
      } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        input.remove();
      }
    }, { once: true });
    document.body.append(input);
    window.addEventListener('focus', () => {
      window.setTimeout(() => {
        if (!input.files?.length) input.remove();
      }, 0);
    }, { once: true });
    input.click();
  };

  let receiptObjectUrl = '';
  let receiptRequest = 0;
  let receiptGalleryItems = [];
  let receiptGalleryIndex = 0;
  let receiptGalleryTransactionId = 0;

  const resetReceiptPreview = () => {
    if (receiptObjectUrl) URL.revokeObjectURL(receiptObjectUrl);
    receiptObjectUrl = '';
    if (refs.receiptImage) {
      refs.receiptImage.hidden = true;
      refs.receiptImage.onload = null;
      refs.receiptImage.onerror = null;
      refs.receiptImage.removeAttribute('src');
    }
    if (refs.receiptPdf) {
      refs.receiptPdf.hidden = true;
      refs.receiptPdf.removeAttribute('data');
    }
  };

  const closeReceipt = () => {
    receiptRequest += 1;
    if (refs.receiptModal) refs.receiptModal.hidden = true;
    resetReceiptPreview();
    receiptGalleryItems = [];
    receiptGalleryIndex = 0;
    receiptGalleryTransactionId = 0;
    if (refs.receiptList) refs.receiptList.replaceChildren();
  };

  const closeRemoval = () => {
    if (refs.removal) refs.removal.hidden = true;
    if (refs.removalForm instanceof HTMLFormElement) refs.removalForm.reset();
    if (refs.removalError) refs.removalError.hidden = true;
  };

  const openRemoval = (kind, id) => {
    if (!refs.removal || !(refs.removalForm instanceof HTMLFormElement)) return;
    const safeKind = kind === 'bill' ? 'bill' : 'transaction';
    const numericId = Number(id || 0);
    if (!Number.isInteger(numericId) || numericId < 1) return;
    const item = safeKind === 'bill'
      ? state.bills.find((row) => Number(row.id) === numericId)
      : state.transactions.find((row) => Number(row.id) === numericId);
    const ledgerItem = state.ledger.find((row) => row.kind === safeKind && Number(row.source_id) === numericId);
    const reference = safeKind === 'bill'
      ? (item?.bill_no || item?.bill_key || `Bill #${numericId}`)
      : (item?.transaction_key || `Transaction #${numericId}`);
    const phrase = `REMOVE ${safeKind.toUpperCase()} ${numericId}`;
    refs.removalForm.reset();
    refs.removalForm.elements.kind.value = safeKind;
    refs.removalForm.elements.source_id.value = String(numericId);
    if (refs.removalPhrase) refs.removalPhrase.textContent = phrase;
    if (refs.removalSummary) refs.removalSummary.textContent = `${reference} will disappear from normal transaction history and the Activity ledger.`;
    if (refs.removalImpact) {
      refs.removalImpact.textContent = safeKind === 'transaction' && (item?.type === 'bill_payment' || ledgerItem?.entry_type === 'bill_payment')
        ? 'This payment will be reversed and its bills will become outstanding again. The reason remains in the private audit trail.'
        : (safeKind === 'bill'
          ? 'A bill with payments cannot be removed until its payment transactions are removed first. The reason remains in the private audit trail.'
          : 'Accounting totals will stop including this transaction. The reason remains in the private audit trail.');
    }
    if (refs.removalError) refs.removalError.hidden = true;
    refs.removal.hidden = false;
    window.requestAnimationFrame(() => {
      refs.removalCard?.focus();
      refs.removalForm?.elements.removal_reason?.focus();
    });
  };

  const submitRemoval = async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    const data = new FormData(form);
    const kind = String(data.get('kind') || '') === 'bill' ? 'bill' : 'transaction';
    const sourceId = String(data.get('source_id') || '');
    const originalLabel = refs.removalSubmit?.textContent || 'Remove from normal views';
    if (refs.removalSubmit instanceof HTMLButtonElement) {
      refs.removalSubmit.disabled = true;
      refs.removalSubmit.textContent = 'Removing…';
    }
    try {
      await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: `remove_${kind}`,
          [`${kind}_id`]: sourceId,
          removal_reason: String(data.get('removal_reason') || '').trim(),
          admin_key: String(data.get('admin_key') || ''),
          confirmation: String(data.get('confirmation') || '').trim()
        })
      });
      closeRemoval();
      if (refs.drawer) refs.drawer.hidden = true;
      state.cashHistoryLoaded = false;
      showToast(`${kind === 'bill' ? 'Bill' : 'Transaction'} removed from normal views.`);
      await loadSafely(true);
    } catch (error) {
      if (refs.removalError) {
        refs.removalError.hidden = false;
        refs.removalError.textContent = error?.message || 'Unable to remove this entry.';
      }
    } finally {
      if (refs.removalSubmit instanceof HTMLButtonElement) {
        refs.removalSubmit.disabled = false;
        refs.removalSubmit.textContent = originalLabel;
      }
    }
  };

  const closeReceiptManagement = () => {
    if (refs.receiptManagement) refs.receiptManagement.hidden = true;
    if (refs.receiptManagementForm instanceof HTMLFormElement) {
      const selection = refs.receiptManagementForm.querySelector('[data-accounting-receipt-selection]');
      if (refs.receiptManagementReplacementFile instanceof HTMLInputElement) {
        clearSelectedReceiptPreviews(refs.receiptManagementReplacementFile, selection);
      }
      refs.receiptManagementForm.reset();
      delete refs.receiptManagementForm.dataset.transactionId;
    }
    if (refs.receiptManagementError) refs.receiptManagementError.hidden = true;
  };

  const openReceiptManagement = (button) => {
    if (!(button instanceof HTMLElement) || !refs.receiptManagement || !(refs.receiptManagementForm instanceof HTMLFormElement)) return;
    const action = button.dataset.accountingReceiptManage === 'replace' ? 'replace' : 'delete';
    const receiptId = Number(button.dataset.accountingReceiptId || 0);
    const transactionId = Number(button.dataset.accountingReceiptTransactionId || 0);
    if (!Number.isInteger(receiptId) || receiptId < 0 || !Number.isInteger(transactionId) || transactionId < 1) return;
    const name = button.dataset.accountingReceiptName || `Receipt ${receiptId}`;
    refs.receiptManagementForm.reset();
    refs.receiptManagementForm.elements.receipt_id.value = String(receiptId);
    refs.receiptManagementForm.elements.receipt_action.value = action;
    refs.receiptManagementForm.dataset.transactionId = String(transactionId);
    if (refs.receiptManagementTitle) refs.receiptManagementTitle.textContent = action === 'replace' ? 'Replace receipt' : 'Delete receipt';
    if (refs.receiptManagementCopy) {
      refs.receiptManagementCopy.textContent = action === 'replace'
        ? `Replace “${name}” with one new proof. The other receipts stay unchanged.`
        : `Permanently remove “${name}” from this payment.`;
    }
    if (refs.receiptManagementReplacement instanceof HTMLElement) refs.receiptManagementReplacement.hidden = action !== 'replace';
    if (refs.receiptManagementReplacementFile instanceof HTMLInputElement) refs.receiptManagementReplacementFile.required = action === 'replace';
    if (refs.receiptManagementSubmit instanceof HTMLButtonElement) {
      refs.receiptManagementSubmit.textContent = action === 'replace' ? 'Replace receipt' : 'Delete receipt';
    }
    if (refs.receiptManagementError) refs.receiptManagementError.hidden = true;
    refs.receiptManagement.hidden = false;
    window.requestAnimationFrame(() => refs.receiptManagementForm?.elements.admin_key?.focus());
  };

  const submitReceiptManagement = async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    const data = new FormData(form);
    const action = String(data.get('receipt_action') || '') === 'replace' ? 'replace' : 'delete';
    const receiptId = String(data.get('receipt_id') || '');
    const transactionId = String(form.dataset.transactionId || '');
    const replacementFile = refs.receiptManagementReplacementFile?.files?.[0] || null;
    if (action === 'replace' && !replacementFile) {
      if (refs.receiptManagementError) {
        refs.receiptManagementError.hidden = false;
        refs.receiptManagementError.textContent = 'Choose the replacement proof first.';
      }
      return;
    }
    const originalLabel = refs.receiptManagementSubmit?.textContent || 'Save receipt change';
    if (refs.receiptManagementSubmit instanceof HTMLButtonElement) {
      refs.receiptManagementSubmit.disabled = true;
      refs.receiptManagementSubmit.textContent = action === 'replace' ? 'Replacing…' : 'Deleting…';
    }
    try {
      if (action === 'replace' && replacementFile) {
        const body = new FormData();
        body.set('action', 'replace_receipt');
        body.set('receipt_id', receiptId);
        body.set('transaction_id', transactionId);
        body.set('admin_key', String(data.get('admin_key') || ''));
        body.set('receipt_file', replacementFile, replacementFile.name);
        await requestJson(endpoint, { method: 'POST', body });
      } else {
        await requestJson(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'delete_receipt',
            receipt_id: receiptId,
            transaction_id: transactionId,
            admin_key: String(data.get('admin_key') || '')
          })
        });
      }
      closeReceiptManagement();
      showToast(action === 'replace' ? 'Receipt replaced.' : 'Receipt deleted.');
      await loadSafely(true);
      if (transactionId) await openDrawer('transaction', transactionId);
    } catch (error) {
      if (refs.receiptManagementError) {
        refs.receiptManagementError.hidden = false;
        refs.receiptManagementError.textContent = error?.message || 'Unable to change this receipt.';
      }
    } finally {
      if (refs.receiptManagementSubmit instanceof HTMLButtonElement) {
        refs.receiptManagementSubmit.disabled = false;
        refs.receiptManagementSubmit.textContent = originalLabel;
      }
    }
  };

  const renderReceiptGalleryControls = () => {
    const count = receiptGalleryItems.length;
    if (refs.receiptCount) refs.receiptCount.textContent = `${count} ${count === 1 ? 'receipt' : 'receipts'} attached`;
    if (refs.receiptPosition) refs.receiptPosition.textContent = `${receiptGalleryIndex + 1} of ${count}`;
    if (refs.receiptNav) refs.receiptNav.hidden = count < 2;
    if (refs.receiptPrevious instanceof HTMLButtonElement) refs.receiptPrevious.disabled = receiptGalleryIndex <= 0;
    if (refs.receiptNext instanceof HTMLButtonElement) refs.receiptNext.disabled = receiptGalleryIndex >= count - 1;
    if (refs.receiptAdd instanceof HTMLButtonElement) refs.receiptAdd.hidden = receiptGalleryTransactionId < 1 || count >= 5;
    if (refs.receiptList) {
      refs.receiptList.innerHTML = receiptGalleryItems.map((receipt, index) => `
        <button type="button" class="${index === receiptGalleryIndex ? 'is-active' : ''}" data-accounting-receipt-gallery-index="${index}">
          <b>${index + 1}</b>
          <span><strong>${escapeHtml(receipt.name || `Receipt ${index + 1}`)}</strong><small>${index === receiptGalleryIndex ? 'Viewing now' : 'View receipt'}</small></span>
        </button>
      `).join('');
    }
  };

  const openReceipt = async (url, name = 'Receipt', galleryItems = null, galleryIndex = 0, transactionId = 0) => {
    const safeUrl = safeReceiptUrl(url);
    if (!safeUrl || !refs.receiptModal) {
      showToast('This receipt link cannot be previewed.', true);
      return;
    }
    if (Array.isArray(galleryItems) && galleryItems.length) {
      receiptGalleryItems = galleryItems
        .map((item, index) => ({ url: safeReceiptUrl(item?.url || ''), name: String(item?.name || `Receipt ${index + 1}`) }))
        .filter((item) => item.url);
      receiptGalleryIndex = Math.max(0, Math.min(receiptGalleryItems.length - 1, Number(galleryIndex || 0)));
      receiptGalleryTransactionId = Number(transactionId || 0);
    } else if (!receiptGalleryItems.length) {
      receiptGalleryItems = [{ url: safeUrl, name: name || 'Receipt' }];
      receiptGalleryIndex = 0;
      receiptGalleryTransactionId = Number(transactionId || 0);
    }
    renderReceiptGalleryControls();
    const requestId = ++receiptRequest;
    resetReceiptPreview();
    if (refs.receiptTitle) refs.receiptTitle.textContent = name || 'Receipt';
    if (refs.receiptNewTab) refs.receiptNewTab.href = safeUrl;
    if (refs.receiptLoading) {
      refs.receiptLoading.hidden = false;
      refs.receiptLoading.textContent = 'Loading receipt…';
    }
    refs.receiptModal.hidden = false;
    window.requestAnimationFrame(() => refs.receiptCard?.focus());
    try {
      const parsed = new URL(safeUrl);
      if (parsed.origin !== window.location.origin) throw new Error('external_receipt');
      const response = await fetch(safeUrl, { credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok) throw new Error(`HTTP ${response.status}`);
      const blob = await response.blob();
      if (requestId !== receiptRequest) return;
      const mime = String(blob.type || response.headers.get('Content-Type') || '').split(';')[0].toLowerCase();
      receiptObjectUrl = URL.createObjectURL(blob);
      if (mime.startsWith('image/') && refs.receiptImage) {
        refs.receiptImage.src = receiptObjectUrl;
        refs.receiptImage.hidden = false;
      } else if (mime === 'application/pdf' && refs.receiptPdf) {
        refs.receiptPdf.data = receiptObjectUrl;
        refs.receiptPdf.hidden = false;
      } else {
        throw new Error('unsupported_receipt');
      }
      if (refs.receiptLoading) refs.receiptLoading.hidden = true;
    } catch (_error) {
      if (requestId !== receiptRequest) return;
      resetReceiptPreview();
      const isExternal = new URL(safeUrl).origin !== window.location.origin;
      if (isExternal && refs.receiptImage) {
        refs.receiptImage.onload = () => {
          if (requestId === receiptRequest && refs.receiptLoading) refs.receiptLoading.hidden = true;
        };
        refs.receiptImage.onerror = () => {
          if (requestId !== receiptRequest || !refs.receiptLoading) return;
          refs.receiptImage.hidden = true;
          refs.receiptLoading.hidden = false;
          refs.receiptLoading.textContent = 'This receipt host does not allow an embedded preview. Use “Open in new tab” to review it.';
        };
        refs.receiptImage.src = safeUrl;
        refs.receiptImage.hidden = false;
      } else if (refs.receiptLoading) {
        refs.receiptLoading.hidden = false;
        refs.receiptLoading.textContent = 'Preview unavailable. Use “Open in new tab” to review this receipt.';
      }
    }
  };

  const openReceiptFromButton = (button) => {
    if (!(button instanceof HTMLElement)) return;
    let items = [];
    try {
      const decoded = decodeURIComponent(button.dataset.accountingReceiptItems || '');
      const parsed = JSON.parse(decoded);
      if (Array.isArray(parsed)) items = parsed;
    } catch (_error) {
      items = [];
    }
    const gallery = items.length ? items : [{
      url: button.dataset.accountingReceiptOpen || '',
      name: button.dataset.accountingReceiptName || 'Receipt'
    }];
    openReceipt(
      gallery[0]?.url || '',
      gallery[0]?.name || 'Receipt',
      gallery,
      0,
      Number(button.dataset.accountingReceiptTransactionId || 0)
    );
  };

  const setFormError = (message = '') => {
    if (!refs.formError) return;
    refs.formError.hidden = !message;
    refs.formError.textContent = message;
    if (message) showToast(message, true);
  };

  const accountOptionsForRole = (role) => state.accounts.filter((account) => (
    String(account.type || '') !== 'marketplace_wallet'
    && Number(role === 'pay' ? account.can_pay : account.can_receive) === 1
  ));

  const renderAccountOptions = () => {
    const sourceRole = state.mode === 'manual_income' ? 'receive' : 'pay';
    const sourceAccounts = accountOptionsForRole(sourceRole);
    const destinationAccounts = accountOptionsForRole('receive');
    const selectedAccount = refs.accountSelect?.value || '';
    const selectedToAccount = refs.toAccountSelect?.value || '';
    if (refs.accountSelect) {
      refs.accountSelect.innerHTML = [
        option('', 'Choose account'),
        ...sourceAccounts.map((account) => option(account.id, account.name))
      ].join('');
      refs.accountSelect.value = sourceAccounts.some((account) => String(account.id) === selectedAccount) ? selectedAccount : '';
    }
    if (refs.toAccountSelect) {
      refs.toAccountSelect.innerHTML = [
        option('', 'Choose account'),
        ...destinationAccounts.map((account) => option(account.id, account.name))
      ].join('');
      refs.toAccountSelect.value = destinationAccounts.some((account) => String(account.id) === selectedToAccount) ? selectedToAccount : '';
    }
  };

  const billableCategories = () => state.categories.filter((item) => (
    item.parent_id !== null
    && Number(item.is_selectable) === 1
  ));

  const categoryLabel = (category) => (
    category?.parent_name ? `${category.parent_name} - ${category.name}` : String(category?.name || '')
  );

  const internalTransferCategories = () => state.categories.filter((category) => category.parent_id !== null);

  const internalTransferCategory = () => state.categories.find((category) => (
    String(category.category_key || '').trim() === 'operating-cash'
  )) || internalTransferCategories().find((category) => (
    String(category.account_code || '').trim() === '11102'
  )) || internalTransferCategories().find((category) => {
    const name = String(category.name || '').trim().toLocaleLowerCase('id-ID');
    const parentName = String(category.parent_name || '').trim().toLocaleLowerCase('id-ID');
    return (name.startsWith('kas operasional') || name.startsWith('operating cash'))
      && (parentName.startsWith('kas, bank & settlement') || parentName.startsWith('cash, bank & settlement'));
  });

  const categoriesForCombobox = (combobox) => {
    if (combobox === refs.categoryCombobox && state.mode === 'transfer') {
      const category = internalTransferCategory();
      return category ? [category] : [];
    }
    return billableCategories();
  };

  const categoryComboboxMarkup = (selectedCategoryId = '') => `
    <div class="admin-accounting-category-combobox" data-accounting-category-combobox>
      <input type="hidden" name="category_id" value="${escapeHtml(String(selectedCategoryId || ''))}" data-accounting-category-value>
      <button type="button" class="admin-accounting-category-trigger" data-accounting-category-trigger aria-haspopup="listbox" aria-expanded="false">
        <span data-accounting-category-label>Choose category</span>
        <b aria-hidden="true">⌄</b>
      </button>
      <div class="admin-accounting-category-menu" data-accounting-category-menu hidden>
        <div class="admin-accounting-category-search">
          <span aria-hidden="true">⌕</span>
          <input type="search" data-accounting-category-search placeholder="Search categories…" autocomplete="off" aria-label="Search categories">
        </div>
        <div class="admin-accounting-category-results" data-accounting-category-results role="listbox"></div>
      </div>
    </div>
  `;

  const renderCategoryCombobox = (combobox) => {
    if (!(combobox instanceof HTMLElement)) return;
    const valueInput = combobox.querySelector('[data-accounting-category-value]');
    const label = combobox.querySelector('[data-accounting-category-label]');
    const searchInput = combobox.querySelector('[data-accounting-category-search]');
    const results = combobox.querySelector('[data-accounting-category-results]');
    if (!(valueInput instanceof HTMLInputElement) || !(results instanceof HTMLElement)) return;
    const selectedValue = valueInput.value;
    const selectedCategory = state.categories.find((category) => category.parent_id !== null && String(category.id) === selectedValue);
    if (label instanceof HTMLElement) label.textContent = selectedCategory ? categoryLabel(selectedCategory) : 'Choose category';
    const search = String(searchInput?.value || '').trim().toLocaleLowerCase('id-ID');
    const visible = categoriesForCombobox(combobox).filter((category) => (
      !search || `${category.parent_name || ''} ${category.name || ''} ${category.account_code || ''}`.toLocaleLowerCase('id-ID').includes(search)
    ));
    results.innerHTML = visible.length
      ? visible.map((category) => {
        const selected = String(category.id) === selectedValue;
        const summary = String(category.help_summary || category.guidance?.hover_summary || `Open the full guide for ${category.name || 'this category'}.`);
        const codeCopy = category.account_code && !String(category.name || '').includes(String(category.account_code))
          ? ` · Code ${category.account_code}`
          : '';
        return `
          <div class="admin-accounting-category-result">
            <button type="button" role="option" data-accounting-category-option="${escapeHtml(String(category.id))}" aria-selected="${selected ? 'true' : 'false'}">
              <span>${escapeHtml(category.name || '')}</span>
              <small>${escapeHtml(`${category.parent_name || 'General'}${codeCopy}`)}</small>
              <b aria-hidden="true">${selected ? '✓' : ''}</b>
            </button>
            <a class="admin-accounting-category-info" href="../accounting-category/?category_id=${encodeURIComponent(String(category.id))}" target="_blank" rel="noopener noreferrer" title="${escapeHtml(summary)}" aria-label="About ${escapeHtml(category.name || 'this category')}; opens detailed guidance in a new tab">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 10v6M12 7h.01"/></svg>
            </a>
          </div>
        `;
      }).join('')
      : '<p class="admin-accounting-category-empty">No matching categories</p>';
    if (combobox === refs.categoryCombobox) syncEntryCampaign(); else syncDrawerCampaign();
  };

  const renderCategoryOptions = () => {
    if (state.mode === 'transfer' && refs.categoryValue) {
      refs.categoryValue.value = String(internalTransferCategory()?.id || '');
    }
    renderCategoryCombobox(refs.categoryCombobox);
  };

  const closeCategoryCombobox = (combobox) => {
    if (!(combobox instanceof HTMLElement)) return;
    const menu = combobox.querySelector('[data-accounting-category-menu]');
    const trigger = combobox.querySelector('[data-accounting-category-trigger]');
    if (menu instanceof HTMLElement) {
      menu.hidden = true;
      menu.classList.remove('opens-upward');
      menu.classList.remove('aligns-left');
      menu.style.removeProperty('--accounting-category-results-max-height');
    }
    if (trigger instanceof HTMLButtonElement) trigger.setAttribute('aria-expanded', 'false');
  };

  const closeCategoryComboboxes = (except = null) => {
    root.querySelectorAll('[data-accounting-category-combobox]').forEach((combobox) => {
      if (combobox !== except) closeCategoryCombobox(combobox);
    });
  };

  const openCategoryCombobox = (combobox) => {
    if (!(combobox instanceof HTMLElement)) return;
    closeCategoryComboboxes(combobox);
    const menu = combobox.querySelector('[data-accounting-category-menu]');
    const trigger = combobox.querySelector('[data-accounting-category-trigger]');
    const searchInput = combobox.querySelector('[data-accounting-category-search]');
    if (!(menu instanceof HTMLElement)) return;
    menu.hidden = false;
    if (trigger instanceof HTMLButtonElement) trigger.setAttribute('aria-expanded', 'true');
    if (searchInput instanceof HTMLInputElement) searchInput.value = '';
    renderCategoryCombobox(combobox);
    window.requestAnimationFrame(() => {
      const triggerRect = trigger?.getBoundingClientRect();
      const scrollContainer = combobox.closest('.admin-accounting-drawer-card, .admin-modal-card');
      const containerRect = scrollContainer?.getBoundingClientRect();
      if (triggerRect) {
        const topBoundary = Math.max(12, containerRect?.top || 12);
        const bottomBoundary = Math.min(window.innerHeight - 12, containerRect?.bottom || window.innerHeight - 12);
        const leftBoundary = Math.max(12, containerRect?.left || 12);
        const menuWidth = Math.min(380, window.innerWidth - 32);
        const availableAbove = Math.max(0, triggerRect.top - topBoundary - 8);
        const availableBelow = Math.max(0, bottomBoundary - triggerRect.bottom - 8);
        const opensUpward = availableBelow < 300 && availableAbove > availableBelow;
        const availableHeight = opensUpward ? availableAbove : availableBelow;
        menu.classList.toggle('aligns-left', triggerRect.right - menuWidth < leftBoundary);
        menu.classList.toggle('opens-upward', opensUpward);
        menu.style.setProperty('--accounting-category-results-max-height', `${Math.max(90, availableHeight - 62)}px`);
      }
      if (searchInput instanceof HTMLInputElement) searchInput.focus();
      const selected = combobox.querySelector('[data-accounting-category-option][aria-selected="true"]');
      selected?.scrollIntoView({ block: 'nearest' });
    });
  };

  // ---------- campaigns on ad spend ----------
  // The list comes from Marketing. Until Executive received one, nothing about campaigns shows on this page.
  // Which categories are ad spend is the Profit & loss setting of the category, never its name.
  const campaignBucket = (categoryId) => {
    if (!state.campaigns.length || !window.CampaignPicker || !categoryId) return '';
    if (state.adCategoryIds.includes(String(categoryId))) return 'ads';
    return state.marketingCategoryIds.includes(String(categoryId)) ? 'marketing' : '';
  };
  const savedCampaigns = (item) => ({
    allocations: Array.isArray(item?.campaign_allocations) ? item.campaign_allocations : [],
    exempt: item?.campaign_state === 'exempt',
    note: item?.campaign_note || ''
  });

  let entryPicker = null;
  const syncEntryCampaign = () => {
    if (!refs.campaignField) return;
    const bucket = ['expense_paid', 'bill_received'].includes(state.mode) ? campaignBucket(refs.categoryValue?.value) : '';
    refs.campaignField.hidden = !bucket;
    if (!bucket) return;
    const amount = Number(amountInputToRaw(refs.amountInput?.value) || 0);
    const brand = refs.brandSelect?.value || '';
    if (!entryPicker) {
      entryPicker = window.CampaignPicker.create(refs.campaignField, { campaigns: state.campaigns, brand, amount, required: bucket === 'ads' });
      return;
    }
    entryPicker.setCampaigns(state.campaigns);
    entryPicker.setRequired(bucket === 'ads');
    entryPicker.setBrand(brand);
    entryPicker.setAmount(amount);
  };

  // Paying a bill for ads: the campaign belongs to the bill, not to the payment, so it is saved on the bill.
  const billPickers = new Map();
  const syncBillCampaigns = () => {
    if (!refs.billCampaigns) return;
    const bills = state.mode === 'pay_bill' ? selectedBillRows().filter((bill) => campaignBucket(bill.category_id)) : [];
    billPickers.forEach((entry, id) => {
      if (bills.some((bill) => String(bill.id) === id)) return;
      entry.picker.destroy();
      entry.host.remove();
      billPickers.delete(id);
    });
    bills.forEach((bill) => {
      const id = String(bill.id);
      if (billPickers.has(id)) return;
      const host = document.createElement('div');
      refs.billCampaigns.append(host);
      const entry = { host, touched: false };
      entry.picker = window.CampaignPicker.create(host, {
        label: `Campaign for ${bill.bill_no || bill.bill_key || 'this bill'}`,
        campaigns: state.campaigns,
        brand: bill.brand,
        amount: bill.total_amount,
        allowEmpty: true,
        value: savedCampaigns(bill),
        onChange: () => { entry.touched = true; }
      });
      billPickers.set(id, entry);
    });
    refs.billCampaigns.hidden = !bills.length;
  };

  const saveCampaigns = (kind, id, choice) => requestJson(endpoint, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      action: 'save_campaign_allocations',
      entity_type: kind,
      entity_id: Number(id),
      allocations: choice.campaign_allocations || [],
      ...(choice.campaign_exempt ? { no_campaign: true, note: choice.campaign_exempt.note } : {})
    })
  });

  const activeChoices = (key) => {
    const rows = Array.isArray(state.preferences?.lists?.[key]) ? state.preferences.lists[key] : defaultPreferences.lists[key];
    return rows.filter((row) => row && row.value !== undefined && row.label && row.active !== false && Number(row.active) !== 0);
  };

  const renderChoiceSelect = (select, key, allowedValues = null) => {
    if (!(select instanceof HTMLSelectElement)) return;
    const selected = select.value;
    const rows = activeChoices(key).filter((row) => !allowedValues || allowedValues.includes(String(row.value)));
    select.innerHTML = rows.map((row) => option(row.value, row.label, String(row.value) === selected)).join('');
    if (rows.some((row) => String(row.value) === selected)) select.value = selected;
  };

  const openBills = () => state.bills.filter((bill) => ['unpaid', 'partially_paid', 'overdue'].includes(String(bill.status || '')));

  const selectedBillRows = () => openBills().filter((bill) => Object.prototype.hasOwnProperty.call(state.billAllocations, String(bill.id)));

  const syncBillPaymentTotal = () => {
    if (state.mode !== 'pay_bill') return;
    const total = Object.values(state.billAllocations).reduce((sum, amount) => sum + Number(amount || 0), 0);
    if (refs.amountInput) refs.amountInput.value = total > 0 ? amountDigits(String(total)) : '';
  };

  const closeBillPicker = () => {
    if (refs.billMenu) refs.billMenu.hidden = true;
    refs.billTrigger?.setAttribute('aria-expanded', 'false');
  };

  const renderBillPicker = () => {
    if (!refs.billResults) return;
    const bills = openBills();
    const billIds = new Set(bills.map((bill) => String(bill.id)));
    Object.keys(state.billAllocations).forEach((id) => {
      if (!billIds.has(id)) delete state.billAllocations[id];
    });
    const selected = selectedBillRows();
    const selectedVendorId = selected.length ? String(selected[0].vendor_id || '') : '';
    if (refs.billLabel) {
      refs.billLabel.textContent = selected.length
        ? `${selected[0].vendor_name || 'Vendor'} · ${selected.length} ${selected.length === 1 ? 'bill' : 'bills'} selected`
        : 'Choose one or more bills';
    }
    refs.billResults.innerHTML = bills.length ? bills.map((bill) => {
      const id = String(bill.id);
      const isSelected = Object.prototype.hasOwnProperty.call(state.billAllocations, id);
      const isOtherVendor = selectedVendorId !== '' && String(bill.vendor_id || '') !== selectedVendorId;
      const reference = bill.bill_no || bill.bill_key || `Bill ${id}`;
      const due = bill.due_date ? `Due ${formatHistoryDate(bill.due_date)}` : 'No due date';
      const amount = isSelected ? state.billAllocations[id] : Number(bill.outstanding_amount || 0);
      return `
        <div class="admin-accounting-bill-option${isSelected ? ' is-selected' : ''}${isOtherVendor ? ' is-disabled' : ''}">
          <label>
            <input type="checkbox" data-accounting-bill-option="${escapeHtml(id)}" ${isSelected ? 'checked' : ''} ${isOtherVendor ? 'disabled' : ''}>
            <span><strong>${escapeHtml(reference)}</strong><small>${escapeHtml(bill.vendor_name || 'Vendor')} · ${escapeHtml(due)} · ${escapeHtml(bill.category_name || 'Uncategorized')}</small></span>
            <b>${formatCurrency(bill.outstanding_amount || 0)}</b>
          </label>
          ${isSelected ? `<label class="admin-accounting-bill-allocation"><span>Pay toward this bill</span><input type="text" inputmode="numeric" data-accounting-bill-allocation="${escapeHtml(id)}" value="${escapeHtml(normalizeAmountInput(String(amount || '')))}" aria-label="Amount allocated to ${escapeHtml(reference)}"><small>Outstanding ${formatCurrency(bill.outstanding_amount || 0)}</small></label>` : ''}
        </div>
      `;
    }).join('') : '<p class="admin-accounting-category-empty">No open bills to pay.</p>';
    syncBillPaymentTotal();
    syncBillCampaigns();
  };

  const applyTerminology = () => {
    root.querySelectorAll('[data-accounting-term]').forEach((node) => {
      const key = node.getAttribute('data-accounting-term') || '';
      if (state.preferences?.terms?.[key]) node.textContent = state.preferences.terms[key];
    });
  };

  // Brand and Receipt are the board's segmented controls. Each one drives the hidden select the form submits,
  // and a raised pill slides to the chosen option.
  const segLabel = (key, option) => {
    if (key === 'brand' && option.value === 'General / Shared') return 'Shared';
    if (key === 'receipt_status' && option.value === 'not_required' && /^not required$/i.test(option.textContent.trim())) return 'Not needed';
    return option.textContent.trim();
  };
  const brandRank = (value) => { const index = ['General / Shared', 'Jenang Gemi', 'ZERO', 'ZFit'].indexOf(value); return index < 0 ? 10 : index; };
  const placeSegPill = (group, animate = true) => {
    const pill = group.querySelector('.fin-seg-pill');
    const active = group.querySelector('[aria-checked="true"]');
    if (!(pill instanceof HTMLElement)) return;
    if (!(active instanceof HTMLElement) || !active.offsetWidth) { pill.style.opacity = active ? pill.style.opacity : '0'; return; }
    if (!animate) pill.classList.add('is-instant');
    pill.style.opacity = '1';
    pill.style.width = `${active.offsetWidth}px`;
    pill.style.height = `${active.offsetHeight}px`;
    pill.style.transform = `translate3d(${active.offsetLeft}px, ${active.offsetTop}px, 0)`;
    if (!animate) requestAnimationFrame(() => pill.classList.remove('is-instant'));
  };
  const syncEntrySegs = (animate = true) => {
    refs.entrySegs.forEach((group) => {
      const select = group.parentElement?.querySelector('select');
      if (!(select instanceof HTMLSelectElement)) return;
      group.querySelectorAll('[role="radio"]').forEach((button) => {
        const on = button.dataset.value === select.value;
        button.setAttribute('aria-checked', on ? 'true' : 'false');
        button.tabIndex = on ? 0 : -1;
      });
      placeSegPill(group, animate);
    });
  };
  const renderEntrySegs = () => {
    refs.entrySegs.forEach((group) => {
      const key = group.dataset.accountingSeg || '';
      const select = group.parentElement?.querySelector('select');
      if (!(select instanceof HTMLSelectElement)) return;
      const options = [...select.options];
      if (key === 'brand') options.sort((a, b) => brandRank(a.value) - brandRank(b.value));
      const signature = options.map((option) => `${option.value}=${option.textContent}`).join('|');
      if (group.dataset.signature !== signature) {
        group.dataset.signature = signature;
        group.style.setProperty('--fin-seg-cols', String(options.length <= 4 ? Math.max(1, options.length) : Math.ceil(options.length / 2)));
        group.innerHTML = '<span class="fin-seg-pill" aria-hidden="true"></span>' + options.map((option) => `<button type="button" role="radio" aria-checked="false" data-value="${escapeHtml(option.value)}">${escapeHtml(segLabel(key, option))}</button>`).join('');
      }
    });
    syncEntrySegs(false);
  };
  refs.entrySegs.forEach((group) => {
    group.addEventListener('click', (event) => {
      const button = event.target instanceof Element ? event.target.closest('[role="radio"]') : null;
      const select = group.parentElement?.querySelector('select');
      if (!(button instanceof HTMLElement) || !(select instanceof HTMLSelectElement)) return;
      select.value = button.dataset.value || '';
      select.dispatchEvent(new Event('change', { bubbles: true }));
      syncEntrySegs();
    });
    group.addEventListener('keydown', (event) => {
      if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
      const buttons = [...group.querySelectorAll('[role="radio"]')];
      const current = Math.max(0, buttons.findIndex((button) => button.getAttribute('aria-checked') === 'true'));
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
        : (current + (['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 1) + buttons.length) % buttons.length;
      event.preventDefault();
      buttons[next]?.click();
      buttons[next]?.focus();
    });
    if (window.ResizeObserver) new ResizeObserver(() => placeSegPill(group, false)).observe(group);
  });

  const segFields = [...root.querySelectorAll('[data-accounting-seg-field]')];
  const segHome = segFields.map((field) => ({ field, parent: field.parentElement, next: field.nextElementSibling }));
  const placeSegFields = () => {
    const moreBody = root.querySelector('.admin-accounting-more > div');
    if (!moreBody) return;
    const phone = window.matchMedia('(max-width: 767px)').matches;
    if (phone) {
      [...segFields].reverse().forEach((field) => { if (field.parentElement !== moreBody) moreBody.prepend(field); });
    } else {
      [...segHome].reverse().forEach(({ field, parent, next }) => { if (field.parentElement !== parent) parent.insertBefore(field, next && next.parentElement === parent ? next : parent.querySelector(':scope > .admin-accounting-more')); });
    }
    syncEntrySegs(false);
  };
  placeSegFields();
  window.matchMedia('(max-width: 767px)').addEventListener?.('change', placeSegFields);

  const renderPreferenceDrivenControls = () => {
    renderChoiceSelect(refs.modeSelect, 'entry_types', Object.keys(modeConfig));
    renderChoiceSelect(refs.brandSelect, 'brands');
    renderChoiceSelect(refs.channelSelect, 'channels');
    renderChoiceSelect(refs.paymentMethod, 'payment_methods');
    renderChoiceSelect(refs.receiptStatus, 'receipt_statuses', ['missing', 'attached', 'not_required']);
    renderChoiceSelect(refs.incomeType, 'income_types', ['manual_income', 'owner_injection', 'loan_received', 'refund']);
    applyTerminology();
    renderEntrySegs();
  };

  const renderLookups = () => {
    renderAccountOptions();
    renderCategoryOptions();
    renderBillPicker();
    if (refs.counterpartyOptions) {
      refs.counterpartyOptions.innerHTML = state.counterparties
        .map((item) => `<option value="${escapeHtml(item.name || '')}"></option>`)
        .join('');
    }
    renderPreferenceDrivenControls();
    renderAccountSettings();
  };

  // A refund only lowers the result of its own order and campaign when somebody writes down the order, so that field is not among
  // the details then.
  const orderField = refs.form?.querySelector('[name="order_no"]')?.closest('label');
  const orderHome = document.createComment('order');
  orderField?.before(orderHome);
  const placeOrderField = (isRefund) => {
    if (!orderField || !refs.counterpartyInput) return;
    (isRefund ? refs.counterpartyInput.closest('label') : orderHome).after(orderField);
    orderField.querySelector('span').textContent = isRefund ? 'Order number' : 'Order / SKU';
    orderField.querySelector('input').placeholder = isRefund ? 'The order that is refunded' : '';
  };

  const setMode = (mode) => {
    const nextMode = modeConfig[mode] ? mode : 'expense_paid';
    const previousMode = state.mode;
    state.mode = nextMode;
    const config = modeConfig[nextMode];
    if (refs.modeField) refs.modeField.value = nextMode;
    if (refs.modeSelect) refs.modeSelect.value = nextMode;
    if (refs.modeHelper) refs.modeHelper.textContent = config.helper;
    if (refs.marketplaceWarning) refs.marketplaceWarning.hidden = !config.warning;
    refs.modeButtons.forEach((button) => {
      button.classList.toggle('is-active', button.dataset.accountingQuickMode === nextMode);
    });
    refs.openModeButtons.forEach((button) => {
      button.classList.toggle('is-active', button.dataset.accountingOpenMode === nextMode);
    });
    root.querySelectorAll('[data-accounting-field]').forEach((field) => {
      const key = field.getAttribute('data-accounting-field') || '';
      field.hidden = !config.shown.includes(key);
      field.querySelectorAll('input, select, textarea').forEach((input) => {
        if (!(input instanceof HTMLInputElement || input instanceof HTMLSelectElement || input instanceof HTMLTextAreaElement)) return;
        input.required = input.hasAttribute('name')
          && !field.hidden
          && ['account_id', 'category_id', 'counterparty', 'bill_id', 'issue_date', 'due_date'].includes(key);
      });
    });
    if (refs.accountSelect) {
      const label = refs.accountSelect.closest('label')?.querySelector('span');
      if (label) {
        label.textContent = nextMode === 'manual_income'
          ? 'Received Into Account'
          : (nextMode === 'transfer' ? 'From Account' : 'Paid From Account');
      }
    }
    if (refs.counterpartyInput) {
      refs.counterpartyInput.placeholder = nextMode === 'manual_income' ? 'Source / customer' : 'Search or quick-create';
    }
    if (refs.amountInput) {
      refs.amountInput.readOnly = nextMode === 'pay_bill';
      refs.amountInput.setAttribute('aria-readonly', nextMode === 'pay_bill' ? 'true' : 'false');
    }
    placeOrderField(nextMode === 'customer_refund');
    if (nextMode === 'pay_bill') renderBillPicker();
    if (nextMode !== 'pay_bill') { closeBillPicker(); syncBillCampaigns(); }
    const canUploadReceipt = ['expense_paid', 'pay_bill', 'customer_refund'].includes(nextMode);
    refs.receiptDetails.forEach((field) => { field.hidden = nextMode === 'bill_received'; });
    if (refs.moreSummary) {
      refs.moreSummary.textContent = nextMode === 'bill_received'
        ? 'Channel, reference, notes'
        : 'Channel, proof, reference, notes';
    }
    if (refs.receiptUpload) refs.receiptUpload.hidden = !canUploadReceipt;
    if (refs.receiptFile) {
      refs.receiptFile.disabled = !canUploadReceipt;
      if (!canUploadReceipt) {
        refs.receiptFile.value = '';
        clearSelectedReceiptPreviews(refs.receiptFile, refs.receiptSelection);
      }
    }
    if (nextMode === 'bill_received') {
      if (refs.receiptUrl) refs.receiptUrl.value = '';
      if (refs.receiptStatus) refs.receiptStatus.value = 'not_required';
    } else if (previousMode === 'bill_received' && refs.receiptStatus) {
      refs.receiptStatus.value = 'missing';
    }
    if (previousMode === 'transfer' && nextMode !== 'transfer' && refs.categoryValue) {
      const transferCategoryId = String(internalTransferCategory()?.id || '');
      if (transferCategoryId !== '' && refs.categoryValue.value === transferCategoryId) refs.categoryValue.value = '';
    }
    renderAccountOptions();
    renderCategoryOptions();
    setFormError('');
    if (refs.receiptPick) refs.receiptPick.hidden = !canUploadReceipt;
    syncEntrySegs();
  };

  let resettingForm = false;
  const resetForm = () => {
    if (resettingForm) return;
    resettingForm = true;
    try {
      refs.form?.reset();
      state.billAllocations = {};
      closeBillPicker();
      const today = getDateString();
      if (refs.dateInput) refs.dateInput.value = today;
      if (refs.issueDateInput) refs.issueDateInput.value = today;
      if (refs.amountInput) refs.amountInput.value = '';
      if (refs.transferFeeInput) refs.transferFeeInput.value = '';
      if (refs.brandSelect) refs.brandSelect.value = 'General / Shared';
      if (refs.channelSelect) refs.channelSelect.value = 'Internal';
      if (refs.receiptFile) clearSelectedReceiptPreviews(refs.receiptFile, refs.receiptSelection);
      entryPicker?.reset();
      renderLookups();
      setMode(state.mode);
    } finally {
      resettingForm = false;
    }
  };

  const renderKpis = (summary) => {
    const kpis = summary?.kpis || {};
    const liquidity = summary?.liquid_assets || {};
    if (refs.kpis.liquidAssets) refs.kpis.liquidAssets.textContent = formatCurrency(liquidity.total || 0);
    if (refs.kpis.projectedAfterBills) refs.kpis.projectedAfterBills.textContent = formatCurrency(liquidity.projected_after_bills || 0);
    if (refs.kpis.availableNow) refs.kpis.availableNow.textContent = formatCurrency(liquidity.available_now || 0);
    if (refs.kpis.expectedTotal) refs.kpis.expectedTotal.textContent = formatCurrency(liquidity.expected_total || 0);
    if (refs.kpis.scheduledOutflowCard) refs.kpis.scheduledOutflowCard.textContent = formatCurrency(liquidity.scheduled_outflow || 0);
    if (refs.availableNote) {
      const parts = liquidity.segments || {};
      refs.availableNote.textContent = `Bank ${compactRupiah(parts.bank || 0)} · physical cash ${compactRupiah(parts.cash || 0)}`;
    }
    if (refs.kpis.projectedShort) refs.kpis.projectedShort.textContent = compactRupiah(liquidity.projected_after_bills || 0);
    if (refs.kpis.overdue) refs.kpis.overdue.textContent = formatCurrency(kpis.overdue_bills || 0);
    if (refs.kpis.expenses) refs.kpis.expenses.textContent = formatCurrency(kpis.expenses_this_month || 0);
    if (refs.kpis.safeCash) refs.kpis.safeCash.textContent = formatCurrency(kpis.net_safe_cash || 0);
    if (refs.kpis.pendingReview) refs.kpis.pendingReview.textContent = Number(kpis.pending_manual_review || 0).toLocaleString('id-ID');
    refs.safeCashCard?.classList.toggle('is-danger', Number(kpis.net_safe_cash || 0) < 0);
    const reconciliations = Array.isArray(summary?.balance_reconciliations) ? summary.balance_reconciliations : [];
    if (refs.reconciliationCopy) {
      const bankReconciliation = reconciliations.find((item) => {
        const account = state.accounts.find((candidate) => Number(candidate.id) === Number(item.account_id));
        return account?.balance_class === 'bank';
      });
      refs.reconciliationCopy.textContent = bankReconciliation
        ? `Bank baseline set ${formatHistoryDate(String(bankReconciliation.reconciled_at || '').slice(0, 10))}; later deposits and payments move from it.`
        : 'Deposits, payments, and transfers determine the bank balance. Reconcile it against your statement when needed.';
    }
    renderLiquidityOverview(summary);
    renderWalletList(summary);
  };

  // The board's hover card under the bar: the block's name, its amount and share, then what the money is.
  const liquidityTooltip = (title, rows, total, key = '', share = '', note = '') => `
    <span class="admin-liquidity-tooltip" role="tooltip">
      <strong><i class="admin-liquidity-tooltip-swatch is-${escapeHtml(key)}" aria-hidden="true"></i>${escapeHtml(title)}</strong>
      <span class="admin-liquidity-tooltip-value"><b>${formatCurrency(total)}</b>${share ? ` · ${escapeHtml(share)}` : ''}</span>
      ${note ? `<span class="admin-liquidity-tooltip-note">${escapeHtml(note)}</span>` : ''}
      ${rows.map(([label, amount]) => `<span class="admin-liquidity-tooltip-row"><small>${escapeHtml(label)}</small><b>${formatCurrency(amount)}</b></span>`).join('')}
    </span>
  `;
  const compactRupiah = (value) => {
    const amount = Math.abs(Number(value) || 0);
    if (amount >= 1e9) return `Rp ${(amount / 1e9).toFixed(amount >= 1e10 ? 1 : 2)}B`;
    if (amount >= 1e6) return `Rp ${(amount / 1e6).toFixed(1)}M`;
    if (amount >= 1e3) return `Rp ${Math.round(amount / 1e3)}K`;
    return formatCurrency(amount);
  };
  const termLabel = (key, fallback) => String(state.preferences?.terms?.[key] || fallback);

  const renderLiquidityOverview = (summary) => {
    const liquidity = summary?.liquid_assets || {};
    const segments = liquidity.segments || {};
    const wallets = Array.isArray(summary?.wallet_breakdown) ? summary.wallet_breakdown : [];
    const walletReadyRows = wallets
      .filter((wallet) => wallet.current_balance !== null && Number(wallet.current_balance || 0) > 0)
      .map((wallet) => [wallet.label || wallet.account_key || 'Wallet', Number(wallet.current_balance || 0)]);
    const marketplaceRows = wallets
      .filter((wallet) => Number(wallet.outstanding_amount || 0) > 0)
      .map((wallet) => [wallet.label || wallet.account_key || 'Wallet', Number(wallet.outstanding_amount || 0)]);
    const reconciledOn = (balanceClass) => {
      const found = (Array.isArray(summary?.balance_reconciliations) ? summary.balance_reconciliations : []).find((item) => {
        const account = state.accounts.find((candidate) => Number(candidate.id) === Number(item.account_id));
        return account?.balance_class === balanceClass;
      });
      const day = String(found?.reconciled_at || '').slice(0, 10);
      return /^\d{4}-\d{2}-\d{2}$/.test(day) ? formatLedgerDate(day).replace(/^0/, '') : '';
    };
    const scheduledForNote = Math.max(0, Number(liquidity.scheduled_outflow || 0));
    const bankNote = [reconciledOn('bank') ? `Bank accounts, reconciled ${reconciledOn('bank')}.` : 'Bank accounts.', scheduledForNote > 0 ? 'The striped part is already promised to bills.' : ''].filter(Boolean).join(' ');
    const assetSegments = [
      { key: 'bank', label: 'Bank', amount: Number(segments.bank || 0), rows: [], note: bankNote },
      { key: 'cash', label: 'Physical cash', amount: Number(segments.cash || 0), rows: [], note: reconciledOn('cash') ? `Counted ${reconciledOn('cash')}` : 'Cash boxes' },
      { key: 'wallet', label: 'Wallets ready', amount: Number(segments.wallet_ready || 0), rows: walletReadyRows.length > 1 ? walletReadyRows : [], note: 'Can be withdrawn now' },
      { key: 'marketplace', label: 'Marketplace pending', amount: Number(segments.marketplace_outstanding || 0), rows: marketplaceRows.length > 1 ? marketplaceRows : [], note: 'Released after delivery' },
      { key: 'direct', label: 'Direct orders unpaid', amount: Number(segments.direct_order_unpaid || 0), rows: [], note: 'WhatsApp and walk-in orders not paid yet' },
      { key: 'partner', label: 'Partner bills unpaid', amount: Number(segments.partner_unpaid || 0), rows: [], note: 'Partner bills not paid yet' }
    ];
    const positiveAssets = assetSegments.filter((segment) => segment.amount > 0);
    const outflow = liquidity.outflow_segments || {};
    const outflowRows = [
      ['POs left to pay', Number(outflow.purchase_orders || 0)],
      ['Supplier bills overdue', Number(outflow.overdue || 0)],
      ['Supplier bills due in 7 days', Number(outflow.due_soon || 0)],
      ['Supplier bills due later', Number(outflow.later || 0)]
    ].filter(([, amount]) => amount > 0);
    const total = Math.max(0, Number(liquidity.total || 0));
    const scheduledOutflow = Math.max(0, Number(liquidity.scheduled_outflow || 0));
    if (scheduledOutflow > 0 && assetSegments[0]) assetSegments[0].rows = outflowRows;
    const reservedOutflow = Math.min(total, scheduledOutflow);
    const reservedShare = total > 0 ? (reservedOutflow / total) * 100 : 0;
    const bankShare = total > 0 ? (Math.max(0, Number(segments.bank || 0)) / total) * 100 : 0;
    const bankRight = Math.max(0, 100 - bankShare);
    const shareOf = (amount) => (total > 0 ? `${((amount / total) * 100).toFixed(1)}%` : '');
    // The red label sits above the hatch; near the right edge it hangs from the hatch's end instead.
    const overlayLeft = Math.max(0, bankShare - Math.min(bankShare, reservedShare));
    const goingOut = termLabel('going_out', 'Going out');
    if (refs.liquidityAssetsBar) {
      refs.liquidityAssetsBar.innerHTML = positiveAssets.length
        ? `<div class="admin-liquidity-sources">${positiveAssets.map((segment) => `
          <button type="button" class="admin-liquidity-segment is-${segment.key}" data-accounting-liquidity-segment="${segment.key}" style="flex-grow:${Math.max(1, segment.amount)}" aria-label="${escapeHtml(segment.label)} ${escapeHtml(formatCurrency(segment.amount))}">
            <span class="admin-visually-hidden">${escapeHtml(segment.label)}</span>
            ${liquidityTooltip(segment.label, segment.rows, segment.amount, segment.key, shareOf(segment.amount), segment.note)}
          </button>
        `).join('')}</div>${reservedOutflow > 0 ? `
          <span class="admin-liquidity-commitment-overlay${overlayLeft > 62 ? ' is-label-end' : ''}" style="right:${bankRight}%;width:min(${bankShare}%, max(${reservedShare}%, 10px))" aria-hidden="true">
            <span class="admin-liquidity-outflow-label"><svg viewBox="0 0 13 13"><rect x="1" y="1" width="11" height="11" rx="2.5"/><path d="M1.5 8.5 8.5 1.5M4.5 11.5l7-7"/></svg>${escapeHtml(goingOut)} · ${escapeHtml(compactRupiah(scheduledOutflow))}</span>
          </span>
        ` : ''}`
        : '<span class="admin-liquidity-loading">No liquid assets recorded yet.</span>';
    }
    if (refs.liquidityBrackets) {
      const available = positiveAssets.filter((segment) => ['bank', 'cash'].includes(segment.key));
      const expected = positiveAssets.filter((segment) => !['bank', 'cash'].includes(segment.key));
      const groups = [
        ['available', termLabel('available_now', 'Available now'), 'Bank and physical cash', available],
        ['expected', termLabel('expected', 'Expected'), 'Wallets, marketplace, unpaid bills', expected]
      ].map(([key, label, parts, list]) => ({ key, label, parts, amount: list.reduce((sum, segment) => sum + segment.amount, 0) }))
        .filter((group) => group.amount > 0);
      refs.liquidityBrackets.innerHTML = groups.length
        ? `<div class="admin-liquidity-bracket-lines">${groups.map((group) => `<i class="admin-liquidity-bracket is-${group.key}" style="flex-grow:${Math.max(1, group.amount)}"></i>`).join('')}</div>
          <div class="admin-liquidity-bracket-labels">${groups.map((group) => `<p class="is-${group.key}" style="flex-grow:${Math.max(1, group.amount)}"><b>${escapeHtml(group.label)}</b><span>${escapeHtml(compactRupiah(group.amount))}</span><small>${escapeHtml(group.parts)}</small></p>`).join('')}</div>`
        : '';
    }
  };

  const renderWalletList = (summary) => {
    if (!refs.walletList) return;
    const wallets = (Array.isArray(summary?.wallet_breakdown) ? summary.wallet_breakdown : [])
      .filter((wallet) => wallet.current_balance !== null && wallet.current_balance !== undefined);
    refs.walletList.innerHTML = wallets.length ? wallets.map((wallet, index) => {
      const ready = Math.max(0, Number(wallet.current_balance || 0));
      const label = wallet.label || wallet.account_key || 'Wallet';
      return `<tr class="admin-accounting-wallet-row">
        <td><span class="fin-wallet-name"><i style="--fin-wallet:var(--ed-p${(index % 6) + 1})" aria-hidden="true"></i>${escapeHtml(label)}</span></td>
        <td class="is-num${ready ? '' : ' is-zero'}">${formatCurrency(ready)}</td>
        <td class="is-num is-muted">${formatCurrency(wallet.outstanding_amount || 0)}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="3" class="fin-wallet-empty">No marketplace wallet balances yet.</td></tr>';
  };

  let liquidityTooltipPortal = null;

  const hideLiquidityTooltip = () => {
    if (liquidityTooltipPortal) liquidityTooltipPortal.hidden = true;
  };

  const positionLiquidityTooltip = (segment) => {
    if (!(segment instanceof HTMLElement)) return;
    const source = segment.querySelector('.admin-liquidity-tooltip');
    if (!(source instanceof HTMLElement)) return;
    if (!(liquidityTooltipPortal instanceof HTMLElement)) {
      liquidityTooltipPortal = document.createElement('div');
      liquidityTooltipPortal.className = 'admin-liquidity-tooltip admin-liquidity-tooltip-portal';
      liquidityTooltipPortal.setAttribute('role', 'tooltip');
      document.body.appendChild(liquidityTooltipPortal);
    }
    const tooltip = liquidityTooltipPortal;
    tooltip.innerHTML = source.innerHTML;
    tooltip.hidden = false;
    tooltip.style.left = '-9999px';
    tooltip.style.top = '0px';
    const anchor = segment.getBoundingClientRect();
    const bar = refs.liquidityAssetsBar?.getBoundingClientRect() || anchor;
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    const gutter = 12;
    const left = Math.max(Math.max(gutter, bar.left), Math.min(Math.min(window.innerWidth - gutter, bar.right) - width, anchor.left));
    const below = bar.bottom + 10;
    const top = below + height + gutter <= window.innerHeight ? below : Math.max(gutter, bar.top - height - 10);
    tooltip.style.left = `${Math.round(left)}px`;
    tooltip.style.top = `${Math.round(top)}px`;
  };

  const repositionActiveLiquidityTooltip = () => {
    const segment = refs.liquidityAssetsBar?.querySelector('[data-accounting-liquidity-segment]:hover, [data-accounting-liquidity-segment]:focus-visible');
    if (segment instanceof HTMLElement) {
      positionLiquidityTooltip(segment);
    } else {
      hideLiquidityTooltip();
    }
  };

  const formatHistoryDate = (value) => {
    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) return 'Opening';
    const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    return new Intl.DateTimeFormat('en-GB', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      timeZone: 'UTC'
    }).format(date);
  };

  // The ledger shows one month at a time, so its rows need only the day and month.
  const formatLedgerDate = (value) => {
    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) return formatHistoryDate(value);
    return new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'UTC' })
      .format(new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))));
  };

  const populateCashHistoryAccounts = () => {
    if (!refs.cashHistoryAccount) return;
    const selected = refs.cashHistoryAccount.value || 'all';
    const accounts = new Map();
    state.cashHistory.forEach((row) => {
      const key = String(row.account_key || row.cash_account || '').trim();
      if (key) accounts.set(key, String(row.account_name || row.cash_account_label || key));
    });
    refs.cashHistoryAccount.innerHTML = [
      '<option value="all">All accounts</option>',
      ...[...accounts.entries()]
        .sort((left, right) => left[1].localeCompare(right[1]))
        .map(([key, label]) => `<option value="${escapeHtml(key)}">${escapeHtml(label)}</option>`)
    ].join('');
    refs.cashHistoryAccount.value = accounts.has(selected) ? selected : 'all';
  };

  const renderCashHistory = () => {
    if (!refs.cashHistoryBody) return;
    const selectedBalanceClass = refs.cashHistoryBalanceClass?.value || 'all';
    const selectedAccount = refs.cashHistoryAccount?.value || 'all';
    const direction = refs.cashHistoryDirection?.value || 'all';
    const scopedRows = state.cashHistory.filter((row) => {
      if (selectedBalanceClass !== 'all' && String(row.balance_class || '') !== selectedBalanceClass) return false;
      if (selectedAccount !== 'all' && String(row.account_key || row.cash_account || '') !== selectedAccount) return false;
      return true;
    });
    const rows = scopedRows.filter((row) => {
      if (direction === 'added' && Number(row.amount_added || 0) <= 0) return false;
      if (direction === 'subtracted' && Number(row.amount_subtracted || 0) <= 0) return false;
      return true;
    });
    const filteredSummary = scopedRows.reduce((summary, row) => {
      summary.total_added += Number(row.amount_added || 0);
      summary.total_subtracted += Number(row.amount_subtracted || 0);
      return summary;
    }, { total_added: 0, total_subtracted: 0 });
    filteredSummary.current_cash = filteredSummary.total_added - filteredSummary.total_subtracted;
    const hasSourceFilter = selectedBalanceClass !== 'all' || selectedAccount !== 'all';
    const summary = hasSourceFilter ? filteredSummary : (state.cashHistorySummary || {});
    const filteredRunningBalances = new Map();
    if (hasSourceFilter) {
      let runningBalance = 0;
      [...scopedRows].reverse().forEach((row) => {
        runningBalance += Number(row.amount_added || 0) - Number(row.amount_subtracted || 0);
        filteredRunningBalances.set(String(row.id || ''), runningBalance);
      });
    }
    if (refs.cashHistoryCurrent) refs.cashHistoryCurrent.textContent = formatCurrency(summary.current_cash || 0);
    if (refs.cashHistoryCurrentLabel) {
      refs.cashHistoryCurrentLabel.textContent = selectedBalanceClass === 'bank'
        ? 'Bank balance'
        : (selectedBalanceClass === 'cash' ? 'Available cash' : (hasSourceFilter ? 'Selected balance' : 'Bank + cash'));
    }
    if (refs.cashHistoryAdded) refs.cashHistoryAdded.textContent = formatCurrency(summary.total_added || 0);
    if (refs.cashHistorySubtracted) refs.cashHistorySubtracted.textContent = formatCurrency(summary.total_subtracted || 0);
    if (refs.cashHistoryCount) {
      refs.cashHistoryCount.textContent = `${rows.length.toLocaleString('id-ID')} of ${scopedRows.length.toLocaleString('id-ID')} entries`;
    }
    if (refs.cashHistoryNote) {
      if (hasSourceFilter) {
        const balanceLabel = selectedBalanceClass === 'all'
          ? 'bank and cash'
          : (refs.cashHistoryBalanceClass?.selectedOptions?.[0]?.textContent || 'selected balance');
        const accountLabel = selectedAccount === 'all'
          ? 'all accounts'
          : (refs.cashHistoryAccount?.selectedOptions?.[0]?.textContent || 'selected account');
        refs.cashHistoryNote.textContent = `Showing ${balanceLabel} movements for ${accountLabel}. Transfers appear once on each affected account so both balances stay accurate.`;
      } else {
        refs.cashHistoryNote.textContent = 'This combined ledger includes bank and physical cash. Wallet balances stay outside it until a payout reaches the automatic deposit account.';
      }
    }
    if (!rows.length) {
      refs.cashHistoryBody.innerHTML = `<tr><td colspan="5" class="admin-empty">${state.cashHistory.length ? 'No cash movements match these filters.' : 'No additions or subtractions have been recorded yet.'}</td></tr>`;
      return;
    }
    refs.cashHistoryBody.innerHTML = rows.map((row) => {
      const added = Number(row.amount_added || 0);
      const subtracted = Number(row.amount_subtracted || 0);
      const isAddition = added > 0;
      const movementAmount = isAddition ? added : subtracted;
      const runningBalance = !hasSourceFilter
        ? Number(row.running_balance || 0)
        : Number(filteredRunningBalances.get(String(row.id || '')) || 0);
      return `
        <tr>
          <td><strong>${escapeHtml(formatHistoryDate(row.date))}</strong></td>
          <td><strong>${escapeHtml(row.reason || 'Cash movement')}</strong></td>
          <td><span>${escapeHtml(row.account_name || row.source || '-')}</span><small class="admin-table-note">${escapeHtml(row.source || '')}${row.reference ? ` · ${escapeHtml(row.reference)}` : ''}</small></td>
          <td class="is-numeric cash-movement-amount ${isAddition ? 'is-added' : 'is-subtracted'}">${isAddition ? '+' : '−'}${formatCurrency(movementAmount)}</td>
          <td class="is-numeric"><strong>${formatCurrency(runningBalance)}</strong></td>
        </tr>
      `;
    }).join('');
  };

  const closeCashHistory = () => {
    if (!refs.cashHistory || refs.cashHistory.hidden) return;
    refs.cashHistory.hidden = true;
    refs.cashHistoryOpenButtons[0]?.focus();
  };

  const openCashHistory = async (scope = 'all') => {
    if (!refs.cashHistory) return;
    state.cashHistoryScope = ['bank', 'cash'].includes(scope) ? scope : 'all';
    if (refs.cashHistoryBalanceClass) refs.cashHistoryBalanceClass.value = state.cashHistoryScope;
    if (refs.cashHistoryAccount) refs.cashHistoryAccount.value = 'all';
    if (refs.cashHistoryTitle) {
      refs.cashHistoryTitle.textContent = state.cashHistoryScope === 'bank'
        ? 'Bank Balance history'
        : (state.cashHistoryScope === 'cash' ? 'Available Cash history' : 'Bank + Cash history');
    }
    if (refs.cashHistoryCopy) {
      refs.cashHistoryCopy.textContent = state.cashHistoryScope === 'bank'
        ? 'Deposits, payments, and transfers affecting business bank accounts.'
        : (state.cashHistoryScope === 'cash'
          ? 'Physical cash counts, receipts, payments, and transfers into Cash Office.'
          : 'Every movement across operational bank and physical cash accounts.');
    }
    refs.cashHistory.hidden = false;
    refs.cashHistoryCard?.focus();
    if (state.cashHistoryLoaded) renderCashHistory();
    if (refs.cashHistoryCount) refs.cashHistoryCount.textContent = state.cashHistoryLoaded ? 'Refreshing history…' : 'Loading history…';
    if (!state.cashHistoryLoaded && refs.cashHistoryBody) {
      refs.cashHistoryBody.innerHTML = '<tr><td colspan="5" class="admin-empty">Loading cash history.</td></tr>';
    }
    try {
      const payload = await requestJson(buildUrl('cash_history', { cacheBust: true }));
      state.cashHistory = Array.isArray(payload.data?.rows) ? payload.data.rows : [];
      state.cashHistorySummary = payload.data?.summary || {};
      state.cashHistoryLoaded = true;
      populateCashHistoryAccounts();
      renderCashHistory();
    } catch (error) {
      if (refs.cashHistoryCount) refs.cashHistoryCount.textContent = 'History unavailable';
      if (refs.cashHistoryBody) refs.cashHistoryBody.innerHTML = `<tr><td colspan="5" class="admin-empty">${escapeHtml(error?.message || 'Unable to load cash history.')}</td></tr>`;
    }
  };

  const closeBreakdown = () => {
    if (!refs.breakdown) return;
    state.partnerBillsRequest += 1;
    refs.breakdown.hidden = true;
  };

  const openBreakdown = ({ kicker, title, copy, rows, empty }) => {
    if (!refs.breakdown || !refs.breakdownBody) return;
    if (refs.breakdownKicker) refs.breakdownKicker.textContent = kicker;
    if (refs.breakdownTitle) refs.breakdownTitle.textContent = title;
    if (refs.breakdownCopy) refs.breakdownCopy.textContent = copy;
    refs.breakdownBody.innerHTML = rows.length ? rows.join('') : `<p class="admin-empty">${escapeHtml(empty)}</p>`;
    refs.breakdownBody.scrollTop = 0;
    refs.breakdown.hidden = false;
    refs.breakdownBody.focus({ preventScroll: true });
  };

  const openMarketplaceBreakdown = () => {
    state.partnerBillsRequest += 1;
    const wallets = Array.isArray(state.summary?.wallet_breakdown) ? state.summary.wallet_breakdown : [];
    const partnerDue = Number(state.summary?.kpis?.partner_bills_due || 0);
    const partnerInProgress = Number(state.summary?.kpis?.partner_bills_in_progress || 0);
    const rows = wallets.map((wallet) => `
      <div class="admin-accounting-breakdown-row">
        <span><strong>${escapeHtml(wallet.label || wallet.account_key || 'Wallet')}</strong><small>${Number(wallet.order_count || 0).toLocaleString('id-ID')} unreleased orders</small></span>
        <span><small>Ready to withdraw</small><strong>${wallet.current_balance === null ? 'Unavailable' : formatCurrency(wallet.current_balance || 0)}</strong></span>
        <span><small>Outstanding</small><strong>${formatCurrency(wallet.outstanding_amount || 0)}</strong></span>
      </div>
    `);
    if (partnerDue > 0) {
      rows.push(`
        <button type="button" class="admin-accounting-breakdown-row is-partner-receivable" data-accounting-receivable-partner="due">
          <span><strong>Unpaid partner bills</strong><small>Issued bills awaiting payment, review, or dispute resolution</small></span>
          <span><small>Type</small><strong>Money in</strong></span>
          <span><small>Outstanding</small><strong>${formatCurrency(partnerDue)}</strong></span>
        </button>
      `);
    }
    if (partnerInProgress > 0) {
      rows.push(`
        <button type="button" class="admin-accounting-breakdown-row" data-accounting-receivable-partner="in_progress">
          <span><strong>Partner billing in progress</strong><small>Current periods still accumulating; excluded from liquid assets until issued</small></span>
          <span><small>Type</small><strong>Not issued</strong></span>
          <span><small>Current total</small><strong>${formatCurrency(partnerInProgress)}</strong></span>
        </button>
      `);
    }
    openBreakdown({
      kicker: 'Expected money',
      title: 'Receivables overview',
      copy: 'Wallet balances, marketplace orders, and unpaid partner bills are money expected to reach the business. Partner periods still in progress are shown for context but are not included yet.',
      empty: 'No marketplace or partner receivables are available.',
      rows
    });
  };

  const partnerBillStatusLabel = (status) => ({
    accruing: 'In progress',
    unpaid: 'Awaiting payment',
    payment_submitted: 'Payment review',
    disputed: 'Disputed',
    paid: 'Paid'
  }[String(status || '')] || String(status || 'Unknown').replace(/_/g, ' '));
  const partnerBillPeriodLabel = (bill) => bill?.period_type === 'calendar_month' ? 'Calendar month' : 'Calendar week';

  const renderPartnerBillsList = () => {
    const scope = state.partnerBillsScope;
    const allBills = Array.isArray(state.partnerBills?.bills) ? state.partnerBills.bills : [];
    const bills = allBills.filter((bill) => (
      scope === 'in_progress'
        ? String(bill.status || '') === 'accruing'
        : ['unpaid', 'payment_submitted', 'disputed'].includes(String(bill.status || ''))
    ));
    const inProgress = scope === 'in_progress';
    openBreakdown({
      kicker: 'Partner receivables',
      title: inProgress ? 'Partner Bills In Progress' : 'Partner Bills Due',
      copy: inProgress
        ? 'Current configured periods still accumulating partner orders. Select a bill to see its live order breakdown.'
        : 'Closed configured periods awaiting payment or review. Select a bill to see its totals and order-by-order breakdown.',
      empty: state.partnerBills?.available === false
        ? 'Partner billing is temporarily unavailable.'
        : (inProgress ? 'No partner billing periods are in progress.' : 'No partner bills are currently due.'),
      rows: bills.map((bill) => `
        <button type="button" class="admin-accounting-breakdown-row" data-accounting-partner-bill="${escapeHtml(bill.id || '')}">
          <span><strong>${escapeHtml(bill.partner_name || bill.partner_code || 'Partner')}</strong><small>${escapeHtml(partnerBillPeriodLabel(bill))} · ${escapeHtml(bill.period_label || 'Billing period')} · ${Number(bill.order_count || 0).toLocaleString('id-ID')} orders</small></span>
          <span><small>Status</small><strong>${escapeHtml(partnerBillStatusLabel(bill.status))}</strong></span>
          <span><small>${bill.status === 'paid' ? 'Paid total' : 'Bill total'}</small><strong>${formatCurrency(bill.total_amount || 0)}</strong></span>
        </button>
      `)
    });
  };

  const openPartnerBillsBreakdown = async (scope = 'due') => {
    state.partnerBillsScope = scope === 'in_progress' ? 'in_progress' : 'due';
    const inProgress = state.partnerBillsScope === 'in_progress';
    const requestId = ++state.partnerBillsRequest;
    openBreakdown({
      kicker: 'Partner receivables',
      title: inProgress ? 'Partner Bills In Progress' : 'Partner Bills Due',
      copy: 'Loading partner bills and their order details.',
      empty: 'Loading partner bills…',
      rows: []
    });
    try {
      const payload = await requestJson(buildUrl('partner_bills', { cacheBust: true }));
      if (requestId !== state.partnerBillsRequest) return;
      state.partnerBills = payload.data || { available: true, bills: [] };
      renderPartnerBillsList();
    } catch (error) {
      if (requestId !== state.partnerBillsRequest) return;
      state.partnerBills = { available: false, bills: [] };
      openBreakdown({
        kicker: 'Partner receivables',
        title: 'Partner Bills',
        copy: 'Partner bill details could not be loaded.',
        empty: error?.message || 'Partner billing is temporarily unavailable.',
        rows: []
      });
    }
  };

  const openPartnerBillDetail = (billId) => {
    const bills = Array.isArray(state.partnerBills?.bills) ? state.partnerBills.bills : [];
    const bill = bills.find((candidate) => String(candidate.id || '') === String(billId || ''));
    if (!bill || !refs.breakdownBody) return;
    const items = Array.isArray(bill.items) ? bill.items : [];
    if (refs.breakdownKicker) refs.breakdownKicker.textContent = bill.partner_name || bill.partner_code || 'Partner bill';
    if (refs.breakdownTitle) refs.breakdownTitle.textContent = `${partnerBillPeriodLabel(bill)} · ${bill.period_label || 'Billing period'}`;
    if (refs.breakdownCopy) refs.breakdownCopy.textContent = `${Number(bill.order_count || 0).toLocaleString('id-ID')} orders · ${Number(bill.unit_count || 0).toLocaleString('id-ID')} units`;
    refs.breakdownBody.innerHTML = `
      <div class="admin-accounting-partner-bill-toolbar">
        <button type="button" class="admin-back-icon-button" data-accounting-partner-bills-back aria-label="Back to all partner bills" title="Back to all partner bills"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14.5 6-6 6 6 6"/></svg></button>
        <span class="${statusClass(bill.status)}">${escapeHtml(partnerBillStatusLabel(bill.status))}</span>
      </div>
      <div class="admin-accounting-partner-bill-summary">
        <div><span>${bill.status === 'paid' ? 'Paid total' : (bill.status === 'accruing' ? 'Current total' : 'Amount due')}</span><strong>${formatCurrency(bill.total_amount || 0)}</strong></div>
        <div><span>Subtotal</span><strong>${formatCurrency(bill.subtotal_amount || 0)}</strong></div>
        <div><span>Adjustments</span><strong>${Number(bill.adjustment_amount || 0) > 0 ? `−${formatCurrency(bill.adjustment_amount)}` : formatCurrency(0)}</strong></div>
        <div><span>Due date</span><strong>${escapeHtml(formatHistoryDate(bill.due_date || ''))}</strong></div>
      </div>
      <div class="admin-accounting-partner-orders">
        <div class="admin-accounting-partner-orders-head"><strong>Order breakdown</strong><span>${Number(bill.unit_count || 0).toLocaleString('id-ID')} units</span></div>
        ${items.length ? items.map((item) => {
          const removed = String(item.status || '') === 'removed';
          const orderDate = String(item.order_date || '').slice(0, 10);
          const context = [orderDate ? formatHistoryDate(orderDate) : '', item.platform || '', item.customer_name || ''].filter(Boolean).join(' · ');
          return `
            <div class="admin-accounting-partner-order${removed ? ' is-removed' : ''}" data-accounting-partner-order="${escapeHtml(item.order_id || '')}">
              <span><strong>${escapeHtml(item.order_id || 'Order')}</strong><small>${escapeHtml(item.description || 'No product description')}</small><small>${escapeHtml(context)}</small></span>
              <span><strong>${removed ? 'Removed' : formatCurrency(item.amount || 0)}</strong><small>${Number(item.units || 0).toLocaleString('id-ID')} units${removed && item.removed_reason ? ` · ${escapeHtml(item.removed_reason)}` : ''}</small></span>
            </div>
          `;
        }).join('') : '<p class="admin-empty">No order lines are attached to this bill.</p>'}
      </div>
    `;
    refs.breakdownBody.scrollTop = 0;
    refs.breakdownBody.focus({ preventScroll: true });
  };

  const addDays = (dateString, days) => {
    const [year, month, day] = String(dateString).split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + days));
    return date.toISOString().slice(0, 10);
  };

  const openBillsBreakdown = (kind) => {
    state.partnerBillsRequest += 1;
    const today = getDateString();
    const soon = addDays(today, 7);
    const bills = state.bills.filter((bill) => {
      if (kind === 'scheduled') return ['unpaid', 'partially_paid', 'overdue'].includes(String(bill.status || ''));
      const due = String(bill.due_date || '');
      if (!due) return false;
      return kind === 'overdue' ? due < today : due >= today && due <= soon;
    });
    const title = kind === 'scheduled' ? 'Scheduled supplier bills' : (kind === 'overdue' ? 'Overdue bills' : 'Bills due in 7 days');
    const rows = bills.map((bill) => `
      <button type="button" class="admin-accounting-breakdown-row" data-accounting-breakdown-bill="${escapeHtml(String(bill.id))}">
        <span><strong>${escapeHtml(bill.vendor_name || 'Supplier')}</strong><small>${escapeHtml(bill.bill_no || bill.bill_key || 'No reference')}${openCampaign(bill) ? ` · ${openCampaign(bill)}` : ''}</small></span>
        <span><small>Due</small><strong>${escapeHtml(formatHistoryDate(bill.due_date || ''))}</strong></span>
        <span><small>Outstanding</small><strong>${formatCurrency(bill.outstanding_amount || 0)}</strong></span>
      </button>
    `);
    if (kind === 'scheduled') {
      const purchaseOrders = Array.isArray(state.summary?.purchase_order_outflow?.orders)
        ? state.summary.purchase_order_outflow.orders
        : [];
      purchaseOrders.filter((order) => Number(order.counted_amount || 0) > 0).forEach((order) => {
        const paidDetail = Number(order.paid_total || 0) > 0
          ? `${formatCurrency(order.paid_total)} paid${Number(order.accounting_paid_total || 0) > 0 ? ' · Accounting matched' : ''}`
          : 'No payment recorded';
        const detail = [
          order.tag || '',
          String(order.status || '').replace(/_/g, ' '),
          paidDetail
        ].filter(Boolean).join(' · ');
        rows.push(`
          <a class="admin-accounting-breakdown-row is-purchase-order" href="../dashboard/?view=po-detail&amp;po=${Number(order.id || 0)}">
            <span><strong>${escapeHtml(order.po_number || 'Purchase order')}</strong><small>${escapeHtml(detail)}</small></span>
            <span><small>Type</small><strong>Purchase order</strong></span>
            <span><small>Left to pay</small><strong>${formatCurrency(order.counted_amount || 0)}</strong></span>
          </a>
        `);
      });
    }
    openBreakdown({
      kicker: 'Cash commitments',
      title,
      copy: kind === 'scheduled'
        ? 'These are unpaid supplier bills and the amount left to pay on existing purchase orders. Partner bills are receivables and never appear in this deduction.'
        : (kind === 'overdue'
        ? 'These bills need action now. Open one to pay it or correct its details.'
        : 'These are the supplier bills that affect your next seven days.'),
      empty: kind === 'scheduled' ? 'No supplier bills or purchase-order balances are going out.' : (kind === 'overdue' ? 'No overdue bills.' : 'No bills are due in the next seven days.'),
      rows
    });
  };

  // Marketplace wallets and money that somebody else holds for us are looked after elsewhere.
  const editableAccounts = () => state.accounts.filter((account) => !['marketplace_wallet', 'receivable'].includes(String(account.type || '')));

  const settingsListMeta = {
    entry_types: ['Entry types', 'The workflows shown under “What happened?”'],
    brands: ['Brands', 'Business units attached to entries and bills'],
    channels: ['Channels', 'Where the transaction or order originated'],
    payment_methods: ['Payment methods', 'How money was paid or received'],
    receipt_statuses: ['Receipt statuses', 'Document-completeness choices'],
    income_types: ['Income sources', 'Types shown when other money is received']
  };
  const extensibleSettingsLists = new Set(['brands', 'channels', 'payment_methods']);
  const termLabels = {
    liquid_assets: 'Liquid assets', available_now: 'Available now', expected: 'Expected', going_out: 'Going out', scheduled_outflow: 'Scheduled to go out', projected_after_bills: 'After scheduled bills', daily_entry: 'Daily entry', activity_ledger: 'Activity ledger', vendor_source: 'Vendor or source', paid_from: 'Paid from', category: 'Category', amount: 'Amount', brand: 'Brand', channel: 'Channel', payment_method: 'Payment Method', receipt_status: 'Receipt', notes: 'Notes'
  };

  const renderOptionSettings = () => {
    if (!refs.optionSettings) return;
    refs.optionSettings.innerHTML = Object.entries(settingsListMeta).map(([key, [title, description]]) => {
      const rows = Array.isArray(state.preferences?.lists?.[key]) ? state.preferences.lists[key] : [];
      return `
        <details class="admin-accounting-option-group" data-accounting-option-group="${escapeHtml(key)}"${key === 'entry_types' ? ' open' : ''}>
          <summary><span><strong>${escapeHtml(title)}</strong><small>${escapeHtml(description)}</small></span><b>${rows.length}</b></summary>
          <div class="admin-accounting-option-rows">
            ${rows.map((row) => `
              <div class="admin-accounting-option-row" data-accounting-option-row>
                <label><span>Label</span><input type="text" data-accounting-option-label value="${escapeHtml(row.label || '')}" maxlength="120" required></label>
                <label><span>Stored value</span><input type="text" data-accounting-option-value value="${escapeHtml(row.value || '')}" maxlength="80" ${extensibleSettingsLists.has(key) ? '' : 'readonly'} required></label>
                <label class="admin-accounting-option-active"><input type="checkbox" data-accounting-option-active${row.active !== false && Number(row.active) !== 0 ? ' checked' : ''}><span>Shown</span></label>
                ${extensibleSettingsLists.has(key) ? '<button type="button" data-accounting-option-remove aria-label="Remove choice" title="Remove choice">×</button>' : ''}
              </div>
            `).join('')}
            ${extensibleSettingsLists.has(key) ? '<button type="button" class="admin-accounting-add-choice" data-accounting-option-add>+ Add choice</button>' : ''}
          </div>
        </details>
      `;
    }).join('');
  };

  const renderTermSettings = () => {
    if (!refs.termSettings) return;
    refs.termSettings.innerHTML = Object.entries(termLabels).map(([key, fallback]) => `
      <label><span>${escapeHtml(fallback)}</span><input type="text" name="${escapeHtml(key)}" value="${escapeHtml(state.preferences?.terms?.[key] || fallback)}" maxlength="120" required></label>
    `).join('');
  };

  const categoryTypeChoices = {
    expense: [
      ['expense', 'General expense'], ['marketing', 'Marketing'], ['cogs_support', 'Product / COGS support'],
      ['operations', 'Operations'], ['payroll', 'Payroll / labor'], ['asset', 'Assets / equipment'],
      ['tax', 'Tax / legal'], ['owner', 'Owner / loans'], ['adjustment', 'Corrections'], ['other', 'Other expense']
    ],
    income: [['income', 'Sales / other income'], ['owner', 'Owner funding / loans'], ['adjustment', 'Corrections'], ['other', 'Other income']]
  };

  const categoryGroupsForFlow = (flow) => state.categories.filter((category) => {
    if (category.parent_id !== null) return false;
    return category.flow === flow || state.categories.some((child) => Number(child.parent_id) === Number(category.id) && child.flow === flow);
  });

  const renderCategorySettings = () => {
    if (!refs.categorySettings) return;
    const flow = state.categorySettingsFlow === 'income' ? 'income' : 'expense';
    const groups = categoryGroupsForFlow(flow);
    let group = groups.find((item) => String(item.id) === String(state.categorySettingsParentId)) || null;
    if (!group && groups.length && state.categorySettingsMode !== 'new-group') {
      group = groups[0];
      state.categorySettingsParentId = String(group.id);
    }
    const leaves = group ? state.categories.filter((item) => Number(item.parent_id) === Number(group.id) && item.flow === flow) : [];
    let category = leaves.find((item) => String(item.id) === String(state.categorySettingsCategoryId)) || null;
    if (!category && leaves.length && state.categorySettingsMode === 'browse') {
      category = leaves[0];
      state.categorySettingsCategoryId = String(category.id);
    }
    const editingGroup = state.categorySettingsMode === 'new-group' || state.categorySettingsMode === 'edit-group';
    const editingCategory = state.categorySettingsMode === 'new-category' || Boolean(category);
    const groupType = group?.type || (flow === 'income' ? 'income' : 'expense');
    const currentTypeChoices = categoryTypeChoices[flow] || categoryTypeChoices.expense;
    const otherGroups = groups.filter((item) => !group || Number(item.id) !== Number(group.id));
    refs.categorySettings.innerHTML = `
      <div class="admin-accounting-category-steps">
        <section class="admin-accounting-category-step">
          <b>1</b><div><h5>Is money coming in or going out?</h5><p>Start with the easiest choice.</p></div>
          <div class="admin-accounting-flow-choice" role="group" aria-label="Money direction">
            <button type="button" data-accounting-category-flow="income" class="${flow === 'income' ? 'is-active' : ''}"><span aria-hidden="true">↓</span> Money in</button>
            <button type="button" data-accounting-category-flow="expense" class="${flow === 'expense' ? 'is-active' : ''}"><span aria-hidden="true">↑</span> Money out</button>
          </div>
        </section>
        <section class="admin-accounting-category-step">
          <b>2</b><div><h5>Which big group?</h5><p>For example: Marketing or Operations.</p></div>
          <div class="admin-accounting-step-control">
            <select data-accounting-category-group aria-label="Big group"><option value="">Choose a group</option>${groups.map((item) => option(item.id, `${item.name}${Number(item.is_active) ? '' : ' (not active)'}`)).join('')}</select>
            <button type="button" class="admin-ghost-btn" data-accounting-category-new-group>+ New group</button>
            ${group ? '<button type="button" class="admin-link-btn" data-accounting-category-edit-group>Edit this group</button>' : ''}
          </div>
        </section>
        <section class="admin-accounting-category-step ${group ? '' : 'is-disabled'}">
          <b>3</b><div><h5>What exactly was it?</h5><p>For example: Shopee Ads inside Marketing.</p></div>
          <div class="admin-accounting-step-control">
            <select data-accounting-category-leaf aria-label="Exact category" ${group ? '' : 'disabled'}><option value="">Choose the exact category</option>${leaves.map((item) => option(item.id, `${item.name}${Number(item.is_active) ? (Number(item.is_billable) ? '' : ' (hidden from entry lists)') : ' (not active)'}`)).join('')}</select>
            <button type="button" class="admin-ghost-btn" data-accounting-category-new-leaf ${group ? '' : 'disabled'}>+ New exact category</button>
          </div>
        </section>
      </div>
      ${editingGroup ? `
      <form class="admin-accounting-category-settings-form" data-accounting-category-settings-form data-category-kind="group">
        <input type="hidden" name="category_id" value="${state.categorySettingsMode === 'edit-group' && group ? escapeHtml(String(group.id)) : ''}">
        <input type="hidden" name="parent_id" value="">
        <input type="hidden" name="flow" value="${escapeHtml(flow)}">
        <input type="hidden" name="requires_receipt" value="0">
        <input type="hidden" name="is_billable" value="0">
        <div class="admin-accounting-category-editor-head"><div><strong>${state.categorySettingsMode === 'new-group' ? 'Add a big group' : 'Edit this big group'}</strong><small>Groups organize the exact choices your team uses.</small></div></div>
        <div class="admin-accounting-settings-form-grid admin-accounting-settings-form-grid--two">
          <label><span>Group name</span><input type="text" name="name" maxlength="160" value="${escapeHtml(state.categorySettingsMode === 'edit-group' ? (group?.name || '') : '')}" placeholder="e.g. Advertising costs" required></label>
          <label><span>How this group appears in reports</span><select name="type">${currentTypeChoices.map(([value, label]) => option(value, label)).join('')}</select></label>
        </div>
        <label class="admin-accounting-plain-toggle"><input type="checkbox" role="switch" name="is_active" ${state.categorySettingsMode !== 'edit-group' || Number(group?.is_active) ? 'checked' : ''}><span><strong>Available for new entries</strong><small>Show this group and its categories in new bills and entries. Existing records and reports do not change.</small></span></label>
        <p class="admin-form-error" data-accounting-category-settings-error hidden></p>
        <div class="admin-accounting-category-form-actions"><button type="button" class="admin-ghost-btn" data-accounting-category-cancel>Cancel</button><button type="submit" class="admin-primary-btn">Save group</button></div>
      </form>` : ''}
      ${!editingGroup && editingCategory && group ? `
      <form class="admin-accounting-category-settings-form" data-accounting-category-settings-form data-category-kind="leaf">
        <input type="hidden" name="category_id" value="${category ? escapeHtml(String(category.id)) : ''}">
        <input type="hidden" name="parent_id" value="${escapeHtml(String(group.id))}">
        <input type="hidden" name="flow" value="${escapeHtml(flow)}">
        <input type="hidden" name="type" value="${escapeHtml(category?.type || groupType)}">
        <div class="admin-accounting-category-editor-head"><div><strong>${category ? `Edit “${escapeHtml(category.name)}”` : `Add an exact category to ${escapeHtml(group.name)}`}</strong><small>This is the final choice people see when entering money.</small></div></div>
        <label><span>Exact category name</span><input type="text" name="name" maxlength="160" value="${escapeHtml(category?.name || '')}" placeholder="e.g. Shopee Ads" required></label>
        <div class="admin-accounting-category-behavior">
          <label class="admin-accounting-plain-toggle"><input type="checkbox" role="switch" name="is_available" ${!category || (Number(category.is_active) && Number(category.is_billable)) ? 'checked' : ''}><span><strong>Available for new entries</strong><small>Show this category in new bill and entry pickers. Turn it off to remove the choice; existing records and reports stay unchanged.</small></span></label>
          <label class="admin-accounting-plain-toggle"><input type="checkbox" role="switch" name="requires_receipt" ${Number(category?.requires_receipt) ? 'checked' : ''}><span><strong>Require a receipt</strong><small>Prompt for proof when this category is selected for a new entry.</small></span></label>
        </div>
        ${category ? `
        <details class="admin-accounting-guidance-editor" open>
          <summary><span><strong>Information guide</strong><small>Edit the hover explanation and full reference page.</small></span><b aria-hidden="true">⌄</b></summary>
          <div class="admin-accounting-guidance-fields">
            <div class="admin-accounting-settings-form-grid admin-accounting-settings-form-grid--two">
              <label><span>Account code</span><input type="text" name="account_code" maxlength="32" value="${escapeHtml(category.guidance?.account_code || category.account_code || '')}" placeholder="e.g. 7101"></label>
              <label><span>Short hover explanation</span><textarea name="hover_summary" rows="3" maxlength="500" required>${escapeHtml(category.guidance?.hover_summary || category.help_summary || '')}</textarea></label>
            </div>
            <label><span>What it is and what it means</span><textarea name="definition" rows="4" maxlength="8000" required>${escapeHtml(category.guidance?.definition || '')}</textarea></label>
            <div class="admin-accounting-settings-form-grid admin-accounting-settings-form-grid--two">
              <label><span>When to use it</span><textarea name="when_to_use" rows="7" maxlength="8000">${escapeHtml(category.guidance?.when_to_use || '')}</textarea></label>
              <label><span>When not to use it</span><textarea name="when_not_to_use" rows="7" maxlength="8000">${escapeHtml(category.guidance?.when_not_to_use || '')}</textarea></label>
            </div>
            <label><span>Examples</span><textarea name="examples" rows="7" maxlength="8000">${escapeHtml(category.guidance?.examples || '')}</textarea></label>
            <div class="admin-accounting-settings-form-grid admin-accounting-settings-form-grid--two">
              <label><span>Documents to keep</span><textarea name="documentation" rows="8" maxlength="8000">${escapeHtml(category.guidance?.documentation || '')}</textarea></label>
              <label><span>Accounting treatment</span><textarea name="accounting_treatment" rows="8" maxlength="8000">${escapeHtml(category.guidance?.accounting_treatment || '')}</textarea></label>
            </div>
            <div class="admin-accounting-settings-form-grid admin-accounting-settings-form-grid--two">
              <label><span>Tax and legal review notes</span><textarea name="tax_legal_notes" rows="8" maxlength="8000">${escapeHtml(category.guidance?.tax_legal_notes || '')}</textarea></label>
              <label><span>Controls and reviewer checks</span><textarea name="controls" rows="8" maxlength="8000">${escapeHtml(category.guidance?.controls || '')}</textarea></label>
            </div>
            <label><span>References — one per line, optionally “Label | https://…”</span><textarea name="references" rows="6" maxlength="8000">${escapeHtml(category.guidance?.references || '')}</textarea></label>
            <p>These notes are operational guidance. Review tax and employment requirements whenever the rules or facts change.</p>
          </div>
        </details>` : ''}
        <p class="admin-form-error" data-accounting-category-settings-error hidden></p>
        <div class="admin-accounting-category-form-actions"><button type="button" class="admin-ghost-btn" data-accounting-category-cancel>Cancel</button><button type="submit" class="admin-primary-btn">Save exact category</button></div>
      </form>
      ${category && otherGroups.length ? `
      <form class="admin-accounting-category-move" data-accounting-category-move-form>
        <input type="hidden" name="category_id" value="${escapeHtml(String(category.id))}"><input type="hidden" name="flow" value="${escapeHtml(flow)}">
        <div><strong>Move this category</strong><small>Reclassify it without changing any recorded amount.</small></div>
        <label><span>Move to</span><select name="target_parent_id" required><option value="">Choose another group</option>${otherGroups.map((item) => option(item.id, item.name)).join('')}</select></label>
        <div class="admin-accounting-move-scope">
          <label><input type="radio" name="scope" value="period" checked><span><strong>Only records in a date range</strong><small>Records outside these dates stay where they are.</small></span></label>
          <div class="admin-accounting-move-dates"><label><span>From</span><input type="date" name="date_from" required></label><label><span>Through</span><input type="date" name="date_to" required></label></div>
          <label><input type="radio" name="scope" value="all"><span><strong>Everything — fully retroactive</strong><small>Move the category itself, so all past records and every future use follow it.</small></span></label>
        </div>
        <p class="admin-form-error" data-accounting-category-move-error hidden></p>
        <button type="submit" class="admin-ghost-btn">Move category</button>
      </form>` : ''}` : ''}
    `;
    const groupSelect = refs.categorySettings.querySelector('[data-accounting-category-group]');
    if (groupSelect instanceof HTMLSelectElement) groupSelect.value = group ? String(group.id) : '';
    const leafSelect = refs.categorySettings.querySelector('[data-accounting-category-leaf]');
    if (leafSelect instanceof HTMLSelectElement) leafSelect.value = category ? String(category.id) : '';
    const reportType = refs.categorySettings.querySelector('form[data-category-kind="group"] select[name="type"]');
    if (reportType instanceof HTMLSelectElement) reportType.value = groupType;
  };

  const renderSettingsWorkspace = () => {
    renderAccountSettings();
    renderCategorySettings();
    renderOptionSettings();
    renderTermSettings();
  };

  const renderAccountSettings = () => {
    if (!refs.accountList) return;
    const accounts = editableAccounts();
    refs.accountList.innerHTML = accounts.length
      ? accounts.map((account) => {
        const roles = [
          Number(account.can_pay) ? 'Pays' : '',
          Number(account.can_receive) ? 'Receives' : '',
          Number(account.receives_automatic) ? 'Automatic deposits' : ''
        ].filter(Boolean);
        const group = account.balance_class === 'cash' ? 'Available cash' : (account.balance_class === 'bank' ? 'Bank balance' : 'Other');
        return `
          <button type="button" data-accounting-account-edit="${escapeHtml(String(account.id))}">
            <span><strong>${escapeHtml(account.name || 'Account')}</strong><small>${escapeHtml(group)}</small></span>
            <span>${escapeHtml(roles.join(' · ') || 'Ledger only')}</span>
          </button>
        `;
      }).join('')
      : '<p class="admin-empty">No operational accounts yet.</p>';
  };

  const fillAccountForm = (account = null) => {
    if (!(refs.accountForm instanceof HTMLFormElement)) return;
    refs.accountForm.reset();
    refs.accountForm.elements.account_id.value = account ? String(account.id) : '';
    refs.accountForm.elements.name.value = account?.name || '';
    refs.accountForm.elements.balance_class.value = account?.balance_class || 'bank';
    refs.accountForm.elements.can_pay.checked = Boolean(Number(account?.can_pay || 0));
    refs.accountForm.elements.can_receive.checked = Boolean(Number(account?.can_receive || 0));
    refs.accountForm.elements.receives_automatic.checked = Boolean(Number(account?.receives_automatic || 0));
    if (refs.accountError) refs.accountError.hidden = true;
  };

  const openAccountSettings = () => {
    if (!refs.accountSettings) return;
    renderSettingsWorkspace();
    fillAccountForm(editableAccounts()[0] || null);
    activateSettingsTab('accounts');
    refs.accountSettings.hidden = false;
    refs.accountSettingsCard?.focus();
  };

  const activateSettingsTab = (tab) => {
    refs.settingsTabs.forEach((button) => button.classList.toggle('is-active', button.dataset.accountingSettingsTab === tab));
    refs.settingsPanels.forEach((panel) => { panel.hidden = panel.dataset.accountingSettingsPanel !== tab; });
  };

  const submitPreferences = async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    const preferences = JSON.parse(JSON.stringify(state.preferences));
    if (form.dataset.accountingPreferencesForm === 'lists') {
      refs.optionSettings?.querySelectorAll('[data-accounting-option-group]').forEach((group) => {
        const key = group.getAttribute('data-accounting-option-group') || '';
        preferences.lists[key] = [...group.querySelectorAll('[data-accounting-option-row]')].map((row) => ({
          value: row.querySelector('[data-accounting-option-value]')?.value.trim() || '',
          label: row.querySelector('[data-accounting-option-label]')?.value.trim() || '',
          active: Boolean(row.querySelector('[data-accounting-option-active]')?.checked)
        })).filter((row) => row.value && row.label);
      });
    } else {
      new FormData(form).forEach((value, key) => { preferences.terms[key] = String(value).trim(); });
    }
    try {
      const payload = await requestJson(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'save_ui_preferences', preferences }) });
      state.preferences = payload.data?.result?.preferences || preferences;
      renderPreferenceDrivenControls();
      renderSettingsWorkspace();
      writeCacheEntry(ACCOUNTING_LOOKUPS_CACHE_KEY, getLookupPayload());
      showToast('Accounting settings saved.');
    } catch (error) {
      showToast(error?.message || 'Unable to save accounting settings.', true);
    }
  };

  const submitCategorySettings = async (form) => {
    const data = new FormData(form);
    const payload = Object.fromEntries(data.entries());
    const categoryKind = form.dataset.categoryKind;
    payload.action = categoryKind === 'leaf' && data.has('hover_summary') ? 'save_category_with_guidance' : 'save_category';
    payload.requires_receipt = data.has('requires_receipt') ? '1' : '0';
    const leafIsAvailable = data.has('is_available');
    payload.is_billable = categoryKind === 'leaf' ? (leafIsAvailable ? '1' : '0') : '0';
    payload.is_active = categoryKind === 'leaf'
      ? (leafIsAvailable ? '1' : '0')
      : (data.has('is_active') ? '1' : '0');
    delete payload.is_available;
    try {
      const response = await requestJson(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
      const savedId = String(response.data?.result?.category_id || '');
      const savedCategory = response.data?.result?.category;
      if (savedCategory && typeof savedCategory === 'object') {
        const existingIndex = state.categories.findIndex((category) => String(category.id) === savedId);
        if (existingIndex >= 0) state.categories[existingIndex] = savedCategory;
        else state.categories.push(savedCategory);
        if (categoryKind === 'group') {
          const parentIsActive = Number(savedCategory.is_active) === 1 ? 1 : 0;
          state.categories = state.categories.map((item) => {
            if (String(item.parent_id || '') !== savedId) return item;
            return {
              ...item,
              parent_is_active: parentIsActive,
              is_selectable: parentIsActive && Number(item.is_active) === 1 && Number(item.is_billable) === 1 ? 1 : 0
            };
          });
        }
        state.lookupsLoaded = true;
        writeCacheEntry(ACCOUNTING_LOOKUPS_CACHE_KEY, getLookupPayload());
      }
      if (categoryKind === 'group') {
        state.categorySettingsParentId = savedId;
        state.categorySettingsCategoryId = '';
      } else {
        state.categorySettingsCategoryId = savedId;
      }
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
      renderCategoryOptions();
      const refreshed = await loadLookups(true);
      renderCategorySettings();
      renderCategoryOptions();
      showToast(refreshed === false
        ? `${categoryKind === 'group' ? 'Group' : 'Exact category'} saved. The shared list will refresh again automatically.`
        : (categoryKind === 'group' ? 'Group saved.' : 'Exact category saved.'));
    } catch (error) {
      const node = form.querySelector('[data-accounting-category-settings-error]');
      if (node) { node.hidden = false; node.textContent = error?.message || 'Unable to save category.'; }
    }
  };

  const submitCategoryMove = async (form) => {
    const data = new FormData(form);
    const payload = Object.fromEntries(data.entries());
    payload.action = 'move_category';
    const errorNode = form.querySelector('[data-accounting-category-move-error]');
    try {
      const response = await requestJson(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
      state.lookupsLoaded = false;
      await loadLookups(true);
      const moved = response.data?.result || {};
      if (moved.scope === 'all') state.categorySettingsParentId = String(payload.target_parent_id || '');
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
      renderCategoryOptions();
      const count = Number(moved.transactions_moved || 0) + Number(moved.bills_moved || 0);
      showToast(moved.scope === 'all' ? 'Category moved for all time.' : `${count} record${count === 1 ? '' : 's'} moved. Amounts were not changed.`);
    } catch (error) {
      if (errorNode) { errorNode.hidden = false; errorNode.textContent = error?.message || 'Unable to move category.'; }
    }
  };

  const closeAccountSettings = () => {
    if (!refs.accountSettings) return;
    refs.accountSettings.hidden = true;
  };

  const submitAccount = async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    const data = new FormData(form);
    const payload = {
      action: 'save_account',
      account_id: String(data.get('account_id') || ''),
      name: String(data.get('name') || '').trim(),
      balance_class: String(data.get('balance_class') || 'bank'),
      can_pay: data.has('can_pay') ? '1' : '0',
      can_receive: data.has('can_receive') ? '1' : '0',
      receives_automatic: data.has('receives_automatic') ? '1' : '0'
    };
    if (!payload.name) {
      if (refs.accountError) {
        refs.accountError.hidden = false;
        refs.accountError.textContent = 'Enter an account name.';
      }
      return;
    }
    try {
      await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      showToast('Account options saved.');
      await loadAccounting(true);
      renderAccountSettings();
      const saved = state.accounts.find((account) => account.name === payload.name);
      fillAccountForm(saved || null);
    } catch (error) {
      if (refs.accountError) {
        refs.accountError.hidden = false;
        refs.accountError.textContent = error?.message || 'Unable to save account.';
      }
    }
  };

  const closeReconcile = () => {
    if (!refs.reconcile) return;
    refs.reconcile.hidden = true;
    if (refs.reconcileError) refs.reconcileError.hidden = true;
  };

  const openReconcile = (scope = 'cash') => {
    if (!refs.reconcile) return;
    const balanceClass = scope === 'bank' ? 'bank' : 'cash';
    const accounts = state.accounts.filter((account) => (
      String(account.type || '') !== 'marketplace_wallet' && account.balance_class === balanceClass
    ));
    if (refs.reconcileAccount) {
      refs.reconcileAccount.innerHTML = accounts.map((account) => option(account.id, account.name)).join('');
    }
    if (refs.reconcileAmount) {
      const amount = balanceClass === 'bank'
        ? state.summary?.kpis?.bank_balance
        : state.summary?.kpis?.cash_available;
      refs.reconcileAmount.value = normalizeAmountInput(String(amount || 0));
    }
    if (refs.reconcileTitle) refs.reconcileTitle.textContent = balanceClass === 'bank' ? 'Reconcile bank balance' : 'Reconcile available cash';
    if (refs.reconcileCopy) {
      refs.reconcileCopy.textContent = balanceClass === 'bank'
        ? 'Use the verified statement balance. Later deposits, payments, and transfers move from this bank baseline.'
        : 'Use the physical amount counted now. Later cash receipts, payments, and transfers move from this baseline.';
    }
    refs.reconcile.hidden = false;
    refs.reconcileCard?.focus();
    refs.reconcileAmount?.focus();
  };

  const submitReconciliation = async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    if (!(form instanceof HTMLFormElement)) return;
    const data = new FormData(form);
    const amount = amountInputToRaw(data.get('available_cash_amount'));
    if (amount === '') {
      if (refs.reconcileError) {
        refs.reconcileError.hidden = false;
        refs.reconcileError.textContent = 'Enter the balance you verified.';
      }
      return;
    }
    try {
      await requestJson(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'reconcile_cash',
          account_id: String(data.get('account_id') || ''),
          available_cash_amount: amount,
          note: String(data.get('note') || '').trim()
        })
      });
      closeReconcile();
      state.cashHistoryLoaded = false;
      showToast('Account balance reconciled.');
      await loadAccounting(true);
    } catch (error) {
      if (refs.reconcileError) {
        refs.reconcileError.hidden = false;
        refs.reconcileError.textContent = error?.message || 'Unable to reconcile this balance.';
      }
    }
  };

  const renderAlerts = (summary) => {
    if (!refs.alerts) return;
    const alerts = Array.isArray(summary?.alerts) ? summary.alerts : [];
    if (!alerts.length) {
      refs.alerts.innerHTML = '<div class="admin-accounting-alert"><strong>No alerts</strong><span>Checks appear after data loads.</span></div>';
      return;
    }
    refs.alerts.innerHTML = alerts.map((alert) => {
      const title = String(alert.title || '');
      const billKind = /overdue/i.test(title) ? 'overdue' : (/due/i.test(title) ? 'due' : '');
      return `
      <button type="button" class="admin-accounting-alert admin-accounting-alert-${escapeHtml(alert.type || 'info')}" ${billKind ? `data-accounting-alert-bills="${billKind}"` : 'data-accounting-alert-target="accounting-review"'}>
        <strong>${escapeHtml(alert.title || 'Alert')}</strong>
        <span>${Number(alert.amount || 0) > 0 ? formatCurrency(alert.amount) : escapeHtml(alert.action || 'Review')}</span>
      </button>
    `;
    }).join('');
  };

  const renderBills = () => {
    if (!refs.billsBody) return;
    const bills = state.bills;
    if (refs.billsMeta) refs.billsMeta.textContent = `${bills.length.toLocaleString('id-ID')} bills loaded`;
    if (!bills.length) {
      refs.billsBody.innerHTML = '<tr><td colspan="13" class="admin-empty">No unpaid bills. Add a bill when supplier invoices arrive.</td></tr>';
      renderLookups();
      return;
    }
    refs.billsBody.innerHTML = bills.map((bill) => `
      <tr class="${bill.status === 'overdue' ? 'is-overdue' : ''}" data-accounting-bill-row="${escapeHtml(String(bill.id))}">
        <td><strong>${escapeHtml(bill.due_date || '-')}</strong><small class="admin-table-note">${escapeHtml(bill.issue_date || '')}</small></td>
        <td><span class="${statusClass(bill.status)}">${escapeHtml(bill.status || '-')}</span></td>
        <td>${escapeHtml(bill.vendor_name || '-')}</td>
        <td>${escapeHtml(bill.bill_no || bill.bill_key || '-')}</td>
        <td>${escapeHtml(bill.category_name || '-')}</td>
        <td>${escapeHtml(bill.brand || 'General / Shared')}</td>
        <td>${escapeHtml(bill.channel || 'Internal')}</td>
        <td>${formatCurrency(bill.total_amount || 0)}</td>
        <td>${formatCurrency(bill.paid_amount || 0)}</td>
        <td><strong>${formatCurrency(bill.outstanding_amount || 0)}</strong></td>
        <td>${Number(bill.age_days || 0).toLocaleString('id-ID')}d</td>
        <td><span class="${statusClass(bill.receipt_status)}">${escapeHtml(bill.receipt_status || 'missing')}</span></td>
        <td>
          <div class="admin-accounting-row-actions">
            <button type="button" class="admin-soft-btn" data-accounting-pay-bill="${escapeHtml(String(bill.id))}">Pay</button>
            <button type="button" class="admin-ghost-btn" data-accounting-view-bill="${escapeHtml(String(bill.id))}">Fix / view</button>
            <button type="button" class="admin-danger-btn" data-accounting-remove-kind="bill" data-accounting-remove-id="${escapeHtml(String(bill.id))}">Remove</button>
          </div>
        </td>
      </tr>
    `).join('');
    renderLookups();
  };

  const renderTransactions = () => {
    if (!refs.transactionsBody) return;
    const rows = state.transactions;
    if (refs.ledgerMeta) refs.ledgerMeta.textContent = `${rows.length.toLocaleString('id-ID')} rows loaded`;
    if (!rows.length) {
      refs.transactionsBody.innerHTML = '<tr><td colspan="13" class="admin-empty">No manual accounting entries for this month yet.</td></tr>';
      return;
    }
    refs.transactionsBody.innerHTML = rows.map((row) => `
      <tr data-accounting-transaction-row="${escapeHtml(String(row.id))}">
        <td><strong>${escapeHtml(row.transaction_date || '-')}</strong><small class="admin-table-note">${escapeHtml(row.transaction_key || '')}</small></td>
        <td><span class="${statusClass(row.type)}">${escapeHtml(String(row.type || '-').replace(/_/g, ' '))}</span></td>
        <td>${escapeHtml(row.account_name || '-')} ${row.to_account_name ? `<small class="admin-table-note">to ${escapeHtml(row.to_account_name)}</small>` : ''}</td>
        <td>${escapeHtml(String(row.direction || '-').replace(/_/g, ' '))}</td>
        <td>${escapeHtml(row.counterparty_name || '-')}</td>
        <td>${escapeHtml(row.category_name || '-')}</td>
        <td>${escapeHtml(row.brand || 'General / Shared')}</td>
        <td>${escapeHtml(row.channel || 'Internal')}</td>
        <td><strong>${formatCurrency(row.amount || 0)}</strong></td>
        <td><span class="${statusClass(row.status)}">${escapeHtml(row.status || '-')}</span></td>
        <td><span class="${statusClass(row.receipt_status)}">${escapeHtml(row.receipt_status || 'missing')}</span></td>
        <td>${escapeHtml(row.bill_no || '-')}</td>
        <td>
          <div class="admin-accounting-row-actions">
            <button type="button" class="admin-ghost-btn" data-accounting-view-transaction="${escapeHtml(String(row.id))}">Fix / view</button>
            <button type="button" class="admin-danger-btn" data-accounting-remove-kind="transaction" data-accounting-remove-id="${escapeHtml(String(row.id))}">Remove</button>
          </div>
        </td>
      </tr>
    `).join('');
  };

  // The Activity ledger is the board's table: Date · What · Account · Category · Amount, sortable heads, eight
  // rows a page with "8 of 412 entries in December" and a pager. On phones it is the board's "Latest entries":
  // five rows until "All" opens the filters and the pager.
  const LEDGER_PAGE_SIZE = 8;
  const PHONE_LEDGER_ROWS = 5;
  const phoneQuery = window.matchMedia('(max-width: 767px)');
  const dayMonth = (value) => formatLedgerDate(value).replace(/^0/, '');
  const monthLabel = (monthKey) => {
    const { year, month } = parseMonth(monthKey);
    const name = new Intl.DateTimeFormat('en-GB', { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, 1)));
    return year === Number(getMonthKey().slice(0, 4)) ? name : `${name} ${year}`;
  };
  const entryTypeWords = { expense: 'Expense paid', bill_payment: 'Bill paid', transfer: 'Transfer', manual_income: 'Money received', loan_received: 'Loan received', owner_draw: 'Owner withdrawal', owner_injection: 'Owner money in', refund: 'Refund', adjustment: 'Adjustment', opening_balance: 'Opening balance' };
  const ledgerStatusWords = { draft: 'Draft', pending_review: 'Pending review', void: 'Voided', voided: 'Voided', overdue: 'Overdue', partially_paid: 'Partly paid', paid: 'Paid' };
  const isVoided = (row) => ['void', 'voided'].includes(String(row.status || ''));
  const ledgerSubtitle = (row) => {
    const kind = String(row.kind || '');
    const subtitle = String(row.subtitle || '');
    if (kind === 'bill') {
      const due = subtitle.match(/(\d{4}-\d{2}-\d{2})/);
      return due ? `Bill received · due ${dayMonth(due[1])}` : 'Bill received';
    }
    const type = String(row.entry_type || '');
    if (kind === 'transaction' && entryTypeWords[type]) {
      const rest = subtitle.split(' · ').slice(1).join(' · ');
      return [entryTypeWords[type], rest].filter(Boolean).join(' · ');
    }
    return subtitle;
  };
  const ledgerReceiptMarkup = (row) => {
    if (String(row.kind || '') === 'bill' || isVoided(row)) return '';
    const items = receiptItems(row);
    if (items.length) {
      const galleryItems = items.map((receipt, index) => ({ url: receipt.url, name: receipt.name || `Receipt ${index + 1}` }));
      const transactionId = String(row.kind || '') === 'transaction' ? Number(row.source_id || 0) : 0;
      return `<button type="button" class="fin-ledger-receipt" data-accounting-receipt-open="${escapeHtml(items[0].url)}" data-accounting-receipt-name="${escapeHtml(galleryItems[0].name)}" data-accounting-receipt-items="${escapeHtml(encodeURIComponent(JSON.stringify(galleryItems)))}" data-accounting-receipt-transaction-id="${transactionId}">${items.length === 1 ? 'receipt attached' : `${items.length} receipts attached`}</button>`;
    }
    const directOrderId = row.receipt_entity_type === 'direct_order' ? Number(row.receipt_entity_id || row.source_id || 0) : 0;
    if (directOrderId > 0) return `<button type="button" class="fin-ledger-receipt" data-accounting-direct-order-receipt-add="${directOrderId}" data-accounting-receipt-capacity="5">add receipt</button>`;
    if (String(row.receipt_status || '') === 'missing') return '<span class="is-warn">receipt missing</span>';
    return '';
  };
  // Ad spend that no campaign has claimed yet, or only in part.
  const openCampaign = (row) => (state.campaigns.length && !isVoided(row) ? ({ none: 'no campaign', part: 'part without campaign' })[row.campaign_state] || '' : '');
  const ledgerSortValue = (row, key) => {
    if (key === 'amount') return Number(row.amount || 0) * (row.impact === 'cash_out' ? -1 : 1);
    if (key === 'date') return String(row.date || '');
    return String(row[key] || '').toLowerCase();
  };
  const filteredLedger = () => {
    const query = state.ledgerSearch.trim().toLowerCase();
    const rows = state.ledger.map((row, index) => ({ row, index })).filter(({ row }) => {
      const impact = String(row.impact || '');
      const impactMatches = state.ledgerImpact === 'all'
        || impact === state.ledgerImpact
        || (state.ledgerImpact === 'no_campaign' && openCampaign(row) !== '')
        || (state.ledgerImpact === 'transfer' && /transfer/i.test(`${row.title || ''} ${row.subtitle || ''}`));
      if (!impactMatches) return false;
      if (!query) return true;
      return [row.title, row.subtitle, row.account, row.category, row.note, row.reference, row.status, row.kind, row.date]
        .some((value) => String(value || '').toLowerCase().includes(query));
    });
    const { key, dir } = state.ledgerSort;
    rows.sort((a, b) => {
      if (key === 'date') return dir < 0 ? a.index - b.index : b.index - a.index;
      const left = ledgerSortValue(a.row, key);
      const right = ledgerSortValue(b.row, key);
      const order = typeof left === 'number' ? left - right : left.localeCompare(right);
      return (order * (dir < 0 ? -1 : 1)) || a.index - b.index;
    });
    return rows.map(({ row }) => row);
  };
  const ledgerRowMarkup = (row, index) => {
    const ledgerId = `${String(row.kind || '')}:${String(row.source_id || '')}`;
    const isBillRecord = String(row.kind || '') === 'bill';
    const isPaidBill = isBillRecord && String(row.status || '') === 'paid';
    const isBillPayment = String(row.entry_type || '') === 'bill_payment';
    const voided = isVoided(row);
    const impact = String(row.impact || '');
    const tone = voided ? 'is-muted' : (impact === 'cash_in' ? 'is-added' : (impact === 'cash_out' ? 'is-subtracted' : (['obligation', 'baseline'].includes(impact) ? 'is-muted' : '')));
    const sign = voided ? '' : (impact === 'cash_in' ? '+ ' : (impact === 'cash_out' ? '− ' : ''));
    const canOpen = ['transaction', 'bill'].includes(String(row.kind || ''));
    const statusWord = ledgerStatusWords[String(row.status || '')] || '';
    const statusMarkup = statusWord ? `<span class="fin-ledger-status is-${escapeHtml(String(row.status || ''))}">${escapeHtml(isBillRecord ? statusWord.toLowerCase() : statusWord)}</span>` : '';
    const campaignText = openCampaign(row);
    const campaignMarkup = campaignText ? `<button type="button" class="fin-ledger-receipt" data-accounting-campaign-open="${escapeHtml(ledgerId)}" title="Choose the campaign for this ad spend">${campaignText}</button>` : '';
    const sub = [escapeHtml(ledgerSubtitle(row)), statusMarkup, ledgerReceiptMarkup(row), campaignMarkup].filter(Boolean).join('<i aria-hidden="true"> · </i>');
    const phoneSub = [dayMonth(row.date || ''), row.category, row.account].filter(Boolean).map((part) => escapeHtml(part)).join(' · ');
    const title = escapeHtml(row.title || 'Accounting entry');
    return `
      <tr class="admin-accounting-ledger-row${isBillRecord ? ' is-bill-record' : ''}${isPaidBill ? ' is-paid-bill' : ''}${isBillPayment ? ' is-bill-payment' : ''}${voided ? ' is-void' : ''}${canOpen ? ' is-openable' : ''}${state.highlightedLedgerId === ledgerId ? ' is-highlighted' : ''}" data-accounting-ledger-row="${escapeHtml(ledgerId)}" tabindex="-1" style="--fin-row-delay:${(index * 0.02).toFixed(2)}s">
        <td class="fin-ledger-date"><time datetime="${escapeHtml(row.date || '')}" title="${escapeHtml(formatHistoryDate(row.date || ''))}">${escapeHtml(formatLedgerDate(row.date || ''))}</time></td>
        <td class="fin-ledger-what">
          <${canOpen ? 'button' : 'span'} class="admin-accounting-ledger-copy" ${canOpen ? `type="button" data-accounting-ledger-open="${escapeHtml(row.kind)}:${escapeHtml(String(row.source_id || ''))}"` : ''}><span class="fin-ledger-title" title="${title}">${title}</span><small class="fin-ledger-phone-sub">${phoneSub}${statusWord && !isBillRecord ? ` · ${escapeHtml(statusWord.toLowerCase())}` : ''}${String(row.receipt_status || '') === 'missing' && !receiptItems(row).length && !voided ? ' · <span class="is-warn">receipt missing</span>' : ''}${campaignText ? ` · ${campaignText}` : ''}</small></${canOpen ? 'button' : 'span'}>
          ${sub ? `<small class="fin-ledger-sub">${sub}</small>` : ''}
        </td>
        <td class="fin-ledger-account"><span title="${escapeHtml(row.account || '')}">${escapeHtml(row.account || '—')}</span></td>
        <td class="fin-ledger-category"><span title="${escapeHtml(row.category || '')}">${escapeHtml(row.category || '—')}</span></td>
        <td class="fin-ledger-amount is-num"><strong class="admin-accounting-ledger-amount ${tone}"><span class="fin-amount-full">${sign}${formatCurrency(row.amount || 0)}</span><span class="fin-amount-short">${sign}${compactRupiah(row.amount || 0)}</span></strong></td>
      </tr>
    `;
  };
  const ledgerPageCount = (count) => Math.max(1, Math.ceil(count / LEDGER_PAGE_SIZE));
  const renderLedger = () => {
    if (!refs.ledgerBody) return;
    const rows = filteredLedger();
    const total = state.ledger.length;
    const filtering = Boolean(state.ledgerSearch.trim() || state.ledgerImpact !== 'all');
    const phoneList = phoneQuery.matches && !state.ledgerExpanded;
    const pages = ledgerPageCount(rows.length);
    state.ledgerPage = Math.min(Math.max(1, state.ledgerPage), pages);
    const pageRows = phoneList ? rows.slice(0, PHONE_LEDGER_ROWS) : rows.slice((state.ledgerPage - 1) * LEDGER_PAGE_SIZE, state.ledgerPage * LEDGER_PAGE_SIZE);
    refs.ledgerSection?.classList.toggle('is-expanded', state.ledgerExpanded);
    if (refs.ledgerAll) {
      refs.ledgerAll.setAttribute('aria-expanded', state.ledgerExpanded ? 'true' : 'false');
      refs.ledgerAll.hidden = total <= PHONE_LEDGER_ROWS && !state.ledgerExpanded;
      refs.ledgerAll.innerHTML = state.ledgerExpanded ? 'Show less' : `All <b data-accounting-ledger-total>${total.toLocaleString('id-ID')}</b>`;
    }
    if (refs.ledgerMeta) {
      refs.ledgerMeta.textContent = rows.length
        ? `${pageRows.length.toLocaleString('id-ID')} of ${rows.length.toLocaleString('id-ID')} ${filtering ? 'matching ' : ''}${rows.length === 1 ? 'entry' : 'entries'} in ${monthLabel(state.month)}`
        : `No ${filtering ? 'matching ' : ''}entries in ${monthLabel(state.month)}`;
    }
    if (refs.campaignsLink) refs.campaignsLink.hidden = state.ledgerImpact !== 'no_campaign';
    if (refs.ledgerPager) {
      refs.ledgerPager.hidden = phoneList || rows.length <= LEDGER_PAGE_SIZE;
      if (refs.ledgerPageText) refs.ledgerPageText.textContent = `${state.ledgerPage} / ${pages}`;
      refs.ledgerPager.querySelector('[data-accounting-ledger-page="-1"]')?.toggleAttribute('disabled', state.ledgerPage <= 1);
      refs.ledgerPager.querySelector('[data-accounting-ledger-page="1"]')?.toggleAttribute('disabled', state.ledgerPage >= pages);
    }
    refs.ledgerSortHeads.forEach((head) => {
      const key = head.dataset.accountingLedgerSort;
      head.setAttribute('aria-sort', key === state.ledgerSort.key ? (state.ledgerSort.dir < 0 ? 'descending' : 'ascending') : 'none');
    });
    // Board: the newest-first default draws no sort mark; a header shows one once it is chosen.
    refs.ledgerSortHeads[0]?.closest('table')?.classList.toggle('is-default-sort', !state.ledgerSortChosen);
    refs.ledgerClear?.classList.toggle('is-visible', Boolean(filtering || state.month !== getMonthKey()));
    if (!rows.length) {
      const allAssigned = state.ledger.length && state.ledgerImpact === 'no_campaign' && !state.ledgerSearch.trim();
      const title = allAssigned ? `Every ad charge in ${monthLabel(state.month)} has a campaign` : (state.ledger.length ? 'No matching entries' : `No entries in ${monthLabel(state.month)}`);
      const copy = allAssigned ? 'Other months can still have open ones.' : (state.ledger.length ? 'Try another search, or show all activity.' : 'Entries saved for this month show here.');
      refs.ledgerBody.innerHTML = `<tr class="fin-ledger-empty"><td colspan="5"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>${escapeHtml(title)}</strong><span>${escapeHtml(copy)}</span></td></tr>`;
      return;
    }
    refs.ledgerBody.innerHTML = pageRows.map(ledgerRowMarkup).join('');
  };
  phoneQuery.addEventListener?.('change', () => renderLedger());

  const renderSummary = (summary) => {
    if (!refs.monthlySummary) return;
    const monthly = summary?.monthly_summary || {};
    const rows = [
      ['Paid Operating Expenses', monthly.paid_operating_expenses || 0],
      ['Marketing Expenses', monthly.marketing_expenses || 0],
      ['Product Purchases / Production', monthly.production_cogs_support_expenses || 0],
      ['Payroll / Labor', monthly.payroll_labor || 0],
      ['Software / Admin', monthly.software_admin || 0],
      ['Wallet Withdrawals to Bank', monthly.wallet_withdrawals_to_bank || 0],
      ['Website Paid Orders', monthly.website_payments_to_bank || 0],
      ['Bills Created', monthly.bills_created || 0],
      ['Bills Paid', monthly.bills_paid || 0],
      ['Bills Still Unpaid', monthly.bills_still_unpaid || 0],
      ['Estimated Net Cash Movement', monthly.estimated_net_cash_movement || 0]
    ];
    refs.monthlySummary.innerHTML = rows.map(([label, value]) => `
      <div>
        <span>${escapeHtml(label)}</span>
        <strong>${formatCurrency(value)}</strong>
      </div>
    `).join('');
  };

  // Cash flow card: money in against money out for each of the last 8 weeks (Monday to Sunday), read from the
  // Cash flow report's daily rows. The months it needs load after the page, so they never hold up the ledger.
  const FLOW_WEEKS = 8;
  const flowWindow = () => {
    const today = getDateString();
    const end = new Date(`${today}T00:00:00Z`);
    const start = new Date(end);
    start.setUTCDate(end.getUTCDate() - ((end.getUTCDay() + 6) % 7) - (FLOW_WEEKS - 1) * 7);
    const months = [];
    for (let cursor = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth(), 1)); cursor <= end; cursor.setUTCMonth(cursor.getUTCMonth() + 1)) {
      months.push(cursor.toISOString().slice(0, 7));
    }
    return { today, start, months };
  };
  const buildFlowWeeks = (reports, start, today) => {
    const weeks = Array.from({ length: FLOW_WEEKS }, (_, index) => {
      const monday = new Date(start);
      monday.setUTCDate(start.getUTCDate() + index * 7);
      const iso = monday.toISOString().slice(0, 10);
      return { start: iso, label: dayMonth(iso), moneyIn: 0, moneyOut: 0 };
    });
    reports.forEach((report) => (Array.isArray(report?.daily) ? report.daily : []).forEach((day) => {
      const date = String(day.date || '');
      if (date < weeks[0].start || date > today) return;
      const index = Math.min(FLOW_WEEKS - 1, Math.floor((Date.parse(`${date}T00:00:00Z`) - start.getTime()) / (7 * 864e5)));
      if (index < 0) return;
      weeks[index].moneyIn += Number(day.income || 0);
      weeks[index].moneyOut += Number(day.cost || 0);
    }));
    return weeks;
  };
  let flowLayout = null;
  let flowMounted = null;
  const drawFlowWeeks = () => {
    const charts = window.GrowthCharts;
    const canvas = refs.cashFlowChart;
    if (!charts || !(canvas instanceof HTMLCanvasElement) || !state.flowWeeks || canvas.clientWidth < 80 || canvas.clientHeight < 60) return;
    const weeks = state.flowWeeks;
    flowLayout = charts.bars(canvas, {
      labels: weeks.map((week) => week.label),
      grouped: true,
      ticks: 2,
      fill: 0.6,
      maxBar: 46,
      labelEvery: 1,
      format: (value) => (value ? `Rp ${charts.compact(value)}` : 'Rp 0'),
      stacks: [
        { label: 'Money in', color: charts.token('--ed-p1'), values: weeks.map((week) => week.moneyIn) },
        { label: 'Money out', color: charts.token('--ed-p0'), values: weeks.map((week) => week.moneyOut) }
      ]
    });
  };
  const renderCashFlowPreview = () => {
    if (refs.cashFlowLink) refs.cashFlowLink.href = `../cash-flow/?month=${encodeURIComponent(state.month)}`;
    const weeks = state.flowWeeks;
    const hasMoney = Array.isArray(weeks) && weeks.some((week) => week.moneyIn || week.moneyOut);
    if (refs.cashFlowState) {
      refs.cashFlowState.hidden = hasMoney;
      refs.cashFlowState.textContent = state.flowWeeksError ? 'Cash flow could not be loaded. It retries with the next refresh.'
        : (!weeks ? 'Loading the last 8 weeks…' : 'No money moved in the last 8 weeks.');
    }
    refs.cashFlowPlot?.classList.toggle('is-empty', !hasMoney);
    const charts = window.GrowthCharts;
    if (!charts || !(refs.cashFlowChart instanceof HTMLCanvasElement) || !weeks) return;
    if (!flowMounted) {
      flowMounted = charts.mount(refs.cashFlowChart, drawFlowWeeks);
      charts.hover(refs.cashFlowPlot, refs.cashFlowChart, () => flowLayout, (index) => {
        const week = state.flowWeeks?.[index];
        if (!week) return null;
        const net = week.moneyIn - week.moneyOut;
        return { title: `Week of ${week.label}`, rows: [
          { color: charts.token('--ed-p1'), label: 'Money in', value: formatCurrency(week.moneyIn) },
          { color: charts.token('--ed-p0'), label: 'Money out', value: formatCurrency(week.moneyOut) },
          { label: 'Net', value: `${net < 0 ? '− ' : '+ '}${formatCurrency(Math.abs(net))}`, total: true }
        ] };
      });
    }
    drawFlowWeeks();
  };
  const FLOW_CACHE_KEY = 'jg-accounting-flow-weeks-v1';
  const loadFlowWeeks = async (force = false) => {
    const { today, start, months } = flowWindow();
    if (!force && !state.flowWeeks) {
      const cached = readCacheEntry(FLOW_CACHE_KEY, 10 * 60 * 1000);
      if (cached?.data?.today === today && Array.isArray(cached.data.weeks)) {
        state.flowWeeks = cached.data.weeks;
        renderCashFlowPreview();
      }
    }
    const reports = await Promise.all(months.map((month) => (month === state.month && state.cashFlow
      ? Promise.resolve(state.cashFlow)
      : requestJson(buildUrl('cash_flow', { month, cacheBust: force })).then((payload) => payload.data?.cash_flow || null).catch(() => null))));
    if (reports.every((report) => !report)) {
      state.flowWeeksError = !state.flowWeeks;
    } else {
      state.flowWeeksError = false;
      state.flowWeeks = buildFlowWeeks(reports, start, today);
      writeCacheEntry(FLOW_CACHE_KEY, { today, weeks: state.flowWeeks });
    }
    renderCashFlowPreview();
  };

  const renderInsights = (summary) => {
    if (!refs.insights) return;
    const key = `${state.insightTab}_summary`;
    const rows = Array.isArray(summary?.[key]) ? summary[key] : [];
    refs.insightTabs.forEach((button) => {
      button.classList.toggle('is-active', button.dataset.accountingInsightTab === state.insightTab);
    });
    if (!rows.length) {
      refs.insights.innerHTML = '<p class="admin-empty">No spend split for this period yet.</p>';
      return;
    }
    const max = Math.max(...rows.map((row) => Number(row.this_month || 0)), 1);
    refs.insights.innerHTML = rows.map((row) => {
      const value = Number(row.this_month || 0);
      return `
        <div class="admin-accounting-insight-row">
          <div><strong>${escapeHtml(row.label || '-')}</strong><span>${row.last_transaction ? escapeHtml(row.last_transaction) : 'Selected period'}</span></div>
          <div class="admin-accounting-bar"><span style="width:${Math.max(4, Math.round((value / max) * 100))}%"></span></div>
          <b>${formatCurrency(value)}</b>
        </div>
      `;
    }).join('');
  };

  const renderReviewQueue = () => {
    if (!refs.reviewBody) return;
    const rows = state.reviewQueue;
    if (refs.reviewCount) refs.reviewCount.textContent = rows.length.toLocaleString('id-ID');
    if (refs.reviewCountShort) refs.reviewCountShort.textContent = rows.length.toLocaleString('id-ID');
    if (refs.reviewOpen) refs.reviewOpen.hidden = !rows.length;
    if (!rows.length && refs.reviewPanel) refs.reviewPanel.hidden = true;
    if (!rows.length) {
      refs.reviewBody.innerHTML = '<tr><td colspan="5" class="admin-empty">No review issues. Accounting data looks clean.</td></tr>';
      return;
    }
    refs.reviewBody.innerHTML = rows.map((row) => `
      <tr>
        <td><strong>${escapeHtml(row.issue_message || row.issue_key || '-')}</strong><small class="admin-table-note">${escapeHtml(row.issue_key || '')}</small></td>
        <td><span class="${statusClass(row.severity)}">${escapeHtml(row.severity || 'warning')}</span></td>
        <td>${escapeHtml(row.entity_type || '-')} #${Number(row.entity_id || 0).toLocaleString('id-ID')}</td>
        <td>${escapeHtml(row.suggested_action || '-')}</td>
        <td><div class="admin-accounting-row-actions"><button type="button" class="admin-primary-btn" data-accounting-fix-review="${escapeHtml(String(row.id))}" data-accounting-entity-type="${escapeHtml(row.entity_type || '')}" data-accounting-entity-id="${escapeHtml(String(row.entity_id || ''))}">View in ledger</button><button type="button" class="admin-soft-btn" data-accounting-resolve-review="${escapeHtml(String(row.id))}">Mark reviewed</button></div></td>
      </tr>
    `).join('');
  };

  // The Campaign part of a bill or transaction. It reads like a list and opens into the picker. "Save campaign"
  // saves only the campaign, so it also works for paid bills and for rows that cannot be corrected here.
  let drawerEntry = null;
  let drawerCampaign = null;
  const closeDrawerCampaign = () => {
    drawerCampaign?.picker.destroy();
    drawerCampaign = null;
  };
  const drawDrawerCampaign = () => {
    const { host, item, picker, editing, bucket } = drawerCampaign;
    const choice = picker.payload();
    const allocations = choice.campaign_allocations || [];
    const saved = String(item.category_id || '') === drawerCampaign.categoryId;
    const settled = Boolean(choice.campaign_exempt) || allocations.length > 0;
    host.hidden = !bucket;
    host.classList.toggle('is-editing', editing);
    host.querySelector('[data-accounting-campaign-view]').hidden = editing;
    host.querySelector('[data-accounting-campaign-picker]').hidden = !editing;
    host.querySelector('[data-accounting-campaign-edit]').textContent = settled ? 'Change' : 'Assign campaign';
    host.querySelector('[data-accounting-campaign-edit]').hidden = isVoided(item);
    host.querySelector('[data-accounting-campaign-now]').innerHTML = choice.campaign_exempt
      ? `<p>Not for a campaign${choice.campaign_exempt.note ? `: ${escapeHtml(choice.campaign_exempt.note)}` : ''}</p>`
      : (allocations.length ? window.CampaignPicker.summary(state.campaigns, allocations, picker.total()) : `<p>${bucket === 'ads' ? 'This ad spend has no campaign yet.' : 'No campaign. That is fine for this category.'}</p>`);
    // A category that is only chosen, not saved yet: the campaign goes along with "Save correction".
    host.querySelector('[data-accounting-campaign-actions]').hidden = !saved;
  };
  const syncDrawerCampaign = () => {
    if (!drawerCampaign) {
      if (drawerEntry && !refs.drawer?.hidden) mountDrawerCampaign(drawerEntry.kind, drawerEntry.item, drawerEntry.campaign);
      return;
    }
    const { form, item, picker } = drawerCampaign;
    const categoryId = form.querySelector('[data-accounting-category-value]')?.value || '';
    const bucket = campaignBucket(categoryId);
    const appeared = bucket && !drawerCampaign.bucket && categoryId !== String(item.category_id || '');
    drawerCampaign.categoryId = categoryId;
    drawerCampaign.bucket = bucket;
    if (appeared) drawerCampaign.editing = true;
    picker.setCampaigns(state.campaigns);
    picker.setRequired(bucket === 'ads');
    drawDrawerCampaign();
  };
  const mountDrawerCampaign = (kind, item, editing = false) => {
    closeDrawerCampaign();
    const form = refs.drawerBody?.querySelector('[data-accounting-edit-form]');
    const host = form?.querySelector('[data-accounting-drawer-campaign]');
    if (!host || !state.campaigns.length || !window.CampaignPicker) return;
    host.innerHTML = `
      <div data-accounting-campaign-view>
        <div class="fin-campaign-head"><span>Campaign</span><button type="button" class="ed-btn is-small" data-accounting-campaign-edit>Assign campaign</button></div>
        <div class="fin-campaign-now" data-accounting-campaign-now></div>
      </div>
      <div data-accounting-campaign-picker hidden>
        <div data-accounting-campaign-host></div>
        <div class="fin-campaign-save" data-accounting-campaign-actions><button type="button" class="ed-btn is-small is-quiet" data-accounting-campaign-cancel>Cancel</button><button type="button" class="ed-btn is-small" data-accounting-campaign-save>Save campaign</button></div>
      </div>
    `;
    const categoryId = String(item.category_id || '');
    const bucket = campaignBucket(categoryId);
    drawerCampaign = { kind, item, form, host, editing: editing && Boolean(bucket), touched: false, categoryId, bucket };
    drawerCampaign.picker = window.CampaignPicker.create(host.querySelector('[data-accounting-campaign-host]'), {
      campaigns: state.campaigns,
      brand: item.brand,
      amount: kind === 'bill' ? item.total_amount : item.amount,
      required: bucket === 'ads',
      allowEmpty: true,
      value: savedCampaigns(item),
      onChange: () => { if (drawerCampaign) drawerCampaign.touched = true; }
    });
    drawDrawerCampaign();
    if (drawerCampaign.editing) window.requestAnimationFrame(() => drawerCampaign?.picker.focus());
  };
  // What "Save correction" sends along. null means: the choice is not complete, and the picker says why.
  const drawerCampaignPayload = () => {
    if (!drawerCampaign?.bucket) return {};
    const { picker, touched } = drawerCampaign;
    const problem = picker.mode() === 'none' && !touched ? '' : picker.problem();
    if (!problem) return picker.payload();
    showDrawerCampaignError(problem);
    return null;
  };
  const showDrawerCampaignError = (message) => {
    drawerCampaign.editing = true;
    drawDrawerCampaign();
    drawerCampaign.picker.showError(message);
    drawerCampaign.picker.focus();
  };
  const saveDrawerCampaign = async (button) => {
    const { kind, item, picker } = drawerCampaign;
    const problem = picker.isEmpty() && ['assigned', 'part', 'exempt'].includes(item.campaign_state) ? '' : (picker.problem() || (picker.isEmpty() ? window.CampaignPicker.NEEDED : ''));
    if (problem) { showDrawerCampaignError(problem); return; }
    button.disabled = true;
    try {
      const { campaign_allocations, campaign_state, campaign_note } = (await saveCampaigns(kind, item.id, picker.payload())).data?.result || {};
      // No money moved, so only this row changes.
      [item, ...(kind === 'bill' ? state.bills : state.transactions).filter((row) => Number(row.id) === Number(item.id)), ...state.ledger.filter((row) => row.kind === kind && Number(row.source_id) === Number(item.id))]
        .forEach((row) => Object.assign(row, { campaign_allocations, campaign_state, campaign_note }));
      renderLedger();
      showToast('Campaign saved');
      if (drawerCampaign?.item === item) mountDrawerCampaign(kind, item);
    } catch (error) {
      if (drawerCampaign?.item === item) showDrawerCampaignError(error?.message || 'Unable to save the campaign.');
    } finally {
      button.disabled = false;
    }
  };

  const openDrawer = async (kind, id, { campaign = false } = {}) => {
    const collection = kind === 'bill' ? state.bills : state.transactions;
    let item = collection.find((row) => Number(row.id) === Number(id));
    if (!item) {
      try {
        const payload = await requestJson(buildUrl(kind, { [`${kind}_id`]: id, cacheBust: true }));
        item = payload.data?.[kind] || null;
        if (item) collection.push(item);
      } catch (error) {
        showToast(error?.message || 'Unable to load accounting record.', true);
      }
    }
    if (!item || !refs.drawer) return;
    if (refs.drawerKicker) refs.drawerKicker.textContent = kind === 'bill' ? 'Bill' : 'Transaction';
    if (refs.drawerTitle) refs.drawerTitle.textContent = kind === 'bill'
      ? (item.bill_no || item.bill_key || 'Bill')
      : (item.transaction_key || 'Transaction');
    if (refs.drawerBody) {
      const drawerAccountRole = kind === 'bill' || item.direction !== 'money_in' ? 'pay' : 'receive';
      const accountOptions = [option('', 'Choose account'), ...accountOptionsForRole(drawerAccountRole)
        .map((account) => option(account.id, account.name, Number(account.id) === Number(item.account_id || item.expected_account_id)))].join('');
      const receiptOptions = activeChoices('receipt_statuses')
        .filter((row) => ['missing', 'attached', 'not_required'].includes(String(row.value)))
        .map((row) => option(row.value, row.label, String(row.value) === item.receipt_status)).join('');
      const existingReceipts = receiptItems(item);
      const remainingReceiptSlots = Math.max(0, 5 - existingReceipts.length);
      closeDrawerCampaign();
      drawerEntry = null;
      refs.drawerBody.innerHTML = kind === 'bill' ? `
        <form class="admin-accounting-edit-form" data-accounting-edit-form data-kind="bill" data-id="${escapeHtml(String(item.id))}">
          <label><span>Bill / invoice no.</span><input name="bill_no" value="${escapeHtml(item.bill_no || '')}"></label>
          <label><span>Bill date</span><input type="date" name="issue_date" value="${escapeHtml(item.issue_date || '')}" required></label>
          <label><span>Due date</span><input type="date" name="due_date" value="${escapeHtml(item.due_date || '')}"></label>
          <label><span>Total</span><input name="total_amount" inputmode="numeric" value="${escapeHtml(String(item.total_amount || ''))}" ${Number(item.paid_amount || 0) > 0 ? 'disabled' : ''} required></label>
          <label><span>Category</span>${categoryComboboxMarkup(item.category_id)}</label>
          <div class="admin-accounting-form-wide fin-campaign-field fin-campaign-block" data-accounting-drawer-campaign hidden></div>
          <label><span>Expected account</span><select name="expected_account_id">${accountOptions}</select></label>
          <label><span>Bill / invoice URL</span><input type="url" name="attachment_url" value="${escapeHtml(item.attachment_url || '')}"></label>
          <label class="admin-accounting-form-wide"><span>Notes</span><textarea name="notes" rows="4">${escapeHtml(item.notes || '')}</textarea></label>
          <p class="admin-form-error" data-accounting-edit-error hidden></p>
          <div class="admin-accounting-edit-actions"><button type="button" class="admin-ghost-btn admin-accounting-ledger-remove" data-accounting-remove-kind="bill" data-accounting-remove-id="${escapeHtml(String(item.id))}">Remove</button><button type="submit" class="admin-primary-btn">Save correction</button></div>
        </form>
      ` : `
        <form class="admin-accounting-edit-form" data-accounting-edit-form data-kind="transaction" data-id="${escapeHtml(String(item.id))}">
          <label><span>Date</span><input type="date" name="transaction_date" value="${escapeHtml(item.transaction_date || '')}" required></label>
          <label><span>Amount</span><input name="amount" inputmode="numeric" value="${escapeHtml(String(item.amount || ''))}" required></label>
          <label><span>Account</span><select name="account_id" required>${accountOptions}</select></label>
          <label><span>Category</span>${categoryComboboxMarkup(item.category_id)}</label>
          ${['expense', 'adjustment'].includes(String(item.type || '')) && item.direction === 'money_out' ? '<div class="admin-accounting-form-wide fin-campaign-field fin-campaign-block" data-accounting-drawer-campaign hidden></div>' : ''}
          <label><span>Receipt status</span><select name="receipt_status">${receiptOptions}</select></label>
          ${existingReceipts.length ? `<div class="admin-accounting-existing-receipts"><span>Proofs of payment (${existingReceipts.length}/5)</span>${receiptButtonsMarkup(item)}${receiptManagementMarkup(item)}</div>` : ''}
          <label class="admin-accounting-receipt-upload"><span>Add proof of payment <small>${remainingReceiptSlots ? `Up to ${remainingReceiptSlots} more · ` : 'Limit reached · '}PDF or image · max 10 MB each</small></span><input type="file" name="receipt_files[]" data-accounting-edit-receipt-file data-accounting-receipt-capacity="${remainingReceiptSlots}" accept="application/pdf,image/png,image/jpeg,image/webp" multiple ${remainingReceiptSlots ? '' : 'disabled'}></label>
          <div class="admin-accounting-receipt-selection" data-accounting-receipt-selection aria-live="polite" hidden></div>
          <label><span>Reference no.</span><input name="reference_no" value="${escapeHtml(item.reference_no || '')}"></label>
          <label><span>Order / SKU</span><input name="order_no" value="${escapeHtml(item.order_no || '')}"></label>
          <label class="admin-accounting-form-wide"><span>Notes</span><textarea name="notes" rows="4">${escapeHtml(item.notes || '')}</textarea></label>
          <p class="admin-form-error" data-accounting-edit-error hidden></p>
          <div class="admin-accounting-edit-actions"><button type="button" class="admin-ghost-btn admin-accounting-ledger-remove" data-accounting-remove-kind="transaction" data-accounting-remove-id="${escapeHtml(String(item.id))}">Remove</button><button type="submit" class="admin-primary-btn">Save correction</button></div>
        </form>
      `;
      refs.drawerBody.querySelectorAll('[data-accounting-category-combobox]').forEach(renderCategoryCombobox);
    }
    refs.drawer.hidden = false;
    drawerEntry = { kind, item, campaign };
    mountDrawerCampaign(kind, item, campaign);
  };

  const focusLedgerEntry = async (kind, id) => {
    const ledgerId = `${kind}:${id}`;
    let row = state.ledger.find((entry) => `${entry.kind}:${entry.source_id}` === ledgerId);
    if (!row) {
      try {
        const payload = await requestJson(buildUrl(kind, { [`${kind}_id`]: id, cacheBust: true }));
        const item = payload.data?.[kind] || null;
        const itemDate = String(kind === 'bill' ? item?.issue_date : item?.transaction_date).slice(0, 10);
        const itemMonth = itemDate.slice(0, 7);
        if (validMonthKey(itemMonth) && itemMonth !== state.month) {
          state.month = itemMonth;
          renderMonthOptions();
          await loadSafely(true);
        }
      } catch (error) {
        showToast(error?.message || 'Unable to locate this ledger entry.', true);
        return;
      }
      row = state.ledger.find((entry) => `${entry.kind}:${entry.source_id}` === ledgerId);
    }
    if (!row) {
      showToast('This item is outside the loaded ledger history.', true);
      return;
    }
    state.ledgerImpact = 'all';
    state.ledgerSearch = '';
    state.highlightedLedgerId = ledgerId;
    if (refs.ledgerImpact) refs.ledgerImpact.value = 'all';
    if (refs.ledgerSearch) refs.ledgerSearch.value = '';
    state.ledgerExpanded = true;
    const position = filteredLedger().findIndex((entry) => `${entry.kind}:${entry.source_id}` === ledgerId);
    state.ledgerPage = position < 0 ? 1 : Math.floor(position / LEDGER_PAGE_SIZE) + 1;
    renderLedger();
    const target = refs.ledgerBody?.querySelector(`[data-accounting-ledger-row="${CSS.escape(ledgerId)}"]`);
    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    target?.focus({ preventScroll: true });
    window.setTimeout(() => {
      if (state.highlightedLedgerId === ledgerId) state.highlightedLedgerId = '';
      target?.classList.remove('is-highlighted');
    }, 5000);
  };

  const renderMonthOptions = () => {
    if (!(refs.monthInput instanceof HTMLSelectElement)) {
      if (refs.monthInput) refs.monthInput.value = state.month;
      return;
    }
    const current = getMonthKey();
    const keys = [];
    for (let offset = 0; offset < 36; offset += 1) {
      const { year, month } = parseMonth(current);
      const date = new Date(Date.UTC(year, month - 1 - offset, 1));
      keys.push(date.toISOString().slice(0, 7));
    }
    if (validMonthKey(state.month) && !keys.includes(state.month)) keys.push(state.month);
    keys.sort().reverse();
    const thisYear = current.slice(0, 4);
    const signature = keys.join(',');
    if (refs.monthInput.dataset.signature !== signature) {
      refs.monthInput.dataset.signature = signature;
      refs.monthInput.innerHTML = keys.map((key) => {
        const date = new Date(Date.UTC(Number(key.slice(0, 4)), Number(key.slice(5, 7)) - 1, 1));
        const short = new Intl.DateTimeFormat('en-GB', { month: 'short', timeZone: 'UTC' }).format(date);
        return option(key, key.slice(0, 4) === thisYear ? short : `${short} ${key.slice(0, 4)}`);
      }).join('');
    }
    refs.monthInput.value = state.month;
  };

  const render = ({ savedAt = Date.now(), cached = false } = {}) => {
    renderMonthOptions();
    renderKpis(state.summary);
    renderAlerts(state.summary);
    renderBills();
    renderTransactions();
    renderLedger();
    renderSummary(state.summary);
    renderCashFlowPreview();
    renderInsights(state.summary);
    renderReviewQueue();
    renderLookups();
    if (refs.status) {
      const statusDate = new Date(savedAt);
      const time = new Intl.DateTimeFormat('en-GB', {
        timeZone: DASHBOARD_TIMEZONE,
        hour: '2-digit',
        minute: '2-digit'
      }).format(Number.isNaN(statusDate.getTime()) ? new Date() : statusDate);
      refs.status.textContent = cached ? `Accounting cached ${time} WIB` : `Accounting updated ${time} WIB`;
    }
  };

  const loadLookups = async (force = false) => {
    let hasFallback = state.lookupsLoaded || state.accounts.length > 0 || state.categories.length > 0 || state.counterparties.length > 0;
    if (!force) {
      const cached = readCacheEntry(ACCOUNTING_LOOKUPS_CACHE_KEY);
      if (cached && applyLookupsPayload(cached.data)) hasFallback = true;
    }
    const requestId = ++lookupRequestId;
    try {
      const [accounts, categories, counterparties, preferences] = await Promise.all([
        requestJson(buildUrl('accounts', { cacheBust: true })),
        requestJson(buildUrl('categories', { cacheBust: true })),
        requestJson(buildUrl('counterparties', { cacheBust: true })),
        requestJson(buildUrl('ui_preferences', { cacheBust: true }))
      ]);
      if (requestId !== lookupRequestId) return false;
      const payload = {
        accounts: Array.isArray(accounts.data?.accounts) ? accounts.data.accounts : [],
        categories: Array.isArray(categories.data?.categories) ? categories.data.categories : [],
        counterparties: Array.isArray(counterparties.data?.counterparties) ? counterparties.data.counterparties : [],
        preferences: preferences.data?.preferences || defaultPreferences
      };
      applyLookupsPayload(payload);
      writeCacheEntry(ACCOUNTING_LOOKUPS_CACHE_KEY, payload);
      return true;
    } catch (error) {
      if (!hasFallback) throw error;
      return false;
    }
  };

  const applyCampaigns = (data) => {
    state.campaigns = Array.isArray(data?.campaigns) ? data.campaigns : [];
    state.adCategoryIds = (Array.isArray(data?.ad_category_ids) ? data.ad_category_ids : []).map(String);
    state.marketingCategoryIds = (Array.isArray(data?.marketing_category_ids) ? data.marketing_category_ids : []).map(String);
    const filter = refs.ledgerImpact?.querySelector('option[value="no_campaign"]');
    if (state.campaigns.length && !filter) refs.ledgerImpact?.insertAdjacentHTML('beforeend', option('no_campaign', 'No campaign'));
    if (!state.campaigns.length && filter) {
      filter.remove();
      if (state.ledgerImpact === 'no_campaign') state.ledgerImpact = 'all';
    }
    syncEntryCampaign();
    syncBillCampaigns();
    syncDrawerCampaign();
    if (state.ledger.length) renderLedger(); // before the entries are here, this would say that there are none
  };
  const loadCampaigns = async () => {
    if (!state.campaigns.length) {
      const cached = readCacheEntry(ACCOUNTING_CAMPAIGNS_CACHE_KEY);
      if (cached) applyCampaigns(cached.data);
    }
    try {
      const { data } = await requestJson(buildUrl('marketing_campaigns', { cacheBust: true }));
      applyCampaigns(data);
      writeCacheEntry(ACCOUNTING_CAMPAIGNS_CACHE_KEY, data);
    } catch (_error) {
      // Without the list the page works as it did before campaigns.
    }
  };

  const loadAccounting = async (force = false) => {
    const options = rangeOptions();
    const cacheKey = accountingCacheKey(options);
    // Read right before the page is drawn again, not when loading begins: in a big shop that is seconds ago, and what somebody
    // typed since then is what the screen shows. A read-only amount is not typed, the page adds it up from the chosen bills.
    const readPendingEntry = () => (refs.form instanceof HTMLFormElement
      ? [...refs.form.querySelectorAll('input[name], select[name], textarea[name]')].reduce((values, field) => {
          if (field instanceof HTMLInputElement && (field.type === 'file' || field.readOnly)) return values;
          values[field.name] = field.value;
          return values;
        }, {})
      : {});
    let pendingEntry = {};
    const restorePendingEntry = () => {
      if (!(refs.form instanceof HTMLFormElement)) return;
      Object.entries(pendingEntry).forEach(([name, value]) => {
        const field = [...refs.form.elements].find((element) => element.name === name);
        if ((field instanceof HTMLInputElement && field.type !== 'file') || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement) {
          field.value = value;
        }
      });
    };
    let renderedCache = false;
    if (!force) {
      const cached = readCacheEntry(cacheKey);
      if (cached) {
        // The lists that were kept with it can be older than the ones on the page, and an account that is chosen would disappear.
        applyAccountingPayload(state.lookupsLoaded ? { ...cached.data, lookups: null } : cached.data, { cached: true, savedAt: cached.savedAt });
        renderedCache = true;
      }
    }
    if (refs.status) refs.status.textContent = renderedCache ? 'Refreshing accounting data' : 'Loading accounting data';
    const billOptions = { month: options.month, status: 'open', limit: '200' };
    loadCampaigns(); // on its own: the page never waits for it
    try {
      const [summary, bills, transactions, ledger, review] = await Promise.all([
        requestJson(buildUrl('summary', { ...options, cacheBust: force })),
        requestJson(buildUrl('bills', { ...billOptions, cacheBust: force })),
        requestJson(buildUrl('transactions', { ...options, cacheBust: force })),
        requestJson(buildUrl('activity_ledger', { ...options, cacheBust: force })),
        requestJson(buildUrl('review_queue', { ...options, cacheBust: force })),
        loadLookups(force)
      ]);
      const payload = {
        summary: summary.data || {},
        bills: Array.isArray(bills.data?.bills) ? bills.data.bills : [],
        transactions: Array.isArray(transactions.data?.transactions) ? transactions.data.transactions : [],
        ledger: Array.isArray(ledger.data?.ledger) ? ledger.data.ledger : [],
        reviewQueue: Array.isArray(review.data?.review_queue) ? review.data.review_queue : [],
        cashFlow: null,
        lookups: getLookupPayload()
      };
      pendingEntry = readPendingEntry();
      applyAccountingPayload(payload);
      restorePendingEntry();
      syncEntryCampaign();
      writeCacheEntry(cacheKey, payload);
      if (force || !state.flowWeeks || state.flowWeeksError) loadFlowWeeks(force);
    } catch (error) {
      if (renderedCache) {
        // The status line is screen-reader only in 4.0, so say it out loud too: the figures on screen
        // are the last saved ones, not today's.
        const saved = readCacheEntry(cacheKey);
        const savedAt = saved?.savedAt ? new Date(saved.savedAt).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
        const message = `Accounting could not refresh${savedAt ? `; showing figures saved ${savedAt}` : '; showing the last saved figures'}`;
        if (refs.status) refs.status.textContent = message;
        showToast(message, true);
        return;
      }
      throw error;
    }
  };

  const loadSafely = async (force = false) => {
    try {
      await loadAccounting(force);
    } catch (error) {
      const message = error?.message || 'Could not load accounting data';
      if (refs.status) refs.status.textContent = message;
      if (refs.billsBody) refs.billsBody.innerHTML = `<tr><td colspan="13" class="admin-empty">${escapeHtml(message)}</td></tr>`;
      if (refs.transactionsBody) refs.transactionsBody.innerHTML = `<tr><td colspan="13" class="admin-empty">${escapeHtml(message)}</td></tr>`;
      if (refs.ledgerBody) refs.ledgerBody.innerHTML = `<tr class="fin-ledger-empty is-error"><td colspan="5"><strong>Entries could not be loaded</strong><span>${escapeHtml(message)}</span></td></tr>`;
      if (refs.ledgerMeta) refs.ledgerMeta.textContent = 'Entries unavailable';
      if (!state.flowWeeks) { state.flowWeeksError = true; renderCashFlowPreview(); }
      showToast(message, true);
    }
  };

  const marketplaceManualIncomeAttempt = (payload) => {
    if (state.mode !== 'manual_income') return false;
    const text = `${payload.channel || ''} ${payload.counterparty_name || ''}`.toLowerCase();
    return /(shopee|tiktok|tik ?tok|tokopedia)/.test(text);
  };

  const selectBillForPayment = (billId) => {
    const bill = openBills().find((item) => String(item.id) === String(billId));
    if (!bill) return;
    state.billAllocations = { [String(bill.id)]: Number(bill.outstanding_amount || 0) };
    renderBillPicker();
  };

  const payloadFromForm = (submitter) => {
    const form = refs.form;
    if (!(form instanceof HTMLFormElement)) return null;
    const data = new FormData(form);
    const config = modeConfig[state.mode];
    const amount = amountInputToRaw(data.get('amount'));
    const payload = {
      action: config.action,
      month: state.month,
      amount,
      transaction_date: String(data.get('transaction_date') || ''),
      issue_date: String(data.get('issue_date') || ''),
      due_date: String(data.get('due_date') || ''),
      account_id: String(data.get('account_id') || ''),
      to_account_id: String(data.get('to_account_id') || ''),
      category_id: String(data.get('category_id') || ''),
      counterparty_name: String(data.get('counterparty_name') || '').trim(),
      vendor_name: String(data.get('counterparty_name') || '').trim(),
      bill_no: String(data.get('bill_no') || '').trim(),
      brand: String(data.get('brand') || ''),
      channel: String(data.get('channel') || ''),
      type: state.mode === 'manual_income' ? String(data.get('income_type') || 'manual_income') : (config.type || ''),
      direction: config.direction || '',
      payment_method: String(data.get('payment_method') || ''),
      transfer_fee_amount: amountInputToRaw(data.get('transfer_fee_amount')),
      receipt_url: String(data.get('receipt_url') || '').trim(),
      attachment_url: String(data.get('receipt_url') || '').trim(),
      receipt_status: String(data.get('receipt_status') || 'missing'),
      reference_no: String(data.get('reference_no') || '').trim(),
      order_no: String(data.get('order_no') || '').trim(),
      notes: String(data.get('notes') || ''),
      status: submitter?.hasAttribute('data-accounting-save-draft') ? 'draft' : 'posted'
    };
    if (state.mode === 'bill_received') {
      payload.total_amount = amount;
      payload.action = 'create_bill';
    }
    if (refs.campaignField && !refs.campaignField.hidden) Object.assign(payload, entryPicker?.payload() || {});
    if (state.mode === 'pay_bill') {
      payload.action = 'mark_bill_paid';
      payload.payment_date = payload.transaction_date;
      payload.bill_allocations = selectedBillRows().map((bill) => ({
        bill_id: Number(bill.id),
        amount: Number(state.billAllocations[String(bill.id)] || 0)
      }));
      payload.bill_id = payload.bill_allocations.length === 1 ? String(payload.bill_allocations[0].bill_id) : '';
    }
    return payload;
  };

  const validatePayload = (payload) => {
    if (!payload) return 'Unable to read Accounting entry.';
    if (!Number(amountInputToRaw(payload.amount))) return 'Amount is required.';
    if (state.mode === 'bill_received') {
      if (!payload.issue_date) return 'Bill Date is required.';
      if (!payload.due_date) return 'Due Date is required.';
      if (!payload.counterparty_name) return 'Choose a vendor/payee.';
      if (!payload.category_id) return 'Choose a category so reports stay clean.';
    } else if (state.mode === 'pay_bill') {
      if (!Array.isArray(payload.bill_allocations) || !payload.bill_allocations.length) return 'Choose at least one bill.';
      if (payload.bill_allocations.some((allocation) => Number(allocation.amount || 0) <= 0)) return 'Each selected bill needs a payment amount.';
      if (!payload.account_id) return 'Choose which account paid this.';
    } else if (state.mode === 'transfer') {
      if (!payload.account_id || !payload.to_account_id) return 'Choose both transfer accounts.';
      if (payload.account_id === payload.to_account_id) return 'From Account and To Account cannot be the same.';
      if (!payload.category_id) return 'Internal transfer category 11102 (Kas Operasional) is unavailable.';
    } else {
      if (!payload.account_id) return 'Choose which account paid this.';
      if (!payload.category_id) return 'Choose a category so reports stay clean.';
      if (!payload.counterparty_name) return 'Choose a vendor/payee.';
    }
    if (marketplaceManualIncomeAttempt(payload)) {
      return 'This looks like marketplace revenue. Payouts are added automatically when they reach the bank.';
    }
    return '';
  };

  // A refund only lowers the result of its order, and of the campaign of that order, when the number is right. So a number that
  // nobody knows is said while it can still be corrected. Saving once more keeps it: an order can be older than Executive.
  let doubtedOrder = '';
  const doubtOrder = async ({ type, direction, order_no: number }) => {
    if (type !== 'refund' || direction !== 'money_out' || !state.campaigns.length || !number || number === doubtedOrder) return '';
    const answer = await requestJson(buildUrl('marketing_order_known', { order_no: number })).catch(() => null); // this question never stops the saving
    if (answer?.data?.known !== false) return '';
    doubtedOrder = number;
    return `No website, WhatsApp or marketplace order has the number ${number}. Correct it, or save again to keep it.`;
  };

  let entrySubmissionPending = false;
  const submitForm = async (event) => {
    event.preventDefault();
    if (entrySubmissionPending) return;
    const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
    const payload = payloadFromForm(submitter);
    const validation = validatePayload(payload);
    setFormError(validation);
    if (validation || !payload) return;
    const receiptFiles = Array.from(refs.receiptFile?.files || []);
    if (receiptFiles.length > 5) {
      setFormError('Choose no more than 5 proof-of-payment files.');
      return;
    }
    if (receiptFiles.some((file) => file.size > 10 * 1024 * 1024)) {
      setFormError('Each proof-of-payment file must be 10 MB or smaller.');
      return;
    }
    const openPickers = state.mode === 'pay_bill'
      ? [...billPickers.values()].filter((entry) => entry.touched).map((entry) => entry.picker)
      : (refs.campaignField && !refs.campaignField.hidden && entryPicker ? [entryPicker] : []);
    const incomplete = openPickers.find((picker) => picker.problem());
    if (incomplete) {
      incomplete.showError(incomplete.problem());
      incomplete.focus();
      return;
    }
    entrySubmissionPending = true;
    if (submitter instanceof HTMLButtonElement) submitter.disabled = true;
    if (refs.formStatus) refs.formStatus.textContent = 'Saving...';
    try {
      const doubt = await doubtOrder(payload);
      if (doubt) {
        if (refs.formStatus) refs.formStatus.textContent = 'Needs attention';
        setFormError(doubt);
        orderField.querySelector('input').focus();
        return;
      }
      try {
        if (state.mode === 'pay_bill') {
          for (const [billId, entry] of billPickers) {
            if (!entry.touched) continue;
            await saveCampaigns('bill', billId, entry.picker.payload()).catch((error) => {
              error.picker = entry.picker;
              throw error;
            });
            entry.touched = false;
          }
        }
        if (receiptFiles.length) {
          const multipartBody = new FormData();
          Object.entries(payload).forEach(([key, value]) => multipartBody.append(
            key,
            value && typeof value === 'object' ? JSON.stringify(value) : String(value ?? '')
          ));
          multipartBody.set('receipt_status', 'attached');
          receiptFiles.forEach((receiptFile) => multipartBody.append('receipt_files[]', receiptFile, receiptFile.name));
          await requestJson(endpoint, { method: 'POST', body: multipartBody });
        } else {
          await requestJson(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
        }
      } catch (error) {
        const message = error?.message || 'Unable to save Accounting entry.';
        if (refs.formStatus) refs.formStatus.textContent = 'Needs attention';
        const picker = error?.picker || (/^campaign/.test(error?.field || '') ? entryPicker : null);
        if (picker?.element.isConnected && !picker.element.closest('[hidden]')) {
          picker.showError(message);
          picker.focus();
          return;
        }
        setFormError(message);
        if (/^campaign/.test(error?.field || '')) loadCampaigns(); // the list arrived after this page was opened
        return;
      }
      if (refs.formStatus) refs.formStatus.textContent = 'Saved';
      showToast('Saved');
      if (submitter?.hasAttribute('data-accounting-save-add')) {
        if (refs.amountInput) refs.amountInput.value = '';
        if (refs.receiptFile) {
          refs.receiptFile.value = '';
          clearSelectedReceiptPreviews(refs.receiptFile, refs.receiptSelection);
        }
        root.querySelectorAll('[name="receipt_url"], [name="reference_no"], [name="order_no"], [name="notes"]').forEach((input) => {
          input.value = '';
        });
      } else {
        resetForm();
      }
      try {
        await loadAccounting(true);
      } catch (error) {
        if (refs.formStatus) refs.formStatus.textContent = 'Saved · refresh needed';
        showToast('Entry saved. Reload the page to refresh Accounting totals.', true);
      }
    } finally {
      entrySubmissionPending = false;
      if (submitter instanceof HTMLButtonElement) submitter.disabled = false;
    }
  };

  if (refs.monthInput) {
    renderMonthOptions();
    refs.monthInput.addEventListener('change', async () => {
      state.month = validMonthKey(refs.monthInput?.value) ? refs.monthInput.value : getMonthKey();
      state.ledgerPage = 1;
      await loadSafely(false);
    });
  }
  refs.ledgerImpact?.addEventListener('change', () => {
    state.ledgerImpact = refs.ledgerImpact?.value || 'all';
    state.ledgerPage = 1;
    renderLedger();
  });
  refs.ledgerSearch?.addEventListener('input', () => {
    state.ledgerSearch = refs.ledgerSearch?.value || '';
    state.ledgerPage = 1;
    renderLedger();
  });
  refs.ledgerPager?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-accounting-ledger-page]') : null;
    if (!(button instanceof HTMLButtonElement) || button.disabled) return;
    state.ledgerPage += Number(button.dataset.accountingLedgerPage || 0);
    renderLedger();
  });
  refs.ledgerSortHeads.forEach((head) => {
    head.querySelector('button')?.addEventListener('click', () => {
      const key = head.dataset.accountingLedgerSort || 'date';
      const numeric = key === 'date' || key === 'amount';
      state.ledgerSort = state.ledgerSort.key === key
        ? { key, dir: -state.ledgerSort.dir }
        : { key, dir: numeric ? -1 : 1 };
      state.ledgerSortChosen = true;
      state.ledgerPage = 1;
      renderLedger();
    });
  });
  refs.ledgerAll?.addEventListener('click', () => {
    state.ledgerExpanded = !state.ledgerExpanded;
    state.ledgerPage = 1;
    renderLedger();
    if (!state.ledgerExpanded) refs.ledgerSection?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  refs.reviewOpen?.addEventListener('click', () => {
    if (!refs.reviewPanel) return;
    refs.reviewPanel.hidden = false;
    refs.reviewPanel.open = true;
    refs.reviewPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  refs.reviewPanel?.addEventListener('toggle', () => {
    if (!refs.reviewPanel.open) {
      refs.reviewPanel.hidden = true;
      refs.reviewOpen?.focus({ preventScroll: true });
    }
  });
  refs.receiptPick?.addEventListener('click', () => {
    if (refs.receiptFile && !refs.receiptFile.disabled) refs.receiptFile.click();
  });
  refs.ledgerClear?.addEventListener('click', async () => {
    const monthChanged = state.month !== getMonthKey();
    state.ledgerImpact = 'all';
    state.ledgerSearch = '';
    state.ledgerPage = 1;
    if (refs.ledgerImpact) refs.ledgerImpact.value = 'all';
    if (refs.ledgerSearch) refs.ledgerSearch.value = '';
    if (monthChanged) {
      state.month = getMonthKey();
      await loadSafely(false);
    } else {
      renderLedger();
    }
  });

  refs.rangeButtons.forEach((button) => {
    button.addEventListener('click', async () => {
      state.range = button.dataset.accountingRange || 'this_month';
      refs.rangeButtons.forEach((item) => item.classList.toggle('is-active', item === button));
      await loadSafely(false);
    });
  });

  [refs.dateFrom, refs.dateTo].forEach((input) => {
    input?.addEventListener('change', async () => {
      if (state.range === 'custom') await loadSafely(false);
    });
  });

  refs.modeButtons.forEach((button) => {
    button.addEventListener('click', () => setMode(button.dataset.accountingQuickMode || 'expense_paid'));
  });
  refs.modeSelect?.addEventListener('change', () => setMode(refs.modeSelect?.value || 'expense_paid'));
  refs.openModeButtons.forEach((button) => {
    button.addEventListener('click', () => {
      setMode(button.dataset.accountingOpenMode || 'expense_paid');
      refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });
  refs.amountInput?.addEventListener('input', () => {
    refs.amountInput.value = amountDigits(refs.amountInput.value);
    syncEntryCampaign();
  });
  refs.brandSelect?.addEventListener('change', syncEntryCampaign);
  refs.transferFeeInput?.addEventListener('input', () => {
    refs.transferFeeInput.value = normalizeAmountInput(refs.transferFeeInput.value);
  });
  refs.receiptFile?.addEventListener('change', () => {
    mergeReceiptFileSelection(refs.receiptFile);
    if (!validateReceiptFiles(refs.receiptFile, 5)) {
      clearSelectedReceiptPreviews(refs.receiptFile, refs.receiptSelection);
      return;
    }
    renderReceiptSelection(refs.receiptFile, refs.receiptSelection);
    if (refs.receiptFile?.files?.length && refs.receiptStatus) {
      refs.receiptStatus.value = 'attached';
    }
  });
  refs.billTrigger?.addEventListener('click', () => {
    const opening = Boolean(refs.billMenu?.hidden);
    if (refs.billMenu) refs.billMenu.hidden = !opening;
    refs.billTrigger?.setAttribute('aria-expanded', opening ? 'true' : 'false');
  });
  refs.billResults?.addEventListener('change', (event) => {
    const checkbox = event.target;
    if (!(checkbox instanceof HTMLInputElement) || !checkbox.matches('[data-accounting-bill-option]')) return;
    const bill = openBills().find((item) => String(item.id) === String(checkbox.dataset.accountingBillOption || ''));
    if (!bill) return;
    const id = String(bill.id);
    if (checkbox.checked) {
      const selected = selectedBillRows();
      if (selected.length && String(selected[0].vendor_id || '') !== String(bill.vendor_id || '')) {
        checkbox.checked = false;
        showToast('A combined transfer can only contain bills from one vendor.', true);
        return;
      }
      state.billAllocations[id] = Number(bill.outstanding_amount || 0);
    } else {
      delete state.billAllocations[id];
    }
    renderBillPicker();
  });
  refs.billResults?.addEventListener('input', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-accounting-bill-allocation]')) return;
    const id = String(input.dataset.accountingBillAllocation || '');
    input.value = normalizeAmountInput(input.value);
    state.billAllocations[id] = Number(amountInputToRaw(input.value) || 0);
    syncBillPaymentTotal();
  });
  root.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (target instanceof HTMLInputElement && target.type === 'file' && target.multiple) {
      receiptFilesBeforeBrowse.set(target, Array.from(target.files || []));
    }
    const receiptRemove = target?.closest('[data-accounting-receipt-remove]');
    if (receiptRemove instanceof HTMLButtonElement) {
      const container = receiptRemove.closest('[data-accounting-receipt-selection]');
      const form = receiptRemove.closest('form');
      const input = form?.querySelector('input[type="file"]');
      removeSelectedReceipt(input, Number(receiptRemove.dataset.accountingReceiptRemove), container);
      return;
    }
    const removeButton = target?.closest('[data-accounting-remove-kind]');
    if (removeButton instanceof HTMLElement) {
      openRemoval(removeButton.dataset.accountingRemoveKind || 'transaction', removeButton.dataset.accountingRemoveId || '');
      return;
    }
    const trigger = target?.closest('[data-accounting-category-trigger]');
    if (trigger instanceof HTMLButtonElement) {
      const combobox = trigger.closest('[data-accounting-category-combobox]');
      const isOpen = trigger.getAttribute('aria-expanded') === 'true';
      if (isOpen) {
        closeCategoryCombobox(combobox);
      } else {
        openCategoryCombobox(combobox);
      }
      return;
    }
    const optionButton = target?.closest('[data-accounting-category-option]');
    if (optionButton instanceof HTMLButtonElement) {
      const combobox = optionButton.closest('[data-accounting-category-combobox]');
      const valueInput = combobox?.querySelector('[data-accounting-category-value]');
      const comboboxTrigger = combobox?.querySelector('[data-accounting-category-trigger]');
      if (valueInput instanceof HTMLInputElement) {
        valueInput.value = optionButton.dataset.accountingCategoryOption || '';
        valueInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
      renderCategoryCombobox(combobox);
      closeCategoryCombobox(combobox);
      if (comboboxTrigger instanceof HTMLButtonElement) comboboxTrigger.focus();
    }
  });
  root.addEventListener('input', (event) => {
    const searchInput = event.target;
    if (!(searchInput instanceof HTMLInputElement) || !searchInput.matches('[data-accounting-category-search]')) return;
    renderCategoryCombobox(searchInput.closest('[data-accounting-category-combobox]'));
  });
  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target?.closest('[data-accounting-category-combobox]')) closeCategoryComboboxes();
    if (!target?.closest('[data-accounting-bill-picker]')) closeBillPicker();
  });
  refs.form?.addEventListener('submit', submitForm);
  refs.form?.addEventListener('reset', () => {
    if (resettingForm) return;
    window.setTimeout(resetForm, 0);
  });
  refs.alerts?.addEventListener('click', (event) => {
    const billTarget = event.target instanceof Element ? event.target.closest('[data-accounting-alert-bills]') : null;
    if (billTarget instanceof HTMLElement) {
      openBillsBreakdown(billTarget.dataset.accountingAlertBills || 'due');
      return;
    }
    const target = event.target instanceof Element ? event.target.closest('[data-accounting-alert-target]') : null;
    if (target instanceof HTMLElement) document.getElementById(target.dataset.accountingAlertTarget || '')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  refs.billsBody?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const payButton = target.closest('[data-accounting-pay-bill]');
    if (payButton instanceof HTMLElement) {
      setMode('pay_bill');
      selectBillForPayment(payButton.dataset.accountingPayBill || '');
      refs.form?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    const viewButton = target.closest('[data-accounting-view-bill]');
    if (viewButton instanceof HTMLElement) {
      openDrawer('bill', viewButton.dataset.accountingViewBill || '');
      return;
    }
  });

  refs.transactionsBody?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const viewButton = target.closest('[data-accounting-view-transaction]');
    if (viewButton instanceof HTMLElement) {
      openDrawer('transaction', viewButton.dataset.accountingViewTransaction || '');
      return;
    }
  });

  refs.ledgerBody?.addEventListener('click', (event) => {
    const directOrderReceipt = event.target instanceof Element ? event.target.closest('[data-accounting-direct-order-receipt-add]') : null;
    if (directOrderReceipt instanceof HTMLButtonElement) {
      chooseDirectOrderReceipts(directOrderReceipt);
      return;
    }
    const receipt = event.target instanceof Element ? event.target.closest('[data-accounting-receipt-open]') : null;
    if (receipt instanceof HTMLElement) {
      openReceiptFromButton(receipt);
      return;
    }
    const campaign = event.target instanceof Element ? event.target.closest('[data-accounting-campaign-open]') : null;
    if (campaign instanceof HTMLElement) {
      const [entryKind, entryId] = String(campaign.dataset.accountingCampaignOpen || '').split(':');
      openDrawer(entryKind, entryId, { campaign: true });
      return;
    }
    let target = event.target instanceof Element ? event.target.closest('[data-accounting-ledger-open]') : null;
    if (!(target instanceof HTMLElement) && event.target instanceof Element && !event.target.closest('button, a, input, select, label')) {
      target = event.target.closest('tr')?.querySelector('[data-accounting-ledger-open]') || null;
    }
    if (!(target instanceof HTMLElement)) return;
    const [kind, id] = String(target.dataset.accountingLedgerOpen || '').split(':');
    if (kind && id) openDrawer(kind, id);
  });

  refs.reviewBody?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const fixButton = target.closest('[data-accounting-fix-review]');
    if (fixButton instanceof HTMLElement) {
      const kind = fixButton.dataset.accountingEntityType === 'bill' ? 'bill' : 'transaction';
      const id = fixButton.dataset.accountingEntityId || '';
      await focusLedgerEntry(kind, id);
      return;
    }
    const button = target.closest('[data-accounting-resolve-review]');
    if (!(button instanceof HTMLElement)) return;
    await requestJson(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'mark_review_resolved', review_id: button.dataset.accountingResolveReview })
    }).then(() => showToast('Review marked')).catch((error) => setFormError(error.message));
    await loadSafely(true);
  });

  refs.insightTabs.forEach((button) => {
    button.addEventListener('click', () => {
      state.insightTab = button.dataset.accountingInsightTab || 'category';
      renderInsights(state.summary);
    });
  });
  refs.cashHistoryOpenButtons.forEach((button) => {
    button.addEventListener('click', () => openCashHistory(button.dataset.accountingCashHistoryOpen || 'all'));
  });
  refs.cashHistoryCloseButtons.forEach((button) => button.addEventListener('click', closeCashHistory));
  refs.cashHistoryBalanceClass?.addEventListener('change', () => {
    if (refs.cashHistoryAccount) refs.cashHistoryAccount.value = 'all';
    renderCashHistory();
  });
  refs.cashHistoryAccount?.addEventListener('change', renderCashHistory);
  refs.cashHistoryDirection?.addEventListener('change', renderCashHistory);
  refs.marketplaceOpen?.addEventListener('click', openMarketplaceBreakdown);
  refs.liquidityAssetsBar?.addEventListener('pointerover', (event) => {
    const segment = event.target instanceof Element ? event.target.closest('[data-accounting-liquidity-segment]') : null;
    if (segment instanceof HTMLElement) positionLiquidityTooltip(segment);
  });
  refs.liquidityAssetsBar?.addEventListener('pointerout', (event) => {
    const segment = event.target instanceof Element ? event.target.closest('[data-accounting-liquidity-segment]') : null;
    if (segment instanceof HTMLElement && !segment.contains(event.relatedTarget)) hideLiquidityTooltip();
  });
  refs.liquidityAssetsBar?.addEventListener('focusin', (event) => {
    const segment = event.target instanceof Element ? event.target.closest('[data-accounting-liquidity-segment]') : null;
    if (segment instanceof HTMLElement) positionLiquidityTooltip(segment);
  });
  refs.liquidityAssetsBar?.addEventListener('focusout', (event) => {
    const segment = event.target instanceof Element ? event.target.closest('[data-accounting-liquidity-segment]') : null;
    if (segment instanceof HTMLElement && !segment.contains(event.relatedTarget)) hideLiquidityTooltip();
  });
  window.addEventListener('resize', repositionActiveLiquidityTooltip);
  window.addEventListener('scroll', repositionActiveLiquidityTooltip, true);
  refs.liquidityAssetsBar?.addEventListener('click', (event) => {
    const segment = event.target instanceof Element ? event.target.closest('[data-accounting-liquidity-segment]') : null;
    if (!(segment instanceof HTMLElement)) return;
    hideLiquidityTooltip();
    const kind = segment.dataset.accountingLiquiditySegment || '';
    if (kind === 'bank' || kind === 'cash') {
      openCashHistory(kind);
      return;
    }
    if (kind === 'partner') {
      openPartnerBillsBreakdown('due');
      return;
    }
    if (kind === 'outflow') {
      openBillsBreakdown('scheduled');
      return;
    }
    openMarketplaceBreakdown();
  });
  refs.partnerBillsOpenButtons.forEach((button) => {
    button.addEventListener('click', () => openPartnerBillsBreakdown(button.dataset.accountingPartnerBillsOpen || 'due'));
  });
  refs.billsOpenButtons.forEach((button) => {
    button.addEventListener('click', () => openBillsBreakdown(button.dataset.accountingBillsOpen || 'due'));
  });
  refs.breakdownCloseButtons.forEach((button) => button.addEventListener('click', closeBreakdown));
  refs.breakdownBody?.addEventListener('click', (event) => {
    const partnerReceivable = event.target instanceof Element ? event.target.closest('[data-accounting-receivable-partner]') : null;
    if (partnerReceivable instanceof HTMLElement) {
      openPartnerBillsBreakdown(partnerReceivable.dataset.accountingReceivablePartner || 'due');
      return;
    }
    const partnerBill = event.target instanceof Element ? event.target.closest('[data-accounting-partner-bill]') : null;
    if (partnerBill instanceof HTMLElement) {
      openPartnerBillDetail(partnerBill.dataset.accountingPartnerBill || '');
      return;
    }
    const partnerBillsBack = event.target instanceof Element ? event.target.closest('[data-accounting-partner-bills-back]') : null;
    if (partnerBillsBack instanceof HTMLElement) {
      renderPartnerBillsList();
      return;
    }
    const target = event.target instanceof Element ? event.target.closest('[data-accounting-breakdown-bill]') : null;
    if (!(target instanceof HTMLElement)) return;
    closeBreakdown();
    openDrawer('bill', target.dataset.accountingBreakdownBill || '');
  });
  refs.reconcileOpenButtons.forEach((button) => {
    button.addEventListener('click', () => openReconcile(button.dataset.accountingReconcileOpen || 'cash'));
  });
  refs.reconcileCloseButtons.forEach((button) => button.addEventListener('click', closeReconcile));
  refs.reconcileAmount?.addEventListener('input', () => {
    refs.reconcileAmount.value = normalizeAmountInput(refs.reconcileAmount.value);
  });
  refs.reconcileForm?.addEventListener('submit', submitReconciliation);
  refs.exportButton?.addEventListener('click', () => {
    window.location.href = buildUrl('export_csv', { ...rangeOptions(), include_voided: '0' });
  });
  refs.cashRecordsExportButton?.addEventListener('click', () => {
    window.location.href = buildUrl('export_cash_records_csv', { ...rangeOptions() });
  });
  const downloadPembukuan = async (button) => {
    if (button.disabled) return;
    button.disabled = true;
    const originalLabel = button.textContent;
    button.textContent = 'Preparing…';
    try {
      const format = button.dataset.accountingPembukuanExport || 'xlsx';
      const response = await fetch(buildUrl('export_pembukuan', { ...rangeOptions(), format }), {
        credentials: 'same-origin'
      });
      if (!response.ok) {
        const payload = await response.json().catch(() => ({}));
        const detail = Array.isArray(payload.errors) ? payload.errors[0] : null;
        const message = [payload.error, detail?.record, detail?.expected_correction].filter(Boolean).join(' — ');
        throw new Error(message || 'Unable to generate Pembukuan.');
      }
      const blob = await response.blob();
      const disposition = response.headers.get('Content-Disposition') || '';
      const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] || `pembukuan.${format}`;
      const objectUrl = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = objectUrl;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(objectUrl);
      button.closest('details')?.removeAttribute('open');
      showToast('Pembukuan downloaded.');
    } catch (error) {
      showToast(error instanceof Error ? error.message : 'Unable to generate Pembukuan.', true);
    } finally {
      button.disabled = false;
      button.textContent = originalLabel;
    }
  };
  refs.pembukuanExportButtons.forEach((button) => {
    button.addEventListener('click', () => downloadPembukuan(button));
  });
  refs.settingsButton?.addEventListener('click', openAccountSettings);
  refs.accountSettingsCloseButtons.forEach((button) => button.addEventListener('click', closeAccountSettings));
  refs.settingsTabs.forEach((button) => button.addEventListener('click', () => activateSettingsTab(button.dataset.accountingSettingsTab || 'accounts')));
  refs.preferenceForms.forEach((form) => form.addEventListener('submit', submitPreferences));
  refs.optionSettings?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const remove = target?.closest('[data-accounting-option-remove]');
    if (remove) {
      remove.closest('[data-accounting-option-row]')?.remove();
      return;
    }
    const add = target?.closest('[data-accounting-option-add]');
    if (!add) return;
    const rows = add.closest('.admin-accounting-option-rows');
    const row = document.createElement('div');
    row.className = 'admin-accounting-option-row';
    row.dataset.accountingOptionRow = '';
    row.innerHTML = '<label><span>Label</span><input type="text" data-accounting-option-label maxlength="120" required></label><label><span>Stored value</span><input type="text" data-accounting-option-value maxlength="80" placeholder="Unique value" required></label><label class="admin-accounting-option-active"><input type="checkbox" data-accounting-option-active checked><span>Shown</span></label><button type="button" data-accounting-option-remove aria-label="Remove choice" title="Remove choice">×</button>';
    rows?.insertBefore(row, add);
    row.querySelector('input')?.focus();
  });
  refs.categorySettings?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const flowButton = target?.closest('[data-accounting-category-flow]');
    if (flowButton instanceof HTMLElement) {
      state.categorySettingsFlow = flowButton.dataset.accountingCategoryFlow === 'income' ? 'income' : 'expense';
      state.categorySettingsParentId = '';
      state.categorySettingsCategoryId = '';
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
      return;
    }
    if (target?.closest('[data-accounting-category-new-group]')) {
      state.categorySettingsParentId = '';
      state.categorySettingsCategoryId = '';
      state.categorySettingsMode = 'new-group';
      renderCategorySettings();
      refs.categorySettings.querySelector('input[name="name"]')?.focus();
      return;
    }
    if (target?.closest('[data-accounting-category-edit-group]')) {
      state.categorySettingsCategoryId = '';
      state.categorySettingsMode = 'edit-group';
      renderCategorySettings();
      return;
    }
    if (target?.closest('[data-accounting-category-new-leaf]')) {
      state.categorySettingsCategoryId = '';
      state.categorySettingsMode = 'new-category';
      renderCategorySettings();
      refs.categorySettings.querySelector('input[name="name"]')?.focus();
      return;
    }
    if (target?.closest('[data-accounting-category-cancel]')) {
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
    }
  });
  refs.categorySettings?.addEventListener('change', (event) => {
    const select = event.target;
    if (select instanceof HTMLInputElement && select.name === 'scope') {
      const moveForm = select.closest('[data-accounting-category-move-form]');
      moveForm?.querySelectorAll('.admin-accounting-move-dates input').forEach((input) => {
        input.disabled = select.value === 'all';
        input.required = select.value !== 'all';
      });
      return;
    }
    if (!(select instanceof HTMLSelectElement)) return;
    if (select.matches('[data-accounting-category-group]')) {
      state.categorySettingsParentId = select.value;
      state.categorySettingsCategoryId = '';
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
    } else if (select.matches('[data-accounting-category-leaf]')) {
      state.categorySettingsCategoryId = select.value;
      state.categorySettingsMode = 'browse';
      renderCategorySettings();
    }
  });
  refs.categorySettings?.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    event.preventDefault();
    if (form.matches('[data-accounting-category-settings-form]')) submitCategorySettings(form);
    if (form.matches('[data-accounting-category-move-form]')) submitCategoryMove(form);
  });
  refs.accountNew?.addEventListener('click', () => fillAccountForm());
  refs.accountList?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-accounting-account-edit]') : null;
    if (!(target instanceof HTMLElement)) return;
    const account = state.accounts.find((item) => Number(item.id) === Number(target.dataset.accountingAccountEdit));
    if (account) fillAccountForm(account);
  });
  refs.accountForm?.addEventListener('submit', submitAccount);
  refs.accountForm?.elements.receives_automatic?.addEventListener('change', () => {
    if (refs.accountForm.elements.receives_automatic.checked) {
      refs.accountForm.elements.can_receive.checked = true;
    }
  });
  refs.drawerCloseButtons.forEach((button) => {
    button.addEventListener('click', () => {
      if (refs.drawer) refs.drawer.hidden = true;
    });
  });
  refs.removalCloseButtons.forEach((button) => button.addEventListener('click', closeRemoval));
  refs.removalForm?.addEventListener('submit', submitRemoval);
  refs.receiptCloseButtons.forEach((button) => button.addEventListener('click', closeReceipt));
  refs.receiptPrevious?.addEventListener('click', () => {
    const nextIndex = Math.max(0, receiptGalleryIndex - 1);
    const receipt = receiptGalleryItems[nextIndex];
    if (receipt) openReceipt(receipt.url, receipt.name, receiptGalleryItems, nextIndex, receiptGalleryTransactionId);
  });
  refs.receiptNext?.addEventListener('click', () => {
    const nextIndex = Math.min(receiptGalleryItems.length - 1, receiptGalleryIndex + 1);
    const receipt = receiptGalleryItems[nextIndex];
    if (receipt) openReceipt(receipt.url, receipt.name, receiptGalleryItems, nextIndex, receiptGalleryTransactionId);
  });
  refs.receiptList?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-accounting-receipt-gallery-index]') : null;
    if (!(button instanceof HTMLElement)) return;
    const nextIndex = Number(button.dataset.accountingReceiptGalleryIndex || 0);
    const receipt = receiptGalleryItems[nextIndex];
    if (receipt) openReceipt(receipt.url, receipt.name, receiptGalleryItems, nextIndex, receiptGalleryTransactionId);
  });
  refs.receiptAdd?.addEventListener('click', async () => {
    const transactionId = receiptGalleryTransactionId;
    closeReceipt();
    if (transactionId > 0) await openDrawer('transaction', String(transactionId));
  });
  refs.receiptManagementCloseButtons.forEach((button) => button.addEventListener('click', closeReceiptManagement));
  refs.receiptManagementForm?.addEventListener('submit', submitReceiptManagement);
  refs.receiptManagementReplacementFile?.addEventListener('change', () => {
    const selection = refs.receiptManagementForm?.querySelector('[data-accounting-receipt-selection]');
    if (!validateReceiptFiles(refs.receiptManagementReplacementFile, 1)) {
      clearSelectedReceiptPreviews(refs.receiptManagementReplacementFile, selection);
      return;
    }
    renderReceiptSelection(refs.receiptManagementReplacementFile, selection);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      const openCombobox = root.querySelector('[data-accounting-category-trigger][aria-expanded="true"]')?.closest('[data-accounting-category-combobox]');
      const categoryTrigger = openCombobox?.querySelector('[data-accounting-category-trigger]');
      closeCategoryComboboxes();
      closeBillPicker();
      if (categoryTrigger instanceof HTMLButtonElement) categoryTrigger.focus();
      closeCashHistory();
      closeBreakdown();
      closeReconcile();
      closeAccountSettings();
      closeRemoval();
      closeReceipt();
      closeReceiptManagement();
    }
  });
  window.addEventListener('partner-billing:confirmed', () => {
    loadSafely(true);
  });
  refs.drawerBody?.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-accounting-edit-receipt-file]')) return;
    mergeReceiptFileSelection(input);
    const form = input.closest('[data-accounting-edit-form]');
    const receiptStatus = form?.querySelector('[name="receipt_status"]');
    const selection = form?.querySelector('[data-accounting-receipt-selection]');
    const capacity = Math.max(0, Number(input.dataset.accountingReceiptCapacity || 5));
    if (!validateReceiptFiles(input, capacity)) {
      clearSelectedReceiptPreviews(input, selection);
      return;
    }
    renderReceiptSelection(input, selection);
    if (input.files?.length && receiptStatus instanceof HTMLSelectElement) receiptStatus.value = 'attached';
  });
  refs.drawerBody?.addEventListener('click', (event) => {
    const manage = event.target instanceof Element ? event.target.closest('[data-accounting-receipt-manage]') : null;
    if (manage instanceof HTMLElement) {
      openReceiptManagement(manage);
      return;
    }
    const receipt = event.target instanceof Element ? event.target.closest('[data-accounting-receipt-open]') : null;
    if (receipt instanceof HTMLElement) {
      openReceiptFromButton(receipt);
    }
  });
  refs.drawerBody?.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-accounting-edit-form]')) return;
    event.preventDefault();
    const data = new FormData(form);
    const kind = form.dataset.kind === 'bill' ? 'bill' : 'transaction';
    const original = (kind === 'bill' ? state.bills : state.transactions).find((row) => Number(row.id) === Number(form.dataset.id));
    if (!original) return;
    const receiptInput = form.querySelector('[data-accounting-edit-receipt-file]');
    const receiptFiles = kind === 'transaction' && receiptInput instanceof HTMLInputElement
      ? Array.from(receiptInput.files || [])
      : [];
    data.delete('receipt_files[]');
    const campaigns = drawerCampaignPayload();
    if (!campaigns) return;
    const payload = Object.fromEntries(data.entries());
    payload.action = kind === 'bill' ? 'update_bill' : 'update_transaction';
    payload[`${kind}_id`] = form.dataset.id || '';
    if (kind === 'transaction') {
      payload.amount = amountInputToRaw(payload.amount);
      payload.type = original.type;
      payload.direction = original.direction;
      payload.to_account_id = original.to_account_id || '';
      payload.counterparty_id = original.counterparty_id || '';
    } else if (payload.total_amount) {
      payload.total_amount = amountInputToRaw(payload.total_amount);
      payload.vendor_id = original.vendor_id || '';
    }
    Object.assign(payload, campaigns);
    const errorNode = form.querySelector('[data-accounting-edit-error]');
    const doubt = kind === 'transaction' && payload.order_no !== (original.order_no || '') ? await doubtOrder(payload) : '';
    if (doubt && errorNode) {
      errorNode.hidden = false;
      errorNode.textContent = doubt;
      form.querySelector('[name="order_no"]').focus();
      return;
    }
    try {
      if (receiptFiles.length) {
        const multipartBody = new FormData();
        Object.entries(payload).forEach(([key, value]) => multipartBody.append(key, value && typeof value === 'object' ? JSON.stringify(value) : String(value ?? '')));
        multipartBody.set('receipt_status', 'attached');
        receiptFiles.forEach((receiptFile) => multipartBody.append('receipt_files[]', receiptFile, receiptFile.name));
        await requestJson(endpoint, { method: 'POST', body: multipartBody });
      } else {
        await requestJson(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
      }
      showToast('Correction saved and audit history updated.');
      refs.drawer.hidden = true;
      await loadSafely(true);
    } catch (error) {
      if (/^campaign/.test(error?.field || '') && drawerCampaign?.bucket) {
        showDrawerCampaignError(error.message);
        return;
      }
      if (errorNode) {
        errorNode.hidden = false;
        errorNode.textContent = error?.message || 'Unable to save correction.';
      }
    }
  });
  refs.drawerBody?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!drawerCampaign || !target) return;
    if (target.closest('[data-accounting-campaign-edit]')) {
      drawerCampaign.editing = true;
      drawDrawerCampaign();
      drawerCampaign.picker.focus();
    } else if (target.closest('[data-accounting-campaign-cancel]')) {
      mountDrawerCampaign(drawerCampaign.kind, drawerCampaign.item);
      refs.drawerBody.querySelector('[data-accounting-campaign-edit]')?.focus();
    } else {
      const save = target.closest('[data-accounting-campaign-save]');
      if (save instanceof HTMLButtonElement) saveDrawerCampaign(save);
    }
  });
  refs.drawerBody?.addEventListener('input', (event) => {
    const input = event.target;
    if (!drawerCampaign || !(input instanceof HTMLInputElement) || !['amount', 'total_amount'].includes(input.name)) return;
    drawerCampaign.picker.setAmount(amountInputToRaw(input.value));
    if (!drawerCampaign.editing) drawDrawerCampaign();
  });

  resetForm();
  // "Use in a new entry" from the Category guide: ?entry_category=<id> opens Daily entry with that
  // category chosen and the direction that matches it (money in, money out or a transfer).
  const applyEntryCategory = (params) => {
    const requestedId = params.get('entry_category') || '';
    if (!requestedId) return;
    const cleanUrl = new URL(window.location.href);
    cleanUrl.searchParams.delete('entry_category');
    window.history.replaceState(window.history.state, '', cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
    const category = billableCategories().find((item) => String(item.id) === requestedId);
    if (!category) {
      showToast('That category cannot be used for new entries. Choose another one.', true);
      return;
    }
    const isTransfer = String(internalTransferCategory()?.id || '') === String(category.id);
    setMode(isTransfer ? 'transfer' : (category.flow === 'income' ? 'manual_income' : 'expense_paid'));
    if (refs.categoryValue) refs.categoryValue.value = String(category.id);
    renderCategoryOptions();
    const entry = root.querySelector('#accounting-entry');
    entry?.scrollIntoView({ behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    refs.amountInput?.focus({ preventScroll: true });
    if (refs.formStatus) refs.formStatus.textContent = `${category.name || 'Category'} chosen`;
  };

  // "Open in Accounting" from Ads without a campaign: ?open=bill:12 opens that entry.
  const openRequestedEntry = (params) => {
    const [, kind, id] = String(params.get('open') || '').match(/^(transaction|bill):(\d+)$/) || [];
    if (!kind) return;
    const cleanUrl = new URL(window.location.href);
    cleanUrl.searchParams.delete('open');
    window.history.replaceState(window.history.state, '', cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
    openDrawer(kind, id);
  };

  loadSafely(false).then(() => {
    const params = new URLSearchParams(window.location.search);
    applyEntryCategory(params);
    openRequestedEntry(params);
    if (params.get('settings') !== 'categories') return;
    const requestedId = params.get('category_id') || '';
    const requestedCategory = state.categories.find((category) => String(category.id) === requestedId && category.parent_id !== null);
    if (requestedCategory) {
      state.categorySettingsFlow = requestedCategory.flow === 'income' ? 'income' : 'expense';
      state.categorySettingsParentId = String(requestedCategory.parent_id);
      state.categorySettingsCategoryId = String(requestedCategory.id);
    }
    openAccountSettings();
    activateSettingsTab('categories');
  });
}
