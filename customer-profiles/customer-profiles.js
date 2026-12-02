document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-customer-profiles]');
  if (!root) return;

  const endpoint = root.dataset.endpoint || '../api/customer-profiles/';
  const refs = {
    freshness: root.querySelector('[data-profile-freshness]'),
    refresh: root.querySelector('[data-profile-refresh]'),
    segments: root.querySelector('[data-profile-segments]'),
    channels: root.querySelector('[data-profile-channels]'),
    table: root.querySelector('[data-profile-table]'),
    tableStatus: root.querySelector('[data-profile-table-status]'),
    search: root.querySelector('[data-profile-search]'),
    segment: root.querySelector('[data-profile-segment-filter]'),
    channel: root.querySelector('[data-profile-channel-filter]'),
    repeatOnly: root.querySelector('[data-profile-repeat-only]'),
    definition: root.querySelector('[data-profile-definition]'),
    unattributed: root.querySelector('[data-profile-unattributed]'),
    trend: root.querySelector('[data-profile-trend]'),
    freshnessWrap: root.querySelector('[data-profile-freshness-wrap]'),
    pageStatus: root.querySelector('[data-profile-page-status]'),
    page: root.querySelector('[data-profile-page]'),
    previous: root.querySelector('[data-profile-previous]'),
    next: root.querySelector('[data-profile-next]'),
    exportButton: root.querySelector('[data-profile-export]')
  };
  const state = { data: null, loading: false, page: 1, perPage: 50 };
  const initialQuery = new URLSearchParams(window.location.search).get('query') || '';
  if (refs.search && initialQuery) refs.search.value = initialQuery;
  const compactMoney = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', notation: 'compact', maximumFractionDigits: 1 });
  const palette = ['var(--ed-p1)', 'var(--ed-p2)', 'var(--ed-p3)', 'var(--ed-p4)', 'var(--ed-p5)', 'var(--ed-p6)'];
  const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });
  const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const date = new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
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

  const renderKpis = () => {
    const summary = state.data?.summary || {};
    root.querySelectorAll('[data-profile-kpi]').forEach((element) => {
      const key = element.dataset.profileKpi;
      const value = Number(summary[key] || 0);
      element.textContent = ['repeat_rate', 'repeat_revenue_share'].includes(key) ? `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%` : integer.format(value);
    });
  };

  const renderSegments = () => {
    if (!refs.segments) return;
    const segments = state.data?.segments || {};
    const definitions = state.data?.definitions?.segments || {};
    const total = Math.max(1, Object.values(segments).reduce((sum, value) => sum + Number(value || 0), 0));
    refs.segments.innerHTML = ['new', 'returning', 'loyal', 'champion'].map((key, index) => {
      const value = Number(segments[key] || 0);
      const share = value / total * 100;
      return `<div class="customer-segment-row"><div class="customer-segment-meta"><strong>${escapeHtml(title(key))}</strong><span>${escapeHtml(definitions[key] || '')}</span></div><b>${integer.format(value)}</b><em>${share.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%</em><div class="customer-profile-bar"><i style="--bar-width:${Math.max(value ? 1.5 : 0, share).toFixed(1)}%;--bar-color:${palette[index]}"></i></div></div>`;
    }).join('');
  };

  const renderChannels = () => {
    if (!refs.channels) return;
    const channels = Array.isArray(state.data?.channels) ? state.data.channels : [];
    const totalOrders = Math.max(1, channels.reduce((sum, channel) => sum + Number(channel.orders || 0), 0));
    refs.channels.innerHTML = channels.length ? channels.map((channel, index) => {
      const repeatRate = Number(channel.customers || 0) ? Number(channel.repeat_customers || 0) / Number(channel.customers) * 100 : 0;
      const share = Number(channel.orders || 0) / totalOrders * 100;
      return `<div class="customer-channel-row"><strong>${escapeHtml(channel.label || title(channel.channel))}</strong><div class="customer-profile-bar"><i style="--bar-width:${Math.max(channel.orders ? 1.5 : 0, share).toFixed(1)}%;--bar-color:${index < palette.length ? palette[index] : 'var(--ed-p0)'}"></i></div><b>${share.toLocaleString('id-ID', { maximumFractionDigits: 0 })}%</b><span class="customer-channel-meta">${integer.format(channel.orders || 0)} orders · ${repeatRate.toLocaleString('id-ID', { maximumFractionDigits: 0 })}% repeat · <span title="${escapeHtml(currency.format(channel.revenue || 0))}">${escapeHtml(compactMoney.format(channel.revenue || 0))}</span></span></div>`;
    }).join('') : '<p class="ed-sales-empty-inline">No customer-linked channels yet.</p>';
    if (refs.channel) {
      const current = refs.channel.value;
      refs.channel.innerHTML = '<option value="">All</option>' + channels.map((channel) => `<option value="${escapeHtml(channel.channel)}">${escapeHtml(channel.label)}</option>`).join('');
      refs.channel.value = channels.some((channel) => channel.channel === current) ? current : '';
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
    const step = 10 ** Math.floor(Math.log10(max));
    const top = Math.ceil(max / step) * step;
    const compact = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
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
          <span class="ed-sales-bar-tip" role="tooltip"><strong>${escapeHtml(month.label || month.month)}</strong><span><i class="is-new"></i>New<b>${integer.format(fresh)}</b></span><span><i class="is-repeat"></i>Returning<b>${integer.format(repeat)}</b></span><span>Returning share<b>${Number(month.repeat_order_share || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 })}%</b></span></span>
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
        && (!refs.repeatOnly?.checked || Number(profile.orders || 0) >= 2);
    });
  };

  const segmentTone = { new: 'is-muted', returning: 'is-info', loyal: '', champion: 'is-good' };
  const renderTable = () => {
    if (!refs.table) return;
    const profiles = filteredProfiles();
    const total = state.data?.profiles?.length || 0;
    const pages = Math.max(1, Math.ceil(profiles.length / state.perPage));
    state.page = Math.min(Math.max(1, state.page), pages);
    if (refs.tableStatus) refs.tableStatus.textContent = `${integer.format(profiles.length)} shown from ${integer.format(total)} profiled customers`;
    if (refs.page) {
      refs.page.textContent = `${integer.format(state.page)} / ${integer.format(pages)}`;
      refs.page.setAttribute('aria-label', `Page ${state.page} of ${pages}`);
    }
    if (refs.previous) refs.previous.disabled = state.page <= 1;
    if (refs.next) refs.next.disabled = state.page >= pages;
    const start = (state.page - 1) * state.perPage;
    const visible = profiles.slice(start, start + state.perPage);
    if (refs.pageStatus) refs.pageStatus.textContent = profiles.length ? `${integer.format(start + 1)}–${integer.format(start + visible.length)} of ${integer.format(profiles.length)} customers` : '';
    if (!profiles.length) {
      refs.table.innerHTML = '<tr class="ed-sales-empty-row"><td colspan="8"><div class="ed-sales-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2M8.5 11h5"/></svg><strong>No customer profiles match these filters.</strong><span>Try another segment or channel, or turn off Repeat only.</span></div></td></tr>';
      return;
    }
    refs.table.innerHTML = visible.map((profile) => {
      const channels = (profile.channels || []).map((channel) => escapeHtml(channel.label)).join(', ');
      const contact = profile.phone_display || (profile.identity_confidence === 'channel_name' ? 'Channel-only match' : 'No phone');
      return `<tr>
        <td class="is-customer"><strong>${escapeHtml(profile.customer_name || 'Unnamed customer')}</strong><small>${escapeHtml(contact)}</small></td>
        <td class="is-profile" data-label="Profile"><span class="ed-pill ${segmentTone[profile.segment] || ''} customer-segment-badge is-${escapeHtml(profile.segment)}">${escapeHtml(title(profile.segment))}</span><small>${escapeHtml(title(profile.lifecycle))} · ${integer.format(profile.days_since_last || 0)}d ago</small></td>
        <td class="is-num" data-label="Orders"><strong>${integer.format(profile.orders || 0)}</strong><small>${integer.format(profile.items || 0)} items</small></td>
        <td class="is-num" data-label="Revenue"><strong>${escapeHtml(currency.format(profile.revenue || 0))}</strong></td>
        <td class="is-num" data-label="AOV">${escapeHtml(currency.format(profile.average_order_value || 0))}</td>
        <td class="is-channels" data-label="Channels">${channels || '—'}</td>
        <td class="is-product" data-label="Favourite product">${escapeHtml(profile.favorite_product || '—')}</td>
        <td class="is-date" data-label="Last order"><strong>${escapeHtml(formatDate(profile.last_order_at))}</strong><small>First ${escapeHtml(formatDate(profile.first_order_at))}</small></td>
      </tr>`;
    }).join('');
  };

  const render = () => {
    renderKpis();
    renderSegments();
    renderChannels();
    renderTrend();
    renderTable();
    if (refs.definition && state.data?.definitions?.identity) refs.definition.textContent = state.data.definitions.identity;
    if (refs.unattributed) refs.unattributed.textContent = `${integer.format(state.data?.summary?.unattributed_orders || 0)} orders could not be profiled`;
    if (refs.freshness) refs.freshness.textContent = `Updated ${formatDateTime(state.data?.generated_at)}`;
    if (refs.exportButton) refs.exportButton.disabled = !state.data?.profiles?.length;
    refs.freshnessWrap?.classList.remove('is-error');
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
      refs.freshnessWrap?.classList.add('is-error');
      if (refs.table && !state.data) refs.table.innerHTML = `<tr class="ed-sales-empty-row"><td colspan="8"><div class="ed-sales-empty is-error"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5m0 3h.01"/></svg><strong>Customer profiles could not be loaded.</strong><span>${escapeHtml(error.message)} Press Refresh to try again.</span></div></td></tr>`;
      [refs.segments, refs.channels, refs.trend].forEach((node) => { if (node && !state.data) node.innerHTML = '<p class="ed-sales-empty-inline">Unavailable until profiles load.</p>'; });
    } finally {
      state.loading = false;
      root.classList.remove('is-loading');
      if (refs.refresh) {
        refs.refresh.disabled = false;
        refs.refresh.classList.remove('is-loading');
      }
    }
  };

  [refs.search, refs.segment, refs.channel, refs.repeatOnly].forEach((control) => control?.addEventListener('input', () => {
    state.page = 1;
    renderTable();
  }));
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
