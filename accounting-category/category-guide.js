// Category guide browser: money in or out → big group → exact category, with search.
// Choosing an exact category opens its full guide (?category_id=), rendered by the server.
const root = document.querySelector('[data-category-guide]');

if (root) {
  const endpoint = root.dataset.categoryEndpoint || '../api/accounting/';
  const currentId = Number(root.dataset.categoryId || 0);
  const refs = {
    search: root.querySelector('[data-category-guide-search]'),
    flows: root.querySelector('[data-category-guide-flows]'),
    groups: root.querySelector('[data-category-guide-groups]'),
    leaves: root.querySelector('[data-category-guide-leaves]'),
    leafTitle: root.querySelector('[data-category-guide-leaf-title]')
  };
  const flowLabels = { income: 'Money in', expense: 'Money out', transfer: 'Transfer' };
  const flowOrder = ['income', 'expense', 'transfer'];
  const state = { categories: [], flow: String(root.dataset.categoryFlow || ''), groupId: Number(root.dataset.categoryParentId || 0), query: '' };
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[character]);
  const chevron = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 7 5 5-5 5"/></svg>';
  const flowOf = (category) => String(category.flow || 'expense');
  const groups = () => state.categories.filter((category) => category.parent_id === null || category.parent_id === undefined || Number(category.parent_id) === 0);
  const leaves = () => state.categories.filter((category) => Number(category.parent_id || 0) > 0);
  const leafHref = (category) => `?category_id=${encodeURIComponent(String(category.id))}`;
  const leafMeta = (category, withParent = false) => [withParent ? category.parent_name : '', category.account_code, Number(category.is_active ?? 1) === 1 ? '' : 'Inactive'].filter(Boolean).join(' · ');

  const renderLeaves = (list, withParent = false) => (list.length
    ? list.map((category) => `<a class="fin-guide-item${Number(category.id) === currentId ? ' is-current' : ''}" href="${leafHref(category)}"${Number(category.id) === currentId ? ' aria-current="page"' : ''}>
        <span>${escapeHtml(category.name || 'Category')}</span>${leafMeta(category, withParent) ? `<small>${escapeHtml(leafMeta(category, withParent))}</small>` : ''}
      </a>`).join('')
    : `<p class="fin-guide-loading">${state.query ? 'No category matches that search.' : 'No exact categories in this group yet.'}</p>`);

  const render = () => {
    const allGroups = groups();
    const flows = [...new Set(allGroups.map(flowOf))].sort((a, b) => (flowOrder.indexOf(a) + 1 || 9) - (flowOrder.indexOf(b) + 1 || 9));
    if (!flows.includes(state.flow)) state.flow = flows.includes('expense') ? 'expense' : (flows[0] || '');
    const flowGroups = allGroups.filter((group) => flowOf(group) === state.flow);
    if (!flowGroups.some((group) => Number(group.id) === state.groupId)) state.groupId = Number(flowGroups[0]?.id || 0);
    const searching = state.query.trim() !== '';
    root.classList.toggle('is-searching', searching);
    refs.flows.innerHTML = flows.map((flow) => `<button type="button" class="fin-guide-item" data-category-guide-flow="${escapeHtml(flow)}" aria-pressed="${!searching && flow === state.flow ? 'true' : 'false'}"><span>${escapeHtml(flowLabels[flow] || flow.replace(/_/g, ' '))}</span>${chevron}</button>`).join('')
      || '<p class="fin-guide-loading">No categories yet.</p>';
    refs.groups.innerHTML = flowGroups.map((group) => `<button type="button" class="fin-guide-item" data-category-guide-group="${Number(group.id)}" aria-pressed="${!searching && Number(group.id) === state.groupId ? 'true' : 'false'}"><span>${escapeHtml(group.name || 'Group')}</span>${chevron}</button>`).join('')
      || '<p class="fin-guide-loading">No big groups here yet.</p>';
    if (searching) {
      const needle = state.query.trim().toLocaleLowerCase('id-ID');
      const matches = leaves().filter((category) => `${category.name || ''} ${category.parent_name || ''} ${category.account_code || ''}`.toLocaleLowerCase('id-ID').includes(needle)).slice(0, 40);
      if (refs.leafTitle) refs.leafTitle.textContent = `${matches.length} ${matches.length === 1 ? 'match' : 'matches'}`;
      refs.leaves.innerHTML = renderLeaves(matches, true);
    } else {
      if (refs.leafTitle) refs.leafTitle.textContent = '3 · Exact category';
      refs.leaves.innerHTML = renderLeaves(leaves().filter((category) => Number(category.parent_id) === state.groupId));
    }
  };

  refs.flows?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-category-guide-flow]') : null;
    if (!(button instanceof HTMLElement)) return;
    state.flow = button.dataset.categoryGuideFlow || '';
    state.groupId = 0;
    state.query = '';
    if (refs.search) refs.search.value = '';
    render();
  });
  refs.groups?.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-category-guide-group]') : null;
    if (!(button instanceof HTMLElement)) return;
    state.groupId = Number(button.dataset.categoryGuideGroup || 0);
    state.query = '';
    if (refs.search) refs.search.value = '';
    render();
  });
  refs.search?.addEventListener('input', () => { state.query = refs.search.value; render(); });

  (async () => {
    try {
      const url = new URL(endpoint, window.location.href);
      url.searchParams.set('action', 'categories');
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || payload.ok === false) throw new Error(payload.error || `HTTP ${response.status}`);
      state.categories = Array.isArray(payload.data?.categories) ? payload.data.categories : [];
      render();
    } catch (error) {
      const message = `<p class="fin-guide-loading is-error">${escapeHtml(error?.message || 'Categories could not be loaded.')}</p>`;
      refs.flows.innerHTML = message;
      refs.groups.innerHTML = '';
      refs.leaves.innerHTML = '';
    }
  })();
}
