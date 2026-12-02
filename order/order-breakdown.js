const root = document.querySelector('[data-order-breakdown]');

if (root) {
  const refs = {
    title: root.querySelector('[data-order-title]'),
    subtitle: root.querySelector('[data-order-subtitle]'),
    status: root.querySelector('[data-order-status]'),
    label: root.querySelector('[data-order-label]'),
    marketplaceLink: root.querySelector('[data-order-marketplace-link]'),
    loading: root.querySelector('[data-order-loading]'),
    error: root.querySelector('[data-order-error]'),
    errorMessage: root.querySelector('[data-order-error-message]'),
    retry: root.querySelector('[data-order-retry]'),
    content: root.querySelector('[data-order-content]'),
    net: root.querySelector('[data-order-net]'),
    cogs: root.querySelector('[data-order-cogs]'),
    packing: root.querySelector('[data-order-packing]'),
    gp: root.querySelector('[data-order-gp]'),
    gross: root.querySelector('[data-order-gross]'),
    fees: root.querySelector('[data-order-fees]'),
    itemsSub: root.querySelector('[data-order-items-sub]'),
    coverage: root.querySelector('[data-order-coverage]'),
    itemCount: root.querySelector('[data-order-item-count]'),
    items: root.querySelector('[data-order-items]'),
    timeline: root.querySelector('[data-order-timeline]'),
    facts: root.querySelector('[data-order-facts]')
  };

  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
  const readable = (value, fallback = 'Not supplied') => {
    const text = String(value || '').trim();
    if (!text) return fallback;
    return text.toLowerCase().replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
  };
  const money = (value, currency = 'IDR') => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: currency || 'IDR', maximumFractionDigits: 0
  }).format(Number(value || 0));
  const sentence = (value, fallback = 'Not supplied') => {
    const text = String(value || '').trim().replaceAll('_', ' ').toLowerCase();
    return text ? text.charAt(0).toUpperCase() + text.slice(1) : fallback;
  };
  const dayKey = (date) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(date);
  const clock = (date) => new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: 'Asia/Jakarta' }).format(date).replace(':', '.');
  const day = (date) => new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' }).format(date).replace('Sept', 'Sep');
  // "02 Dec 10.41", or just "10.41" when the previous milestone was the same day.
  const shortWhen = (date, previous) => (previous && dayKey(previous) === dayKey(date) ? clock(date) : `${day(date)} ${clock(date)}`);
  const dateTime = (value) => {
    const date = new Date(value || '');
    return Number.isNaN(date.getTime()) ? 'Not supplied' : new Intl.DateTimeFormat('en-GB', {
      dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta'
    }).format(date).replace(/(\d{2}):(\d{2})$/, '$1.$2');
  };
  const companyOf = (accountKey) => (/zero/i.test(String(accountKey || '')) ? 'ZERO' : /jenang|gemi|jg/i.test(String(accountKey || '')) ? 'Jenang Gemi' : '');
  const platformLabel = (platform) => ({ shopee: 'Shopee', tiktok: 'TikTok', tokopedia: 'Tokopedia', website: 'Website', whatsapp: 'WhatsApp', partner: 'Partner' }[String(platform || '').toLowerCase()] || readable(platform, ''));
  const costFrom = (source) => ({ sku_quarter_history: 'Quarter cost', sku_static_average: 'Average cost', none: 'No cost yet' }[String(source || 'none')] || readable(source, 'No cost yet'));
  const render = (payload) => {
    const order = payload.order || {};
    const financials = payload.financials || {};
    const coverage = payload.coverage || {};
    const items = Array.isArray(payload.items) ? payload.items : [];
    const timeline = Array.isArray(payload.timeline) ? payload.timeline : [];
    const currency = financials.currency || 'IDR';
    const status = order.status || order.package_status || 'Order found';
    const physicalItems = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    const now = Date.now();
    const timelineDates = timeline.map((event) => {
      const date = new Date(event.at || '');
      return Number.isNaN(date.getTime()) ? null : date;
    });
    const nextIndex = timelineDates.findIndex((date) => date && date.getTime() > now);

    document.title = `${order.order_id || root.dataset.orderId} · Order breakdown`;
    refs.title.textContent = order.order_id || root.dataset.orderId;
    refs.subtitle.textContent = '';
    refs.subtitle.hidden = true;
    refs.status.textContent = sentence(status);
    refs.status.title = order.package_status ? `Package ${sentence(order.package_status).toLowerCase()}` : '';
    refs.status.classList.remove('is-good', 'is-bad', 'is-info');
    refs.status.dataset.tone = /cancel|fail|remove/.test(String(status).toLowerCase())
      ? 'danger'
      : /fulfilled|delivered|completed/.test(String(status).toLowerCase()) ? 'done' : 'neutral';
    refs.status.classList.toggle('is-bad', refs.status.dataset.tone === 'danger');
    refs.status.classList.toggle('is-good', refs.status.dataset.tone === 'done');
    const labelAvailable = Boolean(order.label_ready && order.label_url);
    refs.label.classList.toggle('is-available', labelAvailable);
    refs.label.setAttribute('aria-disabled', labelAvailable ? 'false' : 'true');
    refs.label.title = labelAvailable ? 'Open the shipping label to print it again' : 'The label is not ready yet';
    if (labelAvailable) {
      refs.label.href = order.label_url;
      refs.label.target = '_blank';
      refs.label.rel = 'noopener noreferrer';
    } else {
      refs.label.removeAttribute('href');
      refs.label.removeAttribute('target');
      refs.label.removeAttribute('rel');
    }
    const grossRevenue = Number(financials.gross_revenue || 0);
    const fees = Number(financials.marketplace_fees || 0);
    if (refs.gross) {
      refs.gross.textContent = money(grossRevenue, currency);
      refs.gross.closest('[data-order-gross-row]').hidden = grossRevenue <= 0;
    }
    if (refs.fees) {
      refs.fees.textContent = `− ${money(Math.abs(fees), currency)}`;
      refs.fees.closest('[data-order-fees-row]').hidden = fees === 0;
    }
    refs.net.textContent = money(financials.net_revenue, currency);
    refs.cogs.textContent = `− ${money(financials.cogs, currency)}`;
    refs.packing.textContent = `− ${money(financials.packing_cost, currency)}`;
    refs.gp.textContent = money(financials.estimated_gross_profit, currency);
    refs.gp.title = financials.gross_margin_percent === null || financials.gross_margin_percent === undefined ? '' : `${Number(financials.gross_margin_percent).toFixed(1)}% margin · net revenue − COGS − packing`;
    refs.gp.classList.toggle('is-negative', Number(financials.estimated_gross_profit || 0) < 0);
    refs.gp.classList.toggle('is-good', Number(financials.estimated_gross_profit || 0) > 0);
    const skuCount = new Set(items.map((item) => item.sku || item.marketplace_sku || item.name)).size;
    refs.itemCount.textContent = `${physicalItems.toLocaleString('id-ID')} item${physicalItems === 1 ? '' : 's'} · ${skuCount.toLocaleString('id-ID')} SKU${skuCount === 1 ? '' : 's'}`;

    // Shown only when some cost is missing: the gross profit then leaves those costs out.
    const missingCogs = Number(coverage.cogs_missing_items || 0);
    const missingPacking = Number(coverage.packing_missing_items || 0);
    refs.coverage.className = `admin-order-cost-quality ed-sales-note ${coverage.complete ? 'is-complete is-good' : 'is-partial is-warn'}`;
    refs.coverage.hidden = Boolean(coverage.complete);
    refs.coverage.innerHTML = coverage.complete ? '' : `<i aria-hidden="true"></i><span><strong>Some costs are missing.</strong> ${missingCogs.toLocaleString('id-ID')} item(s) without COGS · ${missingPacking.toLocaleString('id-ID')} without packing cost, counted as Rp0.</span>`;

    const sources = new Set(items.filter((item) => !item.is_free_gift).map((item) => item.cogs_source || 'none'));
    if (refs.itemsSub) refs.itemsSub.textContent = sources.size === 1 && sources.has('none') ? 'No cost recorded for these SKUs yet' : 'Unit price after vouchers, and COGS from each SKU’s cost history';
    refs.items.innerHTML = items.length ? items.map((item) => {
      const quantity = Number(item.quantity || 0);
      const unit = (value) => (quantity > 0 ? Number(value || 0) / quantity : 0);
      return `
      <tr class="admin-order-product">
        <td class="is-sku" data-label="SKU"><span class="mono">${escapeHtml(item.sku || item.marketplace_sku || '—')}</span></td>
        <td class="is-product">${escapeHtml(item.name || 'Order item')}${item.is_free_gift ? '<small class="admin-order-product-note">Free gift · cost with no revenue</small>' : ''}</td>
        <td class="is-num" data-label="Qty">${quantity.toLocaleString('id-ID')}</td>
        <td class="is-num" data-label="Price" title="${escapeHtml(`Net revenue ${money(item.net_revenue, currency)}`)}">${money(unit(item.net_revenue), currency)}</td>
        <td class="is-num" data-label="COGS" title="${escapeHtml(`${money(item.cogs, currency)} for ${quantity.toLocaleString('id-ID')} · packing ${money(item.packing_cost, currency)} · gross profit ${money(item.estimated_gross_profit, currency)}`)}">${money(unit(item.cogs), currency)}</td>
        <td class="is-muted" data-label="Cost from">${escapeHtml(costFrom(item.cogs_source))}</td>
      </tr>`;
    }).join('') : '<tr class="ed-sales-empty-row"><td colspan="6"><div class="ed-sales-empty"><strong>No product lines are stored for this order yet.</strong><span>Lines appear once the order source sends them.</span></div></td></tr>';

    refs.timeline.innerHTML = timeline.length ? timeline.map((event, index) => {
      const kind = String(event.kind || 'event').toLowerCase();
      const at = timelineDates[index];
      const scheduled = at && at.getTime() > now;
      const milestoneState = scheduled ? (index === nextIndex ? 'next' : 'upcoming') : 'done';
      const previous = timelineDates.slice(0, index).reverse().find(Boolean);
      const when = milestoneState === 'next' ? 'Next' : at ? shortWhen(at, previous) : '—';
      return `
        <li class="is-${escapeHtml(kind)} is-${milestoneState}">
          <div class="admin-order-timeline-marker" aria-hidden="true"></div>
          <div class="admin-order-timeline-copy">
            <strong>${escapeHtml(event.label || 'Order event')}</strong>
            ${event.note ? `<span>${escapeHtml(event.note)}</span>` : ''}
          </div>
          <div class="admin-order-timeline-when"><time datetime="${escapeHtml(event.at || '')}" title="${escapeHtml(at ? dateTime(event.at) : '')}">${escapeHtml(when)}</time>${milestoneState === 'done' ? '<b class="ed-sr admin-sr-only">Done</b>' : milestoneState === 'upcoming' ? '<b class="ed-sr admin-sr-only">Upcoming</b>' : ''}</div>
        </li>`;
    }).join('') : '<li class="is-empty is-upcoming"><div class="admin-order-timeline-marker" aria-hidden="true"></div><div class="admin-order-timeline-copy"><strong>No timeline facts stored</strong><span>The source has not supplied lifecycle timestamps yet.</span></div><div class="admin-order-timeline-when"><time>—</time></div></li>';

    const company = companyOf(order.account_key);
    const updated = new Date(order.updated_at || '');
    const facts = [
      ['Channel', [platformLabel(order.platform), company].filter(Boolean).join(' · ') || order.account_key || 'Not supplied'],
      ['Order ID', order.order_id],
      ['Courier', [order.shipping_provider, order.tracking_number].filter(Boolean).join(' · ') || 'Not supplied'],
      ['Mirror', Number.isNaN(updated.getTime()) ? 'Not supplied' : `Updated ${dayKey(updated) === dayKey(new Date()) ? clock(updated) : `${day(updated)} ${clock(updated)}`}`]
    ];
    const history = order.customer_history;
    const ordinal = (value) => {
      const number = Number(value);
      const tens = number % 100;
      return `${number.toLocaleString('id-ID')}${tens >= 11 && tens <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[number % 10] || 'th')}`;
    };
    const buyerHistory = history && Number(history.order_number) > 0 && !/cancel/i.test(String(order.status || ''))
      ? ` · ${ordinal(history.order_number)} order`
      : '';
    if (order.customer?.name) facts.splice(2, 0, ['Buyer', `${order.customer.name}${buyerHistory}`]);
    if (order.customer?.address) facts.splice(order.customer?.name ? 3 : 2, 0, ['Ship to', order.customer.address]);
    refs.facts.innerHTML = facts.map(([label, value]) => `<div><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(value)}</dd></div>`).join('');
    const link = order.marketplace_link;
    if (refs.marketplaceLink) {
      refs.marketplaceLink.hidden = !link?.url;
      if (link?.url) {
        refs.marketplaceLink.href = link.url;
        refs.marketplaceLink.dataset.orderSn = link.order_sn || '';
        refs.marketplaceLink.title = 'Opens your Shopee Seller Centre orders. The order number is also copied so you can paste it into the search.';
        refs.marketplaceLink.querySelector('span').textContent = link.label || 'Open in Shopee';
        refs.marketplaceLink.setAttribute('aria-label', link.label || 'Open in Shopee');
      }
    }
    refs.loading.hidden = true;
    refs.error.hidden = true;
    refs.content.hidden = false;
  };

  // The order number goes to the clipboard as the link opens, in case Seller Centre does not apply the search.
  refs.marketplaceLink?.addEventListener('click', () => {
    const orderSn = refs.marketplaceLink.dataset.orderSn;
    if (orderSn) navigator.clipboard?.writeText(orderSn).catch(() => {});
  });

  const load = async () => {
    const orderId = String(root.dataset.orderId || '').trim();
    refs.loading.hidden = false;
    refs.error.hidden = true;
    refs.content.hidden = true;
    if (!orderId) {
      refs.loading.hidden = true;
      refs.error.hidden = false;
      refs.errorMessage.textContent = 'No order ID was supplied.';
      return;
    }
    const query = new URLSearchParams({ action: 'order_detail', order_id: orderId });
    try {
      const response = await fetch(`${root.dataset.endpoint}?${query}`, { credentials: 'same-origin', cache: 'no-store' });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) throw new Error(payload.message || payload.error || 'Order detail request failed.');
      render(payload);
    } catch (error) {
      refs.loading.hidden = true;
      refs.error.hidden = false;
      refs.errorMessage.textContent = error instanceof Error ? error.message : 'Order detail request failed.';
      refs.subtitle.textContent = '';
      refs.status.textContent = 'Unavailable';
      refs.status.dataset.tone = 'danger';
      refs.status.classList.add('is-bad');
    }
  };

  refs.retry?.addEventListener('click', load);
  load();
}
