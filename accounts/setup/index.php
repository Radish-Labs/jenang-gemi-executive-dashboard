<?php
declare(strict_types=1);

/* The owner makes the first account here, with the Master tier, or a new password for it. The file on the server proves who they are. */

require_once dirname(__DIR__) . '/frame.php';

$read = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

try {
    $problem = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            if (!jg_staff_own_form()) throw new JgStaffProblem('Please try once more.');
            $master = jg_staff_set_up($read('setup_code'), $read('name'), $read('email'), $read('password'), $read('again'));
            JgStaffPass::remember(['key' => jg_staff_setting('public-key'), 'mode' => jg_staff_mode(), 'asked' => JgStaffPass::now(), 'pause' => 0]);
            jg_staff_sign_in($master);
            JgStaffPass::go('/accounts/');
        } catch (JgStaffProblem $error) {
            $problem = $error->getMessage();
            http_response_code(422);
        }
    }
    $again = jg_staff_ready();
    $ready = jg_staff_setup_code() !== '';
    jg_staff_card_start('Set up the accounts | Zero Foods Dashboards', $again ? 'New<br>password' : 'Set up<br>the accounts', $again ? 'For a Master who forgot the password. Everybody else stays as they are.' : 'For the owner. You make your own account here. Nothing changes for the others yet.');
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
                <h2><?php echo $again ? 'Choose a new password' : 'Your account'; ?></h2>
                <label class="ed-signin-label" for="setup_code">The sentence from the file</label>
                <input id="setup_code" name="setup_code" type="text" maxlength="300" autocomplete="off" autocapitalize="none" spellcheck="false" required autofocus value="<?php echo jg_staff_e($read('setup_code')); ?>">
                <?php if (!$again): ?>
                    <label class="ed-signin-label" for="name">Your name</label>
                    <input id="name" name="name" type="text" maxlength="60" autocomplete="name" required value="<?php echo jg_staff_e($read('name')); ?>">
                <?php endif; ?>
                <?php jg_staff_email_field($read('email'), false, false, false); ?>
                <?php jg_staff_password_field('password', 'Password', 'new-password', $problem !== '', false, 'At least 8 characters. A few words are easy to keep in mind.'); ?>
                <?php jg_staff_password_field('again', 'Once more', 'new-password', $problem !== ''); ?>
                <p class="admin-login-error" role="alert"><?php echo jg_staff_e($problem); ?></p>
                <button type="submit" class="admin-primary-btn"><?php echo $again ? 'Save and sign in' : 'Make my account'; ?></button>
            </form>
        <?php
    endif;
    jg_staff_card_end();
} catch (PDOException | RuntimeException $error) {
    jg_staff_card_closed($error);
}
