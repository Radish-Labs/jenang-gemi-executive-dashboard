const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// The dashboard's request queue: the view's own data goes before side panels and background work, and
// the same GET asked for while it is on its way is shared (a cache-busting _ts does not count).

const source = fs.readFileSync(path.join(__dirname, '..', 'admin.js'), 'utf8');
const start = source.indexOf('  // Bound database-backed work');
const end = source.indexOf('  const requestJson = async (url, options = {}) => {', start);
assert(start > 0 && end > start, 'The request queue is found in admin.js.');

const started = [];
const pending = new Map();
const fetchStub = (url, options = {}) => {
  started.push({ url, method: options.method || 'GET' });
  return new Promise((resolve) => {
    if (!pending.has(url)) pending.set(url, []);
    pending.get(url).push(() => resolve({
      ok: true,
      status: 200,
      headers: { get: (name) => (name === 'X-JG-Cache' && url.includes('stale') ? 'STALE-REVALIDATE' : null) },
      json: async () => ({ ok: true, url })
    }));
  });
};
const finish = async (url) => { pending.get(url).forEach((resolve) => resolve()); pending.delete(url); await new Promise((resolve) => setTimeout(resolve, 0)); };
const scope = {
  window: { location: { href: 'https://admin.example/dashboard/' }, setTimeout, clearTimeout, AbortController },
  fetch: fetchStub, URL, Promise, structuredClone, JSON, Object, DOMException, Error, Map, String, setTimeout, clearTimeout, AbortController
};
vm.createContext(scope);
vm.runInContext(`${source.slice(start, end)}\nthis.requestJsonAttempt = requestJsonAttempt;`, scope);
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

const guard = setTimeout(() => { console.error('dashboard-request-queue-test: a request never finished'); process.exit(1); }, 5000);
(async () => {
  // Two at a time; a low-priority request waits behind a later high-priority one.
  const a = scope.requestJsonAttempt('/api/a', { priority: 'low' });
  const b = scope.requestJsonAttempt('/api/b', { priority: 'low' });
  const c = scope.requestJsonAttempt('/api/c', { priority: 'low' });
  const view = scope.requestJsonAttempt('/api/view');
  await tick();
  assert.deepEqual(started.map((entry) => entry.url), ['/api/a', '/api/b'], 'Two requests run at a time.');
  await finish('/api/a');
  await tick();
  assert.equal(started[2].url, '/api/view', 'The view on screen goes before queued side panels.');
  await finish('/api/b');
  await tick();
  assert.equal(started[3].url, '/api/c');
  await finish('/api/view');
  await finish('/api/c');
  await Promise.all([a, b, c, view]);

  // The same GET in flight is shared; each caller gets its own copy.
  started.length = 0;
  const first = scope.requestJsonAttempt('/api/sales/?year=2026&_ts=1');
  const second = scope.requestJsonAttempt('/api/sales/?year=2026&_ts=2');
  await tick();
  assert.equal(started.length, 1, 'One network request for two identical reads in flight.');
  await finish('/api/sales/?year=2026&_ts=1');
  const [one, two] = await Promise.all([first, second]);
  assert.deepEqual(one, two);
  assert.notEqual(one, two, 'Each caller gets its own copy of the answer.');

  // Writes are never shared, and a finished read is read again next time.
  started.length = 0;
  const postOne = scope.requestJsonAttempt('/api/wallet/?action=sync', { method: 'POST', body: '{"a":1}' });
  const postTwo = scope.requestJsonAttempt('/api/wallet/?action=sync', { method: 'POST', body: '{"a":1}' });
  await tick();
  assert.equal(started.length, 2, 'POSTs are never merged.');
  await finish('/api/wallet/?action=sync');
  await Promise.all([postOne, postTwo]);
  started.length = 0;
  const again = scope.requestJsonAttempt('/api/sales/?year=2026&_ts=3');
  await tick();
  assert.equal(started.length, 1, 'A read that already finished is made again.');
  await finish('/api/sales/?year=2026&_ts=3');
  await again;

  // The server's cache state rides along without changing the data.
  const staleRead = scope.requestJsonAttempt('/api/stale');
  await tick();
  await finish('/api/stale');
  const stale = await staleRead;
  assert.equal(stale.jgCacheState, 'STALE-REVALIDATE');
  assert.equal(JSON.stringify(stale), JSON.stringify({ ok: true, url: '/api/stale' }), 'The marker is not part of the data.');

  clearTimeout(guard);
  console.log('dashboard-request-queue-test: ok (priority, two at a time, in-flight sharing, writes never shared)');
})().catch((error) => { console.error(error); process.exit(1); });
