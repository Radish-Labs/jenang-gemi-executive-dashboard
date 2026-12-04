// One read of the ad credit alert per page every 10 s, shared by navigation.js, admin-chrome.js and
// admin.js (each page used to read it twice, and again on both focus and visibilitychange).
const sharedCreditAlertStatus = (read) => {
  const shared = window.__jgCreditAlertRead;
  if (shared && Date.now() - shared.at < 10000) return shared.promise;
  const promise = read();
  window.__jgCreditAlertRead = { at: Date.now(), promise };
  promise.catch(() => { if (window.__jgCreditAlertRead?.promise === promise) window.__jgCreditAlertRead = null; });
  return promise;
};
const JENANG_GEMI_SEARCH_INDEX = [
  {
    title: 'Jenang Gemi Homepage',
    section: 'Official Website',
    description: 'Main public homepage for Jenang Gemi.',
    url: 'https://jenanggemi.com/',
    keywords: ['home', 'homepage', 'official website', 'landing']
  },
  {
    title: 'Bubur YouTube Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Bubur campaign page for YouTube traffic.',
    url: 'https://jenanggemi.com/bubur-youtube.html',
    keywords: ['bubur', 'youtube', 'campaign', 'landing page']
  },
  {
    title: 'Bubur Facebook Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Bubur campaign page for Facebook traffic.',
    url: 'https://jenanggemi.com/bubur-facebook.html',
    keywords: ['bubur', 'facebook', 'campaign', 'landing page']
  },
  {
    title: 'Bubur Instagram Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Bubur campaign page for Instagram traffic.',
    url: 'https://jenanggemi.com/bubur-instagram.html',
    keywords: ['bubur', 'instagram', 'campaign', 'landing page']
  },
  {
    title: 'Bubur TikTok Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Bubur campaign page for TikTok traffic.',
    url: 'https://jenanggemi.com/bubur-tiktok.html',
    keywords: ['bubur', 'tiktok', 'campaign', 'landing page']
  },
  {
    title: 'Jamu YouTube Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Jamu campaign page for YouTube traffic.',
    url: 'https://jenanggemi.com/jamu-youtube.html',
    keywords: ['jamu', 'youtube', 'campaign', 'landing page']
  },
  {
    title: 'Jamu Facebook Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Jamu campaign page for Facebook traffic.',
    url: 'https://jenanggemi.com/jamu-facebook.html',
    keywords: ['jamu', 'facebook', 'campaign', 'landing page']
  },
  {
    title: 'Jamu Instagram Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Jamu campaign page for Instagram traffic.',
    url: 'https://jenanggemi.com/jamu-instagram.html',
    keywords: ['jamu', 'instagram', 'campaign', 'landing page']
  },
  {
    title: 'Jamu TikTok Campaign',
    section: 'Campaign Landing Page',
    description: 'Jenang Gemi Jamu campaign page for TikTok traffic.',
    url: 'https://jenanggemi.com/jamu-tiktok.html',
    keywords: ['jamu', 'tiktok', 'campaign', 'landing page']
  },
  {
    title: 'Executive Sales Overview',
    section: 'Admin',
    description: 'Marketplace sales homepage with yearly monthly revenue charts.',
    url: '../dashboard/?view=overview',
    view: 'overview',
    keywords: ['home', 'homepage', 'sales', 'marketplace', 'overview', 'executive']
  },
  {
    title: 'Orders by Province',
    section: 'Admin',
    description: 'C8 Indonesia heat map showing where marketplace orders come from.',
    url: '../dashboard/?view=overview',
    view: 'overview',
    keywords: ['c8', 'province', 'provinsi', 'location', 'heat map', 'indonesia map', 'orders by province']
  },
  {
    title: 'Orders',
    section: 'Admin',
    description: 'Marketplace order spreadsheet with seller revenue, FIFO COGS, customer, and address fields.',
    url: '../dashboard/?view=orders',
    view: 'orders',
    keywords: ['orders', 'marketplace', 'spreadsheet', 'revenue', 'cogs']
  },
  {
    title: 'Open Context',
    section: 'Admin',
    description: 'Edit historical context values used by the Executive Sales C1 chart.',
    url: '../dashboard/?view=context',
    view: 'context',
    keywords: ['context', 'historical', '2025', '2026', 'revenue', 'gross profit', 'orders', 'items']
  },
  {
    title: 'Hard Set',
    section: 'Admin',
    description: 'Big Set irreversible website-order cutover into Store Ops.',
    url: '../dashboard/?view=hard-set',
    view: 'hard-set',
    keywords: ['hard set', 'big set', 'cutover', 'store ops', 'website orders', 'activation']
  },
  {
    title: 'Back Dash',
    section: 'Admin',
    description: 'Marketplace sync status, revenue formulas, raw JSON mappings, API calls, and backfill controls.',
    url: '../back-dash/',
    keywords: ['back dash', 'backdash', 'marketplace', 'sync', 'revenue formula', 'raw json', 'backfill', 'api ingest']
  },
  {
    title: 'Campaigns Dashboard',
    section: 'Admin',
    description: 'Campaign landing-page analytics for Bubur and Jamu pages.',
    url: '../dashboard/?view=campaigns',
    view: 'home',
    keywords: ['admin', 'dashboard', 'analytics', 'executive', 'landing pages', 'campaign landing', 'campaigns']
  },
  {
    title: 'Official Website Dashboard',
    section: 'Admin',
    description: 'Website analytics view inside the executive dashboard.',
    url: '../dashboard/?view=website',
    view: 'website',
    keywords: ['website dashboard', 'site analytics', 'traffic']
  },
  {
    title: 'ZERO Blog Studio',
    section: 'Admin',
    description: 'Write, review, preview, and schedule ZERO health articles.',
    url: '../blog-builder/',
    keywords: ['zero', 'blog', 'article', 'editor', 'content', 'schedule', 'healthy eating', 'fitness', 'weight loss', 'diabetes remission']
  },
  {
    title: 'Dashboard Settings',
    section: 'Admin',
    description: 'Appearance, lock controls, and analytics device exclusions.',
    url: '../dashboard/?view=settings',
    view: 'settings',
    keywords: ['settings', 'theme', 'device exclusions', 'security', 'lock']
  },
  {
    title: 'Store Ops Fulfillment',
    section: 'Admin',
    description: 'Search employee orders, fulfilled orders, active claims, scan errors, and order timelines.',
    url: '../dashboard/?view=store-ops',
    view: 'store-ops',
    keywords: ['store ops', 'ops', 'employee orders', 'fulfilled orders', 'order id', 'scan errors', 'claims', 'fulfillment']
  },
  {
    title: 'Affiliate Program Dashboard',
    section: 'Admin',
    description: 'Affiliate performance control room.',
    url: '../affiliate-program/',
    keywords: ['affiliate', 'program', 'dashboard', 'performance']
  },
  {
    title: 'Affiliate Profiles',
    section: 'Admin',
    description: 'Directory and management area for affiliate profiles.',
    url: '../affiliate-profiles/',
    keywords: ['affiliate', 'profiles', 'directory', 'edit']
  },
  {
    title: 'Partner Program Dashboard',
    section: 'Admin',
    description: 'Partner program management dashboard.',
    url: '../partner-program/',
    keywords: ['partner', 'program', 'dashboard', 'dropshipper']
  },
  {
    title: 'Partner Profiles',
    section: 'Admin',
    description: 'Partner profile registry and editing entry point.',
    url: '../partner-profiles/',
    keywords: ['partner', 'profiles', 'registry', 'edit']
  },
  {
    title: 'SKU Database',
    section: 'Admin',
    description: 'SKU database, approvals, and source-of-truth records.',
    url: '../sku-db/',
    keywords: ['sku', 'database', 'branch', 'approval', 'inventory']
  },
  {
    title: 'Inventory Recap',
    section: 'Admin',
    description: 'Smart restock suggestions, production draft, and Accounting cash fit.',
    url: '../dashboard/?view=inventory-recap',
    view: 'inventory-recap',
    keywords: ['inventory', 'recap', 'restock', 'production order', 'cash available', 'stock risk', 'purchase']
  },
  {
    title: 'Accounting Workspace',
    section: 'Admin',
    description: 'Cash, bills, expenses, transfers, manual income, and finance controls.',
    url: '../profit-loss/',
    keywords: ['accounting', 'cash control', 'bills', 'expenses', 'transfer', 'manual income', 'finance']
  },
  {
    title: 'Profit & Loss',
    section: 'Admin',
    description: 'Revenue, product cost, operating expenses, ad cost, and net profit.',
    url: '../profit-and-loss/',
    keywords: ['profit', 'loss', 'p&l', 'revenue', 'cogs', 'net profit', 'ad cost']
  },
  {
    title: 'Partner Portal',
    section: 'Partner',
    description: 'Live partner-facing portal.',
    url: 'https://partner.jenanggemi.com',
    keywords: ['partner portal', 'portal', 'partner login']
  }
];

const themeStorageKey = 'jg-admin-theme';
const themeCookieMaxAge = 60 * 60 * 24 * 365 * 2;
const themeOptions = ['dark', 'light', 'system'];
const viewStorageKey = 'jg-dashboard-view';
const systemThemeQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;

const escapeHtml = (value) => String(value ?? '')
  .replaceAll('&', '&amp;')
  .replaceAll('<', '&lt;')
  .replaceAll('>', '&gt;')
  .replaceAll('"', '&quot;')
  .replaceAll("'", '&#039;');

const formatCurrency = (value) => new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0
}).format(Number(value || 0));

const normalizeSearchText = (value) => String(value || '').trim().toLowerCase();

const normalizeTheme = (theme) => {
  if (theme === 'minimal-white' || theme === 'classic-white' || theme === 'light') return 'light';
  if (theme === 'minimal-black' || theme === 'prism' || theme === 'dark') return 'dark';
  if (theme === 'system') return 'system';
  return 'dark';
};

const resolveTheme = (theme) => {
  const normalizedTheme = normalizeTheme(theme);
  if (normalizedTheme !== 'system') return normalizedTheme;
  return systemThemeQuery?.matches ? 'light' : 'dark';
};

const readThemeCookie = () => {
  const escapedKey = themeStorageKey.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = document.cookie.match(new RegExp(`(?:^|; )${escapedKey}=([^;]*)`));
  return match ? decodeURIComponent(match[1]) : '';
};

const writeThemeCookie = (theme) => {
  const secure = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie = `${themeStorageKey}=${encodeURIComponent(theme)}; Path=/; SameSite=Lax; Max-Age=${themeCookieMaxAge}${secure}`;
};

const readStoredTheme = () => {
  try {
    return normalizeTheme(window.localStorage.getItem(themeStorageKey) || readThemeCookie());
  } catch (_error) {
    return normalizeTheme(readThemeCookie());
  }
};

const writeStoredTheme = (theme) => {
  try {
    window.localStorage.setItem(themeStorageKey, theme);
  } catch (_error) {
    writeThemeCookie(theme);
    return;
  }
  writeThemeCookie(theme);
};

// The top-bar switch flips what is on screen (dark <-> light); "System" is chosen in Preferences.
const getNextTheme = () => (document.documentElement.dataset.adminTheme === 'light' ? 'dark' : 'light');

const applyTheme = (theme) => {
  const normalizedTheme = normalizeTheme(theme);
  document.documentElement.dataset.adminTheme = resolveTheme(normalizedTheme);
  document.documentElement.dataset.adminThemeMode = normalizedTheme;
  writeStoredTheme(normalizedTheme);
};

const requestJson = async (url, options = {}) => {
  const { timeoutMs = 20000, ...fetchOptions } = options;
  const controller = timeoutMs > 0 && !fetchOptions.signal && window.AbortController ? new AbortController() : null;
  const timeoutId = controller ? window.setTimeout(() => controller.abort(), timeoutMs) : null;
  try {
    const response = await fetch(url, {
      headers: { Accept: 'application/json', ...(options.headers || {}) },
      credentials: 'same-origin',
      cache: fetchOptions.cache || 'default',
      ...fetchOptions,
      ...(controller ? { signal: controller.signal } : {})
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
      const requestError = new Error(payload.error || `HTTP ${response.status}`);
      requestError.status = response.status;
      requestError.payload = payload;
      throw requestError;
    }
    return payload;
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') {
      throw new Error('Request timed out.');
    }
    throw error;
  } finally {
    if (timeoutId) window.clearTimeout(timeoutId);
  }
};

const installAdminDocumentPrefetching = () => {
  if (window.__jenangAdminDocumentPrefetchInstalled) return;
  if (window.HTMLScriptElement?.supports?.('speculationrules') && document.querySelector('script[type="speculationrules"]')) return;
  window.__jenangAdminDocumentPrefetchInstalled = true;
  const prefetchedAdminDocuments = new Set();

  const shouldPrefetchAdminDocuments = () => {
    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    return !connection?.saveData;
  };

  const normalizeAdminDocumentHref = (href) => {
    if (!href || href.startsWith('#')) return '';
    try {
      const url = new URL(href, window.location.href);
      url.hash = '';
      if (!['http:', 'https:'].includes(url.protocol)) return '';
      if (url.origin !== window.location.origin) return '';
      if (url.pathname.includes('/api/')) return '';
      if (/\.(?:csv|json|pdf|zip|png|jpe?g|webp|gif|svg|xml)$/i.test(url.pathname)) return '';
      if (url.pathname === window.location.pathname && url.search === window.location.search) return '';
      return url.toString();
    } catch (_error) {
      return '';
    }
  };

  const prefetchAdminDocument = (href, { fetchNow = false } = {}) => {
    if (!shouldPrefetchAdminDocuments()) return;
    const url = normalizeAdminDocumentHref(href);
    if (!url || prefetchedAdminDocuments.has(url)) return;
    prefetchedAdminDocuments.add(url);
    const link = document.createElement('link');
    link.rel = 'prefetch';
    link.as = 'document';
    link.href = url;
    document.head.appendChild(link);
    if (fetchNow && window.fetch) {
      fetch(url, {
        credentials: 'same-origin',
        cache: 'force-cache',
        headers: { Accept: 'text/html' }
      }).catch(() => {});
    }
  };

  const prefetchHoveredAdminLink = (event) => {
    const target = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!(target instanceof HTMLAnchorElement)) return;
    prefetchAdminDocument(target.getAttribute('href') || target.href, { fetchNow: true });
  };

  // Only a link the pointer rests on (or a finger touches) is fetched: no background warm-up of pages
  // that may never be opened. Browsers with speculation rules get this from ed4_speed_rules() instead.
  document.addEventListener('pointerenter', prefetchHoveredAdminLink, true);
  document.addEventListener('focusin', prefetchHoveredAdminLink, true);
  document.addEventListener('touchstart', prefetchHoveredAdminLink, { capture: true, passive: true });
};

// ---------- toasts (the Dialogs board) ----------
// One dark slip in both themes: a status ring, the title with an optional detail line, an optional action and a
// timer strip along the foot that fills until the toast leaves. They stack bottom right, three at most (newest
// last), and every timer pauses while the stack is hovered or holds focus. Each page's own showToast() calls
// window.edToast({ title, message, tone: 'success' | 'error' | 'info', duration, action: { label, onClick } }).
const ED_TOAST_ICONS = { success: 'M5 12.5 10 17l9-10', error: 'M12 7v6M12 17h.01', info: 'M12 11v6M12 7h.01' };
const ED_TOAST_TIME = { success: 4000, info: 4000, error: 6000 };
const ED_TOAST_LIMIT = 3;
const edToasts = new Set();
let edToastHost = null;

const edToastStack = () => {
  if (edToastHost?.isConnected) return edToastHost;
  edToastHost = document.createElement('div');
  edToastHost.className = 'ed-toasts';
  // In the top layer when the browser has popovers, so a toast stays above an open modal and can be hovered.
  if (typeof edToastHost.showPopover === 'function') edToastHost.popover = 'manual';
  const holdAll = (held) => {
    edToastHost.classList.toggle('is-paused', held);
    edToasts.forEach((item) => (held ? item.hold() : item.run()));
  };
  const inside = (node) => node instanceof Node && edToastHost.contains(node);
  edToastHost.addEventListener('pointerover', () => { if (!edToastHost.classList.contains('is-paused')) holdAll(true); });
  edToastHost.addEventListener('pointerout', (event) => { if (!inside(event.relatedTarget) && !edToastHost.contains(document.activeElement)) holdAll(false); });
  edToastHost.addEventListener('focusin', () => { if (!edToastHost.classList.contains('is-paused')) holdAll(true); });
  edToastHost.addEventListener('focusout', (event) => { if (!inside(event.relatedTarget) && !edToastHost.matches(':hover')) holdAll(false); });
  document.body.append(edToastHost);
  return edToastHost;
};

const edToast = (input = {}) => {
  const options = typeof input === 'string' ? { title: input } : (input || {});
  const tone = Object.hasOwn(ED_TOAST_ICONS, options.tone) ? options.tone : 'success';
  const duration = Math.max(1500, Number(options.duration) || ED_TOAST_TIME[tone]);
  const host = edToastStack();
  const toast = document.createElement('div');
  toast.className = 'ed-toast';
  toast.dataset.tone = tone;
  toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');
  toast.style.setProperty('--ed-toast-time', `${duration}ms`);
  toast.innerHTML = `<span class="ed-toast-ring" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="${ED_TOAST_ICONS[tone]}"/></svg></span><span class="ed-toast-text"><strong></strong><small></small></span><i class="ed-toast-timer" aria-hidden="true"></i>`;
  toast.querySelector('strong').textContent = String(options.title || '');
  const detail = toast.querySelector('small');
  if (options.message) detail.textContent = String(options.message); else detail.remove();

  let remaining = duration;
  let startedAt = performance.now();
  let timer = 0;
  const item = {
    run() { window.clearTimeout(timer); startedAt = performance.now(); timer = window.setTimeout(item.dismiss, remaining); },
    hold() { window.clearTimeout(timer); timer = 0; remaining = Math.max(0, remaining - (performance.now() - startedAt)); },
    // Before the stack is re-shown its animations restart: skip the entrance and resume the strip where it was.
    settle() {
      const left = timer ? Math.max(0, remaining - (performance.now() - startedAt)) : remaining;
      toast.classList.add('is-settled');
      toast.style.setProperty('--ed-toast-shift', `-${Math.round(duration - left)}ms`);
    },
    dismiss(now = false) {
      if (!edToasts.delete(item)) return;
      window.clearTimeout(timer);
      const finish = () => {
        toast.remove();
        if (!edToasts.size) {
          host.classList.remove('is-paused');
          if (host.matches?.(':popover-open')) host.hidePopover();
        }
      };
      if (now || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { finish(); return; }
      toast.classList.add('is-leaving');
      window.setTimeout(finish, 240);
    }
  };
  if (options.action?.label) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ed-toast-action';
    button.textContent = String(options.action.label);
    button.addEventListener('click', () => { item.dismiss(); options.action.onClick?.(); });
    toast.querySelector('.ed-toast-timer').before(button);
  }

  if (host.popover) {
    let modalOpen = false;
    try { modalOpen = Boolean(document.querySelector('dialog:modal')); } catch (error) { modalOpen = false; }
    if (!host.matches(':popover-open')) host.showPopover();
    else if (modalOpen) {
      // A modal opened after the stack sits above it; showing the stack again lifts it back on top.
      edToasts.forEach((other) => other.settle());
      host.hidePopover();
      host.showPopover();
    }
  }
  edToasts.add(item);
  host.append(toast);
  [...edToasts].slice(0, Math.max(0, edToasts.size - ED_TOAST_LIMIT)).forEach((old) => old.dismiss(true));
  if (!host.classList.contains('is-paused')) item.run();
  return item;
};
window.edToast = edToast;

document.addEventListener('DOMContentLoaded', () => {
  installAdminDocumentPrefetching();
  if (document.querySelector('[data-admin-dashboard]')) return;

  const chromeRoot = document.querySelector('[data-admin-chrome]');
  const menuShell = document.querySelector('[data-menu-shell]');
  const menuTrigger = document.querySelector('[data-menu-trigger]');
  const menuPanel = document.querySelector('[data-menu-panel]');
  const searchShell = document.querySelector('[data-dashboard-search-shell]');
  const searchForm = document.querySelector('[data-dashboard-search-form]');
  const searchInput = document.querySelector('[data-dashboard-search-input]');
  const searchOpenButton = document.querySelector('[data-dashboard-search-open]');
  const searchCloseButton = document.querySelector('[data-dashboard-search-close]');
  const searchResults = document.querySelector('[data-dashboard-search-results]');
  const notificationToggle = document.querySelector('[data-notification-toggle]');
  const notificationCount = document.querySelector('[data-notification-count]');
  const notificationSummary = document.querySelector('[data-notification-summary]');
  const notificationDrawer = document.querySelector('[data-notification-drawer]');
  const notificationClose = document.querySelector('[data-notification-close]');
  const notificationBack = document.querySelector('[data-notification-back]');
  const notificationBackdrop = document.querySelector('[data-notification-backdrop]');
  const notificationMode = document.querySelector('[data-notification-mode]');
  const notificationList = document.querySelector('[data-notification-list]');
  const websiteOrdersEndpoint = chromeRoot?.dataset.websiteOrdersEndpoint || '../api/website-orders/';
  const adViewNavLink = document.querySelector('[data-dashboard-nav-section="ad-view"]');
  const adCreditAlertEndpoint = adViewNavLink
    ? new URL('../api/ads/?action=credit_alert_status', adViewNavLink.href).href
    : '';
  const state = {
    notifications: {
      open: false,
      orders: [],
      metrics: {},
      hardSet: { enabled: false },
      selectedOrderId: '',
      feedback: null,
      removedOrderIds: new Set()
    }
  };
  let notificationFeedbackTimer = null;
  let searchFocusTimer = null;

  const applyAdCreditAlertState = (data = {}) => {
    if (!adViewNavLink) return;
    const alertActive = Boolean(data.credit_alert_active)
      || (Array.isArray(data.accounts) && data.accounts.some((account) => Boolean(account.credit_alert_active)));
    adViewNavLink.classList.toggle('is-credit-alert', alertActive);
    if (!adViewNavLink.dataset.defaultAriaLabel) {
      adViewNavLink.dataset.defaultAriaLabel = adViewNavLink.getAttribute('aria-label') || 'Open Ad View';
    }
    adViewNavLink.setAttribute('aria-label', alertActive
      ? `${adViewNavLink.dataset.defaultAriaLabel} — low ad credit alert active`
      : adViewNavLink.dataset.defaultAriaLabel);
  };

  const refreshAdCreditAlert = async () => {
    if (!adCreditAlertEndpoint || document.hidden) return;
    applyAdCreditAlertState(await sharedCreditAlertStatus(() => fetch(adCreditAlertEndpoint, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      cache: 'no-store'
    }).then((response) => {
      if (!response.ok) throw new Error(`Ad credit alert check failed (${response.status})`);
      return response.json();
    })));
  };

  refreshAdCreditAlert().catch(() => {});
  window.setInterval(() => refreshAdCreditAlert().catch(() => {}), 5 * 60 * 1000);
  window.addEventListener('focus', () => refreshAdCreditAlert().catch(() => {}));
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refreshAdCreditAlert().catch(() => {});
  });

  applyTheme(readStoredTheme() || 'dark');
  systemThemeQuery?.addEventListener?.('change', () => {
    if (normalizeTheme(document.documentElement.dataset.adminThemeMode || readStoredTheme()) === 'system') {
      applyTheme('system');
    }
  });

  const closeMenu = () => {
    if (!menuPanel || !menuTrigger) return;
    menuPanel.hidden = true;
    menuTrigger.setAttribute('aria-expanded', 'false');
  };

  const openMenu = () => {
    if (!menuPanel || !menuTrigger) return;
    menuPanel.hidden = false;
    menuTrigger.setAttribute('aria-expanded', 'true');
    setSearchOpen(false);
  };

  const setSearchOpen = (open, { focus = false } = {}) => {
    if (!searchShell) return;
    searchShell.classList.toggle('is-search-open', open);
    searchOpenButton?.setAttribute('aria-expanded', open ? 'true' : 'false');
    searchOpenButton?.setAttribute('aria-label', open ? 'Search dashboard' : 'Open dashboard search');
    if (open) closeMenu();
    if (searchFocusTimer) {
      window.clearTimeout(searchFocusTimer);
      searchFocusTimer = null;
    }
    if (open && focus && searchInput) {
      searchFocusTimer = window.setTimeout(() => {
        searchInput.focus();
        searchFocusTimer = null;
      }, 160);
    }
  };

  const hideSearchResults = () => {
    if (searchResults) {
      searchResults.hidden = true;
      searchResults.innerHTML = '';
    }
    searchShell?.classList.remove('is-open');
  };

  const closeSearchResults = ({ clear = false, collapse = true } = {}) => {
    if (clear && searchInput) searchInput.value = '';
    hideSearchResults();
    if (collapse) setSearchOpen(false);
  };

  const scoreSearchEntry = (entry, tokens) => {
    const title = normalizeSearchText(entry.title);
    const section = normalizeSearchText(entry.section);
    const description = normalizeSearchText(entry.description);
    const url = normalizeSearchText(entry.url);
    const keywords = Array.isArray(entry.keywords) ? entry.keywords.map(normalizeSearchText) : [];
    let score = 0;
    for (const token of tokens) {
      if (!token) continue;
      if (title.includes(token)) score += 6;
      if (section.includes(token)) score += 3;
      if (description.includes(token)) score += 2;
      if (url.includes(token)) score += 2;
      if (keywords.some((keyword) => keyword.includes(token))) score += 4;
    }
    return score;
  };

  const getSearchResults = (query) => {
    const normalized = normalizeSearchText(query);
    if (!normalized) return [];
    const tokens = normalized.split(/\s+/).filter(Boolean);
    const staticResults = JENANG_GEMI_SEARCH_INDEX
      .map((entry) => ({ ...entry, score: scoreSearchEntry(entry, tokens) }))
      .filter((entry) => entry.score > 0)
      .sort((a, b) => b.score - a.score || a.title.localeCompare(b.title));
    const dynamicResults = /[a-z0-9._-]*\d[a-z0-9._-]*/i.test(normalized) && normalized.length >= 5
      ? [{
          title: `Search Store Ops for "${query.trim()}"`,
          section: 'Admin',
          description: 'Open Store Ops fulfillment logs filtered to this order ID.',
          url: `../dashboard/?view=store-ops&q=${encodeURIComponent(query.trim())}`,
          view: 'store-ops',
          score: 7
        }]
      : [];
    return [...dynamicResults, ...staticResults].slice(0, 8);
  };

  const renderSearchResults = (query) => {
    if (!searchResults) return [];
    const results = getSearchResults(query);
    if (!normalizeSearchText(query)) {
      hideSearchResults();
      return [];
    }

    setSearchOpen(true);
    searchShell?.classList.add('is-open');
    searchResults.hidden = false;

    if (!results.length) {
      searchResults.innerHTML = '<div class="admin-search-empty">No matching dashboard pages found.</div>';
      return [];
    }

    searchResults.innerHTML = results.map((result, index) => `
      <a class="admin-search-result" href="${escapeHtml(result.url)}" data-search-result-index="${index}"${result.view ? ` data-search-view="${escapeHtml(result.view)}"` : ''}>
        <strong>${escapeHtml(result.title)}</strong>
        <span>${escapeHtml(result.section)}</span>
        <small>${escapeHtml(result.description)}</small>
      </a>
    `).join('');

    return results;
  };

  const websiteOrderActionUrl = (action) => {
    const url = new URL(websiteOrdersEndpoint, window.location.href);
    url.searchParams.set('action', action);
    url.searchParams.set('_ts', String(Date.now()));
    return url.toString();
  };

  const isLocallyRemovedNotification = (order) => (
    order?.status === 'PENDING_PAYMENT'
      && state.notifications.removedOrderIds.has(String(order.order_id || ''))
  );

  const removeNotificationOrderLocally = (orderId) => {
    const normalizedOrderId = String(orderId || '').trim();
    if (normalizedOrderId === '') return;
    state.notifications.removedOrderIds.add(normalizedOrderId);
    state.notifications.orders = state.notifications.orders
      .filter((order) => String(order.order_id || '') !== normalizedOrderId);
    if (state.notifications.selectedOrderId === normalizedOrderId) {
      state.notifications.selectedOrderId = '';
    }
    renderNotifications();
  };

  const notificationItemLabel = (item) => [item.product_name, item.option_name, item.size_label]
    .map((value) => String(value || '').trim())
    .filter(Boolean)
    .join(' - ');

  const notificationOrderItemCount = (order) => (Array.isArray(order?.items) ? order.items : [])
    .reduce((total, item) => total + Number(item.quantity || 0), 0);

  const notificationRelativeTime = (value) => {
    const timestamp = new Date(value || '').getTime();
    if (!Number.isFinite(timestamp)) return '';
    const seconds = Math.max(0, Math.floor((Date.now() - timestamp) / 1000));
    if (seconds < 60) return 'now';
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes}m ago`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `${hours}h ago`;
    return `${Math.floor(hours / 24)}d ago`;
  };

  const selectedNotificationOrder = () => state.notifications.orders
    .find((order) => order.order_id === state.notifications.selectedOrderId) || null;

  const notificationResultMarkup = (feedback) => {
    const submitted = feedback?.type === 'submitted';
    return `
      <div class="admin-notification-result" role="status">
        <span class="admin-notification-result-icon${submitted ? ' is-submitted' : ''}">
          <svg viewBox="0 0 24 24" aria-hidden="true">${submitted ? '<path d="m5 12 4 4L19 6"/>' : '<path d="M6 6l12 12M18 6 6 18"/>'}</svg>
        </span>
        <h3>${escapeHtml(feedback?.title || '')}</h3>
        <p>${escapeHtml(feedback?.message || '')}</p>
      </div>
    `;
  };

  const notificationListMarkup = (orders) => orders.map((order, index) => {
    const itemCount = notificationOrderItemCount(order);
    const customer = order.customer || {};
    return `
      <button type="button" class="admin-notification-order-row" data-notification-select="${escapeHtml(order.order_id)}" style="--notification-index:${index}">
        <span class="admin-notification-user-icon">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 20c.7-4 3-6 7-6s6.3 2 7 6"/></svg>
        </span>
        <span class="admin-notification-order-copy">
          <span class="admin-notification-customer"><strong>${escapeHtml(customer.name || 'Website customer')}</strong><i></i></span>
          <small>${formatCurrency(order.net_revenue || 0)} - ${itemCount} item${itemCount === 1 ? '' : 's'}</small>
          <em>${escapeHtml(order.platform_label || order.platform || 'Website')} checkout -> WhatsApp</em>
        </span>
        <span class="admin-notification-row-time">${escapeHtml(notificationRelativeTime(order.created_at))}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></span>
      </button>
    `;
  }).join('');

  const notificationDetailMarkup = (order) => {
    const isPending = order.status === 'PENDING_PAYMENT';
    const canFulfill = order.status === 'AWAITING_FULFILLMENT_SETUP' && order.era === 'STORE_OPS_ELIGIBLE';
    const readyToPublish = canFulfill && order.has_label && Number(order.deadline_hours || 0) >= 1;
    const items = Array.isArray(order.items) ? order.items : [];
    const itemCount = notificationOrderItemCount(order);
    const customer = order.customer || {};
    if (canFulfill) {
      const deadline = Number(order.deadline_hours || 24);
      return `
        <article class="admin-notification-detail admin-notification-fulfillment" data-notification-order="${escapeHtml(order.order_id)}">
          <div class="admin-notification-paid-banner">
            <span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg></span>
            <div><strong>Payment confirmed</strong><small>Upload the shipping label and set the deadline.</small></div>
          </div>
          <label class="admin-notification-dropzone${order.has_label ? ' has-file' : ''}" data-notification-dropzone>
            <input type="file" accept="application/pdf,.pdf" data-notification-label hidden>
            <span class="admin-notification-upload-icon">
              <svg viewBox="0 0 24 24" aria-hidden="true">${order.has_label ? '<path d="M7 3h7l4 4v14H7zM14 3v5h5M10 13h5M10 17h5"/>' : '<path d="M12 16V5M8 9l4-4 4 4M5 15v4h14v-4"/>'}</svg>
            </span>
            <strong>${escapeHtml(order.has_label ? (order.label_original_name || 'Shipping label.pdf') : 'Drop shipping label PDF')}</strong>
            <small>${order.has_label ? 'PDF shipping label attached' : 'or click to choose from device - 10 MB max'}</small>
          </label>
          <div class="admin-notification-deadline">
            <div><span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Store Ops deadline</span><strong data-notification-deadline-value>${deadline}h</strong></div>
            <input type="range" min="1" max="48" value="${deadline}" data-notification-deadline>
            <small><span>1 hour</span><span>48 hours max</span></small>
          </div>
          ${order.publication_error ? `<p class="admin-order-publication-error">${escapeHtml(order.publication_error)}</p>` : ''}
          <button type="button" class="admin-notification-submit" data-notification-action="${order.publication_error ? 'retry_publish' : 'publish'}" ${readyToPublish ? '' : 'disabled'}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 12 16-8-6 16-2-6zM12 14l4-6"/></svg>
            ${order.publication_error ? 'Retry Store Ops' : 'Send to Store Ops'}
          </button>
        </article>
      `;
    }

    return `
      <article class="admin-notification-detail" data-notification-order="${escapeHtml(order.order_id)}">
        <div class="admin-notification-order-card">
          <div class="admin-notification-order-identity">
            <span class="admin-notification-package-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 8 8-4 8 4-8 4zM4 8v9l8 4 8-4V8M12 12v9"/></svg></span>
            <div><small>${escapeHtml(order.order_id)}</small><h3>${escapeHtml(customer.name || 'Website customer')}</h3><p>${escapeHtml(customer.phone || customer.address || '')}</p></div>
          </div>
          <div class="admin-notification-order-stats">
            <div><small>Order total</small><strong>${formatCurrency(order.net_revenue || 0)}</strong></div>
            <div><small>Items</small><strong>${itemCount}</strong></div>
          </div>
          <div class="admin-notification-line-items">${items.map((item) => `<div><span>${escapeHtml(notificationItemLabel(item))}</span><strong>x ${Number(item.quantity || 0)}</strong><small>${escapeHtml(item.sku || '')}</small></div>`).join('')}</div>
          <div class="admin-notification-warning">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.5 20h19zM12 9v5M12 17h.01"/></svg>
            <p>This order came through WhatsApp, so payment cannot be verified automatically. Confirm payment before Store Ops receives it.</p>
          </div>
        </div>
        ${isPending ? `
          <div class="admin-notification-actions">
            <button type="button" data-notification-action="remove">Remove</button>
            <button type="button" class="is-primary" data-notification-action="paid">Paid</button>
          </div>
        ` : ''}
      </article>
    `;
  };

  const renderNotifications = () => {
    const orders = state.notifications.orders;
    const hardSetEnabled = Boolean(state.notifications.hardSet?.enabled);
    if (notificationCount) {
      notificationCount.hidden = orders.length === 0;
      notificationCount.textContent = orders.length > 99 ? '99+' : String(orders.length);
    }
    if (notificationSummary) {
      notificationSummary.textContent = orders.length
        ? `${orders.length} WhatsApp order${orders.length === 1 ? '' : 's'} pending`
        : 'No website orders pending';
    }
    const selected = selectedNotificationOrder();
    if (state.notifications.selectedOrderId && !selected && !state.notifications.feedback) {
      state.notifications.selectedOrderId = '';
    }
    const detailOrder = selectedNotificationOrder();
    if (notificationBack) notificationBack.hidden = !detailOrder;
    if (notificationMode) {
      notificationMode.textContent = detailOrder
        ? (detailOrder.status === 'AWAITING_FULFILLMENT_SETUP' ? 'Attach the label and deadline.' : 'Review the WhatsApp order.')
        : hardSetEnabled
          ? 'Verify payment before Store Ops receives it.'
          : 'Verify payment. Store Ops stays isolated while Hard Set is off.';
    }
    if (!notificationList) return;
    if (state.notifications.feedback) {
      notificationList.innerHTML = notificationResultMarkup(state.notifications.feedback);
      return;
    }
    if (detailOrder) {
      notificationList.innerHTML = notificationDetailMarkup(detailOrder);
      return;
    }
    if (!orders.length) {
      notificationList.innerHTML = '<div class="admin-notification-empty"><span>&#10003;</span><strong>All caught up</strong><p>No actionable website orders.</p></div>';
      return;
    }
    notificationList.innerHTML = notificationListMarkup(orders);
  };

  const loadNotifications = async () => {
    if (!notificationToggle) return;
    if (!notificationList && !notificationSummary) return;
    const data = await requestJson(websiteOrderActionUrl('notifications'), {
      cache: 'no-store',
      timeoutMs: 10000
    });
    state.notifications.orders = (Array.isArray(data.orders) ? data.orders : [])
      .filter((order) => !isLocallyRemovedNotification(order));
    state.notifications.metrics = data.metrics || {};
    state.notifications.hardSet = data.hard_set || { enabled: false };
    renderNotifications();
  };

  const setNotificationOpen = (open) => {
    state.notifications.open = open;
    notificationDrawer?.classList.toggle('is-open', open);
    notificationDrawer?.setAttribute('aria-hidden', open ? 'false' : 'true');
    notificationToggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (notificationBackdrop) notificationBackdrop.hidden = !open;
    document.body.classList.toggle('admin-notifications-open', open);
    if (open) {
      closeMenu();
      closeSearchResults();
      window.setTimeout(() => notificationClose?.focus(), 120);
    } else if (notificationDrawer?.contains(document.activeElement)) {
      notificationToggle?.focus();
    }
  };

  const postWebsiteOrderAction = async (action, orderId, extra = {}) => {
    const removeRequest = action === 'remove';
    if (removeRequest) {
      removeNotificationOrderLocally(orderId);
    }
    const request = requestJson(websiteOrderActionUrl(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ order_id: orderId, ...extra }),
      cache: 'no-store',
      timeoutMs: removeRequest ? 3000 : action.includes('publish') ? 25000 : 20000
    });

    if (removeRequest) {
      request
        .then(() => loadNotifications().catch(() => {}))
        .catch((error) => {
          if (String(error?.message || '').toLowerCase().includes('timed out')) return;
          state.notifications.removedOrderIds.delete(String(orderId || '').trim());
          loadNotifications().catch(() => {});
        });
      return;
    }
    await request;
    await loadNotifications();
  };

  const showNotificationFeedback = (feedback) => {
    if (notificationFeedbackTimer) window.clearTimeout(notificationFeedbackTimer);
    state.notifications.selectedOrderId = '';
    state.notifications.feedback = feedback;
    renderNotifications();
    notificationFeedbackTimer = window.setTimeout(() => {
      state.notifications.feedback = null;
      notificationFeedbackTimer = null;
      renderNotifications();
    }, 1300);
  };

  const appendNotificationError = (container, error) => {
    container?.querySelector('.admin-order-publication-error.is-client')?.remove();
    const message = document.createElement('p');
    message.className = 'admin-order-publication-error is-client';
    message.textContent = error?.message || 'Unable to update this order.';
    container?.appendChild(message);
  };

  const uploadNotificationLabel = async (orderId, file, container) => {
    if (!(file instanceof File)) return;
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
      appendNotificationError(container, new Error('Choose a PDF shipping label.'));
      return;
    }
    const form = new FormData();
    form.set('order_id', orderId);
    form.set('label', file);
    try {
      await requestJson(websiteOrderActionUrl('upload_label'), { method: 'POST', body: form, headers: {}, timeoutMs: 30000 });
      await loadNotifications();
    } catch (error) {
      appendNotificationError(container, error);
    }
  };

  menuTrigger?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
    if (menuPanel?.hidden === false) closeMenu();
    else openMenu();
  }, true);

  document.querySelectorAll('[data-dashboard-view-link]').forEach((link) => {
    link.addEventListener('click', () => {
      const view = link.getAttribute('data-dashboard-view-link') || 'home';
      window.localStorage.setItem(viewStorageKey, view);
    });
  });

  document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopImmediatePropagation();
      applyTheme(getNextTheme());
      closeMenu();
    }, true);
  });

  searchOpenButton?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
    setSearchOpen(true, { focus: true });
    renderSearchResults(searchInput?.value || '');
  }, true);

  searchCloseButton?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
    closeSearchResults({ clear: true, collapse: true });
  }, true);

  searchInput?.addEventListener('input', () => {
    renderSearchResults(searchInput.value);
  });

  searchForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    const results = renderSearchResults(searchInput?.value || '');
    const first = results[0];
    if (!first) return;
    if (first.view) window.localStorage.setItem(viewStorageKey, first.view);
    window.location.href = first.url;
  });

  searchResults?.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-search-view]') : null;
    if (target instanceof HTMLElement) {
      window.localStorage.setItem(viewStorageKey, target.dataset.searchView || 'home');
    }
  });

  notificationToggle?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopImmediatePropagation();
    setNotificationOpen(!state.notifications.open);
    if (!state.notifications.open) return;
    loadNotifications().catch((error) => {
      if (notificationList) notificationList.innerHTML = `<p class="admin-empty">${escapeHtml(error.message)}</p>`;
    });
  }, true);

  notificationClose?.addEventListener('click', () => setNotificationOpen(false));
  notificationBack?.addEventListener('click', () => {
    state.notifications.selectedOrderId = '';
    state.notifications.feedback = null;
    renderNotifications();
  });
  notificationBackdrop?.addEventListener('click', () => setNotificationOpen(false));

  notificationList?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const selected = target.closest('[data-notification-select]');
    if (selected instanceof HTMLElement) {
      state.notifications.selectedOrderId = selected.dataset.notificationSelect || '';
      state.notifications.feedback = null;
      renderNotifications();
      return;
    }
    const button = target.closest('[data-notification-action]');
    const card = target.closest('[data-notification-order]');
    if (!(button instanceof HTMLButtonElement) || !(card instanceof HTMLElement)) return;
    const action = button.dataset.notificationAction || '';
    const orderId = card.dataset.notificationOrder || '';
    if (action === 'remove' && !window.confirm(`Permanently remove unpaid order ${orderId}?`)) return;
    button.disabled = true;
    try {
      await postWebsiteOrderAction(action, orderId);
      if (action === 'paid') {
        const updated = selectedNotificationOrder();
        if (updated?.status === 'AWAITING_FULFILLMENT_SETUP') {
          if (!Number(updated.deadline_hours || 0)) {
            await postWebsiteOrderAction('deadline', orderId, { deadline_hours: 24 });
          }
          renderNotifications();
        } else {
          showNotificationFeedback({
            type: 'submitted',
            title: 'Payment confirmed',
            message: 'The order is recorded in website sales metrics.'
          });
        }
      } else if (action === 'remove') {
        showNotificationFeedback({
          type: 'removed',
          title: 'Notification removed',
          message: 'The unpaid order was permanently dismissed.'
        });
      } else if (action === 'publish' || action === 'retry_publish') {
        showNotificationFeedback({
          type: 'submitted',
          title: 'Sent to Store Ops',
          message: 'The order was persisted and is ready for fulfillment.'
        });
      }
    } catch (error) {
      button.disabled = false;
      appendNotificationError(card, error);
    }
  });

  notificationList?.addEventListener('input', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement) || !target.matches('[data-notification-deadline]')) return;
    const card = target.closest('[data-notification-order]');
    const value = card?.querySelector('[data-notification-deadline-value]');
    if (value) value.textContent = `${target.value}h`;
  });

  notificationList?.addEventListener('change', async (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const card = target.closest('[data-notification-order]');
    if (!(card instanceof HTMLElement)) return;
    const orderId = card.dataset.notificationOrder || '';
    try {
      if (target.matches('[data-notification-deadline]')) {
        await postWebsiteOrderAction('deadline', orderId, { deadline_hours: Number(target.value || 0) });
      }
      if (target instanceof HTMLInputElement && target.matches('[data-notification-label]')) {
        const file = target.files?.[0];
        await uploadNotificationLabel(orderId, file, card);
      }
    } catch (error) {
      appendNotificationError(card, error);
    }
  });

  notificationList?.addEventListener('dragover', (event) => {
    const dropzone = event.target instanceof Element ? event.target.closest('[data-notification-dropzone]') : null;
    if (!(dropzone instanceof HTMLElement)) return;
    event.preventDefault();
    dropzone.classList.add('is-dragging');
  });

  notificationList?.addEventListener('dragleave', (event) => {
    const dropzone = event.target instanceof Element ? event.target.closest('[data-notification-dropzone]') : null;
    dropzone?.classList.remove('is-dragging');
  });

  notificationList?.addEventListener('drop', async (event) => {
    const dropzone = event.target instanceof Element ? event.target.closest('[data-notification-dropzone]') : null;
    const card = event.target instanceof Element ? event.target.closest('[data-notification-order]') : null;
    if (!(dropzone instanceof HTMLElement) || !(card instanceof HTMLElement)) return;
    event.preventDefault();
    dropzone.classList.remove('is-dragging');
    const file = event.dataTransfer?.files?.[0];
    await uploadNotificationLabel(card.dataset.notificationOrder || '', file, card);
  });

  document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Node)) return;
    if (menuShell && !menuShell.contains(target)) closeMenu();
    if (searchShell && !searchShell.contains(target)) closeSearchResults();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (state.notifications.open) {
      setNotificationOpen(false);
      return;
    }
    closeMenu();
    closeSearchResults();
  });

  loadNotifications().catch(() => {
    if (notificationSummary) notificationSummary.textContent = 'Order status unavailable';
  });
});
