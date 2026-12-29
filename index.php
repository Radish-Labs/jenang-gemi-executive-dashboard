<?php
declare(strict_types=1);
require_once __DIR__ . '/ed4.php';
require_once __DIR__ . '/auth.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$launchItems = [
    ['name' => 'Executive Dashboard', 'what' => 'Sales, stock, money and growth', 'domain' => 'admin.jenanggemi.com', 'href' => './dashboard/?view=overview', 'tag' => 'Sign-in required', 'secure' => true, 'external' => false, 'marks' => ['/assets/admin-icons/executive-dashboard-favicon-dark.svg', '/assets/admin-icons/executive-dashboard-favicon-light.svg'], 'wide' => false],
    ['name' => 'Store Ops', 'what' => 'Orders, packing and shipments', 'domain' => 'store.jenanggemi.com', 'href' => 'https://store.jenanggemi.com/', 'tag' => 'Sign-in required', 'secure' => true, 'external' => true, 'marks' => ['/assets/launch/so-dark.svg', '/assets/launch/so-light.svg'], 'wide' => false],
    ['name' => 'Jenang Gemi website', 'what' => 'Storefront and blog', 'domain' => 'jenanggemi.com', 'href' => 'https://jenanggemi.com/', 'tag' => 'Public', 'secure' => false, 'external' => true, 'marks' => ['/assets/launch/jg-logo.png'], 'wide' => 'jg'],
    ['name' => 'ZERO website', 'what' => 'ZERO Foods storefront', 'domain' => 'zerofoods.id', 'href' => 'https://zerofoods.id/', 'tag' => 'Public', 'secure' => false, 'external' => true, 'marks' => ['/assets/launch/zero-logo.png'], 'wide' => 'zero'],
];
// Somebody who is signed in sees only the dashboards that their account has.
$launchPerson = JgStaffPass::person();
if ($launchPerson !== null) {
    $launchItems = array_values(array_filter($launchItems, static fn (array $item): bool => match ($item['name']) {
        'Executive Dashboard' => in_array('executive', $launchPerson['apps'], true),
        'Store Ops' => in_array('store', $launchPerson['apps'], true),
        default => true,
    }));
}
jg_admin_release_session();
$launchEscape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$launchBuild = preg_match("/\\\$dashboardBuildVersion\\s*=\\s*'([^']+)'/", (string) @file_get_contents(__DIR__ . '/dashboard/index.php'), $launchMatch) === 1 ? $launchMatch[1] : '';
?>
<!DOCTYPE html>
<html lang="id" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Launch Pad | Jenang Gemi</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/svg+xml" href="/assets/admin-icons/executive-dashboard-favicon-light.svg" media="(prefers-color-scheme: light)">
    <link rel="icon" type="image/svg+xml" href="/assets/admin-icons/executive-dashboard-favicon-dark.svg" media="(prefers-color-scheme: dark)">
    <script>try{var m=document.cookie.match(/(?:^|; )jg-admin-theme=([^;]*)/),t=localStorage.getItem('jg-admin-theme')||(m?decodeURIComponent(m[1]):'dark');if(t==='system')t=matchMedia('(prefers-color-scheme: light)').matches?'light':'dark';document.documentElement.dataset.adminTheme=t==='light'||t==='minimal-white'||t==='classic-white'?'light':'dark'}catch(e){}</script>
    <?php ed4_head([]); ?>
</head>
<body class="admin-body is-launch-pad">
    <main class="ed-launch" aria-labelledby="launch-pad-title">
        <header class="ed-launch-head">
            <span class="ed-launch-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="4" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="2"/></svg></span>
            <div><h1 id="launch-pad-title">Launch Pad</h1><p>Jenang Gemi admin</p></div>
            <button type="button" class="ed-launch-theme" data-ed-launch-theme aria-label="Switch theme"><svg class="ed-launch-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg><svg class="ed-launch-sun" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg></button>
        </header>
        <section class="ed-launch-grid" aria-label="Launch Pad destinations">
            <?php foreach ($launchItems as $index => $item): ?>
                <a class="ed-launch-app" href="<?php echo $launchEscape($item['href']); ?>" style="animation-delay: <?php echo $index * 60; ?>ms"<?php echo $item['external'] ? ' rel="noopener"' : ''; ?>>
                    <span class="ed-launch-top">
                        <span class="ed-launch-tile<?php echo $item['wide'] ? ' is-wide is-' . $launchEscape((string) $item['wide']) : ''; ?>" aria-hidden="true">
                            <?php if (count($item['marks']) === 2): ?><img class="ed-mark-on-dark" src="<?php echo $launchEscape($item['marks'][0]); ?>" alt=""><img class="ed-mark-on-light" src="<?php echo $launchEscape($item['marks'][1]); ?>" alt=""><?php else: ?><img src="<?php echo $launchEscape($item['marks'][0]); ?>" alt=""><?php endif; ?>
                        </span>
                        <span class="ed-launch-tag"><?php echo $item['secure'] ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg>' : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM4 12h16M12 4c2.2 2.3 3.2 5 3.2 8s-1 5.7-3.2 8c-2.2-2.3-3.2-5-3.2-8s1-5.7 3.2-8z"/></svg>'; ?><?php echo $launchEscape($item['tag']); ?></span>
                    </span>
                    <span class="ed-launch-copy"><strong><?php echo $launchEscape($item['name']); ?></strong><span><?php echo $launchEscape($item['what']); ?></span></span>
                    <span class="ed-launch-foot"><span class="ed-launch-domain"><?php echo $launchEscape($item['domain']); ?></span><span class="ed-launch-go" aria-hidden="true"><?php echo $item['external'] ? '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5M19 5l-8 8M17 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1h4"/></svg>' : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>'; ?></span></span>
                </a>
            <?php endforeach; ?>
        </section>
        <?php if ($launchBuild !== ''): ?><p class="ed-launch-build">Build <?php echo $launchEscape($launchBuild); ?></p><?php endif; ?>
    </main>
    <script>
    document.querySelector('[data-ed-launch-theme]')?.addEventListener('click', function () {
        var next = document.documentElement.dataset.adminTheme === 'light' ? 'dark' : 'light';
        document.documentElement.dataset.adminTheme = next;
        try { localStorage.setItem('jg-admin-theme', next); } catch (e) {}
        document.cookie = 'jg-admin-theme=' + next + '; path=/; max-age=63072000; samesite=lax';
    });
    </script>
</body>
</html>
