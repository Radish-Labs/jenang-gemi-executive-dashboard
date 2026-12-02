document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-affiliate-profiles]');
  if (!root) return;

  const themeStorageKey = 'jg-admin-theme';
  const themeCookieMaxAge = 60 * 60 * 24 * 365 * 2;
  const themeOptions = ['dark', 'light'];
  const endpoint = root.dataset.affiliatesEndpoint || './affiliates.php';
  const liveEndpoint = root.dataset.liveEndpoint || './live/';
  const menuShell = document.querySelector('[data-menu-shell]');
  const menuTrigger = document.querySelector('[data-menu-trigger]');
  const menuPanel = document.querySelector('[data-menu-panel]');
  const affiliateList = document.querySelector('[data-affiliate-list]');
  const affiliateModal = document.querySelector('[data-affiliate-modal]');
  const affiliateForm = document.querySelector('[data-affiliate-form]');
  const affiliateFormError = document.querySelector('[data-affiliate-form-error]');
  const loader = document.querySelector('[data-admin-loader]');
  const loaderProgress = document.querySelector('[data-admin-loader-progress]');
  const loaderLabel = document.querySelector('[data-admin-loader-label]');

  const analyticsEndpoint = root.dataset.analyticsEndpoint || '../api/analytics/';
  const state = {
    affiliates: [],
    stats: null,
    statsError: '',
    liveSequence: -1,
    liveSource: null
  };

  const escapeHtml = (value) => String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  const toTitleCase = (value) => String(value || '').toLowerCase().replace(/\b\w/g, (char) => char.toUpperCase());

  const setLoaderState = (progress, label) => {
    if (loaderProgress) loaderProgress.style.width = `${Math.max(8, Math.min(progress, 100))}%`;
    if (loaderLabel && label) loaderLabel.textContent = label;
  };

  const finishLoader = () => {
    setLoaderState(100, 'Affiliate profiles ready');
    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(() => {
        document.body.classList.remove('is-loading');
        document.body.classList.add('is-ready');
        if (loader) window.setTimeout(() => loader.remove(), 500);
      });
    });
  };

  const requestJson = async (url, options = {}) => {
    const response = await fetch(url, {
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {})
      },
      credentials: 'same-origin',
      ...options
    });

    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(payload.error || `HTTP ${response.status}`);
    }
    return payload;
  };

  const PLATFORM_LABELS = { youtube: 'YouTube', facebook: 'Facebook', instagram: 'Instagram', tiktok: 'TikTok' };
  const platformLabel = (value) => PLATFORM_LABELS[String(value || '').toLowerCase()] || toTitleCase(value);
  const initials = (name) => String(name || '?').replace(/^(dr|drs|ir|hj|h)\.?\s+/i, '').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || '?';
  const searchInput = document.querySelector('[data-affiliate-search]');

  // Checkouts in the last 30 days and a daily sparkline, from ?action=affiliate_leaderboard.
  const statsFor = (code) => (state.stats?.affiliates || []).find((row) => String(row.code || '').toUpperCase() === String(code || '').toUpperCase()) || null;
  const sparkline = (values) => {
    if (!values.length) return '';
    const max = Math.max(1, ...values);
    const width = 108;
    const height = 30;
    const step = values.length > 1 ? width / (values.length - 1) : width;
    const points = values.map((value, index) => `${(index * step).toFixed(1)},${(height - 2 - (value / max) * (height - 4)).toFixed(1)}`).join(' ');
    return `<svg class="g-spark" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" aria-hidden="true"><polyline points="${points}"/></svg>`;
  };
  const statsMarkup = (stats) => {
    if (state.statsError) return '<div class="g-affiliate-stats"><span><strong>–</strong><small>Checkouts unavailable</small></span></div>';
    if (!state.stats) return '<div class="g-affiliate-stats"><span><strong class="ed-skel g-stat-skel"></strong><small>checkouts in 30 days</small></span></div>';
    const checkouts = Number(stats?.checkout_clicks || 0);
    const daily = (stats?.daily || []).map((day) => Number(day.checkout_clicks || 0));
    return `<div class="g-affiliate-stats"><span><strong>${checkouts.toLocaleString('id-ID')}</strong><small>checkout${checkouts === 1 ? '' : 's'} in 30 days</small></span>${daily.length ? sparkline(daily) : ''}</div>`;
  };
  const loadStats = async () => {
    try {
      const params = new URLSearchParams({ action: 'affiliate_leaderboard', timeframe: '30d', timezone: 'Asia/Jakarta', daily_days: '30' });
      state.stats = await requestJson(`${analyticsEndpoint}?${params.toString()}`);
      state.statsError = '';
    } catch (error) {
      state.stats = null;
      state.statsError = error.message;
    }
    renderAffiliates();
  };

  const renderAffiliates = () => {
    if (!affiliateList) return;
    if (!state.affiliates.length) {
      affiliateList.innerHTML = '<div class="g-empty-card"><strong>No affiliates yet</strong><span>Add the first affiliate to create their landing pages.</span><button type="button" class="ed-btn is-primary" data-open-affiliate-modal>Add affiliate</button></div>';
      affiliateList.querySelector('[data-open-affiliate-modal]')?.addEventListener('click', openAffiliateModal);
      return;
    }
    const query = String(searchInput?.value || '').trim().toLowerCase();
    const visible = state.affiliates.filter((affiliate) => !query || [affiliate.name, affiliate.code, ...(affiliate.platforms || []), ...(affiliate.products || [])].join(' ').toLowerCase().includes(query));
    if (!visible.length) {
      affiliateList.innerHTML = '<div class="g-empty-card"><strong>No affiliates match</strong><span>Try a name, code, platform or product.</span></div>';
      return;
    }

    affiliateList.innerHTML = visible.map((affiliate, index) => {
      const urls = affiliate.urls && typeof affiliate.urls === 'object' ? affiliate.urls : {};
      const profileHref = `../affiliate-profile/?code=${encodeURIComponent(affiliate.code || '')}`;
      const urlLinks = Object.entries(urls).map(([platform, url]) => `
        <a class="admin-affiliate-url" href="https://jenanggemi.com${escapeHtml(String(url || ''))}" target="_blank" rel="noopener">
          <span>${escapeHtml(platformLabel(platform))}</span>
          <code>jenanggemi.com${escapeHtml(String(url || ''))}</code>
        </a>
      `).join('');
      const platforms = (Array.isArray(affiliate.platforms) ? affiliate.platforms : []).map(platformLabel).join(' · ');
      const stats = statsFor(affiliate.code);
      const products = (Array.isArray(affiliate.products) ? affiliate.products : []).map((product) => `<span class="ed-chip">${escapeHtml(toTitleCase(product))}</span>`).join('');

      return `
        <article class="g-affiliate-card" style="animation-delay:${Math.min(index, 12) * 30}ms">
          <div class="g-affiliate-head">
            <span class="g-avatar" aria-hidden="true">${escapeHtml(initials(affiliate.name || affiliate.code))}</span>
            <div class="g-affiliate-id">
              <h3><a href="${profileHref}" class="g-card-link">${escapeHtml(affiliate.name || affiliate.code || 'Affiliate')}</a></h3>
              <code>${escapeHtml(affiliate.code || '')}</code>
            </div>
            <span class="g-affiliate-platforms">${escapeHtml(platforms || 'No platforms')}</span>
          </div>
          ${statsMarkup(stats)}
          <div class="g-chip-row">${products || '<span class="g-caption">No products</span>'}</div>
          <div class="admin-affiliate-url-list">${urlLinks || '<span class="g-caption">No landing pages yet</span>'}</div>
        </article>
      `;
    }).join('');
  };

  const loadAffiliates = async (showLoader = false) => {
    if (showLoader) setLoaderState(24, 'Loading affiliate records');
    const payload = await requestJson(endpoint);
    state.affiliates = Array.isArray(payload.affiliates) ? payload.affiliates : [];
    renderAffiliates();
    if (showLoader) finishLoader();
  };

  let modalOpener = null;
  const closeAffiliateModal = () => {
    if (!affiliateModal) return;
    affiliateModal.hidden = true;
    modalOpener?.focus?.();
    affiliateForm?.reset();
    if (affiliateFormError) {
      affiliateFormError.hidden = true;
      affiliateFormError.textContent = '';
    }
  };

  const openAffiliateModal = (event) => {
    if (!affiliateModal) return;
    modalOpener = event?.currentTarget || document.activeElement;
    affiliateModal.hidden = false;
    window.setTimeout(() => affiliateForm?.querySelector('input[name="name"]')?.focus(), 30);
  };
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && affiliateModal && !affiliateModal.hidden) closeAffiliateModal();
  });
  searchInput?.addEventListener('input', renderAffiliates);

  const closeLiveStream = () => {
    if (state.liveSource) {
      state.liveSource.close();
      state.liveSource = null;
    }
  };

  const connectLiveStream = () => {
    if (!window.EventSource || !liveEndpoint) return;
    closeLiveStream();
    const source = new window.EventSource(`${liveEndpoint}?last_sequence=${encodeURIComponent(String(state.liveSequence))}`, { withCredentials: true });
    state.liveSource = source;

    source.addEventListener('change', async (event) => {
      try {
        const payload = JSON.parse(event.data || '{}');
        const nextSequence = Number(payload.sequence || 0);
        if (!Number.isFinite(nextSequence) || nextSequence <= state.liveSequence) return;
        state.liveSequence = nextSequence;
        if (payload.reason === 'analytics_event') return;
        await loadAffiliates(false);
      } catch (_) {
        // Keep current state until the next valid event.
      }
    });

    source.addEventListener('error', () => {
      closeLiveStream();
      window.setTimeout(() => {
        if (!document.hidden) connectLiveStream();
      }, 2000);
    });
  };

  document.querySelectorAll('[data-open-affiliate-modal]').forEach((button) => {
    button.addEventListener('click', openAffiliateModal);
  });

  document.querySelectorAll('[data-close-affiliate-modal]').forEach((node) => {
    node.addEventListener('click', closeAffiliateModal);
  });

  affiliateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const formData = new FormData(affiliateForm);
    const payload = {
      name: String(formData.get('name') || '').trim(),
      platforms: formData.getAll('platforms[]').map((value) => String(value)),
      products: formData.getAll('products[]').map((value) => String(value))
    };

    const submitButton = affiliateForm.querySelector('[type="submit"]');
    try {
      if (affiliateFormError) {
        affiliateFormError.hidden = true;
        affiliateFormError.textContent = '';
      }
      submitButton?.classList.add('is-loading');
      if (submitButton) submitButton.disabled = true;
      await requestJson(endpoint, {
        method: 'POST',
        body: JSON.stringify(payload)
      });
      closeAffiliateModal();
      await loadAffiliates(false);
    } catch (error) {
      if (affiliateFormError) {
        affiliateFormError.hidden = false;
        affiliateFormError.textContent = error.message;
      }
    } finally {
      submitButton?.classList.remove('is-loading');
      if (submitButton) submitButton.disabled = false;
    }
  });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      closeLiveStream();
      return;
    }
    connectLiveStream();
    loadAffiliates(false);
  });

  window.addEventListener('beforeunload', closeLiveStream);

  const initialize = async () => {
    loadStats();
    try {
      await loadAffiliates(true);
    } catch (error) {
      if (affiliateList) {
        affiliateList.innerHTML = `<div class="g-empty-card is-error"><strong>Affiliates could not be loaded</strong><span>${escapeHtml(error.message)}</span></div>`;
      }
      finishLoader();
    }
    connectLiveStream();
  };

  initialize();
});
