<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/password_reset.php';

const REMEMBER_ME_LIFETIME = 2592000; // 30 days

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php', 302);
}

$action = input_text($_POST, 'action', 'contact');

try {
    match ($action) {
        'login' => submit_login(),
        'register' => submit_register(),
        'verify_registration' => submit_verify_registration(),
        'request_password_reset' => request_password_reset(),
        'reset_password' => reset_password(),
        'contact' => submit_contact(),
        'logout' => submit_logout(),
        default => redirect('index.php'),
    };
} catch (SupabaseNotConfigured $error) {
    error_log('RigMarket PH: ' . $error->getMessage());
    http_response_code(503);
    $returnUrl = match ($action) {
        'contact' => 'contact.php',
        'request_password_reset', 'reset_password' => 'password-reset.php',
        default => 'login.php',
    };
    render_result('Service Unavailable', 'error', 'The database connection is not configured.', 'Go Back', $returnUrl);
}

function redirect(string $url, int $status = 303): never
{
    header('Location: ' . $url, true, $status);
    exit;
}

function submit_login(): never
{
    header('Cache-Control: private, no-store');
    $sessionId = $_COOKIE[session_name()] ?? null;
    $submittedToken = $_POST['login_csrf'] ?? null;
    if (!is_string($sessionId) || !preg_match('/^[A-Za-z0-9,-]{1,256}$/D', $sessionId)
        || !is_string($submittedToken) || !preg_match('/^[a-f0-9]{64}$/D', $submittedToken)) {
        reject_login_form();
    }

    $started = session_start(['use_strict_mode' => true]);
    $expectedToken = $_SESSION['login_csrf'] ?? null;
    if (!$started || !is_string($expectedToken) || !hash_equals($expectedToken, $submittedToken)) {
        reject_login_form();
    }

    $email = input_text($_POST, 'email');
    $password = $_POST['password'] ?? '';

    if ($email === '' || !is_string($password) || $password === '') {
        render_result('Login Failed', 'error', 'Please enter your email and password.', 'Try Again', 'login.php');
    }

    $user = authenticate($email, $password);
    if ($user === null) {
        render_result('Login Failed', 'error', 'Invalid email or password.', 'Try Again', 'login.php');
    }

    $remember = ($_POST['remember_me'] ?? '') === '1';
    start_user_session($user, $remember);
    redirect('index.php?login=success');
}

function reject_login_form(): never
{
    http_response_code(403);
    render_result('Login Form Expired', 'error', 'Please open the login page and try again.', 'Try Again', 'login.php');
}

function submit_register(): never
{
    start_registration_request();
    $name = input_text($_POST, 'name');
    $email = strtolower(input_text($_POST, 'email'));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $registrationPage = 'login.php?register=1';

    if ($name === '' || $email === '' || !is_string($password) || $password === '' || !is_string($confirmPassword) || $confirmPassword === '') {
        render_result('Registration Failed', 'error', 'All fields are required.', 'Back to Register', $registrationPage);
    }
    if (!hash_equals($password, $confirmPassword)) {
        $_SESSION['signup_form_error'] = 'Passwords do not match.';
        redirect($registrationPage);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        render_result('Registration Failed', 'error', 'Please provide a valid email address of at most 100 characters.', 'Back to Register', $registrationPage);
    }
    if (preg_match('/^.{1,100}$/usD', $name) !== 1) {
        render_result('Registration Failed', 'error', 'Please enter a name of at most 100 characters.', 'Back to Register', $registrationPage);
    }
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        render_result('Registration Failed', 'error', 'Please use a password of at most 72 bytes with no null characters.', 'Back to Register', $registrationPage);
    }

    if (!registration_mail_configured()) {
        http_response_code(503);
        render_result('Registration Unavailable', 'error', 'Email verification is temporarily unavailable.', 'Back to Register', $registrationPage);
    }

    $challengeId = bin2hex(random_bytes(16));
    $code = sprintf('%06d', random_int(0, 999999));
    $codeKey = bin2hex(random_bytes(32));
    $codeDigest = hash_hmac('sha256', $code, $codeKey);
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    supabase_request('rpc/issue_registration_code', method: 'POST', body: [
        'p_challenge_id' => $challengeId,
        'p_email' => $email,
        'p_ip_key' => registration_ip_key(),
        'p_code_digest' => $codeDigest,
        'p_name' => $name,
        'p_password_hash' => $passwordHash,
    ]);

    // Check that the database accepted this challenge before sending anything.
    $pending = supabase_request('pending_registrations', [
        'challenge_id' => 'eq.' . $challengeId,
        'select' => 'challenge_id',
        'limit' => 1,
    ]);
    if (empty($pending[0])) {
        render_result('Code Unavailable', 'warning', 'A code could not be issued. If you already have an account, sign in. Otherwise, wait and try again.', 'Back to Register', $registrationPage);
    }

    $_SESSION['pending_registration'] = [
        'challenge_id' => $challengeId,
        'email' => $email,
        'code_key' => $codeKey,
        'code_digest' => $codeDigest,
        'password_fingerprint' => hash('sha256', $passwordHash),
    ];
    unset($_SESSION['registration_error']);

    $sent = send_account_email($email, 'Your RigMarket PH verification code',
        "Your verification code is {$code}.\n\nEnter it on the signup page where you requested it.",
        'registration-code/' . $challengeId);
    if (!$sent) {
        $_SESSION['registration_error'] = 'We could not confirm email delivery. If the code arrives, enter it here. Otherwise, start registration again in a few minutes.';
    }
    redirect('login.php?verify=1');
}

function submit_verify_registration(): never
{
    start_registration_request(true);
    $pending = $_SESSION['pending_registration'] ?? null;
    if ($pending === null) {
        redirect('login.php?register=1');
    }

    $code = input_text($_POST, 'code');
    if (!preg_match('/^[0-9]{6}$/D', $code)) {
        registration_error('Enter the six-digit code from your email.');
    }

    $digest = hash_hmac('sha256', $code, $pending['code_key']);
    supabase_request('rpc/verify_registration_code', method: 'POST', body: [
        'p_challenge_id' => $pending['challenge_id'],
        'p_code_digest' => $digest,
        'p_ip_key' => registration_ip_key(),
    ]);

    $failure = 'The code could not be verified. Check the code or start registration again.';
    if (!hash_equals($pending['code_digest'], $digest)) {
        registration_error($failure);
    }

    // A matching saved password proves that this challenge created the account.
    $account = account_by_email($pending['email'], 'id,name,password')[0] ?? null;
    if (empty($account['id']) || !hash_equals($pending['password_fingerprint'], hash('sha256', $account['password']))) {
        registration_error($failure);
    }

    unset($_SESSION['pending_registration'], $_SESSION['registration_error']);
    session_write_close();

    $name = $account['name'];
    $sent = send_account_email($pending['email'], 'Welcome to RigMarket PH!',
        "Hi {$name},\n\nYour RigMarket PH account is ready. You can now sign in to buy and sell PC parts.\n\nRigMarket PH",
        'registration-welcome/' . $account['id']);
    $message = 'Your email is verified. You can now sign in.';
    if (!$sent) {
        $message .= ' We could not send your welcome email.';
    }
    render_result('Account Created!', 'success', $message, 'Sign In Now', 'login.php');
}

function start_registration_request(bool $verifying = false): void
{
    session_start();
    $token = $_SESSION['registration_csrf'] ?? null;
    if (!is_string($token) || !hash_equals($token, input_text($_POST, 'registration_csrf'))) {
        if ($verifying && isset($_SESSION['pending_registration'])) {
            registration_error('Your verification form expired. Please enter the code again.');
        }
        $_SESSION['signup_form_error'] = 'Your registration form expired. Please enter your details again.';
        redirect('login.php?register=1');
    }
}

function registration_ip_key(): string
{
    return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function registration_error(string $message): never
{
    $_SESSION['registration_error'] = $message;
    redirect('login.php?verify=1');
}

function submit_contact(): never
{
    $inquiry = inquiry_from_input($_POST, fallback: true);
    if ($inquiry['name'] === '' || $inquiry['email'] === '' || $inquiry['message'] === '') {
        render_result('Error', 'error', 'Please fill in all required fields.', 'Back to Contact Support', 'contact.php');
    }
    if (!contact_email_is_valid($inquiry['email'])) {
        http_response_code(422);
        render_result('Error', 'error', 'Please enter a valid email address of up to ' . CONTACT_EMAIL_MAX_LENGTH . ' characters.', 'Back to Contact Support', 'contact.php');
    }
    if (supabase_insert('inquiries', $inquiry) === null) {
        render_result('Error', 'error', 'Could not save your inquiry to the cloud database. Please try again.', 'Back to Contact Support', 'contact.php');
    }

    $name = $inquiry['name'];
    render_result('Inquiry Sent!', 'success', "Thank you, {$name}. Your inquiry has been saved.", 'Back to Home', 'index.php');
}

function submit_logout(): never
{
    end_user_session();
    redirect('index.php?logout=success');
}

function account_by_email(string $email, string $fields): ?array
{
    return supabase_request('users', [
        'email' => 'eq.' . $email,
        'select' => $fields,
        'limit' => 1,
    ]);
}

function registration_mail_configured(): bool
{
    if (env('RESEND_API_KEY') === null || !filter_var(env('RESEND_FROM_EMAIL'), FILTER_VALIDATE_EMAIL)) {
        error_log('RigMarket PH: Set RESEND_API_KEY and a valid RESEND_FROM_EMAIL.');
        return false;
    }
    return true;
}

function send_account_email(string $email, string $subject, string $text, string $idempotencyKey): bool
{
    $key = env('RESEND_API_KEY');
    $from = env('RESEND_FROM_EMAIL');
    if ($key === null || $from === null) {
        return false;
    }
    $request = curl_init('https://api.resend.com/emails');
    if ($request === false) {
        return false;
    }
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
            'Idempotency-Key: ' . $idempotencyKey,
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'from' => "RigMarket PH <{$from}>",
            'to' => [$email],
            'subject' => $subject,
            'text' => $text,
        ], JSON_INVALID_UTF8_SUBSTITUTE),
    ]);

    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($response === false || $status < 200 || $status >= 300) {
        error_log("RigMarket PH: Resend account email failed (HTTP {$status}).");
        return false;
    }

    return true;
}

function authenticate(string $email, string $password): ?array
{
    $fields = 'id,name,email,password,account_status,session_version,roles(name)';
    $user = account_by_email($email, $fields)[0] ?? null;
    if ($user === null && $email !== strtolower($email)) {
        $user = account_by_email(strtolower($email), $fields)[0] ?? null;
    }
    if ($user === null) {
        return null;
    }

    $stored = (string) $user['password'];
    $legacyPassword = password_get_info($stored)['algo'] === null && hash_equals($stored, $password);
    if (!$legacyPassword && !password_verify($password, $stored)) {
        return null;
    }

    if (!account_session_is_valid($user, (int) $user['session_version'])) {
        http_response_code(403);
        render_result('Account Restricted', 'error', 'Your account is restricted and cannot sign in.', 'Try Again', 'login.php');
    }

    if ($legacyPassword && strlen($password) <= 72 && !str_contains($password, "\0")) {
        // Upgrade accounts that still use the legacy password format.
        supabase_request(
            'users',
            ['id' => 'eq.' . (int) $user['id'], 'session_version' => 'eq.' . (int) $user['session_version']],
            'PATCH',
            ['password' => password_hash($password, PASSWORD_BCRYPT)]
        );
    }

    return [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['roles']['name'] ?? 'user',
        'session_version' => (int) $user['session_version'],
    ];
}

function start_user_session(array $user, bool $remember = false): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start(['use_strict_mode' => true]);
    }
    session_regenerate_id(true);
    if ($remember && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'expires' => time() + REMEMBER_ME_LIFETIME,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
    }
    unset($_SESSION['login_csrf'], $_SESSION['listing_csrf'], $_SESSION['chat_csrf'], $_SESSION['admin_csrf'], $_SESSION['report_csrf'], $_SESSION['offer_csrf'], $_SESSION['profile_csrf'], $_SESSION['profile_saved']);
    unset($_SESSION['saved_search_csrf']);
    $_SESSION['user'] = $user;
}

function end_user_session(): void
{
    session_start();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => 1,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
    }

    session_destroy();
}
