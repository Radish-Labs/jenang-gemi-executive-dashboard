<?php
declare(strict_types=1);

/* The owner makes the Master account here, or gives it a new passcode. The file on the server proves who they are. */

require_once dirname(__DIR__) . '/frame.php';

$read = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

try {
    $problem = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            $master = jg_staff_set_up($read('setup_code'), $read('email'), $read('password'), $read('again'));
            JgStaffPass::remember(['key' => jg_staff_setting('public-key'), 'mode' => jg_staff_mode(), 'asked' => JgStaffPass::now(), 'pause' => 0]);
            jg_staff_sign_in($master);
            JgStaffPass::go('/accounts/');
        } catch (JgStaffProblem $error) {
            $problem = $error->getMessage();
            http_response_code(422);
        }
    }
    $again = jg_staff_installed() && jg_staff_account(JG_STAFF_MASTER) !== null;
    $ready = jg_staff_setup_code() !== '';
    jg_staff_card_start('Set up the accounts | Zero Foods Dashboards', $again ? 'New Master<br>passcode' : 'Set up<br>the accounts', $again ? 'For the owner. Everybody else stays as they are.' : 'For the owner. You choose the passcode of the Master account. Nothing changes for the others yet.');
    if (!$ready):
        ?>
            <div class="ed-signin-form">
                <h2>First, make a small file</h2>
                <ol class="ac-steps">
                    <li>Open <b>Hostinger → File Manager</b> and go to the folder of this dashboard, then into <code>data</code>.</li>
                    <li>Make a new file with the name <code>setup-code.txt</code>.</li>
                    <li>Type any sentence of your own in it, at least 12 characters, and save.</li>
                </ol>
                <p class="ac-hint">It shows that the server is yours. The file is used once and then deleted.</p>
                <a class="ed-btn is-primary ac-wide" href="./">I made the file</a>
            </div>
        <?php
    else:
        ?>
            <form method="post" class="admin-login-form ed-signin-form" autocomplete="on">
                <h2><?php echo $again ? 'Choose a new passcode' : 'Your Master account'; ?></h2>
                <label class="ed-signin-label" for="setup_code">The sentence from the file</label>
                <input id="setup_code" name="setup_code" type="text" maxlength="300" autocomplete="off" autocapitalize="none" spellcheck="false" required autofocus value="<?php echo jg_staff_e($read('setup_code')); ?>">
                <?php jg_staff_email_field($read('email'), false, false, false); ?>
                <?php jg_staff_password_field('password', 'Master passcode', 'new-password', $problem !== '', false, 'At least 8 characters. A few words are easy to keep in mind.'); ?>
                <?php jg_staff_password_field('again', 'Once more', 'new-password', $problem !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn"><?php echo $again ? 'Save and sign in' : 'Make the Master account'; ?></button>
            </form>
        <?php
    endif;
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
