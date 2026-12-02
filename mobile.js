// Progressive mobile improvements shared by every native dashboard page.
const mobileQuery = matchMedia('(max-width: 1024px)');
const tableRegions = new Map();
let pending = false;

const updateTables = () => {
  pending = false;
  if (mobileQuery.matches) {
    document.querySelectorAll('table').forEach(table => {
      if (!table.getClientRects().length) return;
      let container = table.parentElement;
      while (container && container !== document.body) {
        const overflow = getComputedStyle(container).overflowX;
        if (/auto|scroll/.test(overflow)) break;
        container = container.parentElement;
      }
      if (!container || container === document.body || tableRegions.has(container)) return;
      const hint = document.createElement('p');
      hint.className = 'ed-table-scroll-hint';
      hint.textContent = 'Swipe left or right to see all columns.';
      hint.setAttribute('aria-hidden', 'true');
      hint.hidden = true;
      container.before(hint);
      tableRegions.set(container, {hint, tabindex: container.getAttribute('tabindex')});
    });
  }
  tableRegions.forEach(({hint, tabindex}, container) => {
    if (!container.isConnected) { hint.remove(); tableRegions.delete(container); return; }
    const scrollable = mobileQuery.matches && container.getClientRects().length > 0 && container.scrollWidth > container.clientWidth + 2;
    if (hint.hidden === scrollable) hint.hidden = !scrollable;
    container.classList.toggle('ed-scroll-region', scrollable);
    if (scrollable && tabindex === null) container.tabIndex = 0;
    else if (!scrollable && tabindex === null) container.removeAttribute('tabindex');
  });
};
const scheduleTables = () => {
  if (!pending) { pending = true; requestAnimationFrame(updateTables); }
};
new MutationObserver(records => {
  if (records.some(record => record.type === 'childList' || record.attributeName === 'hidden' || record.attributeName === 'data-active-view')) scheduleTables();
}).observe(document.body, {subtree:true, childList:true, attributes:true, attributeFilter:['hidden', 'data-active-view']});
window.addEventListener('resize', scheduleTables);
mobileQuery.addEventListener('change', scheduleTables);
scheduleTables();

// App bars must not sit over a form while the on-screen keyboard is open.
const updateKeyboard = () => {
  const viewport = window.visualViewport;
  const editing = document.activeElement?.matches('input, textarea, [contenteditable="true"]');
  document.body.classList.toggle('ed-keyboard-open', Boolean(mobileQuery.matches && editing && viewport && viewport.scale === 1 && viewport.height < innerHeight * .75));
};
window.visualViewport?.addEventListener('resize', updateKeyboard);
document.addEventListener('focusin', updateKeyboard);
document.addEventListener('focusout', updateKeyboard);
mobileQuery.addEventListener('change', updateKeyboard);

// Non-native drawers share the page's stacking contexts; keep app bars out of
// their hit targets while their existing controllers own opening and closing.
const updateDialogs = () => {
  const open = [...document.querySelectorAll('dialog[open], [role="dialog"]')].some(element =>
    !element.closest('[hidden], [aria-hidden="true"]') && element.getClientRects().length > 0 && getComputedStyle(element).visibility !== 'hidden'
  );
  if (document.body.classList.contains('ed-dialog-open') !== open) document.body.classList.toggle('ed-dialog-open', open);
};
new MutationObserver(updateDialogs).observe(document.body, {subtree:true, childList:true, attributes:true, attributeFilter:['hidden', 'open', 'aria-hidden', 'class']});
updateDialogs();

// Phone tab bar: the four tabs of the phone boards (Overview, Orders, New order, Money). Standalone
// pages print them (admin-nav.php); the dashboard's own bar is reshaped here, keeping its two view
// buttons so admin.js still switches views in place. Every other page is in the menu.
const tabbar = document.querySelector('.admin-mobile-tabbar:not([data-ed-tabs])');
const overviewTab = tabbar?.querySelector('[data-view-switch="overview"]');
const ordersTab = tabbar?.querySelector('[data-view-switch="orders"]');
if (tabbar && overviewTab && ordersTab) {
  const icons = {
    overview: '<path d="M5 5h5v5H5zM14 5h5v5h-5zM5 14h5v5H5zM14 14h5v5h-5z"/>',
    orders: '<path d="M6 4h12v16H6zM9 8h6M9 12h6M9 16h4"/>',
    plus: '<path d="M12 6v12M6 12h12"/>',
    money: '<path d="M5 7.5h12.5a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6.5A1.5 1.5 0 0 1 5.5 5H16M16 13.25h.01"/>'
  };
  const relabel = (element, key, label, icon) => {
    element.dataset.edTab = key;
    element.removeAttribute('aria-label');
    element.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icon}</svg><span>${label}</span>`;
    return element;
  };
  const link = (key, href, label, icon) => {
    const a = document.createElement('a');
    a.className = 'admin-mobile-tab';
    a.href = href;
    return relabel(a, key, label, icon);
  };
  tabbar.replaceChildren(
    relabel(overviewTab, 'overview', 'Overview', icons.overview),
    relabel(ordersTab, 'orders', 'Orders', icons.orders),
    link('new-order', '/whatsapp-orders/', 'New order', icons.plus),
    link('money', '/profit-loss/', 'Money', icons.money)
  );
  tabbar.dataset.edTabs = '4';
  tabbar.setAttribute('aria-label', 'Main');
}

// Range sliders fill the track up to the thumb (Controls board); base.css draws the fill from this.
const fillRange = input => {
  const min = Number(input.min || 0), max = Number(input.max || 100);
  input.style.setProperty('--ed-range-fill', `${max > min ? ((Number(input.value) - min) / (max - min)) * 100 : 0}%`);
};
document.addEventListener('input', event => { if (event.target instanceof HTMLInputElement && event.target.type === 'range') fillRange(event.target); });
new MutationObserver(() => document.querySelectorAll('input[type="range"]').forEach(fillRange)).observe(document.body, {childList: true, subtree: true});
document.querySelectorAll('input[type="range"]').forEach(fillRange);
