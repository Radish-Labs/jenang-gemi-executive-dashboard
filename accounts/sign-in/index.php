<?php
declare(strict_types=1);

/*
 * The one place where everybody signs in, for every dashboard. A dashboard sends the browser here with its name (app)
 * and gets it back with a code. Whoever is signed in already comes straight back and sees nothing of this page.
 */

require_once dirname(__DIR__) . '/frame.php';

$read = static fn (string $name): string => is_string($_REQUEST[$name] ?? null) ? $_REQUEST[$name] : '';
$apps = jg_staff_apps();
$app = $read('app');
$state = $read('state');
$challenge = $read('challenge');
$asked = isset($apps[$app]) && $apps[$app]['return'] !== '' && preg_match('/^[a-f0-9]{32}$/D', $state) === 1 && preg_match('/^[a-f0-9]{64}$/D', $challenge) === 1;
$to = isset($apps[$read('to')]) ? $read('to') : '';
$next = $read('next') !== '' ? JgStaffPass::local($read('next')) : '';
$way = array_filter($asked ? ['app' => $app, 'state' => $state, 'challenge' => $challenge] : ['to' => $to, 'next' => $next]);
$self = '/accounts/sign-in/' . ($way === [] ? '' : '?' . http_build_query($way));

try {
    if (!jg_staff_installed() || jg_staff_account(JG_STAFF_MASTER) === null) JgStaffPass::go('/accounts/');
    $here = JgStaffPass::state();
    if ($here['status'] === 'unknown') JgStaffPass::wait();
    $problem = '';
    $login = '';

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $login = $read('username');
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            $found = jg_staff_check_login($login, $read('passcode'), (string) ($_SERVER['REMOTE_ADDR'] ?? ''), jg_staff_browser());
            // The PIN from Store Ops was made for one tablet. It lets people in once, to choose something better.
            if ($found['old_pin'] && (int) $found['account']['shared'] !== 1) {
                JgStaffPass::go('/accounts/start/?' . http_build_query(['k' => jg_staff_link($found['account']['id'], 900)] + $way));
            }
            jg_staff_sign_in($found['account']);
            JgStaffPass::go($self);
        } catch (JgStaffProblem $error) {
            $problem = $error->getMessage();
            http_response_code(422);
        }
    } elseif ($here['status'] === 'in' && $read('switch') === '') {
        $person = $here['person'];
        if ($asked) {
            // Not from memory: the answer decides about another dashboard.
            $found = jg_staff_signin($app, $person['sid']);
            if (is_array($found)) JgStaffPass::go($apps[$app]['return'] . '?' . http_build_query(['code' => jg_staff_code($app, $person['sid'], $challenge), 'state' => $state]));
            if ($found !== 'no-access') JgStaffPass::go($self);
            jg_staff_card_start($apps[$app]['name'], jg_staff_e($apps[$app]['name']), 'You are signed in as ' . $person['name'] . '.');
            ?>
            <div class="ed-signin-form">
                <h2><?php echo jg_staff_e($apps[$app]['name']); ?> is not open for you</h2>
                <p class="ac-text">Your account does not have this dashboard. Ask the owner to add it, then load this page again.</p>
                <a class="ed-btn is-primary ac-wide" href="/accounts/">Open my dashboards</a>
                <a class="ed-btn is-quiet ac-wide" href="<?php echo jg_staff_e($self . '&switch=1'); ?>">Sign in as somebody else</a>
            </div>
            <?php
            jg_staff_card_end();
        }
        if ($to !== '') JgStaffPass::go($apps[$to]['url']);
        JgStaffPass::go($next !== '' ? $next : (count($person['apps']) === 1 && $person['apps'][0] !== 'executive' ? $apps[$person['apps'][0]]['url'] : (in_array('executive', $person['apps'], true) ? '/dashboard/' : '/accounts/')));
    }

    $known = [];
    foreach (jg_staff_browser()['people'] as $id) {
        $account = jg_staff_account($id);
        if ($account !== null && $account['archived_at'] === null) $known[] = $account['name'];
    }
    if ($login === '') $login = $known[0] ?? '';
    $goal = $asked ? $apps[$app]['name'] : ($to !== '' ? $apps[$to]['name'] : '');
    jg_staff_card_start('Sign in | Jenang Gemi', 'Jenang Gemi<br>dashboards', 'One account for every dashboard. You stay signed in for 90 days.');
    ?>
            <form method="post" action="<?php echo jg_staff_e($self); ?>" class="admin-login-form ed-signin-form" autocomplete="on" data-ac-signin>
                <h2><?php echo $read('out') !== '' ? 'You are signed out' : ($goal !== '' ? 'Sign in to ' . jg_staff_e($goal) : 'Sign in'); ?></h2>
                <?php if ($known !== []): ?>
                <div class="ac-known" role="group" aria-label="People on this device">
                    <?php foreach (array_slice($known, 0, 6) as $name): ?>
                    <button type="button" class="ac-chip<?php echo $name === $login ? ' is-on' : ''; ?>" data-ac-name="<?php echo jg_staff_e($name); ?>" aria-pressed="<?php echo $name === $login ? 'true' : 'false'; ?>"><i aria-hidden="true"><?php echo jg_staff_e(mb_strtoupper(mb_substr($name, 0, 1))); ?></i><?php echo jg_staff_e($name); ?></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <label class="ed-signin-label" for="username">Your name</label>
                <input id="username" name="username" type="text" maxlength="80" autocomplete="username" autocapitalize="words" spellcheck="false" required value="<?php echo jg_staff_e($login); ?>"<?php echo $login === '' ? ' autofocus' : ''; ?>>
                <?php jg_staff_passcode_field('passcode', 'Passcode', 'current-password', $problem !== '', $login !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn">Sign in</button>
                <p class="ac-hint ac-center">Forgot it? Ask the owner for a sign-in link.</p>
            </form>
    <?php
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
