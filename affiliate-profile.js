document.addEventListener('DOMContentLoaded', () => {
  const root = document.querySelector('[data-affiliate-profile]');
  if (!root) return;

  const themeStorageKey = 'jg-admin-theme';
  const themeCookieMaxAge = 60 * 60 * 24 * 365 * 2;
  const themeOptions = ['dark', 'light'];
  const endpoint = root.dataset.affiliatesEndpoint || './affiliates.php';
  const affiliateCode = (root.dataset.affiliateCode || '').trim().toUpperCase();
  const menuShell = document.querySelector('[data-menu-shell]');
  const menuTrigger = document.querySelector('[data-menu-trigger]');
  const menuPanel = document.querySelector('[data-menu-panel]');
  const profileTitle = document.querySelector('[data-profile-title]');
  const profileStatus = document.querySelector('[data-profile-status]');
  const urlsSub = document.querySelector('[data-profile-urls-sub]');
  const analyticsEndpoint = root.dataset.analyticsEndpoint || '../api/analytics/';
  const profileName = document.querySelector('[data-profile-name]');
  const profileForm = document.querySelector('[data-profile-form]');
  const profileError = document.querySelector('[data-profile-error]');
  const profileUrls = document.querySelector('[data-profile-urls]');
  const loader = document.querySelector('[data-admin-loader]');
  const loaderProgress = document.querySelector('[data-admin-loader-progress]');
  const loaderLabel = document.querySelector('[data-admin-loader-label]');

  const state = {
    affiliate: null,
    checkouts: null,
    pages: []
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
    setLoaderState(100, 'Affiliate profile ready');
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
  const renderUrls = (affiliate) => {
    if (!profileUrls) return;
    const urls = affiliate?.urls && typeof affiliate.urls === 'object' ? affiliate.urls : {};
    // One row per landing page: its link, the checkouts it brought in the last 30 days (by source) and Copy.
    // Checkouts per landing page from by_url (page_path); a plain "platform" key may fall back to its source total.
    // A product_platform page never borrows its platform's total, which would count the other product too.
    const checkoutsFor = (key, path) => {
      if (!state.checkouts) return null;
      const clean = String(path || '').replace(/^\/+|\/+$/g, '').toLowerCase();
      const pageRows = state.pages.filter((row) => String(row.page_path || '').replace(/^\/+|\/+$/g, '').toLowerCase() === clean);
      if (pageRows.length) return pageRows.reduce((sum, row) => sum + Number(row.checkout_clicks || 0), 0);
      if (!String(key).includes('_')) return Number(state.checkouts[String(key).toLowerCase()] || 0);
      return state.pages.length ? 0 : null;
    };
    // Keys are "platform" or "product_platform" (live data: "bubur_facebook" -> "Bubur · Facebook").
    const pageName = (key) => String(key || '').split('_').filter(Boolean).map((part) => PLATFORM_LABELS[part.toLowerCase()] || toTitleCase(part)).join(' · ');
    const items = Object.entries(urls).map(([key, url]) => {
      const path = String(url || '');
      const full = `https://jenanggemi.com${path.startsWith('/') ? '' : '/'}${path}`;
      const count = checkoutsFor(key, path);
      return `
      <div class="g-url-row">
        <div class="g-url-copy"><strong>${escapeHtml(pageName(key))}</strong><a class="admin-affiliate-url" href="${escapeHtml(full)}" target="_blank" rel="noopener"><code>${escapeHtml(full.replace(/^https:\/\//, ''))}</code></a></div>
        <span class="g-url-count"><b>${count === null ? '–' : count.toLocaleString('id-ID')}</b>checkouts</span>
        <button type="button" class="g-copy-btn" data-copy-url="${escapeHtml(full)}">Copy</button>
      </div>`;
    }).join('');
    profileUrls.innerHTML = items || '<p class="g-caption">No landing pages yet. Tick a platform and save.</p>';
  };

  profileUrls?.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-url]');
    if (!button) return;
    try { await navigator.clipboard.writeText(button.dataset.copyUrl); button.textContent = 'Copied'; } catch (_error) { button.textContent = 'Copy failed'; }
    window.setTimeout(() => { button.textContent = 'Copy'; }, 1800);
  });

  const syncSwitchText = () => {
    profileForm?.querySelectorAll('.g-switch-field').forEach((field) => {
      const input = field.querySelector('input');
      const stateText = field.querySelector('.g-switch-state');
      if (input && stateText) stateText.textContent = input.checked ? stateText.dataset.on : stateText.dataset.off;
    });
  };
  profileForm?.addEventListener('change', syncSwitchText);
  document.querySelector('[data-profile-reset]')?.addEventListener('click', () => { if (state.affiliate) renderAffiliate(state.affiliate); });

  const renderAffiliate = (affiliate) => {
    state.affiliate = affiliate;
    const displayName = affiliate.name || affiliate.code || 'Affiliate Profile';
    if (profileTitle) profileTitle.textContent = displayName;
    document.title = `${displayName} | Jenang Gemi Executive Dashboard`;
    // Live when it has at least one landing page (a platform) and one product page switched on.
    const live = (affiliate.platforms || []).length > 0 && (affiliate.products || []).length > 0;
    if (profileStatus) {
      profileStatus.hidden = false;
      profileStatus.textContent = live ? 'Active' : 'No pages';
      profileStatus.className = `ed-pill ${live ? 'is-good' : ''}`;
    }
    if (urlsSub) urlsSub.textContent = `Share these links; visits and checkouts count for ${displayName}`;
    if (profileName) profileName.textContent = displayName;
    if (profileForm) {
      const nameInput = profileForm.querySelector('input[name="name"]');
      if (nameInput instanceof HTMLInputElement) {
        nameInput.value = affiliate.name || '';
      }
      profileForm.querySelectorAll('input[name="platforms[]"]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) return;
        input.checked = Array.isArray(affiliate.platforms) && affiliate.platforms.includes(input.value);
      });
      profileForm.querySelectorAll('input[name="products[]"]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) return;
        input.checked = Array.isArray(affiliate.products) && affiliate.products.includes(input.value);
      });
    }
    renderUrls(affiliate);
    syncSwitchText();
  };

  const loadAffiliate = async (showLoader = false) => {
    if (!affiliateCode) {
      throw new Error('Affiliate code is required.');
    }
    if (showLoader) setLoaderState(34, 'Loading affiliate profile');
    const payload = await requestJson(endpoint);
    const affiliate = Array.isArray(payload.affiliates)
      ? payload.affiliates.find((item) => String(item.code || '').toUpperCase() === affiliateCode)
      : null;
    if (!affiliate) {
      throw new Error(`Affiliate ${affiliateCode} not found.`);
    }
    renderAffiliate(affiliate);
    if (showLoader) finishLoader();
    loadCheckouts();
  };

  // Checkouts per landing page: the affiliate's checkouts by source over the last 30 days.
  const loadCheckouts = async () => {
    try {
      const params = new URLSearchParams({ timeframe: '30d', timezone: 'Asia/Jakarta', dataset: 'affiliate', affiliate_code: affiliateCode, recent_limit: '0' });
      const data = await requestJson(`${analyticsEndpoint}?${params.toString()}`);
      state.checkouts = Object.fromEntries((data.by_source || []).map((row) => [String(row.source || '').toLowerCase(), Number(row.checkout_clicks || 0)]));
      state.pages = Array.isArray(data.by_url) ? data.by_url : [];
    } catch (_error) {
      state.checkouts = null;
    }
    if (state.affiliate) renderUrls(state.affiliate);
  };

  profileForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const formData = new FormData(profileForm);
    const submitButton = profileForm.querySelector('[type="submit"]');
    const payload = {
      code: affiliateCode,
      name: String(formData.get('name') || '').trim(),
      platforms: formData.getAll('platforms[]').map((value) => String(value)),
      products: formData.getAll('products[]').map((value) => String(value))
    };

    try {
      if (profileError) {
        profileError.hidden = true;
        profileError.textContent = '';
      }
      submitButton?.classList.add('is-loading');
      if (submitButton) submitButton.disabled = true;
      const response = await requestJson(endpoint, {
        method: 'PATCH',
        body: JSON.stringify(payload)
      });
      renderAffiliate(response.affiliate || state.affiliate);
      if (submitButton) {
        submitButton.textContent = 'Saved';
        window.setTimeout(() => { submitButton.textContent = 'Save profile'; }, 1600);
      }
    } catch (error) {
      if (profileError) {
        profileError.hidden = false;
        profileError.textContent = error.message;
      }
    } finally {
      submitButton?.classList.remove('is-loading');
      if (submitButton) submitButton.disabled = false;
    }
  });

  document.querySelector('[data-delete-affiliate]')?.addEventListener('click', async () => {
    if (!window.confirm(`Delete affiliate ${affiliateCode}? This will remove all generated landing pages for that affiliate.`)) {
      return;
    }
    try {
      await requestJson(endpoint, {
        method: 'DELETE',
        body: JSON.stringify({ code: affiliateCode })
      });
      window.location.href = '../affiliate-profiles/';
    } catch (error) {
      if (profileError) {
        profileError.hidden = false;
        profileError.textContent = error.message;
      }
    }
  });

  const initialize = async () => {
    try {
      await loadAffiliate(true);
    } catch (error) {
      if (profileError) {
        profileError.hidden = false;
        profileError.textContent = error.message;
      }
      finishLoader();
    }
  };

  initialize();
});
