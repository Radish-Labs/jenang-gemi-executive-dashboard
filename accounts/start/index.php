<?php
declare(strict_types=1);

/* The personal link: somebody chooses a passcode and is in. Opening the page uses nothing up, so a preview in WhatsApp does no harm. */

require_once dirname(__DIR__) . '/frame.php';

$read = static fn (string $name): string => is_string($_REQUEST[$name] ?? null) ? $_REQUEST[$name] : '';
$way = array_filter(['app' => $read('app'), 'state' => $read('state'), 'challenge' => $read('challenge'), 'to' => $read('to'), 'next' => $read('next')]);

try {
    $account = jg_staff_installed() ? jg_staff_link_account($read('k')) : null;
    if ($account === null) {
        http_response_code(410);
        jg_staff_card_start('Sign-in link', 'This link<br>is used up', 'A sign-in link works once and for 7 days.');
        ?>
            <div class="ed-signin-form">
                <h2>Ask for a new link</h2>
                <p class="ac-text">The owner makes one on the Accounts page. If you have a passcode already, just sign in with it.</p>
                <a class="ed-btn is-primary ac-wide" href="/accounts/sign-in/">Sign in</a>
            </div>
        <?php
        jg_staff_card_end();
    }

    $problem = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            if ($read('passcode') !== $read('again')) throw new JgStaffProblem('The two passcodes are not the same.');
            jg_staff_set_passcode($account, $read('passcode'), $account['name']);
            jg_staff_sign_in(jg_staff_account($account['id']) ?? $account);
            JgStaffPass::go($way === [] ? '/accounts/?welcome=1' : '/accounts/sign-in/?' . http_build_query($way));
        } catch (JgStaffProblem $error) {
            $problem = $error->getMessage();
            http_response_code(422);
        }
    }
    $names = array_map(static fn (string $id): string => jg_staff_apps()[$id]['name'], jg_staff_app_list($account));
    jg_staff_card_start('Choose your passcode | Jenang Gemi', 'Hello<br>' . jg_staff_e($account['name']), 'This account opens ' . implode(', ', $names) . '.');
    ?>
            <form method="post" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2><?php echo $account['passcode'] === null ? 'Choose your passcode' : 'Choose a new passcode'; ?></h2>
                <input type="hidden" name="k" value="<?php echo jg_staff_e($read('k')); ?>">
                <?php foreach ($way as $name => $value): ?><input type="hidden" name="<?php echo $name; ?>" value="<?php echo jg_staff_e($value); ?>"><?php endforeach; ?>
                <input type="text" name="username" autocomplete="username" value="<?php echo jg_staff_e($account['name']); ?>" hidden>
                <?php jg_staff_passcode_field('passcode', 'New passcode', 'new-password', $problem !== '', true, 'At least 8 characters. Letters, numbers or a few words. No birthday.'); ?>
                <?php jg_staff_passcode_field('again', 'Once more', 'new-password', $problem !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn">Save and sign in</button>
                <p class="ac-hint ac-center">Only you know it. Use it for every dashboard.</p>
            </form>
    <?php
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
