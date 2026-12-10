<?php
require_once dirname(__DIR__) . '/app/layout.php';

session_start(['use_strict_mode' => true]);
header('Cache-Control: private, no-store');
$_SESSION['password_reset_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['password_reset_csrf'];
$hasPendingCode = isset($_SESSION['pending_password_reset']);
$showCodeForm = ($_GET['verify'] ?? '') === '1' && $hasPendingCode;
$error = $_SESSION['password_reset_error'] ?? null;
unset($_SESSION['password_reset_error']);
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Reset Password'); ?>
</head>
<body class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation(); ?>

    <main class="container mx-auto px-4 py-12 flex-grow flex items-center justify-center">
        <div class="bg-slate-800 rounded-lg shadow-md border border-slate-700 w-full max-w-md p-8 space-y-5">
            <h1 class="text-2xl font-bold text-white">Reset your password</h1>
            <?php if ($error !== null): ?>
                <p role="alert" class="text-red-300"><?= escape($error) ?></p>
            <?php endif; ?>
            <?php if ($showCodeForm): ?>
                <p class="text-slate-300">If the email matches an account, we’ll send a six-digit code. Enter it here within 10 minutes.</p>
                <form action="process.php" method="post" class="space-y-4">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="password_reset_csrf" value="<?= escape($token) ?>">

                    <div>
                        <label for="reset-code" class="block text-sm font-bold text-slate-300 mb-1">Reset code</label>
                        <input id="reset-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="w-full border border-slate-600 bg-slate-700 rounded p-2 focus:outline-none focus:border-brand">
                    </div>
                    <div>
                        <label for="reset-password" class="block text-sm font-bold text-slate-300 mb-1">New password</label>
                        <input id="reset-password" type="password" name="password" autocomplete="new-password" minlength="8" required aria-describedby="reset-password-help" class="w-full border border-slate-600 bg-slate-700 rounded p-2 focus:outline-none focus:border-brand">
                        <p id="reset-password-help" class="text-sm text-slate-400 mt-1">Use at least 8 characters.</p>
                    </div>
                    <div>
                        <label for="reset-confirm-password" class="block text-sm font-bold text-slate-300 mb-1">Confirm new password</label>
                        <input id="reset-confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required class="w-full border border-slate-600 bg-slate-700 rounded p-2 focus:outline-none focus:border-brand">
                    </div>
                    <button type="submit" class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition">Reset Password</button>
                </form>
                <a href="password-reset.php" class="block text-sm text-brand hover:underline">Request another code</a>
            <?php else: ?>
                <p class="text-slate-300">Enter the email address you use to sign in.</p>
                <form action="process.php" method="post" class="space-y-4">
                    <input type="hidden" name="action" value="request_password_reset">
                    <input type="hidden" name="password_reset_csrf" value="<?= escape($token) ?>">
                    <div>
                        <label for="reset-email" class="block text-sm font-bold text-slate-300 mb-1">Email address</label>
                        <input id="reset-email" type="email" name="email" autocomplete="email" maxlength="150" required class="w-full border border-slate-600 bg-slate-700 rounded p-2 focus:outline-none focus:border-brand">
                    </div>
                    <button type="submit" class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition">Send Reset Code</button>
                </form>
                <?php if ($hasPendingCode): ?>
                    <a href="password-reset.php?verify=1" class="block text-sm text-brand hover:underline">Enter a reset code</a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="login.php" class="block text-sm text-brand hover:underline">Back to Sign In</a>
        </div>
    </main>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
