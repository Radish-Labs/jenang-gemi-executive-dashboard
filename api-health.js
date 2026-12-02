const root = document.querySelector('[data-api-health]');

if (root) {
  const endpoint = root.dataset.apiHealthEndpoint || '../api/api-health/';
  const HEALTH_CACHE_KEY = 'jg-api-health-cache-v1';
  const HEALTH_CACHE_MAX_AGE_MS = 30 * 60 * 1000;
  const refreshButton = document.querySelector('[data-api-health-refresh]');
  const statusNode = document.querySelector('[data-api-health-status]');
  const updatedNode = document.querySelector('[data-api-health-updated]');
  const summaryNode = document.querySelector('[data-api-health-summary]');
  const dotNode = document.querySelector('[data-api-health-dot]');
  const checksBody = document.querySelector('[data-api-health-checks]');
  const failuresNode = document.querySelector('[data-api-health-failures]');
  const totalNode = document.querySelector('[data-health-total]');
  const failingNode = document.querySelector('[data-health-failing]');
  const loggedNode = document.querySelector('[data-health-logged]');
  const lastNode = document.querySelector('[data-health-last]');
  const failingNamesNode = document.querySelector('[data-health-failing-names]');
  const failingCard = document.querySelector('[data-health-failing-card]');
  const slowestNode = document.querySelector('[data-health-slowest]');
  const slowestNameNode = document.querySelector('[data-health-slowest-name]');
  let healthFilter = 'all';
  let lastChecks = [];
  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

  const readHealthCache = () => {
    try {
      const raw = window.localStorage.getItem(HEALTH_CACHE_KEY);
      if (!raw) return null;
      const entry = JSON.parse(raw);
      const savedAt = Number(entry?.savedAt || 0);
      if (!entry?.payload || !savedAt || Date.now() - savedAt > HEALTH_CACHE_MAX_AGE_MS) return null;
      return { payload: entry.payload, savedAt };
    } catch (_error) {
      return null;
    }
  };

  const writeHealthCache = (payload) => {
    try {
      window.localStorage.setItem(HEALTH_CACHE_KEY, JSON.stringify({ savedAt: Date.now(), payload }));
    } catch (_error) {
      try {
        window.localStorage.removeItem(HEALTH_CACHE_KEY);
      } catch (_removeError) {
        // Storage can be blocked by browser privacy settings.
      }
    }
  };

  const formatTime = (value) => {
    if (!value) return 'None';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return String(value);
    return new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Jakarta',
      day: '2-digit',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false
    }).format(date).replace(',', '').replace(':', '.').replace('Sept', 'Sep');
  };

  const statusLabel = (check) => check.ok
    ? '<span class="ed-pill is-good admin-health-badge admin-health-badge-ok">Passing</span>'
    : '<span class="ed-pill is-bad admin-health-badge admin-health-badge-fail">Failing</span>';
  // The account a check belongs to: "ZERO Shopee · API Ingest" -> "ZERO Shopee".
  const accountOf = (check) => (String(check.category || '').includes(' · ') ? String(check.category).split(' · ')[0] : '');
  // Database probes have no HTTP status: the board shows "ping".
  const httpText = (check) => (/(^|-)db$|database|mysql/i.test(`${check.id} ${check.category}`) ? 'ping' : (check.status_code ? String(check.status_code) : '–'));
  const failureCode = (failure) => (failure.status_code ? `HTTP ${failure.status_code}` : /timeout|timed out/i.test(`${failure.error} ${failure.details}`) ? 'Timeout' : 'Error');
  const clockTime = (value) => {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).format(date).replaceAll(':', '.');
  };
  const latencyCell = (check, maxMs) => {
    const ms = Number(check.duration_ms ?? 0);
    const share = maxMs > 0 ? Math.max(2, Math.min(100, (ms / maxMs) * 100)) : 0;
    return `<span class="g-latency${check.ok ? '' : ' is-bad'}"><span class="g-latency-bar"><i style="width:${share}%"></i></span><b>${escapeHtml(ms.toLocaleString('en-US'))} ms</b></span>`;
  };
  const renderChecks = (checks) => {
    if (!checksBody) return;
    lastChecks = Array.isArray(checks) ? checks : [];
    const failing = lastChecks.filter((check) => !check.ok).length;
    const counts = { all: lastChecks.length, failing, passing: lastChecks.length - failing };
    document.querySelectorAll('[data-health-count]').forEach((node) => { node.textContent = String(counts[node.dataset.healthCount] || 0); });
    if (!lastChecks.length) {
      checksBody.innerHTML = '<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty"><strong>No checks returned</strong><span>The health endpoint answered without any probes.</span></div></td></tr>';
      return;
    }
    const visible = lastChecks.filter((check) => healthFilter === 'all' || (healthFilter === 'failing' ? !check.ok : check.ok));
    if (!visible.length) {
      checksBody.innerHTML = `<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty"><strong>${healthFilter === 'failing' ? 'Nothing is failing' : 'Nothing is passing'}</strong><span>${healthFilter === 'failing' ? 'Every configured check answered as expected.' : 'Every configured check is failing.'}</span></div></td></tr>`;
      return;
    }
    const maxMs = Math.max(1, ...lastChecks.map((check) => Number(check.duration_ms || 0)));
    checksBody.innerHTML = [...visible].sort((a, b) => Number(a.ok) - Number(b.ok)).map((check, index) => `
      <tr class="${check.ok ? '' : 'is-health-failed'}" style="animation-delay:${Math.min(index, 14) * 16}ms">
        <td>${statusLabel(check)}</td>
        <td class="g-cell-title" title="${escapeHtml(check.url || '')}">
          <strong>${escapeHtml(check.label || check.id)}</strong>
          <small class="g-cell-sub">${escapeHtml(check.category || '')}</small>
        </td>
        <td class="g-cell-mono${check.ok ? '' : ' is-bad-text'}" data-label="HTTP">${escapeHtml(httpText(check))}</td>
        <td>${latencyCell(check, maxMs)}</td>
        <td class="g-health-details"><span>${escapeHtml(check.details || check.error || '')}</span></td>
      </tr>
    `).join('');
  };
  const renderFailures = (failures) => {
    if (!failuresNode) return;
    if (!Array.isArray(failures) || !failures.length) {
      failuresNode.innerHTML = '<div class="g-table-empty"><strong>No failures logged</strong><span>Failed calls appear here with their redacted request and response.</span></div>';
      return;
    }
    // The board's log: time, check · account, code; the newest opens to its request and response.
    failuresNode.innerHTML = failures.map((failure, index) => {
      const account = accountOf(failure);
      return `
      <details class="admin-api-log-item"${index === 0 ? ' open' : ''}>
        <summary>
          <span class="g-mono g-log-time">${escapeHtml(formatTime(failure.recorded_at))}</span>
          <strong>${escapeHtml(failure.label || failure.id)}${account && !String(failure.label || '').includes(account) ? ` · ${escapeHtml(account)}` : ''}</strong>
          <span class="g-mono is-bad-text">${escapeHtml(failureCode(failure))}</span>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4"/></svg>
        </summary>
        <dl>
          <dt>Request</dt><dd><code>GET ${escapeHtml(failure.url || '')}</code></dd>
          <dt>Response</dt><dd><pre>${escapeHtml(failure.response_excerpt || failure.details || failure.error || 'No response')}</pre></dd>
        </dl>
      </details>`;
    }).join('');
  };
  const render = (payload) => {
    const summary = payload.summary || {};
    const failing = Number(summary.failing || 0);
    if (totalNode) totalNode.textContent = String(summary.checked || 0);
    if (failingNode) failingNode.textContent = String(failing);
    // Logged failures in the last 24 hours, from the redacted log the endpoint returns.
    const dayAgo = Date.now() - 864e5;
    const recent = (payload.failures || []).filter((failure) => new Date(failure.recorded_at).getTime() >= dayAgo).length;
    if (loggedNode) loggedNode.textContent = `${recent}${recent >= 80 ? '+' : ''}`;
    if (lastNode) lastNode.textContent = formatTime(summary.last_failure_at || '');
    if (updatedNode) updatedNode.textContent = `Last run ${clockTime(payload.generated_at)} WIB${payload.duration_ms ? ` · took ${(Number(payload.duration_ms) / 1000).toFixed(1)} s` : ''}`;
    if (statusNode) {
      statusNode.textContent = failing ? `${failing} failing` : 'Healthy';
      statusNode.classList.toggle('is-bad', failing > 0);
      statusNode.classList.toggle('is-good', failing === 0);
    }
    const failingChecks = (payload.checks || []).filter((check) => !check.ok);
    // "ZERO Shopee" + "Shopee listed orders" reads "ZERO Shopee listed orders", not "Shopee Shopee".
    const checkName = (check) => {
      const account = accountOf(check);
      const label = String(check.label || check.id || '');
      if (!account) return label;
      const last = account.split(' ').pop();
      return label.toLowerCase().startsWith(`${last.toLowerCase()} `) ? `${account} ${label.slice(last.length + 1)}` : `${account} ${label}`;
    };
    if (failingNamesNode) failingNamesNode.textContent = failingChecks.length ? failingChecks.map(checkName).join(', ') : 'Everything answers';
    if (failingNamesNode) failingNamesNode.title = failingNamesNode.textContent;
    failingCard?.classList.toggle('is-alert', failingChecks.length > 0);
    const passing = (payload.checks || []).filter((check) => check.ok);
    const slowest = passing.reduce((max, check) => (Number(check.duration_ms || 0) > Number(max?.duration_ms || -1) ? check : max), null);
    if (slowestNode) slowestNode.textContent = slowest ? `${Number(slowest.duration_ms || 0).toLocaleString('en-US')} ms` : '–';
    if (slowestNameNode) slowestNameNode.textContent = slowest ? [slowest.label || slowest.id, accountOf(slowest).split(' ')[0] || slowest.category].filter(Boolean).join(' · ') : 'No passing checks';
    if (dotNode) dotNode.classList.toggle('is-health-failing', failing > 0);
    renderChecks(payload.checks || []);
    renderFailures(payload.failures || []);
  };

  const loadHealth = async ({ force = false } = {}) => {
    if (refreshButton instanceof HTMLButtonElement) {
      refreshButton.disabled = true;
      refreshButton.classList.add('is-loading');
    }
    let renderedCache = false;
    if (!force) {
      const cached = readHealthCache();
      if (cached) {
        render(cached.payload);
        renderedCache = true;
      }
    }
    if (statusNode) {
      statusNode.textContent = 'Checking';
      statusNode.classList.remove('is-good', 'is-bad');
    }
    try {
      const response = await fetch(`${endpoint}?run=1&_ts=${Date.now()}`, {
        cache: 'no-store',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      });
      const payload = await response.json();
      if (!response.ok || !payload.ok) {
        throw new Error(payload.error || 'Unable to run API health checks.');
      }
      render(payload);
      writeHealthCache(payload);
    } catch (error) {
      if (renderedCache) {
        if (statusNode) { statusNode.textContent = 'Refresh failed'; statusNode.classList.add('is-bad'); }
        return;
      }
      if (statusNode) { statusNode.textContent = 'Checks failed to run'; statusNode.classList.add('is-bad'); }
      if (checksBody) {
        checksBody.innerHTML = `<tr class="g-empty-row"><td colspan="5"><div class="g-table-empty is-error"><strong>The checks could not run</strong><span>${escapeHtml(error instanceof Error ? error.message : 'Unable to run API health checks.')}</span></div></td></tr>`;
      }
    } finally {
      if (refreshButton instanceof HTMLButtonElement) {
        refreshButton.disabled = false;
        refreshButton.classList.remove('is-loading');
      }
    }
  };

  document.querySelector('[data-menu-trigger]')?.addEventListener('click', () => {
    const panel = document.querySelector('[data-menu-panel]');
    if (!panel) return;
    panel.hidden = !panel.hidden;
  });

  refreshButton?.addEventListener('click', () => loadHealth({ force: true }));
  // Refresh every minute while the page is open and visible.
  window.setInterval(() => { if (document.visibilityState === 'visible' && !refreshButton?.disabled) loadHealth({ force: true }); }, 60000);
  document.querySelectorAll('[data-health-filter]').forEach((button) => button.addEventListener('click', () => {
    healthFilter = button.dataset.healthFilter || 'all';
    document.querySelectorAll('[data-health-filter]').forEach((item) => {
      item.classList.toggle('is-active', item === button);
      item.setAttribute('aria-pressed', String(item === button));
    });
    renderChecks(lastChecks);
  }));
  loadHealth();
}
