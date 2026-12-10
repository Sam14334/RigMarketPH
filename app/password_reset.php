<?php
declare(strict_types=1);

const PASSWORD_RESET_PAGE = 'password-reset.php';
const PASSWORD_RESET_CODE_PAGE = 'password-reset.php?verify=1';

function require_password_reset_form(): void
{
    header('Cache-Control: private, no-store');
    $started = session_start(['use_strict_mode' => true]);
    $token = $_SESSION['password_reset_csrf'] ?? null;
    if (!$started || !is_string($token) || !hash_equals($token, input_text($_POST, 'password_reset_csrf'))) {
        http_response_code(403);
        render_result('Reset Form Expired', 'error', 'Open the reset page and try again.', 'Back to Password Reset', PASSWORD_RESET_PAGE);
    }
}

function password_reset_error(string $message, string $page): never
{
    $_SESSION['password_reset_error'] = $message;
    redirect($page);
}

function request_password_reset(): never
{
    require_password_reset_form();
    $email = input_text($_POST, 'email');
    if (strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        password_reset_error('Enter a valid email address.', PASSWORD_RESET_PAGE);
    }
    if (!registration_mail_configured()) {
        http_response_code(503);
        render_result('Password Reset Unavailable', 'error', 'Password reset is temporarily unavailable. Try again later.', 'Back to Sign In', 'login.php');
    }

    $challengeId = bin2hex(random_bytes(16));
    $code = sprintf('%06d', random_int(0, 999999));
    $codeKey = bin2hex(random_bytes(32));
    $result = supabase_request('rpc/issue_password_reset', method: 'POST', body: [
        'p_challenge_id' => $challengeId,
        'p_email' => $email,
        'p_ip_key' => registration_ip_key(),
        'p_code_digest' => hash_hmac('sha256', $code, $codeKey),
    ]);
    if ($result === null) {
        http_response_code(503);
        render_result('Password Reset Unavailable', 'error', 'Password reset is temporarily unavailable. Try again later.', 'Back to Sign In', 'login.php');
    }

    $emailKey = strtolower($email);
    $pending = $_SESSION['pending_password_reset'] ?? null;
    if (($result['status'] ?? null) !== 'rate_limited' || ($pending['email_key'] ?? null) !== $emailKey) {
        $_SESSION['pending_password_reset'] = [
            'challenge_id' => $challengeId,
            'code_key' => $codeKey,
            'email_key' => $emailKey,
        ];
    }
    unset($_SESSION['password_reset_error']);
    session_write_close();

    // Release the browser before mail delivery so the provider does not affect the response.
    ignore_user_abort(true);
    header('Location: ' . PASSWORD_RESET_CODE_PAGE, true, 303);
    header('Content-Length: 0');
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        flush();
    }

    if (isset($result['email'])) {
        send_account_email(
            $result['email'],
            'Your RigMarket PH password reset code',
            "Your password reset code is {$code}. It expires in 10 minutes.\n\nEnter it in the browser where you requested it. If you didn’t request a reset, you can ignore this email.",
            'password-reset/' . $challengeId
        );
    }
    exit;
}

function reset_password(): never
{
    require_password_reset_form();
    $pending = $_SESSION['pending_password_reset'] ?? null;
    if ($pending === null) {
        password_reset_error('Request a new reset code to continue.', PASSWORD_RESET_PAGE);
    }

    $code = input_text($_POST, 'code');
    $password = $_POST['password'] ?? null;
    $confirmation = $_POST['confirm_password'] ?? null;
    if (!preg_match('/^[0-9]{6}$/D', $code)) {
        password_reset_error('Enter the six-digit code from your email.', PASSWORD_RESET_CODE_PAGE);
    }
    if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
        || preg_match('/\A.{8,}\z/us', $password) !== 1) {
        password_reset_error('Use at least 8 characters and no more than 72 bytes.', PASSWORD_RESET_CODE_PAGE);
    }
    if ($password !== $confirmation) {
        password_reset_error('Passwords do not match.', PASSWORD_RESET_CODE_PAGE);
    }

    $result = supabase_request('rpc/complete_password_reset', method: 'POST', body: [
        'p_challenge_id' => $pending['challenge_id'],
        'p_ip_key' => registration_ip_key(),
        'p_code_digest' => hash_hmac('sha256', $code, $pending['code_key']),
        'p_password_hash' => password_hash($password, PASSWORD_BCRYPT),
    ]);
    if (($result['status'] ?? null) !== 'reset') {
        password_reset_error('The password could not be reset. Check your code or request a new one.', PASSWORD_RESET_CODE_PAGE);
    }

    unset($_SESSION['pending_password_reset'], $_SESSION['password_reset_csrf'], $_SESSION['password_reset_error']);
    session_write_close();
    render_result('Password Updated', 'success', 'You can now sign in with your new password.', 'Sign In', 'login.php');
}
