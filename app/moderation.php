<?php
declare(strict_types=1);

function moderation_rpc(string $function, array $arguments): array
{
    $result = supabase_request(
        'rpc/' . $function,
        method: 'POST',
        body: $arguments,
        serverOnly: true,
        responseStatus: $status
    );
    if ($result !== null) {
        return $result;
    }

    match ($status) {
        403 => api_error('Your account is not allowed to take this action.', 403),
        404 => api_error('The report or its target could not be found.', 404),
        409 => api_error($function === 'submit_moderation_report'
            ? 'You already have an open report for this listing or account.'
            : 'This record has changed or has already been handled. Refresh and try again.', 409),
        429 => api_error('You have reached the report limit. Please try again later.', 429),
        422 => api_error('This action is not valid for the selected target.', 422),
        default => api_error('Moderation is temporarily unavailable. Please try again.', 502),
    };
}

function moderation_token_matches(string $sessionKey): bool
{
    $expected = $_SESSION[$sessionKey] ?? null;
    $submitted = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    return is_string($expected) && is_string($submitted) && hash_equals($expected, $submitted);
}

function moderation_get(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        api_error('GET request required.', 405);
    }
}

function require_reporter(): array
{
    $reporter = current_user();
    if ($reporter === null) {
        api_error('Sign in to submit a report.', 401);
    }
    if ($reporter['role'] === 'admin') {
        api_error('Administrators review reports and cannot submit them.', 403);
    }

    return $reporter;
}

function report_token_action(): never
{
    moderation_get();
    session_start(['use_strict_mode' => true]);
    header('Cache-Control: private, no-store');
    require_reporter();

    $_SESSION['report_csrf'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['report_csrf'];
    session_write_close();
    json_response(['ok' => true, 'token' => $token]);
}

function submit_moderation_report_action(): never
{
    require_post();
    $reporter = require_reporter();
    if (!moderation_token_matches('report_csrf')) {
        api_error('Your reporting session has expired. Please try again.', 403);
    }

    $body = post_body();
    $listingId = listing_integer($body['listing_id'] ?? null);
    $conversationId = chat_uuid($body['conversation_id'] ?? null);
    $kind = $body['kind'] ?? null;
    $reason = is_string($body['reason'] ?? null) ? trim($body['reason']) : '';
    if (($listingId === null) === ($conversationId === null)
        || !in_array($kind, ['listing_report', 'user_report'], true)
        || ($conversationId !== null && $kind !== 'user_report')
        || preg_match('/^.{1,1000}$/usD', $reason) !== 1) {
        api_error('Choose what to report and enter a reason of up to 1,000 characters.', 422);
    }

    $report = moderation_rpc('submit_moderation_report', [
        'p_reporter' => (int) $reporter['id'],
        'p_listing_id' => $listingId,
        'p_kind' => $kind,
        'p_reason' => $reason,
        'p_conversation' => $conversationId,
    ]);
    json_response(['ok' => true, 'data' => $report], 201);
}

function admin_moderation_data_action(): never
{
    moderation_get();
    $admin = require_admin_api();
    $data = moderation_rpc('admin_moderation_data', ['p_admin' => (int) $admin['id']]);
    $profiles = profile_cards(array_column($data['users'], 'id'), activeOnly: false);
    foreach ($data['users'] as &$user) {
        $user['photo_url'] = $profiles[(int) $user['id']]['photo_url'] ?? null;
    }
    unset($user);
    json_response(['ok' => true, 'data' => $data]);
}

function admin_moderation_page_action(): never
{
    moderation_get();
    $admin = require_admin_api();
    $tab = $_GET['tab'] ?? '';
    $page = listing_integer($_GET['page'] ?? 1);
    $status = $_GET['status'] ?? 'All';
    $search = $_GET['search'] ?? '';
    $userId = listing_integer($_GET['user_id'] ?? null);
    $statuses = match ($tab) {
        'reports' => ['All', 'Open', 'Dismissed', 'Resolved'],
        'users' => ['All', 'Active', 'Suspended', 'Banned'],
        'listings' => ['All', 'Available', 'Reserved', 'Hidden', 'Sold'],
        default => [],
    };
    if ($page === null || !in_array($status, $statuses, true)
        || !is_string($search) || preg_match('/\A[^\x00]{0,1000}\z/u', $search) !== 1
        || (isset($_GET['user_id']) && ($userId === null || $tab !== 'listings'))) {
        api_error('Invalid moderation page.', 422);
    }

    $data = moderation_rpc('admin_moderation_page', [
        'p_admin' => (int) $admin['id'],
        'p_tab' => $tab,
        'p_page' => $page,
        'p_status' => $status,
        'p_search' => trim($search),
        'p_user_id' => $userId,
        'p_include_summary' => ($_GET['summary'] ?? '') === '1',
    ]);
    if ($tab === 'users') {
        $data['items'] = array_map('profile_photo_for_response', $data['items']);
    } elseif ($tab === 'reports') {
        foreach ($data['items'] as &$report) {
            if ($report['targetUser'] !== null) {
                $report['targetUser'] = profile_photo_for_response($report['targetUser']);
            }
        }
        unset($report);
    }
    json_response(['ok' => true, 'data' => $data]);
}

function admin_listing_action(): never
{
    moderation_get();
    require_admin_api();
    $listing = catalog_product(require_listing_id($_GET), includeModerated: true);
    if ($listing === null) {
        api_error('Could not load the listing for review.', 502);
    }
    if ($listing === []) {
        api_error('Listing not found.', 404);
    }
    json_response(['ok' => true, 'data' => $listing]);
}

function admin_contact_inquiries_action(): never
{
    moderation_get();
    require_admin_api();

    $beforeId = listing_integer($_GET['before_id'] ?? null);
    if (isset($_GET['before_id']) && $beforeId === null) {
        api_error('Invalid inquiry page.', 422);
    }

    $pageSize = 20;
    $query = [
        'select' => 'id,name,email,category,issue,message,created_at',
        'order' => 'id.desc',
        'limit' => $pageSize + 1,
    ];
    if ($beforeId !== null) {
        $query['id'] = 'lt.' . $beforeId;
    }

    $rows = supabase_request('inquiries', $query, serverOnly: true);
    if ($rows === null) {
        api_error('Could not load contact inquiries. Please try again.', 502);
    }

    $items = array_slice($rows, 0, $pageSize);
    json_response([
        'ok' => true,
        'data' => $items,
        'next_before_id' => count($rows) > $pageSize ? (int) end($items)['id'] : null,
    ]);
}

function apply_moderation_action(): never
{
    require_post();
    $admin = require_admin_api();
    if (!moderation_token_matches('admin_csrf')) {
        api_error('Your admin session expired. Reload the page and try again.', 403);
    }

    $body = post_body();
    $reportId = listing_integer($body['report_id'] ?? null);
    $targetId = listing_integer($body['target_id'] ?? null);
    $action = $body['decision'] ?? null;
    $note = $body['note'] ?? '';
    if (($reportId === null) === ($targetId === null) || !is_string($action) || !is_string($note)
        || preg_match('/^.{0,1000}$/usD', $note) !== 1) {
        api_error('Choose a report or target and enter a note of up to 1,000 characters.', 422);
    }

    $result = moderation_rpc('apply_moderation_action', [
        'p_admin' => (int) $admin['id'],
        'p_action' => $action,
        'p_target' => $targetId,
        'p_report' => $reportId,
        'p_note' => trim($note),
    ]);
    json_response(['ok' => true, 'data' => $result]);
}

function admin_maintenance_overview_action(): never
{
    moderation_get();
    $admin = require_admin_api();
    $result = moderation_rpc('admin_run_maintenance', [
        'p_admin' => (int) $admin['id'],
        'p_action' => 'overview',
    ]);
    json_response(['ok' => true, 'data' => $result]);
}

function admin_purge_expired_registrations_action(): never
{
    require_post();
    $admin = require_admin_api();
    if (!moderation_token_matches('admin_csrf')) {
        api_error('Your admin session expired. Reload the page and try again.', 403);
    }

    $result = moderation_rpc('admin_run_maintenance', [
        'p_admin' => (int) $admin['id'],
        'p_action' => 'purge_expired_registrations',
    ]);
    json_response(['ok' => true, 'data' => $result]);
}
