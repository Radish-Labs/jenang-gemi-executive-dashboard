// Navigation only: existing page controllers own data loading and all mutations.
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
const rail = document.querySelector('[data-ed-current]');
if (rail) {
  // Fixed navigation must share the app bars' stacking context, outside page shells.
  document.body.prepend(...[rail, document.querySelector('[data-admin-rail-toggle]'), document.querySelector('[data-admin-rail-backdrop]')].filter(Boolean));
  const map = JSON.parse(document.getElementById('ed-navigation-map').textContent);
  const pages = new Map(map.pages.map(page => [page.id, page]));
  const dialog = document.querySelector('[data-ed-search]');
  const input = document.querySelector('[data-ed-search-input]');
  const results = document.querySelector('[data-ed-search-results]');
  const root = document.querySelector('[data-admin-dashboard]');
  let current = pages.get(rail.dataset.edCurrent) || pages.get('overview');
  let resultIndex = 0;
  const parentOf = page => page.parent ? parentOf(pages.get(page.parent)) : page;
  const normalizeView = view => view === 'home' ? 'campaigns' : view;
  const areaTitle = id => map.areas.find(area => area.id === id).title;
  const groups = [...rail.querySelectorAll('[data-ed-group]')];
  const setGroupOpen = (group, open) => {
    group.classList.toggle('is-open', open);
    group.querySelector('[data-ed-group-toggle]').setAttribute('aria-expanded', String(open));
  };
  // Arriving in an area shows that area's pages and folds the others away; the
  // chevrons then let the owner peek into any other area without leaving the page.
  let shownArea = '';
  const showArea = id => {
    rail.querySelectorAll('[data-ed-area]').forEach(button => {
      button.classList.toggle('is-selected', button.dataset.edArea === id);
      if (button.dataset.edArea === id) button.setAttribute('aria-current', 'location');
      else button.removeAttribute('aria-current');
    });
    if (shownArea !== id) groups.forEach(group => setGroupOpen(group, group.dataset.edGroup === id));
    else setGroupOpen(groups.find(group => group.dataset.edGroup === id), true);
    shownArea = id;
  };
  groups.forEach(group => group.querySelector('[data-ed-group-toggle]').addEventListener('click', () => setGroupOpen(group, !group.classList.contains('is-open'))));
  // As on the Sidebar board, a click on an area's row shows or hides its pages in place; in the
  // icon rail it opens the full sidebar with that area open. The row stays a real link to the
  // area's main page, so a middle-click or a new tab still lands there.
  groups.forEach(group => group.querySelector('[data-ed-area]').addEventListener('click', event => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    // In the phone menu Settings is a plain link to its first page (PhoneMenu board).
    if (group.dataset.edGroup === 'settings' && matchMedia('(max-width: 767px)').matches) return;
    event.preventDefault();
    if (isRail()) {
      closeFlyout();
      if (wideQuery.matches) {
        try { localStorage.setItem(collapseKey, '0'); } catch (_) {}
        applyNavMode();
        window.dispatchEvent(new Event('resize'));
      } else setPeek(true);
      setGroupOpen(group, true);
      return;
    }
    setGroupOpen(group, !group.classList.contains('is-open'));
  }));
  if (/Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent)) document.querySelectorAll('[data-ed-search-key]').forEach(key => { key.textContent = '⌘ /'; });
  const host = document.querySelector('.admin-shell-main') || (document.body.classList.contains('ed-standalone') ? document.querySelector('main') : null);
  const breadcrumb = document.createElement('nav');
  breadcrumb.className = 'ed-breadcrumb';
  breadcrumb.setAttribute('aria-label', 'Page location');
  const tools = document.querySelector('[data-ed-page-tools]');
  const backLink = document.querySelector('[data-ed-back]');
  const budgetAlert = document.querySelector('[data-ed-budget-alert]');
  tools.append(breadcrumb);
  host?.prepend(tools);
  // The ad budget alert is the first thing inside the page panel, under the top bar (Main board).
  const panel = host?.matches('main') ? host : host?.querySelector(':scope > main, :scope > .admin-layout');
  (panel || host)?.prepend(budgetAlert);
  // 4.0 (Topbar board): a record page shows its parent's name above the title and a back button
  // beside it, unless the page already draws its own. Area pages have no back. The link keeps the
  // parent's filters when the visit trail came from there.
  const pageTitle = document.querySelector('.admin-topbar h1');
  const titleBox = pageTitle?.parentElement;
  const titleTab = titleBox?.closest('.admin-topbar > *') || titleBox;
  const ownBack = titleBox?.closest('.admin-topbar')?.querySelector(':scope > :first-child a[href]:not([data-ed-back]):not([data-ed-back-icon]), :scope > :first-child [data-website-back], :scope > :first-child [aria-label^="Back"]:not([data-ed-back-icon])');
  const backIcon = document.createElement('a');
  backIcon.className = 'ed-back-btn';
  backIcon.dataset.edBackIcon = '';
  backIcon.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>';
  backIcon.tabIndex = -1;
  backIcon.setAttribute('aria-hidden', 'true');
  const backLabel = backLink.querySelector('span');
  if (titleBox && !ownBack) {
    backLink.classList.add('ed-back-caption');
    titleBox.classList.add('has-back-caption');
    titleBox.prepend(backLink);
    titleTab.prepend(backIcon);
  }
  const showBack = parent => {
    const show = Boolean(titleBox && !ownBack && parent);
    backLink.hidden = !show;
    backIcon.hidden = !show;
    titleTab?.classList.toggle('has-back-btn', show);
    titleBox?.classList.toggle('has-back-caption', show);
    if (!show) return;
    backLabel.textContent = parent.title;
    backLink.setAttribute('aria-label', 'Back to ' + parent.title);
    backIcon.href = backLink.href;
    backIcon.title = parent.title;
  };
  // A long page name steps down from 24px to 21px, as on the Topbar board.
  const sizeTitle = () => pageTitle?.classList.toggle('is-long-title', (pageTitle.textContent || '').trim().length > 30);
  if (pageTitle) { sizeTitle(); new MutationObserver(sizeTitle).observe(pageTitle, { childList: true, characterData: true, subtree: true }); }
  backIcon.addEventListener('click', event => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    backLink.click();
  });
  const trailKey = 'executive-navigation-trail-v1';
  let trail = [];
  try { trail = JSON.parse(sessionStorage.getItem(trailKey) || '[]'); } catch (_) {}
  if (!Array.isArray(trail)) trail = [];
  trail = trail.filter(path => typeof path === 'string' && path.startsWith('/') && !path.startsWith('//')).slice(-50);
  // Consume a Back request only after navigation succeeds (unsaved-change guards may cancel it).
  try {
    const pending = sessionStorage.getItem(trailKey + '-back');
    if (pending === location.pathname + location.search + location.hash && trail.at(-2) === pending) trail.pop();
    sessionStorage.removeItem(trailKey + '-back');
  } catch (_) {}
  let trackedPage = '';
  const syncBack = () => {
    const url = new URL(window.location.href);
    if (root) url.searchParams.set('view', new URL(current.href, location.origin).searchParams.get('view'));
    const visit = url.pathname + url.search + url.hash;
    if (trackedPage !== current.id) {
      if (trail.at(-1) !== visit) trail.push(visit);
      trackedPage = current.id;
    } else if (trail.length) trail[trail.length - 1] = visit;
    trail = trail.slice(-50);
    // Back goes to the parent page, with the filters it had when the owner came from there.
    const parent = current.parent ? pages.get(current.parent) : null;
    const previous = trail.length > 1 ? trail[trail.length - 2] : '';
    const sameRoute = (a, b) => { const x = new URL(a, location.origin), y = new URL(b, location.origin); return x.pathname === y.pathname && (x.searchParams.get('view') || '') === (y.searchParams.get('view') || ''); };
    backLink.href = parent ? (previous && sameRoute(previous, parent.href) ? previous : parentOf(parent).id === parent.id ? parent.href : (previous || parent.href)) : (previous || (pages.get('overview') || map.pages[0]).href);
    showBack(parent);
    try { sessionStorage.setItem(trailKey, JSON.stringify(trail)); } catch (_) {}
  };
  backLink.addEventListener('click', event => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    try { sessionStorage.setItem(trailKey + '-back', new URL(backLink.href).pathname + new URL(backLink.href).search + new URL(backLink.href).hash); } catch (_) {}
  });
  // Capture filters changed through replaceState before following another page.
  document.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('a')) syncBack();
  }, true);
  window.addEventListener('pagehide', syncBack);
  const link = (title, href) => { const a = document.createElement('a'); a.textContent = title; a.href = href; return a; };
  const sync = () => {
    const view = root?.dataset.activeView;
    if (view) current = map.pages.find(page => page.href === '/dashboard/?view=' + normalizeView(view)) || current;
    const parent = parentOf(current);
    syncBack();
    showArea(current.area);
    rail.querySelectorAll('[data-ed-page]').forEach(a => {
      const active = a.dataset.edPage === parent.id;
      a.classList.toggle('is-current', active);
      if (active) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    breadcrumb.replaceChildren();
    const area = document.createElement('button'); area.type = 'button'; area.textContent = areaTitle(current.area);
    area.addEventListener('click', () => { showArea(current.area); if (matchMedia('(max-width: 767px)').matches) document.querySelector('[data-admin-rail-toggle]')?.click(); });
    breadcrumb.append(area);
    if (current.parent) { const sep = document.createElement('span'); sep.textContent = '/'; breadcrumb.append(sep, link(parent.title, parent.href)); }
    const slash = document.createElement('span'); slash.textContent = '/';
    const title = document.createElement('span'); title.textContent = current.title; title.setAttribute('aria-current', 'page');
    breadcrumb.append(slash, title);
    syncTitleLive();
  };
  // Phone top bar (PhoneOverview, PhoneOrders boards): the page's live pill, kept by admin.js
  // (setEdLivePill), reads as a "Live · 12.08" line under the title. Only the pill of the view on
  // screen counts; a page without one shows no line. Where a view keeps its actions off the phone
  // top bar, a copy of its pill (words and state only) stands in for it.
  let titleLiveSource = null;
  let titleLiveMirror = null;
  const titleLiveWatch = new MutationObserver(() => copyTitleLive());
  function copyTitleLive() {
    if (!titleLiveSource || !titleLiveMirror) return;
    const label = titleLiveSource.querySelector('[data-live-label], [data-overview-freshness-label]');
    const clock = titleLiveSource.querySelector('.ed-live-clock, small:not(.ed-sr)');
    const words = label ? label.textContent.trim() : [...titleLiveSource.childNodes].filter(node => node.nodeType === 3).map(node => node.textContent).join(' ').trim();
    titleLiveMirror.dataset.overviewFreshness = titleLiveSource.dataset.overviewFreshness || 'live';
    titleLiveMirror.querySelector('span').textContent = words;
    titleLiveMirror.querySelector('.ed-live-clock').textContent = clock ? clock.textContent.trim() : '';
  }
  // A view's status tag ("● Off" on Website order activation) sits in the title tab, right after
  // the title (Topbar board). It lives with the view's actions in the markup, so it moves into
  // the tab while its view is on screen and back home when the view changes.
  const titleTagHomes = new Map();
  function placeTitleTag() {
    titleTagHomes.forEach((home, tag) => { if (home.parentNode) home.replaceWith(tag); });
    titleTagHomes.clear();
    const view = root?.dataset.activeView;
    const tag = view && titleTab ? document.querySelector(`.admin-topbar .ed-view-actions[data-ed-view-actions="${CSS.escape(view)}"] .ed-title-tag`) : null;
    if (!tag) return;
    const home = document.createComment('ed-title-tag');
    tag.before(home);
    titleTagHomes.set(tag, home);
    titleTab.append(tag);
  }
  function syncTitleLive() {
    placeTitleTag();
    const shownChain = element => {
      if (element.hidden || element.closest('[hidden]')) return false;
      for (let node = element.parentElement; node && !node.classList.contains('admin-topbar'); node = node.parentElement) {
        if (getComputedStyle(node).display === 'none') return false;
      }
      return true;
    };
    const pills = [...document.querySelectorAll('.admin-topbar .ed-live:not(.ed-title-live-mirror)')];
    const view = root?.dataset.activeView;
    const viewPill = view ? document.querySelector(`.admin-topbar .ed-view-actions[data-ed-view-actions="${CSS.escape(view)}"] .ed-live`) : null;
    const source = (viewPill && !viewPill.hidden ? viewPill : null) || pills.find(shownChain) || null;
    const direct = Boolean(source && shownChain(source));
    pills.forEach(pill => pill.classList.toggle('is-title-live', direct && pill === source));
    if (titleLiveSource !== source) {
      titleLiveWatch.disconnect();
      titleLiveSource = source;
      if (source && !direct) titleLiveWatch.observe(source, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['data-overview-freshness'] });
    }
    if (source && !direct) {
      if (!titleLiveMirror) {
        titleLiveMirror = document.createElement('span');
        titleLiveMirror.className = 'ed-live ed-title-live-mirror is-title-live';
        titleLiveMirror.setAttribute('aria-hidden', 'true');
        titleLiveMirror.innerHTML = '<i></i><span></span><span class="ed-live-clock"></span>';
      }
      document.querySelector('.admin-topbar')?.append(titleLiveMirror);
      copyTitleLive();
    } else titleLiveMirror?.remove();
    document.documentElement.classList.toggle('ed-has-title-live', Boolean(source));
  }
  if (root) new MutationObserver(sync).observe(root, {attributes:true, attributeFilter:['data-active-view']});
  const topbar = document.querySelector('.admin-topbar');
  if (topbar) new MutationObserver(syncTitleLive).observe(topbar, {subtree:true, attributes:true, attributeFilter:['hidden']});
  sync();
  // Record pages keep their existing URLs and IDs. Search leads to the owning list,
  // where a real record is selected; it never invents an ID or opens an empty record.
  const aliases = {activation:'hard set big set',connections:'back dash api ingest authorization',ads:'ad view shopee',inventory:'inventory recap stock',customers:'repeat customers',accounting:'cash control profit-loss', 'direct-history':'whatsapp history walk in', 'direct-new':'direct orders whatsapp orders walk in'};
  // Page search (PageSearch board): every page, grouped by area while the field is empty, ranked
  // by title matches while typing, with the matched letters marked. Something that looks like an
  // order ID offers Store operations filtered to it, since no page is named after an order.
  const searchIcons = { overview: 'M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z', sales: 'M6 4h12v16H6zM9 8h6M9 12h6M9 16h4', products: 'M12 3 4 7.5v9L12 21l8-4.5v-9zM4 7.5 12 12l8-4.5M12 12v9', finance: 'M5 7.5h12.5a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6.5A1.5 1.5 0 0 1 5.5 5H16M16 13.25h.01', growth: 'M4 17l5-5 4 4 7-7M15 9h5v5', partners: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c.6-3.5 3-5.5 6-5.5s5.4 2 6 5.5M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.8c1.7.7 2.8 2.4 3.2 5.2', settings: 'M10.6 3.6a2.8 2.8 0 0 1 2.8 0l5 2.9a2.8 2.8 0 0 1 1.4 2.4v5.8a2.8 2.8 0 0 1-1.4 2.4l-5 2.9a2.8 2.8 0 0 1-2.8 0l-5-2.9a2.8 2.8 0 0 1-1.4-2.4V8.9a2.8 2.8 0 0 1 1.4-2.4zM14.5 12a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z', store: 'M4 9h16l-1.2-4H5.2zM5 9v10h14V9M9 19v-5h6v5' };
  // the PageSearch board's shorter wording for a matched page's line
  const searchBlurbs = { inventory: 'Days of stock left' };
  const clearButton = dialog.querySelector('[data-ed-search-clear]');
  const looksLikeOrderId = text => !/\s/.test(text) && /^[A-Za-z0-9][A-Za-z0-9._/-]{5,}$/.test(text) && (text.match(/\d/g) || []).length >= 4;
  const resultRow = ({ title, hit, context, icon, href }) => {
    const a = document.createElement('a');
    a.className = 'ed-search-result'; a.href = href; a.setAttribute('role', 'option');
    const tile = document.createElement('span'); tile.className = 'ed-search-icon'; tile.setAttribute('aria-hidden', 'true');
    tile.innerHTML = `<svg viewBox="0 0 24 24"><path d="${icon}"/></svg>`;
    const text = document.createElement('span'); text.className = 'ed-search-text';
    const name = document.createElement('span'); name.className = 'ed-search-name';
    const at = hit ? title.toLowerCase().indexOf(hit) : -1;
    if (at >= 0) { const mark = document.createElement('mark'); mark.textContent = title.slice(at, at + hit.length); name.append(title.slice(0, at), mark, title.slice(at + hit.length)); }
    else name.textContent = title;
    const small = document.createElement('small'); small.textContent = context;
    const enter = document.createElement('kbd'); enter.textContent = '↵'; enter.setAttribute('aria-hidden', 'true');
    text.append(name, small); a.append(tile, text, enter);
    a.addEventListener('click', () => dialog.close());
    a.addEventListener('pointermove', () => selectResult([...results.querySelectorAll('.ed-search-result')].indexOf(a), false));
    return a;
  };
  const pageRow = (page, hit) => {
    const destination = page.parent ? parentOf(page) : page;
    const titleHit = Boolean(hit) && page.title.toLowerCase().includes(hit);
    const description = searchBlurbs[page.id] || String(page.description || '').replace(/\.$/, '');
    const where = page.parent ? `${destination.title} · select a record` : page.section.toLowerCase() + (titleHit && description ? ' · ' + description.charAt(0).toLowerCase() + description.slice(1) : '');
    return resultRow({ title: page.title, hit: titleHit ? hit : '', context: `${areaTitle(page.area)} / ${where}`, icon: searchIcons[page.area] || searchIcons.overview, href: destination.href });
  };
  const selectResult = (index, scroll = true) => {
    const rows = [...results.querySelectorAll('.ed-search-result')];
    if (!rows.length || index < 0) return;
    resultIndex = (index + rows.length) % rows.length;
    rows.forEach((row, i) => { row.classList.toggle('is-selected', i === resultIndex); row.setAttribute('aria-selected', String(i === resultIndex)); });
    if (scroll) rows[resultIndex].scrollIntoView({ block: 'nearest' });
  };
  const drawResults = () => {
    const raw = input.value.trim();
    const query = raw.toLowerCase();
    if (clearButton) clearButton.hidden = !raw;
    const sections = [];
    let note = '';
    if (!query) {
      map.areas.forEach(area => {
        const items = map.pages.filter(page => page.area === area.id && !page.parent);
        if (items.length) sections.push({ title: area.title, rows: items.map(page => pageRow(page, '')) });
      });
    } else {
      const rank = page => { const t = page.title.toLowerCase(); return t.startsWith(query) ? 0 : (` ${t}`).includes(' ' + query) ? 1 : t.includes(query) ? 2 : 3; };
      const matches = map.pages
        .filter(page => `${page.title} ${page.description} ${areaTitle(page.area)} ${page.section} ${aliases[page.id] || ''}`.toLowerCase().includes(query))
        .map((page, order) => ({ page, order, rank: rank(page) }))
        .sort((a, b) => a.rank - b.rank || a.order - b.order);
      // after the title matches, keep the best match's neighbours together: its section, then its area
      const best = matches[0]?.page;
      if (best) {
        const near = page => (page.area === best.area ? 0 : 2) + (page.area === best.area && page.section === best.section ? 0 : 1);
        matches.sort((a, b) => Math.min(a.rank, 3) - Math.min(b.rank, 3) || (a.rank < 3 ? 0 : near(a.page) - near(b.page)) || a.order - b.order);
      }
      const orderId = looksLikeOrderId(raw);
      if (orderId) {
        sections.push({ title: 'Order ID', rows: [resultRow({ title: `Find ${raw} in Store Ops`, hit: '', context: 'Store operations / fulfillment logs filtered to this ID', icon: searchIcons.store, href: '/dashboard/?view=store-ops&q=' + encodeURIComponent(raw) })] });
        if (!matches.length) note = 'No pages match an order ID. Order details open from All orders once the order is found.';
      }
      if (matches.length) sections.push({ title: orderId ? 'Pages' : '', rows: matches.map(match => pageRow(match.page, query)) });
      if (!matches.length && !orderId) note = `No pages match “${raw}”. Try an area such as Sales or Finance, or paste an order ID.`;
    }
    input.classList.toggle('is-code', looksLikeOrderId(raw));
    results.replaceChildren();
    sections.forEach(section => {
      if (section.title) { const head = document.createElement('div'); head.className = 'ed-search-section'; head.setAttribute('role', 'presentation'); head.textContent = section.title; results.append(head); }
      results.append(...section.rows);
    });
    if (note) { const p = document.createElement('p'); p.className = 'ed-search-note'; p.textContent = note; results.append(p); }
    results.querySelectorAll('.ed-search-result').forEach((row, i) => row.style.setProperty('--row', String(Math.min(i, 12))));
    results.scrollTop = 0;
    selectResult(0, false);
  };
  const openSearch = () => { input.value = ''; drawResults(); dialog.showModal(); input.focus(); };
  document.querySelectorAll('[data-ed-search-open]').forEach(button => button.addEventListener('click', openSearch));
  // The top bar's search glass opens the same palette (Topbar and RecordSearch boards): pages, and
  // an order ID sent to Store operations. It runs before the old inline search's own handler.
  document.addEventListener('click', event => {
    if (!(event.target instanceof Element) || !event.target.closest('[data-dashboard-search-open]')) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    openSearch();
  }, true);
  document.querySelectorAll('[data-dashboard-search-open]').forEach(button => { button.setAttribute('aria-label', 'Search pages and order IDs'); button.title = 'Search pages and order IDs (Ctrl /)'; });
  document.querySelector('[data-ed-search-close]').addEventListener('click', () => dialog.close());
  clearButton?.addEventListener('click', () => { input.value = ''; drawResults(); input.focus(); });
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
  input.addEventListener('input', drawResults);
  // Cmd/Ctrl+/ avoids taking over the existing dashboard's order/content search.
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key === '/') { event.preventDefault(); if (dialog.open) dialog.close(); else openSearch(); }
    if (!dialog.open || !['ArrowDown','ArrowUp','Enter'].includes(event.key)) return;
    const links = [...results.querySelectorAll('.ed-search-result')]; if (!links.length) return;
    event.preventDefault();
    if (event.key === 'Enter') { links[resultIndex].click(); return; }
    selectResult(resultIndex + (event.key === 'ArrowDown' ? 1 : -1));
  });
  // Sidebar width. From 1200px up the owner chooses full or icon rail and the choice
  // is remembered on this device. From 768px to 1199px it is always the rail, and
  // the same button opens the full panel over the page until a page is chosen.
  const docEl = document.documentElement;
  const wideQuery = matchMedia('(min-width: 1200px)');
  const railQuery = matchMedia('(min-width: 768px)');
  const collapseButton = rail.querySelector('[data-ed-collapse]');
  const collapseKey = 'ed-nav-collapsed';
  const storedCollapsed = () => { try { return localStorage.getItem(collapseKey) === '1'; } catch (_) { return false; } };
  const isPeek = () => rail.classList.contains('is-peek');
  const isRail = () => railQuery.matches && docEl.dataset.edNav === 'rail' && !isPeek();
  const syncCollapseButton = () => {
    const expanded = !isRail();
    collapseButton.setAttribute('aria-expanded', String(expanded));
    collapseButton.setAttribute('aria-label', expanded ? 'Collapse sidebar' : 'Expand sidebar');
    collapseButton.title = expanded ? 'Collapse sidebar' : 'Expand sidebar';
  };
  let flyout = null, flyoutTimer = 0, keepFlyoutClosed = false;
  const closeFlyout = () => {
    clearTimeout(flyoutTimer);
    flyout?.classList.remove('is-flyout');
    flyout = null;
  };
  const openFlyout = group => {
    clearTimeout(flyoutTimer);
    if (!isRail() || flyout === group) return;
    closeFlyout();
    flyout = group;
    group.classList.add('is-flyout');
    // Line the panel up with its icon, then pull it up if it would leave the window.
    const panel = group.querySelector('.ed-group-pages');
    panel.style.top = '8px';
    panel.style.top = Math.max(8, Math.min(group.getBoundingClientRect().top, innerHeight - panel.offsetHeight - 8)) + 'px';
  };
  groups.forEach(group => {
    group.addEventListener('pointerenter', event => {
      if (event.pointerType === 'touch') return;
      clearTimeout(flyoutTimer);
      if (flyout) openFlyout(group); else flyoutTimer = setTimeout(() => openFlyout(group), 90);
    });
    // Leaving one area must not close another area's flyout that has since opened.
    group.addEventListener('pointerleave', () => { clearTimeout(flyoutTimer); flyoutTimer = setTimeout(() => { if (flyout === group) closeFlyout(); }, 220); });
    group.addEventListener('focusin', () => { if (!keepFlyoutClosed) openFlyout(group); });
    group.addEventListener('focusout', event => { if (flyout === group && !group.contains(event.relatedTarget)) closeFlyout(); });
  });
  rail.querySelector('.ed-navigation-columns').addEventListener('scroll', closeFlyout, {passive: true});
  const setPeek = open => {
    if (isPeek() === open) return;
    closeFlyout();
    rail.classList.toggle('is-peek', open);
    syncCollapseButton();
  };
  const applyNavMode = () => {
    docEl.dataset.edNav = !wideQuery.matches || storedCollapsed() ? 'rail' : 'full';
    if (wideQuery.matches || !railQuery.matches) rail.classList.remove('is-peek');
    closeFlyout();
    syncCollapseButton();
  };
  collapseButton.addEventListener('click', () => {
    if (!wideQuery.matches) { setPeek(!isPeek()); return; }
    try { localStorage.setItem(collapseKey, docEl.dataset.edNav === 'rail' ? '0' : '1'); } catch (_) {}
    applyNavMode();
    // Charts and tables that size themselves on resize need to hear about the new width.
    window.dispatchEvent(new Event('resize'));
  });
  document.addEventListener('pointerdown', event => { if (isPeek() && !rail.contains(event.target)) setPeek(false); });
  rail.addEventListener('click', event => {
    if (event.target instanceof Element && event.target.closest('a') && !event.target.closest('[data-ed-area]')) { setPeek(false); closeFlyout(); }
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || (!flyout && !isPeek())) return;
    // Escape from inside a flyout returns focus to its area icon without reopening it.
    const focused = flyout?.contains(document.activeElement) ? flyout : null;
    closeFlyout();
    setPeek(false);
    if (focused) { keepFlyoutClosed = true; focused.querySelector('[data-ed-area]').focus(); keepFlyoutClosed = false; }
  });
  wideQuery.addEventListener('change', applyNavMode);
  railQuery.addEventListener('change', applyNavMode);
  applyNavMode();
  // Preserve unpaid-order, stock and low-ad-credit awareness when an area is closed.
  // Name the account(s) behind the ad budget alert, as the boards do ("ZERO Shopee reached its
  // Rp 500.000 credit threshold"). Read once per page, only while the alert is on.
  let budgetDetails = null;
  const describeBudget = async () => {
    if (budgetDetails) return;
    budgetDetails = 'loading';
    try {
      const payload = await sharedCreditAlertStatus(() => fetch('/api/ads/?action=credit_alert_status', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error(`HTTP ${response.status}`)))));
      const names = { 'jenang-gemi-shopee': 'Jenang Gemi', 'zero-shopee': 'ZERO', 'zfit-shopee': 'ZFIT' };
      const low = (Array.isArray(payload.accounts) ? payload.accounts : []).filter(account => account.credit_alert_active);
      if (!low.length) return;
      const label = account => `${account.company || names[account.account_key] || String(account.account_key || 'Shopee').replace(/-shopee$/, '')} Shopee`;
      const rupiah = value => 'Rp ' + Math.round(Number(value) || 0).toLocaleString('id-ID');
      const text = low.length === 1
        ? `${label(low[0])} reached its ${low[0].credit_alert_threshold ? rupiah(low[0].credit_alert_threshold) + ' ' : ''}credit threshold. Ads pause when it runs out.`
        : `${new Intl.ListFormat('en', { type: 'conjunction' }).format(low.map(label))} reached their credit thresholds. Ads pause when credit runs out.`;
      budgetAlert.querySelector('[data-ed-budget-text]').textContent = text;
      // The phone alert (PhoneOverview board): "ZERO Shopee ad credit low", what is left and, when
      // the alert data carries today's spend, roughly when it runs out at today's pace.
      const outAround = account => {
        const spent = Number(account.spent_today);
        const left = Number(account.balance?.total_balance);
        if (!(spent > 0) || !(left >= 0)) return '';
        const now = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Jakarta' }));
        const hoursSoFar = now.getHours() + now.getMinutes() / 60;
        if (hoursSoFar < 1) return '';
        const out = new Date(now.getTime() + (left / (spent / hoursSoFar)) * 3600000);
        if (out.getDate() !== now.getDate()) return '';
        return ` · out around ${String(out.getHours()).padStart(2, '0')}.${String(out.getMinutes()).padStart(2, '0')}`;
      };
      const phoneTitle = budgetAlert.querySelector('[data-ed-budget-phone-title]');
      const phoneText = budgetAlert.querySelector('[data-ed-budget-phone-text]');
      if (phoneTitle) phoneTitle.textContent = low.length === 1 ? `${label(low[0])} ad credit low` : `${low.length} Shopee ad accounts low on credit`;
      if (phoneText) phoneText.textContent = low.length === 1
        ? `${rupiah(low[0].balance?.total_balance)} left${outAround(low[0])}`
        : low.map(account => `${account.company || names[account.account_key] || 'Shopee'} ${rupiah(account.balance?.total_balance)}`).join(' · ') + ' left';
      const who = rail.querySelector('[data-ed-budget-who]');
      // One line in the sidebar (everything there stays visible): the account, or how many.
      if (who) who.textContent = low.length === 1 ? label(low[0]) : `${low.length} Shopee accounts`;
      const budgetLink = rail.querySelector('[data-ed-budget-link]');
      if (budgetLink) budgetLink.title = `${low.length === 1 ? label(low[0]) : `${low.length} Shopee accounts`}: review the ad budget`;
      budgetDetails = 'done';
    } catch (_) { budgetDetails = null; }
  };
  const syncAlerts = () => {
    const lowCredit = rail.querySelector('[data-ed-page="ads"]')?.classList.contains('is-credit-alert') || false;
    budgetAlert.hidden = !lowCredit;
    const budgetLink = rail.querySelector('[data-ed-budget-link]');
    if (budgetLink) budgetLink.hidden = !lowCredit;
    if (lowCredit) describeBudget();
    const growth = rail.querySelector('[data-ed-area="growth"]');
    // Staff without this area have no such row in their menu.
    growth?.classList.toggle('has-budget-alert', lowCredit);
    growth?.setAttribute('aria-label', lowCredit ? 'Growth — ad credit threshold reached' : 'Growth');
    for (const [area,selector,flag] of [['sales','[data-ed-page="orders"]','has-unpaid-direct-order'],['growth','[data-ed-page="ads"]','is-credit-alert'],['products','[data-ed-page="inventory"]','has-critical-dot']]) {
      rail.querySelector(`[data-ed-area="${area}"]`)?.classList.toggle('has-alert', rail.querySelector(selector)?.classList.contains(flag) || false);
    }
  };
  for (const selector of ['[data-ed-page="orders"]','[data-ed-page="ads"]','[data-ed-page="inventory"]']) {
    const source = rail.querySelector(selector);
    if (source) new MutationObserver(syncAlerts).observe(source,{attributes:true,attributeFilter:['class']});
  }
  syncAlerts();
  const toggle = document.querySelector('[data-admin-rail-toggle]');
  const moreButton = document.querySelector('[data-mobile-nav-more]');
  // The dashboard wires its own tab bar (admin.js); standalone pages open the drawer from "More" here.
  if (!document.querySelector('[data-admin-dashboard]')) moreButton?.addEventListener('click', () => toggle?.click());
  const tabbar = document.querySelector('.admin-mobile-tabbar');
  const mobileQuery = matchMedia('(max-width: 767px)');
  let wasMobileOpen = false;
  let hostWasInert = false;
  const syncMobile = () => {
    const open = mobileQuery.matches && document.body.classList.contains('admin-rail-open');
    const focusWasInside = rail.contains(document.activeElement);
    rail.inert = mobileQuery.matches && !open;
    moreButton?.setAttribute('aria-expanded', String(open));
    if (open && !wasMobileOpen) {
      hostWasInert = host?.inert || false;
      if (host) host.inert = true;
      if (tabbar) tabbar.inert = true;
      rail.querySelector('.ed-brand')?.focus();
    }
    if (!open && wasMobileOpen) {
      if (host) host.inert = hostWasInert;
      if (tabbar) tabbar.inert = false;
      if (mobileQuery.matches && (focusWasInside || document.activeElement === toggle)) (moreButton?.getClientRects().length ? moreButton : toggle)?.focus();
    }
    wasMobileOpen = open;
  };
  document.addEventListener('keydown', event => {
    if (event.key !== 'Tab' || !wasMobileOpen || dialog.open) return;
    const controls = [...rail.querySelectorAll('a,button,input')].filter(el => el.offsetParent !== null);
    controls.push(toggle);
    const first = controls[0], last = controls[controls.length-1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });
  new MutationObserver(syncMobile).observe(document.body,{attributes:true,attributeFilter:['class']});
  mobileQuery.addEventListener('change',syncMobile); syncMobile();
  dialog.addEventListener('close', () => { if (mobileQuery.matches && rail.inert) (moreButton?.getClientRects().length ? moreButton : toggle)?.focus(); });
}
