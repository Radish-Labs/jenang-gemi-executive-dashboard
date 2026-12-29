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
    $email = '';

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $email = $read('email');
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            jg_staff_sign_in(jg_staff_check_login($email, $read('password'), (string) ($_SERVER['REMOTE_ADDR'] ?? ''), jg_staff_browser()));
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

    // The last person on this browser finds the own email there already.
    if ($email === '' && $read('switch') === '') {
        $last = jg_staff_account(jg_staff_browser()['people'][0] ?? '');
        $email = $last !== null && $last['archived_at'] === null ? $last['email'] : '';
    }
    $goal = $asked ? $apps[$app]['name'] : ($to !== '' ? $apps[$to]['name'] : '');
    jg_staff_card_start('Sign in | Zero Foods Dashboards', 'Zero Foods<br>Dashboards', 'One account for every dashboard. You stay signed in for 90 days.');
    ?>
            <form method="post" action="<?php echo jg_staff_e($self); ?>" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2><?php echo $read('out') !== '' ? 'You are signed out' : ($goal !== '' ? 'Sign in to ' . jg_staff_e($goal) : 'Sign in'); ?></h2>
                <?php jg_staff_email_field($email, false, $problem !== '', $email === ''); ?>
                <?php jg_staff_password_field('password', 'Password', 'current-password', $problem !== '', $email !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn">Sign in</button>
                <p class="ac-hint ac-center">No account, or forgot your password? Ask the owner for a login link.</p>
            </form>
    <?php
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
