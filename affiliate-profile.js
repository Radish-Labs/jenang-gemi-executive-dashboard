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
  const profileCode = document.querySelector('[data-profile-code]');
  const profileName = document.querySelector('[data-profile-name]');
  const profileForm = document.querySelector('[data-profile-form]');
  const profileError = document.querySelector('[data-profile-error]');
  const profileUrls = document.querySelector('[data-profile-urls]');
  const loader = document.querySelector('[data-admin-loader]');
  const loaderProgress = document.querySelector('[data-admin-loader-progress]');
  const loaderLabel = document.querySelector('[data-admin-loader-label]');

  const state = {
    affiliate: null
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
    const items = Object.entries(urls).map(([platform, url]) => {
      const full = `https://jenanggemi.com${String(url || '')}`;
      return `
      <div class="g-url-row">
        <div class="g-url-copy"><strong>${escapeHtml(PLATFORM_LABELS[platform] || toTitleCase(platform))}</strong><a class="admin-affiliate-url" href="${escapeHtml(full)}" target="_blank" rel="noopener"><code>jenanggemi.com${escapeHtml(String(url || ''))}</code></a></div>
        <button type="button" class="ed-btn is-small" data-copy-url="${escapeHtml(full)}">Copy</button>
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
      if (input && stateText) stateText.textContent = input.checked ? 'On' : 'Off';
    });
  };
  profileForm?.addEventListener('change', syncSwitchText);
  document.querySelector('[data-profile-reset]')?.addEventListener('click', () => { if (state.affiliate) renderAffiliate(state.affiliate); });

  const renderAffiliate = (affiliate) => {
    state.affiliate = affiliate;
    const displayName = affiliate.name || affiliate.code || 'Affiliate Profile';
    if (profileTitle) profileTitle.textContent = displayName;
    document.title = `${displayName} | Jenang Gemi Executive Dashboard`;
    if (profileCode) profileCode.textContent = affiliate.code || 'Affiliate';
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
