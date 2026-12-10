<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/profile.php';

const CONTACT_EMAIL_MAX_LENGTH = 100;

final class AccountLookupUnavailable extends RuntimeException
{
}

function input_text(array $input, string $name, string $default = ''): string
{
    $value = $input[$name] ?? $default;

    return is_scalar($value) ? trim((string) $value) : $default;
}

function inquiry_from_input(array $input, bool $fallback = false): array
{
    return [
        'name' => input_text($input, 'name'),
        'email' => input_text($input, 'email'),
        'category' => input_text($input, 'category', $fallback ? 'General Inquiry' : ''),
        'issue' => input_text($input, 'issue') ?: ($fallback ? 'General' : ''),
        'message' => input_text($input, 'message', $fallback ? input_text($input, 'inquiry') : ''),
    ];
}

function contact_email_is_valid(string $email): bool
{
    return strlen($email) <= CONTACT_EMAIL_MAX_LENGTH
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function current_user(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $sessionId = $_COOKIE[session_name()] ?? '';
        if (!is_string($sessionId) || !preg_match('/^[A-Za-z0-9,-]{1,256}$/D', $sessionId)) {
            return null;
        }

        // A navbar request can finish while another page is opening a signup session.
        session_id($sessionId);
        if (!session_start(['read_and_close' => true, 'use_cookies' => false, 'use_strict_mode' => true])) {
            return null;
        }
    }

    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return null;
    }

    $accounts = supabase_request('users', [
        'id' => 'eq.' . (int) ($user['id'] ?? 0),
        'select' => 'name,profile_photo_path,account_status,session_version,roles(name)',
        'limit' => 1,
    ]);
    if ($accounts === null) {
        throw new AccountLookupUnavailable('Could not verify the current account.');
    }
    $account = $accounts[0] ?? null;
    if (!account_session_is_valid($account, (int) ($user['session_version'] ?? 0))) {
        return null;
    }

    $user['name'] = $account['name'];
    $user['photo_url'] = profile_photo_url((int) $user['id'], $account['profile_photo_path'] ?? null);
    $user['role'] = $account['roles']['name'] ?? 'user';
    $user['account_status'] = $account['account_status'];
    unset($user['session_version']);

    return $user;
}

function account_session_is_valid(?array $account, int $sessionVersion): bool
{
    return (int) ($account['session_version'] ?? -1) === $sessionVersion
        && in_array($account['account_status'] ?? null, ['Active', 'Suspended'], true);
}

function authenticated_page_token(string $sessionKey): string
{
    $started = session_status() === PHP_SESSION_ACTIVE || session_start(['use_strict_mode' => true]);
    header('Cache-Control: private, no-store');
    try {
        $user = $started ? current_user() : null;
    } catch (AccountLookupUnavailable | SupabaseNotConfigured) {
        session_write_close();
        http_response_code(503);
        render_result('Service Unavailable', 'error', 'Could not verify your account. Please try again.', 'Back to Home', 'index.php');
    }
    if ($user === null) {
        if ($started) {
            session_write_close();
        }
        header('Location: login.php', true, 302);
        exit;
    }

    $_SESSION[$sessionKey] ??= bin2hex(random_bytes(32));
    $token = $_SESSION[$sessionKey];
    session_write_close();

    return $token;
}

function listing_management_token(): string
{
    return authenticated_page_token('listing_csrf');
}

function is_admin(?array $user): bool
{
    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0 || ($user['role'] ?? null) !== 'admin') {
        return false;
    }

    return ($user['account_status'] ?? null) === 'Active';
}

function require_admin_page(): void
{
    header('Cache-Control: private, no-store');
    $user = current_user();
    if ($user === null) {
        header('Location: login.php', true, 302);
        exit;
    }
    if (!is_admin($user)) {
        http_response_code(403);
        render_result('Access Denied', 'error', 'Administrator access is required.', 'Back to Home', 'index.php');
    }
}

function require_admin_api(): array
{
    header('Cache-Control: private, no-store');
    $user = current_user();
    if ($user === null) {
        api_error('You must be logged in.', 401);
    }
    if (!is_admin($user)) {
        api_error('Administrator access is required.', 403);
    }
    return $user;
}
