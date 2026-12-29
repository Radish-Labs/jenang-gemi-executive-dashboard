<?php
declare(strict_types=1);

/* The login link of an invitation: somebody chooses a password and is in. Opening the page uses nothing up, so a preview in WhatsApp or in a mail program does no harm. */

require_once dirname(__DIR__) . '/frame.php';

$read = static fn (string $name): string => is_string($_REQUEST[$name] ?? null) ? $_REQUEST[$name] : '';

try {
    $account = jg_staff_installed() ? jg_staff_link_account($read('k')) : null;
    if ($account === null) {
        http_response_code(410);
        jg_staff_card_start('Login link | Zero Foods Dashboards', 'This link<br>is used up', 'A login link works once and for 7 days.');
        ?>
            <div class="ed-signin-form">
                <h2>Do you have a password already?</h2>
                <p class="ac-text">Then sign in with your email and password. If not, ask the owner for a new link.</p>
                <a class="ed-btn is-primary ac-wide" href="/accounts/sign-in/">Sign in</a>
            </div>
        <?php
        jg_staff_card_end();
    }

    $problem = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            if ($read('password') !== $read('again')) throw new JgStaffProblem('The two passwords are not the same.');
            jg_staff_set_password($account, $read('password'), $account['name']);
            jg_staff_sign_in(jg_staff_account($account['id']) ?? $account);
            JgStaffPass::go('/accounts/?welcome=1');
        } catch (JgStaffProblem $error) {
            $problem = $error->getMessage();
            http_response_code(422);
        }
    }
    $first = $account['password'] === null;
    $names = array_map(static fn (string $id): string => jg_staff_apps()[$id]['name'], jg_staff_app_list($account));
    jg_staff_card_start('Choose your password | Zero Foods Dashboards', 'Hello<br>' . jg_staff_e($account['name']), 'This account opens ' . implode(', ', $names) . '.');
    ?>
            <form method="post" action="/accounts/start/" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2><?php echo $first ? 'Choose your password' : 'Choose a new password'; ?></h2>
                <input type="hidden" name="k" value="<?php echo jg_staff_e($read('k')); ?>">
                <?php jg_staff_email_field($account['email'], true); ?>
                <?php jg_staff_password_field('password', 'New password', 'new-password', $problem !== '', true, 'At least 8 characters. No name and no birthday.'); ?>
                <?php jg_staff_password_field('again', 'Once more', 'new-password', $problem !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn">Save and sign in</button>
                <p class="ac-hint ac-center">Next time you sign in with this email and password.</p>
            </form>
    <?php
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
