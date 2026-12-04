document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.querySelector('[data-billing-notification-toggle]');
  const drawer = document.querySelector('[data-billing-notification-drawer]');
  const list = document.querySelector('[data-billing-notification-list]');
  if (!(toggle instanceof HTMLButtonElement) || !(drawer instanceof HTMLElement) || !(list instanceof HTMLElement)) return;

  const endpoint = toggle.dataset.billingEndpoint || '/api/partner-billing/';
  const count = document.querySelector('[data-billing-notification-count]');
  const summary = document.querySelector('[data-billing-notification-summary]');
  const close = document.querySelector('[data-billing-notification-close]');
  const back = document.querySelector('[data-billing-notification-back]');
  const backdrop = document.querySelector('[data-billing-notification-backdrop]');
  const mode = document.querySelector('[data-billing-notification-mode]');
  const state = { open: false, loading: false, events: [], selectedId: '', feedback: null, filter: 'all' };
  // Store read markers only, never payment proofs or notification payloads.
  const readKey = 'executive-notifications-read-v1';
  let readMarkers = {};
  try { const stored = JSON.parse(localStorage.getItem(readKey) || '{}'); if (stored && typeof stored === 'object' && !Array.isArray(stored)) readMarkers = stored; } catch (_) {}
  const readVersion = event => `${event.status || 'pending'}:${event.updated_at || event.created_at || ''}`;
  const isNew = event => Object.prototype.hasOwnProperty.call(readMarkers, event.id)
    ? readMarkers[event.id] !== readVersion(event) : event.action_required !== false;
  const markRead = events => {
    events.forEach(event => { readMarkers[event.id] = readVersion(event); });
    try { localStorage.setItem(readKey, JSON.stringify(readMarkers)); } catch (_) {}
  };
  const visibleEvents = () => state.filter === 'new' ? state.events.filter(isNew) : state.events;
  // Drawer layout from the Notifications board: title and "3 new" on the left, Mark all read and
  // close on the right, then All / New as a segmented control with a sliding highlight.
  const toolbar = document.createElement('div');
  toolbar.className = 'ed-notification-tools';
  toolbar.innerHTML = '<div role="group" aria-label="Show"><span class="ed-notification-slide" aria-hidden="true"></span><button type="button" data-notification-filter="all" aria-pressed="true">All<span data-notification-all-count>0</span></button><button type="button" data-notification-filter="new" aria-pressed="false">New<span data-notification-new-count>0</span></button></div>';
  list.before(toolbar);
  const markReadButton = document.createElement('button');
  markReadButton.type = 'button';
  markReadButton.className = 'ed-notification-mark-read';
  markReadButton.dataset.notificationMarkRead = '';
  markReadButton.textContent = 'Mark all read';
  const head = drawer.querySelector('.admin-notification-head');
  // Mark all read sits beside close in the drawer (Notifications board) and at the end of the
  // filter row on a phone, where the inbox is a page under the usual header (PhoneNotifications).
  const phoneQuery = matchMedia('(max-width: 767px)');
  const placeMarkRead = () => { if (phoneQuery.matches || !head || !close) toolbar.append(markReadButton); else head.insertBefore(markReadButton, close); };
  placeMarkRead();
  phoneQuery.addEventListener('change', placeMarkRead);
  const heading = head?.querySelector('h2');
  if (back) back.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>';
  drawer.inert = true;
  drawer.setAttribute('aria-modal', 'true');

  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const money = (value) => `Rp ${Math.round(Number(value || 0)).toLocaleString('id-ID')}`;
  const shortDate = (value) => {
    const date = new Date(String(value || '').replace(' ', 'T') + (String(value || '').includes('Z') ? '' : 'Z'));
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }).format(date);
  };
  const relativeTime = (value) => {
    const date = new Date(String(value || '').replace(' ', 'T') + (String(value || '').includes('Z') ? '' : 'Z'));
    if (Number.isNaN(date.getTime())) return '';
    const seconds = Math.max(0, Math.round((Date.now() - date.getTime()) / 1000));
    if (seconds < 60) return 'now';
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h`;
    return `${Math.floor(seconds / 86400)}d`;
  };

  const request = async (options = {}) => {
    const url = new URL(options.url || `${endpoint}?action=notifications&_ts=${Date.now()}`, window.location.href);
    if (url.pathname === '/api/partner-billing/') url.searchParams.set('history', '1');
    const response = await fetch(url, {
      method: options.method || 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'application/json', ...(options.headers || {}) },
      body: options.body
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
    return payload;
  };

  const paymentTitle = (event) => `${event.partner_name} paid their ${event.period_type === 'calendar_month' ? 'monthly' : 'calendar-week'} bill ${event.period_label}`;
  const disputeTitle = (event) => event.dispute_type === 'price'
    ? `${event.partner_name} proposed new prices for ${event.items?.length || 0} orders`
    : `${event.partner_name} disputed ${event.items?.length || 0} orders on ${event.period_label}`;
  const eventTitle = (event) => {
    if (event.type === 'payment') return paymentTitle(event);
    if (event.type === 'dispute') return disputeTitle(event);
    if (event.type === 'balance_deposit') return `${event.partner_name} requested a balance deposit`;
    if (event.type === 'stock_order') return `${event.partner_name} placed a stock order`;
    return `${event.partner_name || 'Partner'} needs review`;
  };
  const eventSubtitle = (event) => {
    if (event.action_required === false) return `Completed · ${String(event.status || 'reviewed').replaceAll('_', ' ')}`;
    if (event.type === 'payment') return 'Check proof of payment';
    if (event.type === 'dispute') return event.dispute_type === 'price' ? 'Review the proposed prices' : 'Review the claimed paid orders';
    if (event.type === 'balance_deposit') return event.status === 'investigating' ? 'Investigation in progress' : 'Verify proof and approve the balance';
    if (event.type === 'stock_order') return `${event.items?.length || 0} products · arrange shipment and upload label`;
    return 'Open review';
  };

  const eventVersion = (event) => JSON.stringify(event) + (event ? String(isNew(event)) : '');
  // One row per event, as on the board: an icon tile (with a red dot while unread), who, what,
  // the next step in its status colour, and how long ago. Actions live in the opened item.
  const rowIcons = {
    money: 'M4 7h16v10H4zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM7 10v4M17 10v4',
    flag: 'M5 21V4h11l-2 4 2 4H5',
    tag: 'M4 4h8l8 8-8 8-8-8zM8.5 8.5h.01',
    label: 'M7 3h7l4 4v14H7zM14 3v5h5M10 13h5M10 17h5',
    check: 'M5 12.5 10 17l9-10'
  };
  const proposedTotal = event => (event.items || []).reduce((sum, item) => sum + Number(item.proposed_amount || 0), 0);
  const rowWhat = (event) => {
    const n = event.items?.length || 0;
    if (event.type === 'payment') return `${event.period_type === 'calendar_month' ? 'Monthly' : 'Weekly'} bill ${event.period_label || ''} · ${money(event.amount)}`;
    if (event.type === 'dispute' && event.dispute_type === 'price') return `Proposed new prices for ${n} order${n === 1 ? '' : 's'} · ${money(event.amount)} → ${money(proposedTotal(event))}`;
    if (event.type === 'dispute') return `Dispute · ${event.reason ? event.reason : `${n} order${n === 1 ? '' : 's'} on ${event.period_label || ''}`}`;
    if (event.type === 'balance_deposit') return `Deposit ${money(event.amount)} · proof uploaded`;
    if (event.type === 'stock_order') return `Stock order · ${n} product${n === 1 ? '' : 's'} · ${money(event.amount)}`;
    return money(event.amount);
  };
  // Row copy as the boards word it: the phone board shortens some lines, so the words only the
  // desktop drawer shows are wrapped in .ed-wide (and the phone's own in .ed-narrow).
  const wide = text => `<span class="ed-wide">${escapeHtml(text)}</span>`;
  const narrow = text => `<span class="ed-narrow">${escapeHtml(text)}</span>`;
  const rowWhatHtml = (event) => {
    const n = event.items?.length || 0;
    if (event.type === 'dispute' && event.dispute_type === 'price') return `${wide('Proposed new')}${narrow('New')} prices for ${n} order${n === 1 ? '' : 's'}`;
    if (event.type === 'balance_deposit') return `Deposit ${escapeHtml(money(event.amount))}${wide(' · proof uploaded')}`;
    return escapeHtml(rowWhat(event));
  };
  const rowNextHtml = (event) => {
    if (event.action_required !== false && (event.status === 'investigating')) return `${wide('Investigation in progress')}${narrow('Investigating')}`;
    if (event.action_required !== false && event.type === 'balance_deposit') return `Verify proof and approve${wide(' the balance')}`;
    if (event.action_required !== false && event.type === 'dispute' && event.dispute_type === 'price') return `Review the${wide(' proposed')} prices`;
    return escapeHtml(eventSubtitle(event));
  };
  const rowTone = (event) => {
    if (event.action_required === false || event.status === 'investigating') return 'is-muted';
    if (event.type === 'stock_order') return 'is-cyan';
    return 'is-amber';
  };
  const rowIcon = (event) => event.action_required === false ? rowIcons.check
    : event.type === 'dispute' ? (event.dispute_type === 'price' ? rowIcons.tag : rowIcons.flag)
    : event.type === 'stock_order' ? rowIcons.label : rowIcons.money;
  const listRowMarkup = (event, index) => `
      <article class="admin-billing-notification-row is-${escapeHtml(event.type)}${isNew(event) ? ' is-new' : ''}" style="--billing-row-index:${Math.min(index, 12)}" data-billing-event-id="${escapeHtml(event.id)}">
        <button type="button" class="admin-billing-notification-main" data-billing-select="${escapeHtml(event.id)}">
          <span class="ed-note-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="${rowIcon(event)}"></path></svg>${isNew(event) ? '<i></i>' : ''}</span>
          <span class="admin-billing-notification-copy">
            <strong>${escapeHtml(event.partner_name || 'Partner')}</strong>
            <span>${rowWhatHtml(event)}</span>
            <small class="${rowTone(event)}"><i aria-hidden="true"></i><span>${rowNextHtml(event)}</span></small>
          </span>
          <span class="ed-note-time" data-billing-relative-time>${escapeHtml(relativeTime(event.created_at))}</span>
          ${isNew(event) ? '<span class="ed-sr">New</span>' : ''}
        </button>
      </article>`;
  const groupMarkup = () => `<div class="ed-notification-group" data-billing-group><span>Partners</span><small>Billing and disputes</small></div>`;

  const listMarkup = () => {
    if (!visibleEvents().length) {
      return `<p class="admin-notification-empty admin-billing-empty">${state.filter === 'new' ? 'No new notifications. Older items are in All.' : 'No notifications yet. Partner payments, deposits and disputes appear here.'}</p>`;
    }
    return groupMarkup() + visibleEvents().map(listRowMarkup).join('');
  };

  // Opened items in the Notifications board's language (its deposit view): a summary card with
  // the amount in mono, the proof in a framed preview, any review fields, then the actions pinned
  // to the bottom — the red-outlined refusal on the left and the solid primary action filling the
  // rest. Payments, disputes, stock orders and completed items keep their own actions (the board
  // draws only the deposit) in that same language.
  const summaryMarkup = (label, amount, meta, metaStrong = '') => `<div class="ed-nd-sum"><span>${escapeHtml(label)}<b>${amount}</b></span>${meta || metaStrong ? `<span>${escapeHtml(meta)}${metaStrong ? `<b>${escapeHtml(metaStrong)}</b>` : ''}</span>` : ''}</div>`;
  const proofMarkup = (event, label) => {
    const proof = event.proof || {};
    if (!proof.url) return '';
    const isPdf = proof.mime_type === 'application/pdf';
    return `<div class="ed-nd-proof is-${isPdf ? 'pdf' : 'image'}">${isPdf
      ? `<object data="${escapeHtml(proof.url)}" type="application/pdf"><a href="${escapeHtml(proof.url)}" target="_blank" rel="noopener">Open ${escapeHtml(label.toLowerCase())}</a></object>`
      : `<a href="${escapeHtml(proof.url)}" target="_blank" rel="noopener" title="Open ${escapeHtml(label.toLowerCase())} full size"><img src="${escapeHtml(proof.url)}" alt="${escapeHtml(label)} from ${escapeHtml(event.partner_name)}"></a>`}</div>`;
  };
  const errorMarkup = '<p class="admin-billing-detail-error ed-nd-error" data-billing-detail-error role="alert" hidden></p>';
  const sentAt = event => { const at = shortDate(event.created_at); return at ? `Sent ${at}` : ''; };

  const paymentDetail = (event) => `
      <article class="admin-billing-detail ed-nd" data-billing-record="${Number(event.record_id)}">
        ${summaryMarkup(`${event.period_type === 'calendar_month' ? 'Monthly' : 'Weekly'} bill paid`, escapeHtml(money(event.amount)), sentAt(event), event.period_label || '')}
        ${proofMarkup(event, 'Payment proof')}
        ${errorMarkup}
        <div class="ed-nd-actions">
          <button type="button" class="ed-nd-primary" data-billing-action="confirm_payment" data-record-id="${Number(event.record_id)}">Confirm payment</button>
        </div>
      </article>`;

  const disputeProductMarkup = (item, line) => `
    <label class="ed-nd-line">
      <span><strong>${escapeHtml(line.label || line.sku_code || 'Product')}</strong><small>${Number(line.quantity || 1)} units${line.sku_code ? ` · ${escapeHtml(line.sku_code)}` : ''}</small></span>
      <span class="ed-nd-price"><del>${escapeHtml(money(line.original_unit_price || 0))}</del><i aria-hidden="true">→</i><span class="ed-nd-money"><em>Rp</em><input type="number" min="0" max="1000000000000" step="1" value="${Math.max(0, Math.round(Number(line.proposed_unit_price ?? line.original_unit_price ?? 0)))}" data-billing-adjust-price data-order-id="${escapeHtml(item.order_id)}" data-line-index="${Number(line.line_index || 0)}" aria-label="New unit price for ${escapeHtml(line.label || line.sku_code || 'this product')}" required></span></span>
    </label>`;

  const disputeDetail = (event) => {
    const price = event.dispute_type === 'price';
    const n = event.items?.length || 0;
    return `
    <article class="admin-billing-detail ed-nd" data-billing-record="${Number(event.record_id)}">
      ${summaryMarkup(price ? 'Proposed prices' : 'Disputed', price ? `${escapeHtml(money(event.amount))}<i aria-hidden="true">→</i>${escapeHtml(money(proposedTotal(event)))}` : escapeHtml(money(event.amount)), event.period_label || '', `${n} order${n === 1 ? '' : 's'}`)}
      <section class="ed-nd-field"><span>Partner’s explanation</span><p>${escapeHtml(event.reason || 'No explanation given.')}</p></section>
      <form class="ed-nd-form" data-billing-adjust-form>
        <section class="ed-nd-field"><span>Orders · prices you can correct</span>
          ${(event.items || []).map((item) => `<article class="ed-nd-order"><header><strong>${escapeHtml(item.order_id)}</strong><b>${escapeHtml(money(item.amount))}${price ? ` <i aria-hidden="true">→</i> ${escapeHtml(money(item.proposed_amount))}` : ''}</b></header>${item.description ? `<p>${escapeHtml(item.description)}</p>` : ''}<small>${escapeHtml(item.platform || 'Other')} · ${Number(item.units || 0)} units${item.customer_name ? ` · ${escapeHtml(item.customer_name)}` : ''}</small>${(item.price_lines || []).map((line) => disputeProductMarkup(item, line)).join('')}</article>`).join('')}
        </section>
        <button type="submit" class="ed-nd-quiet">Apply adjusted prices</button>
      </form>
      <form class="ed-nd-form ed-nd-reject" data-billing-reject-form id="ed-nd-reject-${Number(event.record_id)}" hidden>
        <label class="ed-nd-field"><span>Reason the partner will see</span><textarea name="reason" rows="3" maxlength="4000" placeholder="What finance found, so the partner can reconcile it" required></textarea></label>
        <div class="ed-nd-file">
          <input type="file" name="evidence" accept="image/png,image/jpeg,image/webp,.png,.jpg,.jpeg,.webp" data-billing-evidence hidden>
          <button type="button" class="ed-nd-quiet" data-billing-choose-evidence>Add screenshot</button>
          <small data-billing-evidence-name>Optional · PNG, JPG or WebP</small>
        </div>
      </form>
      ${errorMarkup}
      <div class="ed-nd-actions is-reversed">
        <button type="button" class="ed-nd-primary" data-billing-action="accept_dispute" data-record-id="${Number(event.record_id)}">${price ? 'Accept proposed prices' : 'Accept and remove orders'}</button>
        <button type="button" class="ed-nd-danger" data-billing-reject-open="ed-nd-reject-${Number(event.record_id)}" data-reject-label="Send rejection">Reject dispute</button>
      </div>
    </article>`;
  };

  const stockDetail = (event) => {
    const n = event.items?.length || 0;
    if (event.type === 'stock_order') return `<article class="admin-billing-detail ed-nd">
      ${summaryMarkup('Stock order', escapeHtml(money(event.amount)), sentAt(event), `${n} product${n === 1 ? '' : 's'} · paid from balance`)}
      <section class="ed-nd-field"><span>Products to ship</span>${(event.items || []).map(item => `<div class="ed-nd-order is-row"><span><strong>${escapeHtml(item.sku_label || item.product || item.sku_code)}</strong><small>${item.sku_code ? `${escapeHtml(item.sku_code)} · ` : ''}${Number(item.quantity || 0)} units</small></span><b>${escapeHtml(money(item.line_revenue || 0))}</b></div>`).join('')}</section>
      <div class="ed-nd-actions"><a class="ed-nd-primary" href="${escapeHtml(event.detail_url)}">Open partner activity</a></div></article>`;
    // A deposit: the claimed amount can be corrected before approving; Reject and Investigate
    // each ask for the note the partner will see first, as Reject does on the board.
    return `<article class="admin-billing-detail ed-nd" data-billing-record="${Number(event.record_id)}">
      <form class="ed-nd-form" data-stock-deposit-form>
        <label class="ed-nd-sum is-edit" title="Correct the amount before approving if the transfer differs"><span>Deposit claimed<span class="ed-nd-money is-big"><em>Rp</em><input type="text" inputmode="decimal" name="amount" value="${escapeHtml(Number(event.amount || 0).toLocaleString('id-ID'))}" aria-label="Amount to credit" autocomplete="off" required></span></span><span>${escapeHtml(sentAt(event))}${event.status === 'investigating' ? '<b>Under investigation</b>' : ''}</span></label>
        ${proofMarkup(event, 'Transfer proof')}
        <label class="ed-nd-field ed-nd-note" hidden><span data-note-label>Reason the partner will see</span><textarea name="note" rows="3" maxlength="1000" placeholder="Transfer not found on the bank statement"></textarea></label>
      </form>
      <a class="ed-nd-link" href="${escapeHtml(event.detail_url)}">Open partner activity</a>
      ${errorMarkup}
      <div class="ed-nd-actions">
        <button type="button" class="ed-nd-danger" data-stock-action="reject_deposit" data-record-id="${Number(event.record_id)}" data-note-step="Reason the partner will see" data-reject-label="Send rejection">Reject</button>
        <button type="button" class="ed-nd-quiet" data-stock-action="investigate_deposit" data-record-id="${Number(event.record_id)}" data-note-step="Note for the partner" data-reject-label="Save investigation">Investigate</button>
        <button type="button" class="ed-nd-primary" data-stock-action="approve_deposit" data-record-id="${Number(event.record_id)}">Approve balance</button>
      </div>
    </article>`;
  };

  const historyDetail = event => `<article class="admin-billing-detail ed-nd ed-notification-history">
    ${summaryMarkup(eventTitle(event).replace(`${event.partner_name} `, '').replace(/^./, c => c.toUpperCase()), escapeHtml(money(event.amount)), shortDate(event.updated_at || event.created_at), eventSubtitle(event))}
    ${proofMarkup(event, 'Payment proof')}
    <div class="ed-nd-actions"><a class="ed-nd-primary" href="${escapeHtml(event.detail_url || '/partner-profiles/')}">Open partner activity</a></div></article>`;

  const feedbackMarkup = () => `<div class="admin-billing-feedback" role="status"><span class="ed-note-done${/reject/i.test(state.feedback?.title || '') ? ' is-muted' : ''}" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="${/reject/i.test(state.feedback?.title || '') ? 'M6 6l12 12M18 6 6 18' : 'M5 12.5 10 17l9-10'}"/></svg></span><strong>${escapeHtml(state.feedback?.title || 'Review complete')}</strong><p>${escapeHtml(state.feedback?.message || 'The record was updated.')}</p><button type="button" class="admin-ghost-btn" data-billing-notification-done>Back to notifications</button></div>`;

  const bindAvatarFallbacks = () => {
    list.querySelectorAll('[data-billing-avatar-image]').forEach((image) => {
      if (image.dataset.billingAvatarBound === 'true') return;
      image.dataset.billingAvatarBound = 'true';
      const fallback = image.parentElement?.querySelector('[data-billing-avatar-fallback]');
      const showFallback = () => { image.hidden = true; if (fallback instanceof HTMLElement) fallback.hidden = false; };
      if (!(image instanceof HTMLImageElement) || !image.getAttribute('src')) showFallback();
      else {
        if (fallback instanceof HTMLElement) fallback.hidden = true;
        image.addEventListener('error', showFallback, { once: true });
      }
    });
  };

  const renderChrome = () => {
    const selected = state.events.find((event) => event.id === state.selectedId) || null;
    const unread = state.events.filter(isNew).length;
    if (count instanceof HTMLElement) {
      count.hidden = unread === 0;
      count.textContent = unread > 99 ? '99+' : String(unread);
    }
    toggle.setAttribute('aria-label', unread ? `Notifications, ${unread} new` : 'Notifications');
    toggle.title = unread ? `Notifications, ${unread} new` : 'Notifications';
    toolbar.hidden = Boolean(selected || state.feedback);
    markReadButton.hidden = Boolean(selected || state.feedback);
    toolbar.querySelector('[data-notification-new-count]').textContent = String(unread);
    toolbar.querySelector('[data-notification-all-count]').textContent = String(state.events.length);
    toolbar.classList.toggle('is-new', state.filter === 'new');
    markReadButton.disabled = unread === 0;
    toolbar.querySelectorAll('[data-notification-filter]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.notificationFilter === state.filter)));
    if (summary instanceof HTMLElement) summary.textContent = state.events.length ? `${state.events.length} notification${state.events.length === 1 ? '' : 's'}` : 'No notifications';
    if (back instanceof HTMLButtonElement) back.hidden = !selected && !state.feedback;
    document.body.classList.toggle('ed-notification-detail', state.open && Boolean(selected || state.feedback));
    if (heading) heading.textContent = selected ? detailTitle(selected) : (state.feedback ? '' : 'Notifications');
    if (mode instanceof HTMLElement) mode.textContent = selected
      ? `${selected.partner_name || 'Partner'} · ${selected.type === 'balance_deposit' ? 'partner balance' : selected.period_label || eventSubtitle(selected)}`
      : (state.feedback ? '' : `${unread} new`);
  };
  const detailTitle = (event) => {
    if (event.action_required === false) return 'Completed';
    if (event.type === 'payment') return 'Payment to confirm';
    if (event.type === 'dispute') return event.dispute_type === 'price' ? 'Prices to review' : 'Dispute to review';
    if (event.type === 'balance_deposit') return 'Deposit to review';
    if (event.type === 'stock_order') return 'Stock order to ship';
    return 'Notification';
  };

  const reconcileList = () => {
    renderChrome();
    if (!visibleEvents().length) {
      if (!list.querySelector('.admin-billing-empty') || list.children.length !== 1) list.innerHTML = listMarkup();
      return;
    }

    list.querySelectorAll(':scope > :not([data-billing-event-id]):not([data-billing-group])').forEach((node) => node.remove());
    const groupTemplate = document.createElement('template');
    groupTemplate.innerHTML = groupMarkup();
    const groupHead = list.querySelector(':scope > [data-billing-group]');
    if (groupHead) groupHead.replaceWith(groupTemplate.content.firstElementChild);
    list.prepend(list.querySelector(':scope > [data-billing-group]') || groupTemplate.content.firstElementChild);
    const retainedIds = new Set(visibleEvents().map((event) => event.id));
    list.querySelectorAll(':scope > [data-billing-event-id]').forEach((node) => {
      if (!retainedIds.has(node.getAttribute('data-billing-event-id') || '')) node.remove();
    });

    visibleEvents().forEach((event, index) => {
      let row = Array.from(list.children).find((node) => node.getAttribute('data-billing-event-id') === event.id);
      const version = eventVersion(event);
      if (!(row instanceof HTMLElement) || row.dataset.billingEventVersion !== version) {
        const template = document.createElement('template');
        template.innerHTML = listRowMarkup(event, index).trim();
        const replacement = template.content.firstElementChild;
        if (!(replacement instanceof HTMLElement)) return;
        replacement.dataset.billingEventVersion = version;
        if (row) row.replaceWith(replacement);
        else list.appendChild(replacement);
        row = replacement;
      }
      row.style.setProperty('--billing-row-index', String(index));
      const relative = row.querySelector('[data-billing-relative-time]');
      if (relative) relative.textContent = relativeTime(event.created_at);
      const expected = list.children[index + 1]; // after the group heading
      if (expected !== row) list.insertBefore(row, expected || null);
    });
    bindAvatarFallbacks();
  };

  const render = () => {
    const selected = state.events.find((event) => event.id === state.selectedId) || null;
    renderChrome();
    if (state.feedback) list.innerHTML = feedbackMarkup();
    else if (selected) list.innerHTML = selected.action_required === false ? historyDetail(selected) : selected.type === 'payment' ? paymentDetail(selected) : (selected.type === 'dispute' ? disputeDetail(selected) : stockDetail(selected));
    else {
      list.innerHTML = listMarkup();
      state.events.forEach((event) => {
        const row = Array.from(list.children).find((node) => node.getAttribute('data-billing-event-id') === event.id);
        if (row instanceof HTMLElement) row.dataset.billingEventVersion = eventVersion(event);
      });
    }
    bindAvatarFallbacks();
  };

  const load = async ({ silent = false } = {}) => {
    if (state.loading) return;
    state.loading = true;
    if (!silent && !state.events.length) list.innerHTML = '<div class="admin-billing-loading" aria-busy="true" aria-label="Loading notifications">' + '<span class="ed-note-skel"><i class="ed-skel"></i><span><i class="ed-skel"></i><i class="ed-skel"></i><i class="ed-skel"></i></span></span>'.repeat(4) + '</div>';
    try {
      const payload = await request();
      const previousSelected = state.events.find((event) => event.id === state.selectedId) || null;
      const nextEvents = Array.isArray(payload.notifications) ? payload.notifications : [];
      const nextSelected = nextEvents.find((event) => event.id === state.selectedId) || null;
      state.events = nextEvents;
      if (state.selectedId && !state.events.some((event) => event.id === state.selectedId)) state.selectedId = '';
      if (state.feedback) renderChrome();
      else if (state.selectedId) {
        if (eventVersion(previousSelected) !== eventVersion(nextSelected)) render();
        else renderChrome();
      } else reconcileList();
    } catch (error) {
      if (!silent) list.innerHTML = `<div class="ed-error admin-billing-feedback is-error" role="alert"><strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM12 8v5M12 16h.01"/></svg>Couldn’t load notifications</strong><span>${escapeHtml(error.message)}. Nothing is lost; try again in a moment.</span><div class="ed-error-actions"><button type="button" class="admin-primary-btn" data-billing-retry>Try again</button></div></div>`;
      if (summary instanceof HTMLElement) summary.textContent = 'Notifications unavailable';
    } finally {
      state.loading = false;
    }
  };

  const setOpen = (open) => {
    state.open = open;
    drawer.inert = !open;
    drawer.classList.toggle('is-open', open);
    drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (backdrop instanceof HTMLElement) backdrop.hidden = !open;
    document.body.classList.toggle('admin-notifications-open', open);
    if (!open) document.body.classList.remove('ed-notification-detail');
    else renderChrome();
    if (open) {
      load({ silent: Boolean(state.events.length) });
      window.setTimeout(() => close?.focus(), 80);
    } else toggle.focus();
  };

  const showError = (message) => {
    const node = list.querySelector('[data-billing-detail-error]');
    if (node instanceof HTMLElement) { node.hidden = false; node.textContent = message; }
  };

  const performJsonAction = async (action, recordId, button) => {
    if (button instanceof HTMLButtonElement) button.disabled = true;
    const reviewedEvent = state.events.find((event) => Number(event.record_id) === Number(recordId) && event.type === 'dispute');
    try {
      const idKey = action === 'confirm_payment' ? 'payment_id' : 'dispute_id';
      const payload = await request({
        url: endpoint,
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, [idKey]: recordId })
      });
      state.events = Array.isArray(payload.notifications) ? payload.notifications : [];
      state.selectedId = '';
      state.feedback = action === 'confirm_payment'
        ? { title: 'Payment confirmed', message: 'Available cash and the partner bill are updated.' }
        : { title: 'Dispute accepted', message: reviewedEvent?.dispute_type === 'price' ? 'The proposed prices now update the orders and partner bill.' : 'The claimed orders were removed and marked paid.' };
      render();
      if (action === 'confirm_payment') window.dispatchEvent(new CustomEvent('partner-billing:confirmed'));
      window.setTimeout(() => { state.feedback = null; render(); }, 1500);
    } catch (error) {
      if (button instanceof HTMLButtonElement) button.disabled = false;
      showError(error.message);
    }
  };

  const performStockAction = async (action, recordId, button) => {
    if (button instanceof HTMLButtonElement) button.disabled = true;
    const form = button.closest('[data-stock-deposit-form]');
    // the amount reads in the regional format (5.000.000 or 5.000.000,50); the API takes a plain number
    const typed = form instanceof HTMLFormElement ? String(form.elements.amount?.value || '') : '';
    const amount = typed ? typed.replace(/[^\d,]/g, '').replace(',', '.') : null;
    if (typed && !(Number(amount) > 0)) {
      if (button instanceof HTMLButtonElement) button.disabled = false;
      showError('Enter the amount to credit.');
      return;
    }
    const note = form instanceof HTMLFormElement ? form.elements.note?.value : '';
    if (action === 'reject_deposit' && !String(note || '').trim()) {
      if (button instanceof HTMLButtonElement) button.disabled = false;
      showError('Add a short reason before rejecting this deposit.');
      return;
    }
    try {
      await request({
        url: '/api/partner-stock/', method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, deposit_id: recordId, amount, note })
      });
      state.selectedId = '';
      state.feedback = {
        title: action === 'approve_deposit' ? 'Balance approved' : (action === 'reject_deposit' ? 'Deposit rejected' : 'Investigation saved'),
        message: action === 'approve_deposit' ? 'The approved amount is now available in the partner balance.' : 'The request history and partner view have been updated.'
      };
      await load({ silent: true });
      render();
      window.setTimeout(() => { state.feedback = null; render(); }, 1700);
    } catch (error) {
      if (button instanceof HTMLButtonElement) button.disabled = false;
      showError(error.message);
    }
  };

  toolbar.addEventListener('click', event => {
    const filter = event.target.closest('[data-notification-filter]');
    if (filter) state.filter = filter.dataset.notificationFilter;
    else return;
    render();
  });
  markReadButton.addEventListener('click', () => { markRead(state.events); render(); });
  window.addEventListener('storage', event => {
    if (event.key !== readKey) return;
    try { readMarkers = JSON.parse(event.newValue || '{}') || {}; } catch (_) { return; }
    if (!state.selectedId && !state.feedback) reconcileList(); else renderChrome();
  });

  toggle.addEventListener('click', () => setOpen(!state.open));
  close?.addEventListener('click', () => setOpen(false));
  backdrop?.addEventListener('click', () => setOpen(false));
  back?.addEventListener('click', () => { state.selectedId = ''; state.feedback = null; render(); });

  list.addEventListener('click', async (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-billing-select], [data-billing-action], [data-stock-action], [data-billing-reject-open], [data-billing-preview-close], [data-billing-choose-evidence], [data-billing-retry], [data-billing-notification-done]') : null;
    if (!(target instanceof HTMLElement)) return;
    // Reject (and a deposit's Investigate) first shows the note the partner will see, as on the
    // board; the same button, now "Send rejection", then sends it.
    if (target.hasAttribute('data-billing-reject-open')) {
      const form = document.getElementById(target.dataset.billingRejectOpen || '');
      if (!(form instanceof HTMLFormElement)) return;
      if (form.hidden) { form.hidden = false; target.textContent = target.dataset.rejectLabel || 'Send rejection'; form.querySelector('textarea')?.focus(); }
      else form.requestSubmit();
      return;
    }
    if (target.dataset.noteStep && target.closest('.ed-nd')) {
      const note = target.closest('.ed-nd').querySelector('.ed-nd-note');
      if (note instanceof HTMLElement && note.dataset.armed !== target.dataset.stockAction) {
        note.hidden = false;
        note.dataset.armed = target.dataset.stockAction || '';
        note.querySelector('[data-note-label]').textContent = target.dataset.noteStep;
        target.closest('.ed-nd').querySelectorAll('[data-note-step]').forEach(button => { button.textContent = button === target ? button.dataset.rejectLabel : (button.dataset.stockAction === 'reject_deposit' ? 'Reject' : 'Investigate'); });
        const error = target.closest('.ed-nd').querySelector('[data-billing-detail-error]');
        if (error) error.hidden = true;
        note.querySelector('textarea')?.focus();
        return;
      }
    }
    if (target.hasAttribute('data-billing-retry')) { load(); return; }
    if (target.hasAttribute('data-billing-notification-done')) { state.feedback = null; state.selectedId = ''; render(); return; }
    if (target.hasAttribute('data-billing-preview-close')) { state.selectedId = ''; render(); return; }
    if (target.hasAttribute('data-billing-choose-evidence')) { list.querySelector('[data-billing-evidence]')?.click(); return; }
    if (target.hasAttribute('data-billing-select')) {
      state.selectedId = target.dataset.billingSelect || '';
      const selected = state.events.find(item => item.id === state.selectedId);
      if (selected) markRead([selected]);
      state.feedback = null;
      render();
      return;
    }
    const stockAction = target.dataset.stockAction || '';
    if (stockAction) {
      await performStockAction(stockAction, Number(target.dataset.recordId || 0), target);
      return;
    }
    const action = target.dataset.billingAction || '';
    const recordId = Number(target.dataset.recordId || 0);
    if (action && recordId > 0) await performJsonAction(action, recordId, target);
  });

  list.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-billing-evidence]')) return;
    const file = input.files?.[0];
    const name = list.querySelector('[data-billing-evidence-name]');
    if (name) name.textContent = file ? `${file.name} · ${(file.size / (1024 * 1024)).toFixed(1)} MB` : 'Optional · PNG, JPG or WebP';
  });

  list.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-billing-reject-form], [data-billing-adjust-form]')) return;
    event.preventDefault();
    const selected = state.events.find((item) => item.id === state.selectedId);
    if (!selected || selected.type !== 'dispute') return;
    const buttons = Array.from(form.querySelectorAll('button'));
    buttons.forEach((button) => { button.disabled = true; });
    try {
      let payload;
      if (form.matches('[data-billing-adjust-form]')) {
        const adjustments = Array.from(form.querySelectorAll('[data-billing-adjust-price]')).reduce((orders, input) => {
          if (!(input instanceof HTMLInputElement)) return orders;
          const orderId = input.dataset.orderId || '';
          let order = orders.find((entry) => entry.order_id === orderId);
          if (!order) { order = { order_id: orderId, lines: [] }; orders.push(order); }
          order.lines.push({ line_index: Number(input.dataset.lineIndex || 0), unit_price: Number(input.value) });
          return orders;
        }, []);
        payload = await request({
          url: endpoint,
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'adjust_dispute', dispute_id: selected.record_id, adjustments })
        });
      } else {
        const formData = new FormData(form);
        formData.append('action', 'reject_dispute');
        formData.append('dispute_id', String(selected.record_id));
        payload = await request({ url: endpoint, method: 'POST', body: formData });
      }
      state.events = Array.isArray(payload.notifications) ? payload.notifications : [];
      state.selectedId = '';
      state.feedback = form.matches('[data-billing-adjust-form]')
        ? { title: 'Prices updated', message: 'The order values and partner bill now reflect the reviewed product prices.' }
        : { title: 'Dispute rejected', message: 'The partner can now see your reason and screenshot.' };
      render();
      window.setTimeout(() => { state.feedback = null; render(); }, 1600);
    } catch (error) {
      buttons.forEach((button) => { button.disabled = false; });
      showError(error.message);
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && state.open) setOpen(false);
    if (event.key === 'Tab' && state.open) {
      if (document.body.classList.contains('admin-rail-open')) return;
      // on a phone the header's menu, search and bell and the tab bar stay usable around the inbox
      const around = phoneQuery.matches ? [...document.querySelectorAll('.ed-mobile-toggle, .admin-search-shell .admin-search-icon-button, [data-billing-notification-toggle], .admin-mobile-tabbar a, .admin-mobile-tabbar button')] : [];
      const controls = [...around.slice(0, 3), ...drawer.querySelectorAll('button:not(:disabled),a[href],input,select,textarea'), ...around.slice(3)].filter(el => !el.closest('[hidden]') && el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
      const first = controls[0], last = controls[controls.length - 1];
      if (!controls.includes(document.activeElement)) { event.preventDefault(); first?.focus(); }
      else if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
    }
  });

  load({ silent: true });
  // Only while the tab is visible (it polled every 30 s in hidden tabs too); a returning tab reads at once.
  window.setInterval(() => { if (!document.hidden) load({ silent: true }); }, 30000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load({ silent: true }); });
});
