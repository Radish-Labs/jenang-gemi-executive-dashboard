/*
 * Campaign picker: which Marketing campaign an ad charge belongs to. The entry form, the bill payment and the
 * details in Accounting use it, and so does "Ads without a campaign". It only holds the choice. The page
 * that owns it reads payload() and saves.
 *
 *   const picker = CampaignPicker.create(host, { campaigns, brand, amount, required, needed, value, onChange });
 *   picker.setAmount(n)   a split that covered everything follows the new amount
 *   picker.setBrand(text) campaigns of another brand are cleared, and the picker says so
 *   picker.problem()      the sentence to show while the choice is not complete, otherwise ''
 *   picker.payload()      { campaign_allocations: [{ campaign_code, amount }] } or { campaign_exempt: { note } }
 */
(() => {
  const NEEDED = 'Choose a campaign for this ad spend, or mark it as not for a campaign.';
  const BRANDS = { zero: 'ZERO', 'jenang-gemi': 'Jenang Gemi', zfit: 'ZFIT' };
  const REASONS = ['Always-on ads', 'Tax or fee', 'Before campaigns'];
  const MODES = [['one', 'One<span class="fin-wide-only"> campaign</span>'], ['split', 'Several<span class="fin-wide-only"> campaigns</span>'], ['none', 'Not for a campaign']];
  const TIMEZONE = 'Asia/Jakarta';
  let serial = 0;

  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
  const digits = (value) => Number(String(value ?? '').replace(/[^0-9]/g, '')) || 0;
  const grouped = (value) => Math.round(Number(value) || 0).toLocaleString('id-ID');
  const rupiah = (value) => `Rp ${grouped(value)}`;
  const percentText = (value) => (Math.round(value * 100) / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  const sum = (values) => values.reduce((total, value) => total + value, 0);

  // Accounting's brand is free text. A brand without campaigns of its own ("General / Shared", "Other") takes them all.
  // The same reading as jg_marketing_brand_key().
  const brandKey = (brand) => ({ zero: 'zero', zerofoods: 'zero', jenanggemi: 'jenang-gemi', jg: 'jenang-gemi', zfit: 'zfit' })[String(brand || '').toLowerCase().replace(/[^a-z0-9]/g, '')] || '';
  const brandName = (campaign) => String(campaign?.brand_name || BRANDS[campaign?.brand_key] || campaign?.brand_key || 'Other');
  const fits = (campaign, brand) => {
    const key = brandKey(brand);
    return !key || !campaign?.brand_key || campaign.brand_key === key;
  };

  // Whole rupiah by weight. The parts always add up to the total.
  const share = (total, weights) => {
    const all = sum(weights);
    if (!(total > 0) || !(all > 0)) return weights.map(() => 0);
    const exact = weights.map((weight) => (total * weight) / all);
    const parts = exact.map(Math.floor);
    let left = total - sum(parts);
    exact.map((value, index) => ({ index, rest: value - parts[index] }))
      .sort((a, b) => b.rest - a.rest || a.index - b.index)
      .forEach(({ index }) => { if (left > 0 && weights[index] > 0) { parts[index] += 1; left -= 1; } });
    return parts;
  };

  const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: TIMEZONE }).format(new Date());
  const day = (value) => {
    const date = new Date(`${String(value).slice(0, 10)}T00:00:00Z`);
    if (Number.isNaN(date.getTime())) return '';
    const sameYear = String(value).slice(0, 4) === today().slice(0, 4);
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', ...(sameYear ? {} : { year: 'numeric' }), timeZone: 'UTC' }).format(date);
  };
  const when = (campaign) => {
    const status = String(campaign?.status || '').toLowerCase();
    const starts = String(campaign?.starts_on || '');
    const ends = String(campaign?.ends_on || '');
    if (status === 'paused') return 'paused';
    if (['ended', 'done', 'completed', 'archived', 'cancelled'].includes(status) || (ends && ends < today())) return ends && ends < today() ? `ended ${day(ends)}` : 'ended';
    if (starts && starts > today()) return `starts ${day(starts)}`;
    if (ends) return `until ${day(ends)}`;
    return status && status !== 'active' ? status : 'running';
  };

  const nameOf = (campaigns, allocation) => {
    const code = String(allocation?.campaign_code || allocation?.code || allocation || '');
    const known = campaigns.find((campaign) => campaign.code === code);
    return String(known?.name || allocation?.name || allocation?.campaign_name || code);
  };

  // The same facts without the controls: each campaign with its amount, then what is left over.
  const summary = (campaigns, allocations, total) => {
    const rest = Math.max(0, Number(total || 0) - sum(allocations.map((row) => Number(row.amount || 0))));
    return `
      <ul class="fin-campaign-list">
        ${allocations.map((row) => `<li><span><strong>${escapeHtml(nameOf(campaigns, row))}</strong><small>${escapeHtml(row.campaign_code || '')}</small></span><b>${rupiah(row.amount)}</b></li>`).join('')}
        ${rest > 0 && allocations.length ? `<li class="is-rest"><span>Not assigned</span><b>${rupiah(rest)}</b></li>` : ''}
      </ul>
    `;
  };

  const create = (host, options = {}) => {
    const uid = `campaign-picker-${serial += 1}`;
    const el = document.createElement('div');
    let campaigns = Array.isArray(options.campaigns) ? options.campaigns : [];
    let brand = String(options.brand || '');
    let total = Math.max(0, Math.round(Number(options.amount) || 0));
    let required = Boolean(options.required);
    const needed = options.needed || NEEDED; // the sentence while nothing is chosen
    let mode = 'one';
    let single = '';
    let rows = [];
    let unit = 'amount';
    let even = true; // until somebody types an amount, a split stays even
    let full = false; // the typed amounts covered everything, so they follow a new total
    let weights = [];
    let note = '';
    let openMenu = null;
    const known = new Map(); // names that came with a saved entry, for campaigns that left the list

    const campaignOf = (code) => campaigns.find((campaign) => campaign.code === code) || known.get(code) || (code ? { code, name: code } : null);
    const used = () => sum(rows.map((row) => row.amount));
    const chosen = () => rows.filter((row) => row.code);
    const changed = () => options.onChange?.();

    el.className = 'fin-campaign';
    el.innerHTML = `
      <div class="fin-campaign-head"><span id="${uid}-label">${escapeHtml(options.label || 'Campaign')}</span><small data-campaign-optional></small></div>
      <div class="fin-seg fin-campaign-modes" role="radiogroup" aria-labelledby="${uid}-label">
        <span class="fin-seg-pill" aria-hidden="true"></span>
        ${MODES.map(([key, label]) => `<button type="button" role="radio" aria-checked="false" data-campaign-mode="${key}">${label}</button>`).join('')}
      </div>
      <div class="fin-campaign-body" data-campaign-body></div>
      <p class="fin-campaign-note" data-campaign-note role="status"></p>
      <p class="admin-form-error" id="${uid}-error" data-campaign-error role="alert" hidden></p>
    `;
    host.replaceChildren(el);
    const find = (selector) => el.querySelector(selector);
    const body = find('[data-campaign-body]');
    const noteLine = find('[data-campaign-note]');
    const errorLine = find('[data-campaign-error]');

    // ---------- the segmented control, as Brand and Receipt draw it ----------
    const placePill = (group, animate = true) => {
      const pill = group?.querySelector('.fin-seg-pill');
      const active = group?.querySelector('[aria-checked="true"]');
      if (!pill || !active?.offsetWidth) return;
      if (!animate) pill.classList.add('is-instant');
      pill.style.opacity = '1';
      pill.style.width = `${active.offsetWidth}px`;
      pill.style.height = `${active.offsetHeight}px`;
      pill.style.transform = `translate3d(${active.offsetLeft}px, ${active.offsetTop}px, 0)`;
      if (!animate) requestAnimationFrame(() => pill.classList.remove('is-instant'));
    };
    const syncRadios = (group, value, animate = true) => {
      group?.querySelectorAll('[role="radio"]').forEach((button) => {
        const on = (button.dataset.campaignMode || button.dataset.campaignUnit) === value;
        button.setAttribute('aria-checked', on ? 'true' : 'false');
        button.tabIndex = on ? 0 : -1;
      });
      placePill(group, animate);
    };
    const modeGroup = find('.fin-campaign-modes');
    const observer = window.ResizeObserver ? new ResizeObserver(() => {
      placePill(modeGroup, false);
      placePill(find('.fin-campaign-unit'), false);
    }) : null;
    observer?.observe(modeGroup);

    // ---------- amounts of a split ----------
    const remember = () => {
      weights = rows.map((row) => row.amount);
      full = total > 0 && used() === total;
    };
    const recount = () => {
      if (even) {
        const parts = share(total, rows.map((row) => (row.code ? 1 : 0)));
        rows.forEach((row, index) => { row.amount = parts[index]; row.percent = total > 0 ? (parts[index] / total) * 100 : 0; });
        return;
      }
      if (unit === 'percent') {
        const percents = rows.map((row) => row.percent || 0);
        const parts = Math.abs(sum(percents) - 100) < 1e-6 ? share(total, percents) : percents.map((percent) => Math.round((total * percent) / 100));
        rows.forEach((row, index) => { row.amount = parts[index]; });
      } else if (full) {
        const parts = share(total, weights);
        rows.forEach((row, index) => { row.amount = parts[index]; });
      }
    };

    // ---------- drawing ----------
    const triggerMarkup = (code, target, label) => {
      const campaign = campaignOf(code);
      return `
        <div class="admin-accounting-category-combobox fin-campaign-combo" data-campaign-combo="${target}">
          <button type="button" class="admin-accounting-category-trigger" data-campaign-trigger aria-haspopup="listbox" aria-expanded="false" aria-label="${escapeHtml(campaign ? `${label}: ${campaign.name}, ${campaign.code}` : `${label}: choose campaign`)}" aria-describedby="${uid}-error">
            <span class="fin-campaign-pick${campaign ? '' : ' is-empty'}"><strong>${escapeHtml(campaign ? campaign.name : 'Choose campaign')}</strong>${campaign ? `<small data-campaign-share>${escapeHtml(campaign.code)}</small>` : ''}</span>
            <b aria-hidden="true">⌄</b>
          </button>
        </div>
      `;
    };
    const rowMarkup = (row, index) => {
      const name = campaignOf(row.code)?.name || `campaign ${index + 1}`;
      return `
        <div class="fin-campaign-row" data-campaign-row="${index}">
          ${triggerMarkup(row.code, String(index), `Campaign ${index + 1}`)}
          <span class="fin-amount fin-campaign-amount"><b aria-hidden="true"></b><input type="text" inputmode="${unit === 'percent' ? 'decimal' : 'numeric'}" autocomplete="off" placeholder="0" data-campaign-amount aria-label="${unit === 'percent' ? 'Percentage' : 'Amount'} for ${escapeHtml(name)}"></span>
          <button type="button" class="fin-campaign-remove" data-campaign-remove aria-label="Remove ${escapeHtml(name)}" title="Remove"${rows.length < 2 ? ' disabled' : ''}><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
        </div>
      `;
    };
    // Everything that follows from the numbers, without touching the field somebody is typing in.
    const refresh = () => {
      if (mode !== 'split') return;
      body.querySelectorAll('[data-campaign-row]').forEach((node, index) => {
        const row = rows[index];
        if (!row) return;
        const input = node.querySelector('[data-campaign-amount]');
        const value = unit === 'percent' ? (row.percent ? percentText(row.percent) : '') : (row.amount ? grouped(row.amount) : '');
        if (input && input !== document.activeElement) input.value = value;
        const prefix = node.querySelector('.fin-campaign-amount > b');
        if (prefix) prefix.textContent = unit === 'percent' ? '%' : 'Rp';
        const other = node.querySelector('[data-campaign-share]');
        if (other) other.textContent = [row.code, row.amount && total ? (unit === 'percent' ? rupiah(row.amount) : `${percentText((row.amount / total) * 100)}%`) : ''].filter(Boolean).join(' · ');
      });
      body.querySelector('.fin-campaign-rows')?.classList.toggle('is-percent', unit === 'percent');
      const rest = total - used();
      const line = find('[data-campaign-rest]');
      if (!line) return;
      line.classList.toggle('is-over', total > 0 && rest < 0);
      line.classList.toggle('is-done', total > 0 && rest === 0);
      line.innerHTML = total <= 0 ? '<span>Enter the amount first</span>'
        : (rest === 0 ? '<span>Everything is assigned</span>'
          : `<span>${rest > 0 ? 'Not assigned' : 'Too much'}</span><b>${rupiah(Math.abs(rest))}</b>`);
    };
    const drawBody = () => {
      closeMenu(false);
      if (mode === 'one') {
        body.innerHTML = triggerMarkup(single, 'one', 'Campaign');
      } else if (mode === 'split') {
        body.innerHTML = `
          <div class="fin-campaign-rows" role="group" aria-label="Campaigns and their amounts">
            ${rows.map(rowMarkup).join('')}
            <p class="fin-campaign-rest" data-campaign-rest role="status"></p>
          </div>
          <div class="fin-campaign-tools">
            <button type="button" class="ed-btn is-small" data-campaign-add>Add campaign</button>
            <button type="button" class="ed-btn is-small" data-campaign-even>Split evenly</button>
            <div class="fin-seg fin-campaign-unit" role="radiogroup" aria-label="Type the split in">
              <span class="fin-seg-pill" aria-hidden="true"></span>
              <button type="button" role="radio" aria-checked="false" data-campaign-unit="amount" aria-label="Rupiah">Rp</button>
              <button type="button" role="radio" aria-checked="false" data-campaign-unit="percent" aria-label="Percent">%</button>
            </div>
          </div>
        `;
        syncRadios(find('.fin-campaign-unit'), unit, false);
        refresh();
      } else {
        body.innerHTML = `
          <input type="text" maxlength="160" autocomplete="off" placeholder="Short reason" data-campaign-reason aria-label="Why this is not for a campaign" aria-describedby="${uid}-error">
          <div class="fin-campaign-reasons" aria-label="Common reasons">${REASONS.map((reason) => `<button type="button" class="ed-chip" data-campaign-quick-reason>${escapeHtml(reason)}</button>`).join('')}</div>
        `;
        find('[data-campaign-reason]').value = note;
      }
    };
    const draw = (animate = true) => {
      find('[data-campaign-optional]').textContent = required ? '' : 'Optional';
      syncRadios(modeGroup, mode, animate);
      drawBody();
    };
    const say = (text) => { noteLine.textContent = text || ''; };
    const showError = (text) => {
      errorLine.textContent = text || '';
      errorLine.hidden = !text;
      el.classList.toggle('is-invalid', Boolean(text));
      el.querySelectorAll('[data-campaign-trigger], [data-campaign-reason]').forEach((node) => {
        if (text) node.setAttribute('aria-invalid', 'true'); else node.removeAttribute('aria-invalid');
      });
    };
    const settle = (text = '') => { showError(''); say(text); changed(); };

    // ---------- choosing a campaign ----------
    const visibleCampaigns = (query, target) => {
      const words = query.toLowerCase().split(/\s+/).filter(Boolean);
      const taken = target === 'one' ? [] : rows.filter((_, index) => String(index) !== target).map((row) => row.code);
      return campaigns.filter((campaign) => fits(campaign, brand) && !taken.includes(campaign.code)
        && words.every((word) => `${campaign.code} ${campaign.name} ${brandName(campaign)}`.toLowerCase().includes(word)));
    };
    const drawResults = () => {
      const { menu, search, target } = openMenu;
      const list = visibleCampaigns(search.value, target);
      const current = target === 'one' ? single : rows[Number(target)]?.code;
      const order = [...new Set([...Object.keys(BRANDS), ...list.map((campaign) => campaign.brand_key)])];
      const groups = order.map((key) => list.filter((campaign) => campaign.brand_key === key)).filter((group) => group.length);
      const results = menu.querySelector('[role="listbox"]');
      let index = 0;
      const optionMarkup = (campaign) => `
        <button type="button" role="option" tabindex="-1" id="${uid}-option-${index++}" data-campaign-option="${escapeHtml(campaign.code)}" aria-selected="${campaign.code === current ? 'true' : 'false'}">
          <span>${escapeHtml(campaign.name || campaign.code)}</span>
          <small>${escapeHtml(campaign.code)} · ${escapeHtml(when(campaign))}</small>
        </button>`;
      const clear = current && !search.value && (!required || options.allowEmpty)
        ? `<button type="button" role="option" tabindex="-1" id="${uid}-option-${index++}" data-campaign-option="" aria-selected="false"><span>No campaign</span><small>Leave it open for now</small></button>` : '';
      results.innerHTML = groups.length
        ? clear + groups.map((group) => `<div role="group" aria-label="${escapeHtml(brandName(group[0]))}"><p aria-hidden="true">${escapeHtml(brandName(group[0]))}</p>${group.map(optionMarkup).join('')}</div>`).join('')
        : `<p class="admin-accounting-category-empty">${search.value ? 'No campaign matches.' : `There is no ${brandKey(brand) ? `${escapeHtml(BRANDS[brandKey(brand)])} ` : ''}campaign to choose. Make one in Marketing.`}</p>`;
      const all = [...results.querySelectorAll('[role="option"]')];
      const start = search.value ? 0 : Math.max(0, all.findIndex((node) => node.getAttribute('aria-selected') === 'true'));
      point(all.length ? start : -1);
    };
    const point = (index) => {
      const all = [...openMenu.menu.querySelectorAll('[role="option"]')];
      all.forEach((node, position) => node.classList.toggle('is-active', position === index));
      openMenu.index = index;
      const active = all[index];
      if (active) openMenu.search.setAttribute('aria-activedescendant', active.id); else openMenu.search.removeAttribute('aria-activedescendant');
      active?.scrollIntoView({ block: 'nearest' });
    };
    function closeMenu(refocus = false) {
      if (!openMenu) return;
      const { menu, trigger } = openMenu;
      openMenu = null;
      menu.remove();
      trigger.setAttribute('aria-expanded', 'false');
      if (refocus) trigger.focus();
    }
    const openFor = (combo, typed = '') => {
      const trigger = combo.querySelector('[data-campaign-trigger]');
      const target = combo.dataset.campaignCombo;
      if (openMenu?.trigger === trigger) { closeMenu(true); return; }
      closeMenu(false);
      const menu = document.createElement('div');
      menu.className = 'admin-accounting-category-menu fin-campaign-menu';
      menu.innerHTML = `
        <div class="admin-accounting-category-search">
          <span aria-hidden="true">⌕</span>
          <input type="search" role="combobox" aria-expanded="true" aria-controls="${uid}-list" aria-autocomplete="list" autocomplete="off" placeholder="Search name or code" aria-label="Search campaigns" data-campaign-search>
        </div>
        <div class="admin-accounting-category-results" id="${uid}-list" role="listbox" aria-label="Campaigns"></div>
      `;
      combo.append(menu);
      const search = menu.querySelector('[data-campaign-search]');
      search.value = typed;
      openMenu = { menu, search, trigger, target, index: -1 };
      trigger.setAttribute('aria-expanded', 'true');
      // Up or down, wherever the list has more room inside the page or the dialog around it.
      const box = trigger.getBoundingClientRect();
      const around = combo.closest('.admin-accounting-drawer-card, .admin-modal-card')?.getBoundingClientRect();
      const above = box.top - Math.max(12, around?.top || 12) - 8;
      const below = Math.min(window.innerHeight - 12, around?.bottom || window.innerHeight - 12) - box.bottom - 8;
      const upward = below < 260 && above > below;
      menu.classList.toggle('opens-upward', upward);
      menu.classList.toggle('aligns-left', box.right - Math.min(380, window.innerWidth - 32) < Math.max(12, around?.left || 12));
      menu.style.setProperty('--accounting-category-results-max-height', `${Math.max(120, (upward ? above : below) - 62)}px`);
      drawResults();
      search.focus({ preventScroll: true });
    };
    const choose = (code) => {
      const { target } = openMenu;
      closeMenu(false);
      if (target === 'one') {
        single = code;
        drawBody();
        find('[data-campaign-trigger]')?.focus();
      } else {
        const index = Number(target);
        rows[index].code = code;
        if (even) recount();
        drawBody();
        const empty = rows.findIndex((row) => !row.code);
        const node = body.querySelector(`[data-campaign-row="${empty >= 0 && code ? empty : index}"]`);
        const next = empty >= 0 || !code ? node?.querySelector('[data-campaign-trigger]') : node?.querySelector('[data-campaign-amount]');
        next?.focus();
        if (next instanceof HTMLInputElement) next.select();
      }
      settle();
    };

    // ---------- modes ----------
    const setMode = (next) => {
      if (next === mode) return;
      if (next === 'split') {
        const kept = chosen();
        if (!(kept.length > 1 && (!single || kept.some((row) => row.code === single)))) {
          rows = [{ code: single, amount: 0, percent: 0 }, { code: '', amount: 0, percent: 0 }];
          even = true;
          recount();
        }
      }
      if (mode === 'split' && next === 'one') single = [...chosen()].sort((a, b) => b.amount - a.amount)[0]?.code || '';
      mode = next;
      draw();
      settle();
    };
    const setUnit = (next) => {
      if (next === unit) return;
      unit = next;
      if (unit === 'percent') rows.forEach((row) => { row.percent = total > 0 ? (row.amount / total) * 100 : 0; });
      else remember();
      drawBody();
      find(`[data-campaign-unit="${unit}"]`)?.focus();
    };

    // ---------- events ----------
    el.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      const option = target?.closest('[data-campaign-option]');
      if (option) { choose(option.dataset.campaignOption); return; }
      const trigger = target?.closest('[data-campaign-trigger]');
      if (trigger) { openFor(trigger.closest('[data-campaign-combo]')); return; }
      const modeButton = target?.closest('[data-campaign-mode]');
      if (modeButton) { setMode(modeButton.dataset.campaignMode); return; }
      const unitButton = target?.closest('[data-campaign-unit]');
      if (unitButton) { setUnit(unitButton.dataset.campaignUnit); return; }
      const reason = target?.closest('[data-campaign-quick-reason]');
      if (reason) {
        note = reason.textContent.trim();
        find('[data-campaign-reason]').value = note;
        settle();
        return;
      }
      if (target?.closest('[data-campaign-add]')) {
        const rest = total - used();
        rows.push({ code: '', amount: !even && rest > 0 ? rest : 0, percent: !even && total > 0 && rest > 0 ? (rest / total) * 100 : 0 });
        if (!even) remember();
        drawBody();
        openFor(body.querySelector(`[data-campaign-row="${rows.length - 1}"] [data-campaign-combo]`));
        changed();
        return;
      }
      if (target?.closest('[data-campaign-even]')) {
        even = true;
        recount();
        drawBody();
        find('[data-campaign-even]')?.focus();
        settle();
        return;
      }
      const remove = target?.closest('[data-campaign-remove]');
      if (remove && rows.length > 1) {
        const index = Number(remove.closest('[data-campaign-row]').dataset.campaignRow);
        rows.splice(index, 1);
        if (even) recount(); else remember();
        drawBody();
        body.querySelector(`[data-campaign-row="${Math.min(index, rows.length - 1)}"] [data-campaign-trigger]`)?.focus();
        settle();
      }
    });
    el.addEventListener('input', (event) => {
      const input = event.target;
      if (!(input instanceof HTMLInputElement)) return;
      if (input.matches('[data-campaign-search]')) { drawResults(); return; }
      if (input.matches('[data-campaign-reason]')) { note = input.value; showError(''); changed(); return; }
      if (!input.matches('[data-campaign-amount]')) return;
      const row = rows[Number(input.closest('[data-campaign-row]').dataset.campaignRow)];
      even = false;
      if (unit === 'percent') {
        const clean = input.value.replace(/[^0-9.,]/g, '').replace('.', ',');
        input.value = clean;
        row.percent = Math.min(100, Number(clean.replace(',', '.')) || 0);
        recount();
      } else {
        row.amount = digits(input.value);
        input.value = row.amount ? grouped(row.amount) : '';
      }
      remember();
      refresh();
      settle();
    });
    el.addEventListener('focusout', (event) => {
      if (event.target instanceof Element && event.target.matches('[data-campaign-amount]')) window.setTimeout(refresh, 0);
    });
    el.addEventListener('keydown', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      const radio = target?.closest('[role="radio"]');
      if (radio && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) {
        const buttons = [...radio.parentElement.querySelectorAll('[role="radio"]')];
        const current = buttons.indexOf(radio);
        const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
          : (current + (['ArrowLeft', 'ArrowUp'].includes(event.key) ? -1 : 1) + buttons.length) % buttons.length;
        event.preventDefault();
        buttons[next].click();
        (buttons[next].isConnected ? buttons[next] : find(`[data-campaign-unit="${unit}"]`))?.focus();
        return;
      }
      if (target?.matches('[data-campaign-trigger]') && !openMenu) {
        const letter = event.key.length === 1 && /\S/.test(event.key) && !event.ctrlKey && !event.metaKey && !event.altKey;
        if (!letter && event.key !== 'ArrowDown') return;
        event.preventDefault();
        openFor(target.closest('[data-campaign-combo]'), letter ? event.key : '');
        return;
      }
      if (!openMenu || !target?.matches('[data-campaign-search]')) return;
      const count = openMenu.menu.querySelectorAll('[role="option"]').length;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (count) point((openMenu.index + (event.key === 'ArrowDown' ? 1 : -1) + count) % count);
      } else if (event.key === 'Enter') {
        event.preventDefault(); // never the form around it
        const active = openMenu.menu.querySelectorAll('[role="option"]')[openMenu.index];
        if (active) choose(active.dataset.campaignOption);
      } else if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        closeMenu(true);
      } else if (event.key === 'Tab') {
        closeMenu(true);
      }
    });
    const outside = (event) => {
      if (openMenu && !(event.target instanceof Element && event.target.closest('[data-campaign-combo]') === openMenu.menu.parentElement)) closeMenu(false);
    };
    document.addEventListener('pointerdown', outside, true);

    // ---------- what the page uses ----------
    const setValue = (value = {}) => {
      const allocations = (Array.isArray(value.allocations) ? value.allocations : [])
        .map((row) => ({ code: String(row.campaign_code || row.code || ''), amount: Math.round(Number(row.amount) || 0), name: row.name || row.campaign_name, brand_key: row.brand_key }))
        .filter((row) => row.code);
      known.clear();
      allocations.forEach((row) => known.set(row.code, { code: row.code, name: row.name || row.code, brand_key: row.brand_key }));
      note = String(value.note || '');
      unit = 'amount';
      single = '';
      rows = [];
      even = true;
      full = false;
      if (value.exempt) {
        mode = 'none';
      } else if (allocations.length > 1 || (allocations.length === 1 && allocations[0].amount !== total)) {
        mode = 'split';
        even = false;
        rows = allocations.map((row) => ({ code: row.code, amount: row.amount, percent: total > 0 ? (row.amount / total) * 100 : 0 }));
        remember();
      } else {
        mode = 'one';
        single = allocations[0]?.code || '';
      }
      draw(false);
      showError('');
      say('');
    };
    const isEmpty = () => (mode === 'one' ? !single : mode === 'split' ? !chosen().length : false);
    const problem = () => {
      if (mode === 'none') return note.trim() ? '' : 'Write a short reason, so the others understand it later.';
      if (mode === 'one') return single || !required ? '' : needed;
      if (!chosen().length) return required || rows.some((row) => row.amount > 0) ? needed : '';
      if (rows.some((row) => !row.code && row.amount > 0)) return 'Choose a campaign in every row, or remove the row.';
      const zero = chosen().find((row) => !(row.amount > 0));
      if (zero) return `Enter an amount for ${campaignOf(zero.code)?.name || zero.code}, or remove the row.`;
      if (used() > total) return `The campaigns add up to ${rupiah(used() - total)} more than the amount.`;
      return '';
    };
    const payload = () => {
      if (mode === 'none') return { campaign_exempt: { note: note.trim() } };
      const list = mode === 'one'
        ? (single ? [{ campaign_code: single, amount: total }] : [])
        : rows.filter((row) => row.code && row.amount > 0).map((row) => ({ campaign_code: row.code, amount: row.amount }));
      return list.length || options.allowEmpty ? { campaign_allocations: list } : {};
    };
    setValue(options.value || {});

    return {
      element: el,
      setValue,
      reset: () => setValue({}),
      setCampaigns: (list) => {
        if (list === campaigns) return;
        campaigns = Array.isArray(list) ? list : [];
        if (!el.contains(document.activeElement)) drawBody(); // never under somebody's fingers
      },
      setRequired: (value) => {
        if (required === Boolean(value)) return;
        required = Boolean(value);
        find('[data-campaign-optional]').textContent = required ? '' : 'Optional';
        showError('');
      },
      setAmount: (value) => {
        const next = Math.max(0, Math.round(Number(value) || 0));
        if (next === total) return;
        total = next;
        if (rows.length) recount();
        refresh();
        if (!errorLine.hidden && !problem()) showError('');
      },
      setBrand: (value) => {
        const next = String(value || '');
        if (next === brand) return;
        brand = next;
        const wrong = (code) => { const campaign = campaigns.find((item) => item.code === code); return Boolean(campaign) && !fits(campaign, brand); };
        const names = [];
        if (wrong(single)) { if (mode === 'one') names.push(campaignOf(single)); single = ''; }
        rows.forEach((row) => { if (wrong(row.code)) { if (mode === 'split') names.push(campaignOf(row.code)); row.code = ''; } });
        if (!names.length) return;
        if (even && rows.length) recount();
        drawBody();
        const words = names.map((campaign) => campaign.name).join(', ');
        settle(`Cleared ${words}: ${names.length > 1 ? 'they do not belong' : 'it does not belong'} to ${BRANDS[brandKey(brand)] || brand}.`);
      },
      isEmpty,
      problem,
      payload,
      total: () => total,
      mode: () => mode,
      cleared: () => noteLine.textContent,
      showError,
      focus: () => {
        const node = mode === 'none' ? find('[data-campaign-reason]')
          : (mode === 'split' ? (body.querySelector('.fin-campaign-pick.is-empty')?.closest('button') || find('[data-campaign-amount]')) : find('[data-campaign-trigger]'));
        el.scrollIntoView({ block: 'nearest' });
        node?.focus({ preventScroll: true });
      },
      destroy: () => {
        document.removeEventListener('pointerdown', outside, true);
        observer?.disconnect();
        el.remove();
      }
    };
  };

  window.CampaignPicker = { create, summary, share, brandKey, fits, nameOf, when, NEEDED };
})();
