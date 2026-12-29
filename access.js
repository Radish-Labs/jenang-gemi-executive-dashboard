// For Staff only: a page shows what the own access levels allow (staff-access.php). The server refuses the rest anyway.
// #ed-access brings the pages that are closed for this person, and whether this page may only be looked at.

const access = JSON.parse(document.getElementById('ed-access').textContent);
const closed = new Set(access.closed);

// On a page that somebody may only look at, a button that changes something goes away. Its word tells what it does.
const WORK = /^(\+ ?)?(add|new|create|save|delete|remove|edit|change|confirm|pay|record|void|approve|deny|reject|accept|arrange|sync|set|mark|upload|unlock|activate|resolve|adjust|archive|restore|count cash|reconcile|open accounting settings|order low stock|buy overflow|copy as new|backtrack|cancel order|take out|simpan|hapus|tambah|ubah|buat|bayar|setujui|tolak|batalkan|unggah)\b/i;
const FILTER = 'nav, th, [role="tablist"], [role="radiogroup"], .ed-seg, [aria-pressed], [class*="toggle-pill"], [class*="filter"], [class*="tab"]:not([class*="table"])';

const address = (link) => {
  const url = new URL(link.href, location.href);
  if (url.origin !== location.origin) return '';
  const path = url.pathname.replace(/index\.php$/, '');
  return path === '/dashboard/' ? `${path}?view=${url.searchParams.get('view') || 'overview'}` : path;
};

const looksLikeButton = (link) => link.closest('nav, menu, [role="menu"]') || /btn|button|tab|card|chip|action|cta|door/i.test(link.className);

const tidy = (part) => {
  const all = (selector) => [...(part.matches?.(selector) ? [part] : []), ...part.querySelectorAll(selector)];
  all('a[href]').forEach((link) => {
    if (!closed.has(address(link))) return;
    // A button is of no use any more. A name in a table still says something, only without the link.
    if (looksLikeButton(link)) link.classList.add('ed-no-access');
    else link.removeAttribute('href');
  });
  all('[data-view-switch], [data-dashboard-view-link]').forEach((item) => {
    if (closed.has(`/dashboard/?view=${item.dataset.viewSwitch || item.dataset.dashboardViewLink}`)) item.classList.add('ed-no-access');
  });
  if (access.look) all('button, a[href], [role="button"], input[type="submit"]').forEach((item) => {
    const word = (item.textContent.trim() || item.getAttribute('aria-label') || item.value || item.title || '').trim();
    if (WORK.test(word) && !item.closest(FILTER)) item.classList.add('ed-no-access');
  });
};

tidy(document.body);
new MutationObserver((changes) => changes.forEach((change) => {
  if (change.type === 'attributes') tidy(change.target);
  else change.addedNodes.forEach((node) => { if (node.nodeType === 1) tidy(node); });
})).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['href'] });

if (access.look) {
  const title = document.querySelector('.admin-topbar h1');
  if (title) {
    const pill = document.createElement('span');
    pill.className = 'ed-pill ed-look-pill';
    pill.textContent = 'Look only';
    pill.title = 'Your access level is for looking. An Admin can change that.';
    title.after(pill);
  }
}
