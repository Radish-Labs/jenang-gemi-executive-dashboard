<?php
declare(strict_types=1);

/* The card in which people sign in, open their link or set up the accounts: the sign-in look of Executive 4.0. */

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/admin-nav.php';

function jg_staff_e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jg_staff_card_start(string $title, string $heading, string $intro): void
{
    jg_staff_page_headers();
    ?>
<!DOCTYPE html>
<html lang="en" data-admin-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo jg_staff_e($title); ?></title>
    <meta name="robots" content="noindex,nofollow">
<?php render_admin_initial_theme_script(); ?>
<?php render_admin_favicons('dashboard'); ?>
    <?php ed4_head([], ['ed4/pages-accounts.css'], false); ?>
</head>
<body class="admin-body is-login">
    <main class="admin-login-shell ed-signin ac-signin">
        <canvas class="ed-signin-field" data-ed-signin-field aria-hidden="true"></canvas>
        <section class="ed-signin-card">
            <div class="ed-signin-intro">
                <span class="ed-signin-mark" aria-hidden="true"><img class="ed-mark-on-dark" src="/assets/admin-icons/executive-dashboard-favicon-dark.svg" alt="" width="26" height="26"><img class="ed-mark-on-light" src="/assets/admin-icons/executive-dashboard-favicon-light.svg" alt="" width="26" height="26"></span>
                <div>
                    <h1><?php echo $heading; ?></h1>
                    <p><?php echo jg_staff_e($intro); ?></p>
                </div>
            </div>
            <div class="ac-signin-body">
    <?php
}

function jg_staff_card_end(): void
{
    ?>
            </div>
        </section>
        <script type="module" src="/ed4/signin.js?v=<?php echo urlencode(ed4_version('ed4/signin.js')); ?>"></script>
        <script type="module" src="/accounts/sign-in.js?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/sign-in.js')); ?>"></script>
    </main>
</body>
</html>
    <?php
    exit;
}

/**
 * Email and password. The browser offers to save exactly these two, so the email is always a field that people can see,
 * also where it cannot be changed, and it always stands right above the password.
 */
function jg_staff_email_field(string $email, bool $fixed = false, bool $wrong = false, bool $focus = false): void
{
    ?>
                <label class="ed-signin-label" for="email">Email</label>
                <input id="email" name="email" type="email" maxlength="190" autocomplete="username" inputmode="email" autocapitalize="none" autocorrect="off" spellcheck="false" required value="<?php echo jg_staff_e($email); ?>"<?php echo $fixed ? ' readonly' : ''; ?><?php echo $focus ? ' autofocus' : ''; ?><?php echo $wrong ? ' aria-invalid="true"' : ''; ?>>
    <?php
}

/** A password field with the eye that shows what was typed. $complete is 'current-password' or 'new-password'. */
function jg_staff_password_field(string $name, string $label, string $complete, bool $wrong = false, bool $focus = false, string $hint = ''): void
{
    ?>
                <label class="ed-signin-label" for="<?php echo $name; ?>"><?php echo jg_staff_e($label); ?></label>
                <span class="ed-signin-code<?php echo $wrong ? ' is-invalid' : ''; ?>">
                    <input id="<?php echo $name; ?>" name="<?php echo $name; ?>" type="password" maxlength="72" autocomplete="<?php echo $complete; ?>" autocapitalize="none" spellcheck="false" required<?php echo $focus ? ' autofocus' : ''; ?><?php echo $wrong ? ' aria-invalid="true"' : ''; ?><?php echo $hint !== '' ? ' aria-describedby="' . $name . '-hint"' : ''; ?>>
                    <button type="button" class="ed-signin-eye" data-ac-eye="<?php echo $name; ?>" aria-label="Show what I typed" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg></button>
                </span>
    <?php
    if ($hint !== '') echo '<p class="ac-hint" id="' . $name . '-hint">' . jg_staff_e($hint) . '</p>';
}

/** The accounts cannot be read right now. Nobody is signed out by that. */
function jg_staff_card_closed(Throwable $error): never
{
    error_log('Accounts: ' . $error->getMessage());
    http_response_code(503);
    jg_staff_card_start('One moment', 'One<br>moment', 'The accounts cannot be reached right now.');
    echo '<div class="ed-signin-form"><h2>Try again in a minute</h2><p class="ac-text">Nobody is signed out by this. Whoever is signed in already just goes on working.</p><a class="ed-btn is-primary ac-wide" href="' . jg_staff_e((string) ($_SERVER['REQUEST_URI'] ?? './')) . '">Try again</a></div>';
    jg_staff_card_end();
    exit;
}
