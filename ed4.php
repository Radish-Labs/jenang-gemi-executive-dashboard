<?php
declare(strict_types=1);

/*
 * Executive Dashboard 4.0 page head: fonts, the new stylesheets and page-to-page speed.
 *
 * Every page calls ed4_head() inside <head> (after its <title>), passing the structure-only
 * copies of any page stylesheet it used before 4.0 (ed4/legacy/<name>.css). The old
 * admin.css, executive-ui.css, navigation.css and mobile.css are no longer loaded.
 */

function ed4_head_rendered(bool $mark = false): bool
{
    static $rendered = false;
    if ($mark) $rendered = true;
    return $rendered;
}

function ed4_version(string $relative): string
{
    return (string) @filemtime(__DIR__ . '/' . ltrim($relative, '/'));
}

/*
 * The legacy layout layer, cut down to the rules this page can use. ed4/tools/trim-legacy.cjs writes
 * ed4/legacy/admin-<page folder>.css for each page (from its markup and scripts); a page without one
 * gets the whole file. tests/ed4-legacy-trim-test.js fails when a page uses a class its file lacks.
 */
function ed4_legacy_main(): string
{
    $entry = (string) (get_included_files()[0] ?? '');
    $folder = substr(dirname($entry), strlen(__DIR__));
    $slug = trim(str_replace(['/', '\\'], '-', (string) $folder), '-');
    $trimmed = 'ed4/legacy/admin-' . $slug . '.css';
    return ($slug !== '' && str_starts_with(dirname($entry), __DIR__) && is_file(__DIR__ . '/' . $trimmed)) ? $trimmed : 'ed4/legacy/admin.css';
}

function ed4_stylesheets(array $pageLegacy = [], array $pageCss = []): void
{
    if (ed4_head_rendered()) return;
    ed4_head_rendered(true);
    $sheets = array_merge([ed4_legacy_main()], array_map(static fn (string $name): string => 'ed4/legacy/' . $name, $pageLegacy), ['ed4/base.css', 'ed4/shell.css', 'ed4/pages.css'], $pageCss);
    foreach (array_unique($sheets) as $sheet) {
        if (!is_file(__DIR__ . '/' . $sheet)) continue;
        echo '<link rel="stylesheet" href="/' . htmlspecialchars($sheet, ENT_QUOTES, 'UTF-8') . '?v=' . ed4_version($sheet) . '">' . "\n";
    }
}

// $prefetch = false leaves out the inline speculation rules, for pages whose security policy
// allows no inline script (the shared article preview).
function ed4_head(array $pageLegacy = [], array $pageCss = [], bool $prefetch = true): void
{
    if (ed4_head_rendered()) return;
    // Self-hosted Geist, fetched alongside the stylesheets instead of after them.
    echo '<link rel="preload" href="/assets/fonts/geist.woff2" as="font" type="font/woff2" crossorigin>' . "\n";
    echo '<link rel="preload" href="/assets/fonts/geist-mono.woff2" as="font" type="font/woff2" crossorigin>' . "\n";
    ed4_stylesheets($pageLegacy, $pageCss);
    if ($prefetch) {
        // Same-origin page changes cross-fade. Declared here, before first paint: a stylesheet that
        // arrives later (a page drawing the shell without this head) must not opt in.
        echo '<style>@view-transition{navigation:auto}</style>' . "\n";
        ed4_speed_rules();
    }
}

/*
 * Moving between pages. Same-origin links are fetched in the background as soon as the
 * pointer rests on them (or a finger touches them), so the next page is usually already
 * here when it is clicked. Sign-out and file downloads are never prefetched.
 */
function ed4_speed_rules(): void
{
    // On the dashboard itself its views switch in place, so their links need no fetch.
    $onDashboard = str_starts_with((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/dashboard/') && !str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), 'product-');
    $rules = [
        'prefetch' => [[
            'source' => 'document',
            'where' => ['and' => [
                ['href_matches' => '/*'],
                ['not' => ['href_matches' => '/logout/*']],
                ['not' => ['href_matches' => '/sku-db/logout/*']],
                ['not' => ['href_matches' => '/api/*']],
                ['not' => ['href_matches' => '/*\\?*export*']],
                ['not' => ['selector_matches' => $onDashboard ? '[download], [target=_blank], [data-no-prefetch], [data-dashboard-view-link]' : '[download], [target=_blank], [data-no-prefetch]']],
            ]],
            'eagerness' => 'moderate',
        ]],
    ];
    echo '<script type="speculationrules">' . json_encode($rules, JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    ed4_transition_guard();
}

/*
 * A page transition the browser skips (a reload, an address-bar visit, a page that does not opt in,
 * a navigation mid-transition) rejects its promises; settle them so the skip is silent instead of an
 * "Uncaught (in promise)" console error. Printed once per page.
 */
function ed4_transition_guard(): void
{
    static $printed = false;
    if ($printed) return;
    $printed = true;
    echo "<script>for(const t of ['pageswap','pagereveal'])addEventListener(t,e=>{const v=e.viewTransition;if(v)for(const p of [v.ready,v.finished,v.updateCallbackDone])p&&p.catch(()=>{});});</script>\n";
    // en-GB short months write September as "Sept"; the boards (and every other month) use three
    // letters. Normalise it once for every formatter on the page; "September" is untouched.
    echo "<script>(()=>{const fix=s=>typeof s==='string'?s.replace(/\\bSept\\b/g,'Sep'):s;const P=Intl.DateTimeFormat.prototype;const d=Object.getOwnPropertyDescriptor(P,'format');if(d&&d.get)Object.defineProperty(P,'format',{configurable:true,get(){const f=d.get.call(this);return v=>fix(f(v));}});const parts=P.formatToParts;if(parts)P.formatToParts=function(v){return parts.call(this,v).map(p=>p.type==='month'?{...p,value:fix(p.value)}:p);};const range=P.formatRange;if(range)P.formatRange=function(a,b){return fix(range.call(this,a,b));};for(const m of ['toLocaleDateString','toLocaleString']){const o=Date.prototype[m];Date.prototype[m]=function(...a){return fix(o.apply(this,a));};}})();</script>\n";
}

