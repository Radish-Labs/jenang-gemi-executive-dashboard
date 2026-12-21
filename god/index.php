<?php
declare(strict_types=1);

require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';
require_once dirname(__DIR__) . '/god-api-registry.php';

if (!jg_admin_is_authenticated()) {
    header('Location: ../dashboard/?view=overview');
    exit;
}

$csrf = jg_admin_csrf_token();
jg_admin_release_session();

$statusError = '';
try {
    $status = jg_god_public_status();
    $log = jg_god_recent_log(25);
} catch (Throwable $error) {
    $status = ['configured' => jg_god_configured(), 'allowed_ip_count' => count(jg_god_allowed_ips()), 'exists' => false, 'key' => null];
    $log = [];
    $statusError = 'The GOD key tables could not be read: ' . $error->getMessage();
}
$seenIp = jg_god_client_ip();
$routes = jg_god_api_routes();
$problems = jg_god_api_registry_problems();
$groups = [];
foreach ($routes as $route) {
    $groups[$route['path']] ??= ['description' => $route['group'], 'auth' => $route['auth'], 'routes' => []];
    $groups[$route['path']]['routes'][] = $route;
}
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$adminCssVersion = (string) @filemtime(dirname(__DIR__) . '/admin.css');
?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>GOD key and API list | Jenang Gemi Executive Dashboard</title>
    <meta name="robots" content="noindex,nofollow">
    <meta name="jg-csrf" content="<?= $e($csrf) ?>">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('api'); ?>
    <?php ed4_head([], ['ed4/pages-growth.css']); ?>
    <style>
        .god-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(280px,1fr))}
        .god-key-box{font-family:ui-monospace,Menlo,monospace;word-break:break-all;padding:12px;border:1px solid currentColor;border-radius:8px;margin:12px 0}
        .god-form{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px}
        .god-form input{min-width:220px}
        .god-api-group{margin-top:24px}
        .god-api-group h3{margin:0 0 4px;font-family:ui-monospace,Menlo,monospace}
        .god-api-group p{margin:0 0 8px;opacity:.75}
        .god-method{font-family:ui-monospace,Menlo,monospace;font-weight:700}
        .god-api-group td code{white-space:nowrap}
        .god-inputs{font-family:ui-monospace,Menlo,monospace;font-size:12px;opacity:.85}
        .god-problem{color:#ff6b6b}
        .god-muted{opacity:.7}
    </style>
</head>
<body class="admin-body is-dashboard ed-growth">
<div class="admin-app admin-app-suite">
    <div class="admin-shell">
        <?php render_admin_sidebar('api'); ?>
        <div class="admin-shell-main">
            <header class="admin-topbar">
                <div class="admin-topbar-left g-titletab">
                    <div class="admin-topbar-brand"><h1>GOD key and API list</h1></div>
                    <span class="ed-pill"><?= count($routes) ?> routes</span>
                </div>
                <div class="admin-topbar-actions" data-admin-home-chrome>
                    <?php render_admin_topbar_action_buttons(); ?>
                </div>
            </header>

            <main class="admin-layout">
                <?php if ($statusError !== ''): ?><p class="god-problem"><?= $e($statusError) ?></p><?php endif; ?>
                <section class="god-grid">
                    <article class="g-card">
                        <div class="g-card-head"><div><h2>The key</h2></div></div>
                        <?php if (!$status['configured']): ?>
                            <p>The GOD key is switched off. Add <code>JG_GOD_ALLOWED_IPS</code> and a <code>JG_GOD_KEY_PEPPER</code> of at least 32 characters to the server settings.</p>
                        <?php elseif ($status['exists']): ?>
                            <p>A key exists: <code><?= $e((string) $status['key']['hint']) ?></code></p>
                            <p class="god-muted">Made <?= $e((string) $status['key']['created_at']) ?> by <?= $e((string) $status['key']['created_by']) ?>.
                                Last used <?= $e((string) ($status['key']['last_used_at'] ?? 'never')) ?><?= $status['key']['last_used_ip'] ? ' from ' . $e((string) $status['key']['last_used_ip']) : '' ?>, <?= (int) $status['key']['use_count'] ?> calls.</p>
                            <p>To replace it, the key deletes itself (<code>POST /api/god/?action=delete</code> with the key). If it is lost, run <code>php bin/god-key-delete.php --yes</code> on the server.</p>
                        <?php else: ?>
                            <p data-god-intro>No key exists. Making one shows it once; it is stored only as a hash.</p>
                            <form class="god-form" data-god-create>
                                <input type="password" name="password" autocomplete="current-password" placeholder="Branch password" required class="ed-input">
                                <button type="submit" class="ed-frame-btn is-primary">Make the GOD key</button>
                            </form>
                            <div data-god-result></div>
                        <?php endif; ?>
                    </article>
                    <article class="g-card">
                        <div class="g-card-head"><div><h2>Where it works</h2></div></div>
                        <p><?= (int) $status['allowed_ip_count'] ?> allowed IP rule<?= (int) $status['allowed_ip_count'] === 1 ? '' : 's' ?> in the server settings. Every call needs both an allowed IP and <code>Authorization: Bearer god_…</code>. Wrong IP or wrong key is refused and logged.</p>
                        <p class="god-muted">The server sees this browser as <code><?= $e($seenIp !== '' ? $seenIp : 'unknown') ?></code>. A refused call shows the address it came from in the activity list below, which is the value to allow.</p>
                        <p class="god-muted">Machine-readable list: <code>GET /api/god/apis</code></p>
                    </article>
                </section>

                <section class="g-card" style="margin-top:16px">
                    <div class="g-card-head"><div><h2>Recent GOD activity</h2></div><small>Newest first</small></div>
                    <?php if ($log === []): ?><p class="god-muted">Nothing logged yet.</p><?php else: ?>
                    <div class="g-table-scroll"><table class="g-table">
                        <thead><tr><th>When (UTC)</th><th>Outcome</th><th>IP</th><th>Call</th><th>Detail</th></tr></thead>
                        <tbody>
                        <?php foreach ($log as $row): ?>
                            <tr><td><?= $e((string) $row['occurred_at']) ?></td><td><?= $e((string) $row['outcome']) ?></td><td><?= $e((string) $row['ip']) ?></td><td><?= $e($row['method'] . ' ' . $row['path'] . ($row['action'] !== '' ? '?action=' . $row['action'] : '')) ?></td><td><?= $e((string) $row['detail']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                    <?php endif; ?>
                </section>

                <section class="g-card" style="margin-top:16px">
                    <div class="g-card-head"><div><h2>Every API route</h2></div><input type="search" class="ed-input" placeholder="Filter routes" data-god-filter aria-label="Filter routes"></div>
                    <?php foreach ($problems as $problem): ?><p class="god-problem"><?= $e($problem) ?></p><?php endforeach; ?>
                    <?php foreach ($groups as $path => $group): ?>
                        <div class="god-api-group" data-god-group>
                            <h3><?= $e($path) ?></h3>
                            <p><?= $e($group['description']) ?> <span class="god-muted">Sign-in: <?= $e($group['auth']) ?>.</span></p>
                            <div class="g-table-scroll"><table class="g-table">
                                <thead><tr><th>Method</th><th>Action</th><th>Inputs</th><th>What it does</th></tr></thead>
                                <tbody>
                                <?php foreach ($group['routes'] as $route): ?>
                                    <tr data-god-route>
                                        <td class="god-method"><?= $e($route['method']) ?></td>
                                        <td><code><?= $e($route['action'] !== '' ? $route['action'] : '—') ?></code></td>
                                        <td class="god-inputs"><?= $e(implode(', ', $route['inputs'])) ?></td>
                                        <td><?= $e($route['description']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        </div>
                    <?php endforeach; ?>
                </section>
            </main>
        </div>
    </div>
</div>
<?php render_admin_notification_drawer(); ?>
<?php render_admin_chrome_script(); ?>
<script>
(() => {
    const filter = document.querySelector('[data-god-filter]');
    filter?.addEventListener('input', () => {
        const q = filter.value.trim().toLowerCase();
        document.querySelectorAll('[data-god-group]').forEach((group) => {
            let shown = 0;
            group.querySelectorAll('[data-god-route]').forEach((row) => {
                const match = !q || (group.querySelector('h3').textContent + ' ' + row.textContent).toLowerCase().includes(q);
                row.hidden = !match;
                if (match) shown++;
            });
            group.hidden = shown === 0;
        });
    });
    const form = document.querySelector('[data-god-create]');
    const out = document.querySelector('[data-god-result]');
    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        out.textContent = '';
        try {
            const response = await fetch('../api/god/?action=create', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-JG-CSRF-TOKEN': document.querySelector('meta[name="jg-csrf"]').content},
                body: JSON.stringify({password: form.password.value}),
            });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.error || 'The key could not be made.');
            form.remove();
            document.querySelector('[data-god-intro]')?.remove();
            const note = document.createElement('p');
            note.textContent = data.message;
            const box = document.createElement('div');
            box.className = 'god-key-box';
            box.textContent = data.key;
            const copy = document.createElement('button');
            copy.type = 'button';
            copy.className = 'ed-frame-btn';
            copy.textContent = 'Copy key';
            copy.addEventListener('click', () => navigator.clipboard?.writeText(data.key).then(() => { copy.textContent = 'Copied'; }));
            out.append(note, box, copy);
        } catch (error) {
            out.textContent = error.message;
            button.disabled = false;
        }
    });
})();
</script>
</body>
</html>
