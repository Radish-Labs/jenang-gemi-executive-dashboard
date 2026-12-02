document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-customer-profiles]');
  if (!root) return;

  const endpoint = root.dataset.endpoint || '../api/customer-profiles/';
  const refs = {
    freshness: root.querySelector('[data-profile-freshness]'),
    refresh: root.querySelector('[data-profile-refresh]'),
    channels: root.querySelector('[data-profile-channels]'),
    table: root.querySelector('[data-profile-table]'),
    search: root.querySelector('[data-profile-search]'),
    segment: root.querySelector('[data-profile-segment-filter]'),
    channel: root.querySelector('[data-profile-channel-filter]'),
    repeatOnly: root.querySelector('[data-profile-repeat-only]'),
    repeatValue: root.querySelector('[data-profile-repeat-value]'),
    trend: root.querySelector('[data-profile-trend]'),
    pageStatus: root.querySelector('[data-profile-page-status]'),
    page: root.querySelector('[data-profile-page]'),
    previous: root.querySelector('[data-profile-previous]'),
    next: root.querySelector('[data-profile-next]'),
    exportButton: root.querySelector('[data-profile-export]')
  };
  const state = { data: null, loading: false, page: 1, perPage: 50, repeatOnly: false };
  const initialQuery = new URLSearchParams(window.location.search).get('query') || '';
  if (refs.search && initialQuery) refs.search.value = initialQuery;
  // Board rank colours, in rank order.
  const palette = ['var(--ed-p1)', 'var(--ed-p3)', 'var(--ed-p2)', 'var(--ed-p4)', 'var(--ed-p5)', 'var(--ed-p6)'];
  const significant = new Intl.NumberFormat('en-US', { maximumSignificantDigits: 3 });
  // Up to a million the full amount (Rp 912.000); above it the compact English form (Rp 1.62M), as on the board.
  const tableMoney = (value) => {
    const amount = Number(value || 0);
    if (Math.abs(amount) >= 1e9) return `Rp ${significant.format(amount / 1e9)}B`;
    if (Math.abs(amount) >= 1e6) return `Rp ${significant.format(amount / 1e6)}M`;
    return currency.format(amount);
  };
  const share = (value) => `${(Math.round(value * 10) / 10).toFixed(1)}%`;
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const date = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
  const dayMonth = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', timeZone: 'Asia/Jakarta' });
  const yearOf = new Intl.DateTimeFormat('en-GB', { year: 'numeric', timeZone: 'Asia/Jakarta' });
  const shortDate = (value) => {
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) return '—';
    return (yearOf.format(parsed) === yearOf.format(new Date()) ? dayMonth.format(parsed) : date.format(parsed)).replace('Sept', 'Sep');
  };
  const dateTime = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;').replaceAll("'", '&#039;');
  const title = (value) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
  const formatDate = (value) => {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? '—' : date.format(parsed);
  };
  const formatDateTime = (value) => {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? '—' : dateTime.format(parsed);
  };

  // The four tiles are the segments: how many customers, what the segment means, and its share.
  const renderKpis = () => {
    const segments = state.data?.segments || {};
    const definitions = state.data?.definitions?.segments || {};
    const total = Object.values(segments).reduce((sum, value) => sum + Number(value || 0), 0);
    ['new', 'returning', 'loyal', 'champion'].forEach((key) => {
      const value = Number(segments[key] || 0);
      const node = root.querySelector(`[data-profile-segment-kpi="${key}"]`);
      const meta = root.querySelector(`[data-profile-segment-meta="${key}"]`);
      if (node) node.textContent = state.data ? integer.format(value) : '—';
      if (meta) meta.textContent = state.data ? [definitions[key] || '', share(total ? value / total * 100 : 0)].filter(Boolean).join(' · ') : '';
    });
  };

  const renderChannels = () => {
    if (!refs.channels) return;
    const channels = (Array.isArray(state.data?.channels) ? state.data.channels : []).filter((channel) => Number(channel.repeat_customers || 0) > 0);
    const totalRepeat = channels.reduce((sum, channel) => sum + Number(channel.repeat_customers || 0), 0);
    const ranked = [...channels].sort((a, b) => Number(b.repeat_customers || 0) - Number(a.repeat_customers || 0));
    refs.channels.innerHTML = ranked.length ? ranked.map((channel, index) => {
      const part = totalRepeat ? Number(channel.repeat_customers || 0) / totalRepeat * 100 : 0;
      const repeatRate = Number(channel.customers || 0) ? Number(channel.repeat_customers || 0) / Number(channel.customers) * 100 : 0;
      const tip = `${integer.format(channel.repeat_customers || 0)} repeat of ${integer.format(channel.customers || 0)} customers (${share(repeatRate)}) · ${integer.format(channel.orders || 0)} orders · ${currency.format(channel.revenue || 0)}`;
      return `<div class="customer-channel-row" title="${escapeHtml(tip)}"><span>${escapeHtml(channel.label || title(channel.channel))}</span><div class="customer-profile-bar"><i style="--bar-width:${Math.max(part ? 1.5 : 0, part).toFixed(1)}%;--bar-color:${palette[index] || 'var(--ed-p0)'}"></i></div><b>${Math.round(part)}%</b></div>`;
    }).join('') : '<p class="ed-sales-empty-inline">No repeat customers yet.</p>';
    const all = Array.isArray(state.data?.channels) ? state.data.channels : [];
    if (refs.channel) {
      const current = refs.channel.value;
      refs.channel.innerHTML = '<option value="">All</option>' + all.map((channel) => `<option value="${escapeHtml(channel.channel)}">${escapeHtml(channel.label)}</option>`).join('');
      refs.channel.value = all.some((channel) => channel.channel === current) ? current : '';
    }
  };

  // Monthly new and returning buyer orders (marketplace identities), drawn as stacked bars.
  const renderTrend = () => {
    if (!refs.trend) return;
    const months = (Array.isArray(state.data?.repeat_order_trend) ? state.data.repeat_order_trend : []).slice(-12);
    if (!months.length) {
      refs.trend.innerHTML = '<p class="ed-sales-empty-inline">No identified marketplace orders yet.</p>';
      return;
    }
    const max = Math.max(1, ...months.map((month) => Number(month.new_customer_orders || 0) + Number(month.repeat_customer_orders || 0)));
    // A round top tick whose half is round too: 10K and 5K for a peak of 8K.
    const step = 10 ** Math.floor(Math.log10(max));
    const top = [1, 2, 4, 5, 10].map((m) => m * step).find((value) => value >= max) || max;
    const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });
    const years = [...new Set(months.map((month) => String(month.month || '').slice(0, 4)).filter(Boolean))];
    const sub = root.querySelector('[data-profile-trend-sub]');
    if (sub) sub.textContent = `Orders each month from new and returning customers${years.length ? `, ${years.join('–')}` : ''}`;
    refs.trend.innerHTML = `<div class="ed-sales-bars" role="img" aria-label="New and returning buyer orders for the last ${months.length} months">
      <div class="ed-sales-bars-axis" aria-hidden="true"><span>${compact.format(top)}</span><span>${compact.format(top / 2)}</span><span>0</span></div>
      <div class="ed-sales-bars-plot">${months.map((month, index) => {
        const fresh = Number(month.new_customer_orders || 0);
        const repeat = Number(month.repeat_customer_orders || 0);
        const label = String(month.label || month.month || '').split(' ')[0];
        const align = index < 2 ? ' is-start' : index > months.length - 3 ? ' is-end' : '';
        return `<div class="ed-sales-bar${align}" tabindex="0" aria-label="${escapeHtml(month.label || month.month)}: ${integer.format(fresh)} new, ${integer.format(repeat)} returning">
          <span class="ed-sales-bar-stack"><i class="is-repeat" style="height:${(repeat / top * 100).toFixed(2)}%"></i><i class="is-new" style="height:${(fresh / top * 100).toFixed(2)}%"></i></span>
          <small>${escapeHtml(label)}</small>
          <span class="ed-sales-bar-tip" role="tooltip"><strong>${escapeHtml(month.label || month.month)}</strong><span><i class="is-new"></i>New<b>${integer.format(fresh)}</b></span><span><i class="is-repeat"></i>Returning<b>${integer.format(repeat)}</b></span><span>Returning share<b>${share(Number(month.repeat_order_share || 0))}</b></span></span>
        </div>`;
      }).join('')}</div>
    </div>`;
  };

  const filteredProfiles = () => {
    const profiles = Array.isArray(state.data?.profiles) ? state.data.profiles : [];
    const query = String(refs.search?.value || '').trim().toLowerCase();
    const segment = refs.segment?.value || '';
    const channel = refs.channel?.value || '';
    return profiles.filter((profile) => {
      const channelKeys = (profile.channels || []).map((item) => item.key);
      const haystack = [profile.customer_name, profile.phone, profile.phone_display, profile.favorite_product, ...channelKeys].join(' ').toLowerCase();
      return (!query || haystack.includes(query))
        && (!segment || profile.segment === segment)
        && (!channel || channelKeys.includes(channel))
        && (!state.repeatOnly || Number(profile.orders || 0) >= 2);
    });
  };

  const segmentTone = { new: 'is-muted', returning: 'is-info', loyal: 'is-ink', champion: 'is-good' };
  const renderTable = () => {
    if (!refs.table) return;
    const profiles = filteredProfiles();
    const total = Number(state.data?.summary?.customers || 0) || state.data?.profiles?.length || 0;
    const filtered = Boolean(String(refs.search?.value || '').trim() || refs.segment?.value || refs.channel?.value || state.repeatOnly);
    const pages = Math.max(1, Math.ceil(profiles.length / state.perPage));
    state.page = Math.min(Math.max(1, state.page), pages);
    if (refs.page) {
      refs.page.textContent = `${integer.format(state.page)} / ${integer.format(pages)}`;
      refs.page.setAttribute('aria-label', `Page ${state.page} of ${pages}`);
    }
    if (refs.previous) refs.previous.disabled = state.page <= 1;
    if (refs.next) refs.next.disabled = state.page >= pages;
    const start = (state.page - 1) * state.perPage;
    const visible = profiles.slice(start, start + state.perPage);
    if (refs.pageStatus) {
      refs.pageStatus.textContent = !profiles.length ? '' : filtered
        ? `${integer.format(visible.length)} of ${integer.format(profiles.length)} matching customers`
        : `${integer.format(visible.length)} of ${integer.format(total)} customers`;
      refs.pageStatus.title = !filtered && total > (state.data?.profiles?.length || 0) ? `The directory lists the ${integer.format(state.data?.profiles?.length || 0)} customers with the most orders` : '';
    }
    if (!profiles.length) {
      const query = String(refs.search?.value || '').trim();
      refs.table.innerHTML = `<tr class="ed-sales-empty-row"><td colspan="8"><div class="ed-sales-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>${query ? `Nothing matches “${escapeHtml(query)}”` : filtered ? 'No customers match these filters' : 'No customer profiles yet'}</strong><span>${query ? 'Try a name, phone, product or channel.' : filtered ? 'Try another segment or channel, or turn off Repeat only.' : 'Profiles appear once orders carry a phone or a username.'}</span></div></td></tr>`;
      return;
    }
    refs.table.innerHTML = visible.map((profile) => {
      const channels = (profile.channels || []).map((channel, index) => escapeHtml(index ? String(channel.label || '').toLowerCase() : channel.label)).join(', ');
      const contact = profile.phone_display || profile.channels?.[0]?.label || 'No phone';
      return `<tr>
        <td class="is-customer"><strong>${escapeHtml(profile.customer_name || 'Unnamed customer')}</strong><small>${escapeHtml(contact)}</small></td>
        <td class="is-profile" data-label="Profile"><span class="ed-pill ${segmentTone[profile.segment] || ''} customer-segment-badge is-${escapeHtml(profile.segment)}" title="${escapeHtml(`${title(profile.lifecycle)} · last order ${integer.format(profile.days_since_last || 0)}d ago`)}">${escapeHtml(title(profile.segment))}</span></td>
        <td class="is-num" data-label="Orders" title="${escapeHtml(`${integer.format(profile.items || 0)} items`)}">${integer.format(profile.orders || 0)}</td>
        <td class="is-num" data-label="Revenue" title="${escapeHtml(currency.format(profile.revenue || 0))}">${escapeHtml(tableMoney(profile.revenue))}</td>
        <td class="is-num" data-label="AOV" title="${escapeHtml(currency.format(profile.average_order_value || 0))}">${escapeHtml(tableMoney(profile.average_order_value))}</td>
        <td class="is-channels" data-label="Channels">${channels || '—'}</td>
        <td class="is-product" data-label="Favourite product">${escapeHtml(profile.favorite_product || '—')}</td>
        <td class="is-date" data-label="Last order" title="${escapeHtml(`First order ${formatDate(profile.first_order_at)}`)}">${escapeHtml(shortDate(profile.last_order_at))}</td>
      </tr>`;
    }).join('');
  };

  const render = () => {
    renderKpis();
    renderChannels();
    renderTrend();
    renderTable();
    if (refs.freshness) refs.freshness.textContent = `Updated ${formatDateTime(state.data?.generated_at)}`;
    if (refs.refresh) refs.refresh.title = `Updated ${formatDateTime(state.data?.generated_at)}. ${state.data?.definitions?.identity || ''} ${integer.format(state.data?.summary?.unattributed_orders || 0)} orders could not be profiled.`.trim();
    if (refs.exportButton) refs.exportButton.disabled = !state.data?.profiles?.length;
  };

  const load = async () => {
    if (state.loading) return;
    state.loading = true;
    if (refs.refresh) {
      refs.refresh.disabled = true;
      refs.refresh.classList.add('is-loading');
    }
    if (refs.freshness) refs.freshness.textContent = 'Refreshing…';
    root.classList.add('is-loading');
    try {
      const response = await fetch(endpoint, { credentials: 'same-origin', cache: 'no-store' });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.ok) throw new Error(data.message || 'Customer profiles are unavailable.');
      state.data = data;
      render();
    } catch (error) {
      if (refs.freshness) refs.freshness.textContent = 'Not updated';
      if (refs.refresh) refs.refresh.title = `Not updated: ${error.message}`;
      renderKpis();
      if (refs.table && !state.data) refs.table.innerHTML = `<tr class="ed-sales-empty-row"><td colspan="8"><div class="ed-sales-empty is-error"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg><strong>Customer profiles could not be loaded.</strong><span>${escapeHtml(error.message)} Press Refresh to try again.</span></div></td></tr>`;
      [refs.channels, refs.trend].forEach((node) => { if (node && !state.data) node.innerHTML = '<p class="ed-sales-empty-inline">Unavailable until profiles load.</p>'; });
    } finally {
      state.loading = false;
      root.classList.remove('is-loading');
      if (refs.refresh) {
        refs.refresh.disabled = false;
        refs.refresh.classList.remove('is-loading');
      }
    }
  };

  [refs.search, refs.segment, refs.channel].forEach((control) => control?.addEventListener('input', () => {
    state.page = 1;
    renderTable();
  }));
  refs.repeatOnly?.addEventListener('click', () => {
    state.repeatOnly = !state.repeatOnly;
    refs.repeatOnly.setAttribute('aria-pressed', state.repeatOnly ? 'true' : 'false');
    if (refs.repeatValue) refs.repeatValue.textContent = state.repeatOnly ? 'On' : 'Off';
    state.page = 1;
    renderTable();
  });
  refs.previous?.addEventListener('click', () => { state.page -= 1; renderTable(); });
  refs.next?.addEventListener('click', () => { state.page += 1; renderTable(); });

  // Export every profile that matches the directory filters (all pages), as the directory shows it.
  const csvCell = (value) => {
    let text = value === null || value === undefined ? '' : String(value);
    // Keep spreadsheet apps from running a customer-typed value as a formula.
    if (/^[=@\t\r]/.test(text) || (/^[+-]/.test(text) && !/^[+-]?[\d\s().-]+$/.test(text))) text = `'${text}`;
    return /[",\r\n]/.test(text) ? `"${text.replaceAll('"', '""')}"` : text;
  };
  const isoDate = (value) => {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? '' : new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(parsed);
  };
  refs.exportButton?.addEventListener('click', () => {
    if (!state.data) return;
    const header = ['Customer', 'Phone', 'Matched by', 'Segment', 'Lifecycle', 'Days since last order', 'Orders', 'Items', 'Lifetime revenue', 'AOV', 'Channels', 'Favourite product', 'First order', 'Last order'];
    const rows = filteredProfiles().map((profile) => [
      profile.customer_name || 'Unnamed customer',
      profile.phone_display || '',
      profile.identity_confidence === 'phone' ? 'Phone' : profile.identity_confidence === 'channel_name' ? 'Name within one channel' : (profile.identity_confidence || ''),
      title(profile.segment), title(profile.lifecycle), Number(profile.days_since_last || 0), Number(profile.orders || 0), Number(profile.items || 0),
      Number(profile.revenue || 0), Math.round(Number(profile.average_order_value || 0)),
      (profile.channels || []).map((channel) => channel.label).join(', '), profile.favorite_product || '',
      isoDate(profile.first_order_at), isoDate(profile.last_order_at)
    ]);
    const text = '\ufeff' + [header, ...rows].map((row) => row.map(csvCell).join(',')).join('\r\n') + '\r\n';
    const url = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
    const link = Object.assign(document.createElement('a'), { href: url, download: `customer-profiles-${isoDate(new Date())}.csv` });
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  });
  refs.refresh?.addEventListener('click', load);
  load();
});
