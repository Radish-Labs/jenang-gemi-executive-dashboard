// The accounts page. The server sends one state; every part of the page is drawn from it, and every answer brings a new one.

const start = JSON.parse(document.getElementById('accounts-state').textContent);
const root = document.querySelector('[data-accounts]');
let state = start.state;
let busy = false;

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const app = (id) => state.apps.find((item) => item.id === id);
const day = (at) => new Date(at * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const clock = (at) => new Date(at * 1000).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
const ago = (at) => {
  if (!at) return 'never';
  const seconds = Math.max(0, state.now - at);
  if (seconds < 600) return 'just now';
  if (seconds < 3600) return `${Math.round(seconds / 60)} min ago`;
  if (seconds < 86400) return `${Math.round(seconds / 3600)} h ago`;
  if (seconds < 172800) return 'yesterday';
  if (seconds < 86400 * 14) return `${Math.round(seconds / 86400)} days ago`;
  return day(at);
};
const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

const PATHS = {
  phone: 'M8 3.5h8a1.5 1.5 0 0 1 1.5 1.5v14a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 19V5A1.5 1.5 0 0 1 8 3.5zM11 17.5h2',
  computer: 'M4.5 5h15A1.5 1.5 0 0 1 21 6.5v8a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 14.5v-8A1.5 1.5 0 0 1 4.5 5zM9 20h6M12 16v4',
  next: 'm10 8 4 4-4 4',
  close: 'M6 6l12 12M18 6 6 18',
  tick: 'm5 12.5 4.5 4.5L19 7.5',
  out: 'M14 5h5v5M19 5l-8 8M17 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1h4',
};
/** The usual sign for information: a filled circle with an "i" that has a dot and a foot. */
const INFO = '<svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="10" cy="10" r="9"/><circle class="i" cx="10" cy="5.9" r="1.35"/><path class="i" d="M8 8.6h3.1v5h1.3v1.5H7.7v-1.5H9.2v-3.5H8z"/></svg>';
const icon = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${PATHS[name]}"/></svg>`;
const face = (name) => `<i class="ac-face" aria-hidden="true">${esc([...name][0]?.toUpperCase() ?? '')}</i>`;

const toast = (text, tone = 'success') => {
  const holder = document.querySelector('[data-ac-toasts]');
  const item = document.createElement('div');
  item.className = 'ed-toast';
  item.dataset.tone = tone;
  item.innerHTML = `<span class="ed-toast-ring">${icon(tone === 'error' ? 'close' : 'tick')}</span><span class="ed-toast-text"><strong>${esc(text)}</strong></span>`;
  holder.append(item);
  setTimeout(() => item.remove(), 4500);
};

/** Sends one action. Gives the answer, or null after the problem was shown. */
const send = async (body, problem) => {
  if (busy) return null;
  busy = true;
  document.body.classList.add('ac-busy');
  let answer = { error: 'No connection. Try again.' };
  try {
    const response = await fetch('/api/accounts/', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-JG-CSRF-Token': start.csrf }, body: JSON.stringify(body) });
    answer = await response.json();
  } catch { /* the text above says it */ }
  busy = false;
  document.body.classList.remove('ac-busy');
  if (answer.signed_out) { location.href = '/accounts/sign-in/?next=/accounts/'; return null; }
  if (answer.error) {
    if (problem) problem.textContent = answer.error; else toast(answer.error, 'error');
    return null;
  }
  state = answer.state;
  draw();
  return answer;
};

/* ---- Parts of the page ---- */

const levelName = (area, access) => area.levels.find(([id]) => id === access[area.id])?.[1];
/** What somebody has, as pairs of a name and a level. A right that goes with another one, such as profit, stands behind it. */
const ownAreas = (person) => state.areas.filter((area) => !area.with && person.access[area.id]).map((area) => {
  const app = state.apps.find((item) => item.id === area.app);
  const alone = area.app === 'executive' || area.name === app?.name;
  const more = state.areas.filter((item) => item.with === area.id && person.access[item.id]).map((item) => item.levels[0][1].toLowerCase());
  return [alone ? area.name : `${app?.name ?? ''} ${area.name}`, [levelName(area, person.access), ...more].join(', '), area];
});
/** How far somebody reaches in one area: 0 for not at all. */
const height = (area, access) => 1 + area.levels.findIndex(([id]) => id === access?.[area.id]);
/** Nobody gives more than they have themselves, or takes away what they do not have. */
const mayGive = (area, level, person) => Math.max(level, height(area, person?.access)) <= height(area, state.me.access);
const TIERS = { master: 'Master', admin: 'Admin', staff: 'Staff' };
/** The rows of the list: the dashboards, and what only the Admin tier unlocks. */
const TOOLS = { id: 'admin', name: 'Admin tools' };
const inRow = (area, row) => (area.tier || area.app) === row.id;
const accessChips = (person) => {
  if (person.tier === 'master') return '<span class="ac-app is-master">Master</span>';
  const all = (row) => state.areas.filter((area) => inRow(area, row));
  const whole = state.apps.filter((row) => all(row).length > 2 && all(row).every((area) => height(area, person.access) === area.levels.length));
  const parts = ownAreas(person).filter(([, , area]) => !area.tier && !whole.some((row) => inRow(area, row)));
  return `${person.tier === 'admin' ? '<span class="ac-app is-admin">Admin</span>' : ''}${[...whole.map((row) => [row.name, 'Everything']), ...parts].map(([name, level]) => `<span class="ac-app"><b>${esc(name)}</b> ${esc(level)}</span>`).join('')}`;
};

const status = (person) => {
  if (person.archived) return `<span class="ed-pill">Archived ${esc(day(person.archived))}</span>`;
  if (person.ready) return '<span class="ed-pill is-good">Ready</span>';
  return person.link ? '<span class="ed-pill is-info">Invited</span>' : '<span class="ed-pill is-bad">Link ran out</span>';
};

const personRow = (person) => `
  <button type="button" class="ac-person${person.archived ? ' is-archived' : ''}" data-ac="open" data-id="${esc(person.id)}">
    ${face(person.name)}
    <span class="ac-person-main"><strong>${esc(person.name)}${person.id === state.me.id ? ' <em>You</em>' : ''}</strong><small class="ac-email">${esc(person.email)}</small><span class="ac-apps">${accessChips(person)}</span></span>
    <span class="ac-person-side">${status(person)}<small>${person.archived ? `Last here ${esc(ago(person.seen))}` : person.devices.length ? `${plural(person.devices.length, 'device', 'devices')} · ${esc(ago(person.seen))}` : 'Not signed in'}</small></span>
    <span class="ac-go">${icon('next')}</span>
  </button>`;

const deviceRows = (devices, action, id = '') => devices.length === 0 ? '<p class="ac-empty">Not signed in anywhere.</p>' : `<ul class="ac-devices">${devices.map((device) => `
  <li><span class="ac-device-mark">${icon(/iPhone|iPad|Android/.test(device.name) ? 'phone' : 'computer')}</span>
    <span class="ac-device-copy"><strong>${esc(device.name)}${device.here ? ' <em>This one</em>' : ''}</strong><small>Used ${esc(ago(device.seen))} · signed in until ${esc(day(device.until))}</small></span>
    ${device.here ? '' : `<button type="button" class="ed-btn is-small is-quiet" data-ac="${action}" data-id="${esc(id)}" data-device="${esc(device.id)}">Sign out</button>`}</li>`).join('')}</ul>`;

const changeOver = () => {
  const people = state.people.filter((person) => !person.archived && person.id !== state.me.id);
  const others = state.apps.filter((item) => item.id !== 'executive');
  const fresh = (item) => item.asked > state.now - 86400;
  const line = (done, title, text, button = '') => `<li class="${done ? 'is-done' : ''}"><i aria-hidden="true">${done ? icon('tick') : ''}</i><div><strong>${title}</strong><p>${text}</p></div>${button}</li>`;
  const waiting = people.filter((person) => !person.ready);
  const names = (list) => esc(list.map((person) => person.name).join(', '));
  const own = state.store.filter((person) => !person.shared);
  const shared = state.store.filter((person) => person.shared);
  if (state.on) {
    const missing = others.filter((item) => !fresh(item));
    return `<details class="g-card ac-card ac-over is-on"><summary><span class="ed-pill is-good">On</span><strong>Everybody signs in with their own account</strong>${missing.length ? `<small>No sign yet from ${esc(missing.map((item) => item.name).join(', '))}</small>` : '<small>All dashboards follow</small>'}</summary>
      <div class="ac-over-more"><p>Something is wrong? You can go back to the old login. All dashboards follow within a minute. Nobody loses their account, and you can switch on again at any time.</p><button type="button" class="ed-btn is-small" data-ac="switch-back">Go back to the old login</button></div></details>`;
  }
  return `<section class="g-card ac-card ac-over"><div class="g-card-head"><div><h2>Change over to personal accounts</h2><p>Until you switch on, everybody signs in as before.</p></div></div>
    <ol class="ac-todo">
      ${line(own.length === 0 && people.length > 0, 'Invite the people from Store Ops', own.length ? `${names(own)}. They keep their name and their history.` : people.length ? 'Everybody in Store Ops has an invitation.' : 'Nobody is waiting there. Invite people with the button on top.', own.length ? '<button type="button" class="ed-btn is-small is-primary" data-ac="bring-in">Invite</button>' : '')}
      ${line(people.length > 0 && waiting.length === 0, 'Everybody opens the login link', waiting.length ? `Still to do: ${names(waiting)}.` : 'They choose a password there. After that it is just email and password.')}
      ${line(others.every(fresh), 'Dashboards that are ready', others.map((item) => `<span class="ac-ready${fresh(item) ? ' is-on' : ''}">${esc(item.name)}</span>`).join(' ') + (others.every(fresh) ? '' : '<br>A grey one keeps its old login until its new version is online.'))}
      ${line(false, 'Switch on', `Everybody signs in once, and then again after 90 days.${shared.length ? ` ${names(shared)} ${shared.length === 1 ? 'is a shared login and stops' : 'are shared logins and stop'} working then.` : ''} You can go back with one button.`, '<button type="button" class="ed-btn is-small is-primary" data-ac="switch-on">Switch on</button>')}
    </ol></section>`;
};

const LOG = {
  'signed-in': (e) => [`${e.name} signed in`, e.detail],
  'signed-out': (e) => [`${e.name} was signed out`, e.detail],
  created: (e) => [`${e.name} got an account`, ''],
  'brought-in': (e) => [`${e.name} came in from Store Ops`, ''],
  email: (e) => [`New email for ${e.name}`, e.detail],
  renamed: (e) => ['Renamed', e.detail],
  access: (e) => [`New access for ${e.name}`, e.detail],
  tier: (e) => [`${e.name} is now ${e.detail}`, ''],
  password: (e) => [`${e.name} chose a password`, ''],
  link: (e) => [`Login link for ${e.name}`, ''],
  archived: (e) => [`${e.name} was archived`, ''],
  restored: (e) => [`${e.name} is back`, ''],
  'switched-on': () => ['Personal accounts switched on', ''],
  'switched-back': () => ['Back to the old login', ''],
};
const logRow = (entry) => {
  const [title, detail] = (LOG[entry.what] ?? (() => [entry.what, entry.detail]))(entry);
  return `<li><strong>${esc(title)}</strong><small>${esc([detail, `${ago(entry.at)}, ${clock(entry.at)}`].filter(Boolean).join(' · '))}</small></li>`;
};

const manager = () => !!state.people;
const mine = () => `
  <section class="g-card ac-card"><div class="g-card-head"><div><h2>${manager() ? 'Your sign-in' : esc(state.me.name)}</h2><p>${esc(state.me.email)}<br>Signed in until ${esc(day(state.me.until))}</p></div><button type="button" class="ed-btn is-small" data-ac="own-password">Change password</button></div>
    ${deviceRows(state.me.devices, 'own-device')}</section>`;

const draw = () => {
  const own = state.apps.filter((item) => item.mine);
  const doors = `<section class="ac-doors" aria-label="Your dashboards">${own.map((item) => `<a class="g-card ac-door" href="${esc(item.url)}"><span><strong>${esc(item.name)}</strong><small>${esc(manager() ? item.what : state.areas.filter((area) => area.app === item.id && !area.with && state.me.access[area.id]).map((area) => area.what || area.name).join(', '))}</small></span>${icon('out')}</a>`).join('')}</section>`;
  if (!manager()) {
    const may = `<section class="g-card ac-card"><div class="g-card-head"><div><h2>What you can do</h2><p>Do you need more? Ask an Admin.</p></div></div><dl class="ac-may">${ownAreas(state.me).map(([name, level]) => `<div><dt>${esc(name)}</dt><dd>${esc(level)}</dd></div>`).join('')}</dl></section>`;
    root.innerHTML = `<div class="ac-one">${doors}${may}${mine()}</div>`;
    return;
  }
  const people = state.people.filter((person) => !person.archived);
  const archived = state.people.filter((person) => person.archived);
  const outside = state.store.filter((person) => !person.shared);
  const openArchive = root.querySelector('[data-ac-archive]')?.open;
  const openOver = root.querySelector('.ac-over.is-on')?.open;
  root.innerHTML = `
    ${state.me.master ? changeOver() : ''}
    <div class="ac-columns"><div class="ac-main">
      <section class="g-card ac-card ac-people"><div class="g-card-head"><div><h2>People</h2><p>${plural(people.length, 'account', 'accounts')}. Tap a name to change something.</p></div></div>
        ${people.map(personRow).join('')}${people.length === 1 ? '<p class="ac-empty">Invite the people from Store Ops, or somebody new with the button on top.</p>' : ''}</section>
      ${(state.on || !state.me.master) && state.me.access.store && outside.length ? `<section class="ac-note"><div><strong>${esc(outside.map((person) => person.name).join(', '))}</strong><p>In the list of Store Ops, but without an account. They cannot sign in.</p></div><button type="button" class="ed-btn is-small" data-ac="bring-in">Invite</button></section>` : ''}
      ${archived.length ? `<details class="g-card ac-card ac-people" data-ac-archive><summary><strong>Archived</strong><small>${plural(archived.length, 'account', 'accounts')}</small></summary>${archived.map(personRow).join('')}</details>` : ''}
    </div><div class="ac-side">${mine()}
      <section class="g-card ac-card"><div class="g-card-head"><div><h2>What happened</h2></div></div><ul class="ac-log">${state.log.slice(0, 12).map(logRow).join('')}</ul></section>
    </div></div>`;
  for (const [was, part] of [[openArchive, '[data-ac-archive]'], [openOver, '.ac-over.is-on']]) if (was) root.querySelector(part)?.setAttribute('open', '');
};

/* ---- Dialogs ---- */

const dialog = (title, text, body, className = '') => {
  document.querySelector('dialog.ac-dialog')?.remove();
  const box = document.createElement('dialog');
  box.className = `ac-dialog ${className}`;
  box.innerHTML = `<header><div><h2>${title}</h2>${text ? `<p>${text}</p>` : ''}</div><button type="button" class="ac-close" data-ac="close" aria-label="Close">${icon('close')}</button></header>${body}`;
  document.body.append(box);
  box.addEventListener('close', () => box.remove());
  box.addEventListener('pointerdown', (event) => { if (event.target === box) box.close(); });
  box.showModal();
  return box;
};
const PROBLEM = '<p class="admin-form-error ac-problem" role="alert"></p>';
const onSubmit = (box, work) => box.querySelector('form').addEventListener('submit', (event) => {
  event.preventDefault();
  const problem = box.querySelector('.ac-problem');
  problem.textContent = '';
  work(new FormData(event.target), problem);
});

const sure = (title, text, button, work, danger = true) => {
  const box = dialog(title, text, `<form>${PROBLEM}<div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Cancel</button><button type="submit" class="ed-btn ${danger ? 'is-danger' : 'is-primary'}">${button}</button></div></form>`, 'is-small');
  onSubmit(box, async (_, problem) => { if (await work(problem)) box.close(); });
};

/** The tier (only a Master makes Admins and Masters), then one box for each dashboard with its permissions under it. */
const accessFields = (person) => {
  const tick = (area, [level, , label], index) => {
    return `<label class="ac-tick"><input type="checkbox" data-area="${esc(area.id)}" data-level="${esc(level)}"${area.with ? ` data-with="${esc(area.with)}" data-from="${esc(area.from)}"` : ''}${mayGive(area, index + 1, person) ? '' : ' data-locked'}${height(area, person?.access) > index ? ' checked' : ''}><span>${esc(label)}</span></label>`;
  };
  const row = (area, alone) => {
    const all = [area, ...state.areas.filter((item) => item.with === area.id)];
    const ticks = all.flatMap((item) => item.levels.map((level, index) => tick(item, level, index))).join('');
    const why = `<button type="button" class="ac-why" aria-expanded="false" aria-controls="ac-why-${esc(area.id)}" aria-label="${esc(area.name)}: what do these permissions allow?">${INFO}</button>`;
    const explain = `<div class="ac-explain" id="ac-why-${esc(area.id)}" hidden><dl>${all.flatMap((item) => item.levels).map(([, , label, about]) => `<div><dt>${esc(label)}</dt><dd>${esc(about)}</dd></div>`).join('')}</dl>${area.levels.length > 1 ? `<p>Each permission also includes the ones before it${all.length > 1 ? `, except ${esc(all.slice(1).map((item) => item.levels[0][2]).join(' and '))}` : ''}.</p>` : ''}${all.every((item) => mayGive(item, item.levels.length, person)) ? '' : '<p>You can only change permissions that you have yourself.</p>'}</div>`;
    return `<div class="ac-area" role="group" aria-label="${esc(area.name)}">${alone ? '' : `<div class="ac-area-head"><p><strong>${esc(area.name)}</strong>${area.what ? `<small>${esc(area.what)}</small>` : ''}</p>${why}</div>`}<div class="ac-ticks">${ticks}${alone ? why : ''}</div>${explain}</div>`;
  };
  const dashboard = (app) => {
    const areas = state.areas.filter((area) => inRow(area, app) && !area.with);
    return `<section class="ac-dash"><div class="ac-dash-head"><label class="ac-tick"><input type="checkbox" data-app="${esc(app.id)}" aria-label="${esc(app.name)}"${areas.some((area) => person?.access[area.id]) ? ' checked' : ''}></label>
        <button type="button" class="ac-fold" aria-expanded="false" aria-controls="ac-in-${esc(app.id)}"><span><strong>${esc(app.name)}</strong><small data-sum></small></span>${icon('next')}</button></div>
      <div class="ac-body" id="ac-in-${esc(app.id)}"><div class="ac-inside" role="group" aria-label="${esc(app.name)}: permissions">${areas.map((area) => row(area, areas.length === 1)).join('')}</div></div></section>`;
  };
  const tier = (id, name, text) => `<label class="ac-tier"><input type="radio" name="tier" value="${id}"${(person?.tier ?? 'staff') === id ? ' checked' : ''}><span><strong>${name}</strong><small>${text}</small></span></label>`;
  return `${state.me.master ? `<fieldset class="ac-fields ac-tiers"><legend>Tier</legend>${tier('staff', 'Staff', 'Only what you tick.')}${tier('admin', 'Admin', 'Also unlocks Admin tools.')}${tier('master', 'Master', 'Always everything.')}</fieldset>` : ''}
    <div class="ac-dashes"><p class="ac-dashes-title">Dashboards and permissions<button type="button" data-all>Tick all</button></p>${[...state.apps, ...(state.me.master ? [TOOLS] : [])].map(dashboard).join('')}</div>`;
};
const ticksOf = (box, app) => [...box.querySelector(`[data-app="${app}"]`).closest('.ac-dash').querySelectorAll('[data-area]')];
/** Opens one dashboard and folds the others, so the list stays short. */
const unfold = (box, app) => box.querySelectorAll('.ac-dash').forEach((dash) => {
  const open = dash.querySelector('[data-app]').dataset.app === app;
  dash.classList.toggle('is-open', open);
  dash.querySelector('.ac-fold').setAttribute('aria-expanded', String(open));
});
/** The rows that are in this window. Only Masters see the Admin tools, because only they make Admins. */
const rowsOf = (box) => [...state.apps, TOOLS].filter((row) => box.querySelector(`[data-app="${row.id}"]`));
/** One line under the name of a dashboard: what is ticked there. */
const ticked = (box, app) => {
  const access = Object.fromEntries(ticksOf(box, app.id).filter((tick) => tick.checked).map((tick) => [tick.dataset.area, tick.dataset.level]));
  const areas = state.areas.filter((area) => inRow(area, app) && !area.with);
  return areas.filter((area) => access[area.id]).map((area) => {
    if (area.tier) return area.name;
    const levels = [levelName(area, access), ...state.areas.filter((item) => item.with === area.id && access[item.id]).map((item) => item.levels[0][1].toLowerCase())].join(', ');
    return areas.length === 1 ? levels : `${area.name}: ${levels}`;
  }).join(' · ');
};
const followAccess = (box) => {
  const tierNow = () => box.querySelector('[name="tier"]:checked')?.value ?? 'staff';
  const boxes = () => [...box.querySelectorAll('[data-app], [data-area]')];
  let kept = null;
  const sync = () => {
    const tier = tierNow();
    // A Master has everything whatever is ticked. The own ticks come back with another tier.
    if (tier === 'master' && !kept) { kept = boxes().map((tick) => tick.checked); boxes().forEach((tick) => { tick.checked = true; }); }
    if (tier !== 'master' && kept) { boxes().forEach((tick, index) => { tick.checked = kept[index]; }); kept = null; }
    box.querySelector('[data-all]').hidden = tier === 'master';
    rowsOf(box).forEach((row) => {
      const main = box.querySelector(`[data-app="${row.id}"]`);
      const ticks = ticksOf(box, row.id);
      const closed = tier === 'master' || (row.id === TOOLS.id && tier !== 'admin');
      if (row.id === TOOLS.id && tier === 'staff') [main, ...ticks].forEach((tick) => { tick.checked = false; });
      const locked = ticks.filter((tick) => 'locked' in tick.dataset);
      main.disabled = closed || locked.length === ticks.length || locked.some((tick) => tick.checked);
      // Grey without the tick of the dashboard. The "i" goes on working, so only the boxes are switched off.
      ticks.forEach((tick) => { tick.disabled = closed || !main.checked || 'locked' in tick.dataset; });
      const dash = main.closest('.ac-dash');
      dash.classList.toggle('is-off', !main.checked);
      dash.querySelector('[data-sum]').textContent = tier === 'master' ? 'Everything' : main.checked ? ticked(box, row) || 'Nothing ticked yet' : row.id === TOOLS.id && closed ? 'Only for Admins' : 'No access';
    });
  };
  const tickRow = (row) => [box.querySelector(`[data-app="${row.id}"]`), ...ticksOf(box, row.id)].forEach((tick) => { if (!('locked' in tick.dataset)) tick.checked = true; });
  box.addEventListener('click', ({ target }) => {
    if (target.closest('[data-all]')) {
      rowsOf(box).filter((row) => row.id !== TOOLS.id || tierNow() === 'admin').forEach((row) => { if (ticksOf(box, row.id).some((tick) => !('locked' in tick.dataset))) tickRow(row); });
      sync();
      box.querySelector('form').dispatchEvent(new Event('input'));
    }
    const why = target.closest('.ac-why');
    if (why) {
      const open = why.getAttribute('aria-expanded') !== 'true';
      box.querySelectorAll('.ac-why').forEach((button) => {
        button.setAttribute('aria-expanded', String(open && button === why));
        box.querySelector(`#${button.getAttribute('aria-controls')}`).hidden = !(open && button === why);
      });
    }
    const fold = target.closest('.ac-fold');
    if (fold) unfold(box, fold.getAttribute('aria-expanded') === 'true' ? '' : fold.closest('.ac-dash').querySelector('[data-app]').dataset.app);
  });
  box.addEventListener('change', ({ target }) => {
    if (target.name === 'tier') {
      sync();
      // The new permissions of an Admin, ticked and open, so it is clear what the tier adds.
      if (target.value === 'admin') { tickRow(TOOLS); unfold(box, TOOLS.id); }
    }
    if (target.dataset.app) unfold(box, target.checked ? target.dataset.app : '');
    if (target.dataset.app && target.checked) {
      // With one kind of permission there is nothing to choose first.
      const ticks = ticksOf(box, target.dataset.app);
      if (new Set(ticks.map((tick) => tick.dataset.area)).size === 1 && !ticks.some((tick) => tick.checked)) ticks[0].checked = true;
    }
    if (target.dataset.area) {
      // Whoever publishes also writes, and whoever writes also reads.
      const all = [...target.closest('.ac-area').querySelectorAll('[data-area]')];
      const row = all.filter((tick) => tick.dataset.area === target.dataset.area);
      row.forEach((tick, index) => { if (target.checked ? index < row.indexOf(target) : index > row.indexOf(target)) tick.checked = target.checked; });
      // A permission that stands beside the others needs one of them, such as Change.
      const base = all.filter((tick) => !tick.dataset.with);
      const from = (tick) => Math.max(0, base.findIndex((item) => item.dataset.level === tick.dataset.from));
      if (target.dataset.with && target.checked) base.slice(0, from(target) + 1).forEach((tick) => { tick.checked = true; });
      all.filter((tick) => tick.dataset.with && !base[from(tick)].checked).forEach((tick) => { tick.checked = false; });
    }
    sync();
  });
  sync();
};
const readFields = (box, form) => {
  const access = {};
  box.querySelectorAll('[data-area]:checked:not(:disabled)').forEach((tick) => { access[tick.dataset.area] = tick.dataset.level; });
  return { name: form.get('name'), email: form.get('email'), tier: form.get('tier') ?? 'staff', access };
};
/** A dashboard with a tick but nothing under it would open nothing. */
const emptyDashboard = (box) => rowsOf(box).find((row) => box.querySelector(`[data-app="${row.id}"]`).checked && !ticksOf(box, row.id).some((tick) => tick.checked));
const accessProblem = (box, problem) => {
  const app = emptyDashboard(box);
  if (app) unfold(box, app.id);
  if (app) problem.textContent = `Tick at least one permission under ${app.name}, or take the tick away from ${app.name}.`;
  return !!app;
};

// The name and email of somebody else. No password stands here, so the browser has nothing to save.
const personFields = (person) => `<div class="ac-pair"><label class="ac-field"><span>Name</span><input type="text" name="name" maxlength="60" required value="${esc(person?.name)}" autocomplete="off"${person ? '' : ' autofocus'}></label>
      <label class="ac-field"><span>Email</span><input type="email" name="email" maxlength="190" required value="${esc(person?.email)}" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="name@example.com"></label></div>`;

/** What came of an invitation: where the email went, and the link itself for WhatsApp. */
const showSent = (sent) => {
  const one = sent.length === 1 ? sent[0] : null;
  const who = (item) => state.people.find((person) => person.id === item.id);
  const mailed = sent.every((item) => item.mailed);
  const title = one ? (one.first ? `${esc(who(one).name)} is invited` : `Login link for ${esc(who(one).name)}`) : `${sent.length} people are invited`;
  const text = mailed
    ? `The login link is on its way to ${one ? esc(who(one).email) : 'their email'}. If it does not arrive, send it yourself.`
    : 'The email could not be sent from here. Send the login link yourself.';
  const box = dialog(title, `${text} It works once, for 7 days, and only for this person.`, `<div class="ac-sent">${sent.map((item, index) => `
    <div class="ac-link">${one ? '' : `<strong>${esc(who(item).name)}</strong>`}<input type="text" readonly value="${esc(item.link)}" aria-label="Login link for ${esc(who(item).name)}">
      <button type="button" class="ed-btn is-small${mailed ? '' : ' is-primary'}" data-copy="${index}">Copy link</button><a class="ed-btn is-small is-quiet" target="_blank" rel="noopener noreferrer" href="https://wa.me/?text=${encodeURIComponent(item.text)}">WhatsApp</a></div>`).join('')}</div>
    <div class="ac-foot"><button type="button" class="ed-btn is-primary" data-ac="close">Done</button></div>`, 'is-small');
  box.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
    const field = button.closest('.ac-link').querySelector('input');
    field.select();
    try { await navigator.clipboard.writeText(field.value); } catch { document.execCommand('copy'); }
    button.textContent = 'Copied';
  }));
};

const openPerson = (id) => {
  const person = state.people.find((item) => item.id === id);
  if (!person) return;
  if (person.archived && person.mine) {
    dialog(esc(person.name), `Archived ${esc(day(person.archived))}. Cannot sign in anywhere. The name stays in the history.`, `<div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Close</button><button type="button" class="ed-btn is-primary" data-ac="restore" data-id="${esc(id)}">Restore</button></div>`, 'is-small');
    return;
  }
  if (!person.mine) {
    dialog(esc(person.name), `${esc(person.email)}<br>${TIERS[person.tier]}. ${person.id === state.me.id ? 'This is you.' : ''} Only a Master can change this account.`, '<div class="ac-foot"><button type="button" class="ed-btn is-primary" data-ac="close">Close</button></div>', 'is-small');
    return;
  }
  if (person.id === state.me.id) {
    const box = dialog(esc(person.name), 'This is you, with the Master tier. Another Master can change that.', `<form>${personFields(person)}${PROBLEM}<div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Cancel</button><button type="submit" class="ed-btn is-primary">Save changes</button></div></form>`, 'is-small');
    onSubmit(box, async (form, problem) => {
      if (!await send({ action: 'save', id, name: form.get('name'), email: form.get('email') }, problem)) return;
      box.close();
      toast('Saved.');
    });
    return;
  }
  const box = dialog(esc(person.name), person.ready ? `Last here ${esc(ago(person.seen))}` : person.link ? `Invited. The login link works until ${esc(day(person.link))}.` : 'The login link ran out. Send a new one.', `
    <form>${personFields(person)}
      ${accessFields(person)}${PROBLEM}
      <button type="submit" class="ed-btn is-primary ac-wide" disabled>Save changes</button></form>
    <section class="ac-part is-line"><h3>${person.ready ? 'Password forgotten?' : 'Invitation'}</h3><div class="ac-row"><button type="button" class="ed-btn is-small" data-ac="link" data-id="${esc(id)}">${person.ready ? 'Send a login link' : 'Send it again'}</button></div></section>
    <section class="ac-part"><h3>Signed in on</h3>${deviceRows(person.devices, 'device', id)}${person.devices.length > 1 ? `<button type="button" class="ed-btn is-small is-quiet" data-ac="sign-out" data-id="${esc(id)}">Sign out everywhere</button>` : ''}</section>
    <section class="ac-part ac-end is-line"><p>Ends every sign-in within a minute. The history keeps the name.</p><button type="button" class="ed-btn is-danger ac-wide" data-ac="archive" data-id="${esc(id)}">Archive ${esc(person.name)}</button></section>`);
  followAccess(box);
  const form = box.querySelector('form');
  form.addEventListener('input', () => { form.querySelector('[type="submit"]').disabled = false; });
  onSubmit(box, async (fields, problem) => {
    const email = String(fields.get('email')).trim().toLowerCase();
    if (accessProblem(box, problem)) return;
    if (!await send({ action: 'save', id, ...readFields(box, fields) }, problem)) return;
    box.close();
    toast(email !== person.email && !person.ready ? 'Saved. Now send the invitation again.' : 'Saved. The dashboards follow within a minute.');
  });
};

const ownPassword = () => {
  const field = (id, label, complete) => `<label class="ac-field"><span>${label}</span><input type="password" name="${id}" maxlength="72" required autocomplete="${complete}"></label>`;
  // The email stands here so that the browser changes the right entry in its list of passwords.
  const box = dialog('Change your password', '', `<form method="post"><label class="ac-field"><span>Email</span><input type="email" name="email" autocomplete="username" readonly value="${esc(state.me.email)}"></label>
    ${field('current', 'Your password now', 'current-password')}${field('password', 'New password', 'new-password')}${field('again', 'Once more', 'new-password')}
    <p class="ac-hint">At least 8 characters. Nobody is signed out by this.</p>${PROBLEM}
    <div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Cancel</button><button type="submit" class="ed-btn is-primary">Save</button></div></form>`, 'is-small');
  onSubmit(box, async (form, problem) => {
    if (form.get('password') !== form.get('again')) { problem.textContent = 'The two passwords are not the same.'; return; }
    if (await send({ action: 'own-password', current: form.get('current'), password: form.get('password') }, problem)) { box.close(); toast('The new password works from now on.'); }
  });
};

const actions = {
  close: (button) => button.closest('dialog').close(),
  open: (button) => openPerson(button.dataset.id),
  new: () => {
    const box = dialog('Invite somebody', 'They get an email with a login link and choose their own password.', `<form>${personFields(null)}${accessFields(null)}${PROBLEM}<div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Cancel</button><button type="submit" class="ed-btn is-primary">Send invitation</button></div></form>`);
    followAccess(box);
    onSubmit(box, async (form, problem) => {
      if (accessProblem(box, problem)) return;
      const answer = await send({ action: 'create', ...readFields(box, form) }, problem);
      if (answer) showSent(answer.sent);
    });
  },
  link: async (button) => {
    const answer = await send({ action: 'link', id: button.dataset.id });
    if (answer) showSent(answer.sent);
  },
  'own-password': ownPassword,
  'own-device': async (button) => { if (await send({ action: 'own-device', device: button.dataset.device })) toast('That device is signed out.'); },
  device: async (button) => { if (await send({ action: 'device', id: button.dataset.id, device: button.dataset.device })) { openPerson(button.dataset.id); toast('That device is signed out.'); } },
  'sign-out': async (button) => { if (await send({ action: 'sign-out', id: button.dataset.id })) { openPerson(button.dataset.id); toast('Signed out everywhere.'); } },
  archive: (button) => {
    const person = state.people.find((item) => item.id === button.dataset.id);
    sure(`Archive ${esc(person.name)}?`, 'Every dashboard closes for this account within a minute, on every device. The history keeps the name, and you can restore the account later.', 'Archive', async (problem) => {
      const done = await send({ action: 'archive', id: person.id }, problem);
      if (done) toast(`${person.name} is archived.`);
      return done;
    });
  },
  restore: async (button) => {
    const name = state.people.find((item) => item.id === button.dataset.id)?.name;
    if (await send({ action: 'restore', id: button.dataset.id })) { document.querySelector('dialog.ac-dialog')?.close(); toast(`${name} can sign in again.`); }
  },
  'bring-in': () => {
    const people = state.store.filter((person) => !person.shared);
    const box = dialog('Invite the people from Store Ops', 'Type an email address for everybody who still works here. Leave the others empty.', `<form>${people.map((person) => `<label class="ac-field"><span>${esc(person.name)}</span><input type="email" name="${esc(person.id)}" maxlength="190" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="name@example.com"></label>`).join('')}
      <p class="ac-hint">They start with packing in Store Ops. Tap a name later to change what they can do.</p>${PROBLEM}<div class="ac-foot"><button type="button" class="ed-btn is-quiet" data-ac="close">Cancel</button><button type="submit" class="ed-btn is-primary">Send invitations</button></div></form>`, 'is-small');
    onSubmit(box, async (form, problem) => {
      const answer = await send({ action: 'bring-in', emails: Object.fromEntries(form) }, problem);
      if (answer) showSent(answer.sent);
    });
  },
  'switch-on': () => {
    const locked = state.people.filter((person) => !person.archived && !person.ready);
    const outside = state.store.map((person) => person.name);
    const warn = [locked.length ? `${locked.map((person) => person.name).join(', ')}: the login link is not opened yet.` : '', outside.length ? `${outside.join(', ')}: no account, so this login stops working.` : ''].filter(Boolean);
    sure('Switch on personal accounts?', `Within a minute every dashboard asks for email and password, once. The old codes and PINs stop working.${warn.length ? `<br><br>${warn.map(esc).join('<br>')}` : ''}`, 'Switch on', async (problem) => {
      const done = await send({ action: 'mode', on: true }, problem);
      if (done) toast('Personal accounts are on.');
      return done;
    }, false);
  },
  'switch-back': () => sure('Go back to the old login?', 'The old codes and PINs work again on every dashboard within a minute. Do this only when something is wrong.', 'Go back', async (problem) => {
    const done = await send({ action: 'mode', on: false }, problem);
    if (done) toast('The old login is back.');
    return done;
  }),
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-ac]');
  if (button) actions[button.dataset.ac]?.(button);
});

draw();
if (start.closed) toast(`Your account does not have ${app(start.closed)?.name}. Ask an Admin.`, 'info');
if (start.welcome) toast('You are signed in. Open one of your dashboards.');
if (start.closed || start.welcome) history.replaceState(null, '', '/accounts/');
// Somebody else may change something, and "2 h ago" grows old.
setInterval(async () => {
  if (document.hidden || busy || document.querySelector('dialog[open]')) return;
  try {
    const response = await fetch('/api/accounts/', { headers: { Accept: 'application/json' } });
    const answer = await response.json();
    if (answer.signed_out) location.href = '/accounts/sign-in/?next=/accounts/';
    else if (answer.state && !busy && !document.querySelector('dialog[open]')) { state = answer.state; draw(); }
  } catch { /* the next round tries again */ }
}, 60000);
