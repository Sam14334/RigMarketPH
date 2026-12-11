<?php
require_once dirname(__DIR__) . '/app/layout.php';

session_start(['use_strict_mode' => true]);
header('Cache-Control: private, no-store');
$_SESSION['login_csrf'] ??= bin2hex(random_bytes(32));
$loginToken = $_SESSION['login_csrf'];
$_SESSION['registration_csrf'] ??= bin2hex(random_bytes(32));
$registrationToken = $_SESSION['registration_csrf'];
$verifyPage = ($_GET['verify'] ?? '') === '1';
$showRegister = ($_GET['register'] ?? '') === '1';
$pending = $_SESSION['pending_registration'] ?? null;
$registrationError = null;
$signupError = null;
if ($verifyPage) {
    $registrationError = $_SESSION['registration_error'] ?? null;
    unset($_SESSION['registration_error']);
}
if ($showRegister) {
    $signupError = $_SESSION['signup_form_error'] ?? null;
    unset($_SESSION['signup_form_error']);
}
session_write_close();

$pageTitle = $verifyPage ? 'Verify Email' : 'Login';
$activeTab = 'text-brand border-b-2 border-brand bg-slate-800';
$inactiveTab = 'text-slate-400 hover:text-brand bg-slate-900';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="login" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-12 flex-grow flex items-center justify-center">
        <div class="bg-slate-800 rounded-lg shadow-md border border-slate-700 w-full max-w-md overflow-hidden">
            <?php if ($verifyPage): ?>
                <div class="p-8 space-y-5">
                    <h1 class="text-2xl font-bold text-white">Verify your email</h1>
                    <?php if ($pending !== null): ?>
                        <p class="text-slate-300">Enter the six-digit code sent to <?= escape($pending['email']) ?>.</p>
                        <?php if ($registrationError !== null): ?>
                            <p role="alert" class="text-red-300"><?= escape($registrationError) ?></p>
                        <?php endif; ?>
                        <form action="process.php" method="post" class="space-y-4">
                            <input type="hidden" name="action" value="verify_registration">
                            <input type="hidden" name="registration_csrf" value="<?= escape($registrationToken) ?>">
                            <label for="registration-code" class="block text-sm font-bold text-slate-300">Verification code</label>
                            <input id="registration-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" pattern="[0-9]{6}" required class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 focus:outline-none focus:border-brand">
                            <button type="submit" class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition">Verify Email</button>
                        </form>
                    <?php else: ?>
                        <p class="text-slate-300">Start registration to request a verification code.</p>
                    <?php endif; ?>
                    <a href="login.php?register=1" class="text-sm text-brand hover:underline">Back to Registration</a>
                </div>
            <?php else: ?>
                <!-- auth tabs -->
                <div class="flex border-b border-slate-700">
                    <button id="tab-login" class="w-1/2 py-4 font-bold focus:outline-none transition <?= $showRegister ? $inactiveTab : $activeTab ?>">Login</button>
                    <button id="tab-register" class="w-1/2 py-4 font-bold focus:outline-none transition <?= $showRegister ? $activeTab : $inactiveTab ?>">Register</button>
                </div>

                <div class="p-8">
                    <!-- login form -->
                    <form id="login-form" action="process.php" method="post" class="space-y-5 <?= $showRegister ? 'hidden' : 'block' ?>">
                        <input type="hidden" name="action" value="login">
                        <input type="hidden" name="login_csrf" value="<?= escape($loginToken) ?>">
                        <div class="text-center mb-6">
                            <h2 class="text-2xl font-bold text-white">Welcome Back</h2>
                            <p class="text-sm text-slate-400">Sign in to buy and sell parts.</p>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Email Address</label>
                            <input id="login-email" type="email" name="email" required placeholder="you@example.com" autocomplete="email" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 focus:outline-none focus:border-brand placeholder-slate-400">
                        </div>
                        <div>
                            <label for="login-password" class="block text-sm font-bold text-slate-300 mb-1">Password</label>
                            <div class="relative">
                                <input id="login-password" type="password" name="password" required autocomplete="current-password" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 pr-10 focus:outline-none focus:border-brand placeholder-slate-400">
                                <button type="button" data-toggle-password="#login-password" aria-label="Show password" aria-pressed="false" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                                    <i class="fas fa-eye text-sm"></i>
                                </button>
                            </div>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <label class="flex items-center text-slate-400"><input type="checkbox" name="remember_me" value="1" class="mr-2 rounded text-brand border-slate-600 bg-slate-700"> Remember me</label>
                            <a href="password-reset.php" class="text-brand hover:underline">Forgot password?</a>
                        </div>
                        <button type="submit" class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition shadow-md">
                            Sign In
                        </button>
                    </form>

                    <!-- register form -->
                    <form id="register-form" action="process.php" method="post" class="space-y-4 <?= $showRegister ? 'block' : 'hidden' ?>">
                        <input type="hidden" name="action" value="register">
                        <input type="hidden" name="registration_csrf" value="<?= escape($registrationToken) ?>">
                        <div class="text-center mb-4">
                            <h2 class="text-2xl font-bold text-white">Create an Account</h2>
                            <p class="text-sm text-slate-400">Join the PC community today.</p>
                        </div>
                        <?php if ($signupError !== null): ?>
                            <p role="alert" class="text-red-300"><?= escape($signupError) ?></p>
                        <?php endif; ?>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Full Name</label>
                            <input id="reg-name" type="text" name="name" maxlength="100" required placeholder="Juan Dela Cruz" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 focus:outline-none focus:border-brand placeholder-slate-400">
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Email Address</label>
                            <input id="reg-email" type="email" name="email" maxlength="100" required placeholder="you@example.com" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 focus:outline-none focus:border-brand placeholder-slate-400">
                        </div>
                        <div>
                            <label for="reg-password" class="block text-sm font-bold text-slate-300 mb-1">Password</label>
                            <div class="relative">
                                <input id="reg-password" type="password" name="password" required autocomplete="new-password" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 pr-10 focus:outline-none focus:border-brand placeholder-slate-400">
                                <button type="button" data-toggle-password="#reg-password" aria-label="Show password" aria-pressed="false" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                                    <i class="fas fa-eye text-sm"></i>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label for="reg-confirm-password" class="block text-sm font-bold text-slate-300 mb-1">Confirm Password</label>
                            <div class="relative">
                                <input id="reg-confirm-password" type="password" name="confirm_password" required autocomplete="new-password" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;" class="w-full border border-slate-600 bg-slate-700 text-white rounded p-2 pr-10 focus:outline-none focus:border-brand placeholder-slate-400">
                                <button type="button" data-toggle-password="#reg-confirm-password" aria-label="Show password" aria-pressed="false" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                                    <i class="fas fa-eye text-sm"></i>
                                </button>
                            </div>
                            <p id="reg-password-feedback" class="hidden text-xs mt-1" aria-live="polite"></p>
                        </div>
                        <button type="submit" class="w-full bg-brand text-white font-bold py-3 mt-2 rounded hover:bg-brandDark transition shadow-md">
                            Sign Up
                        </button>
                        <?php if ($pending !== null): ?>
                            <a href="login.php?verify=1" class="block text-sm text-brand hover:underline">Enter verification code</a>
                        <?php endif; ?>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- footer -->
    <?php site_footer(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
