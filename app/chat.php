<?php
declare(strict_types=1);

function chat_error(string $code, string $message, int $status): never
{
    json_response(['ok' => false, 'code' => $code, 'message' => $message], $status);
}

function require_chat_user(string $method): array
{
    $user = current_user();

    // PHP's session cache limiter can set Cache-Control while opening the session.
    header('Cache-Control: private, no-store');
    header('Referrer-Policy: no-referrer');

    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        chat_error('method_not_allowed', $method . ' request required.', 405);
    }
    $userId = chat_integer($user['id'] ?? null);
    if ($userId === null) {
        chat_error('auth_required', 'You must be logged in to use messages.', 401);
    }
    if ($method === 'POST' && $user['account_status'] === 'Suspended') {
        chat_error('account_suspended', 'Your account is suspended and cannot send messages.', 403);
    }
    // Browser pages can bind requests to the account that opened the document.
    $viewerId = $_SERVER['HTTP_X_CHAT_VIEWER_ID'] ?? null;
    if ($viewerId !== null && chat_integer($viewerId) !== $userId) {
        chat_error('session_changed', 'Your messaging session changed. Reload the page to continue.', 401);
    }

    return $user;
}

function chat_integer(mixed $value): ?int
{
    if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
        return null;
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);

    return $number === false ? null : $number;
}

function chat_query_integer(string $name): int
{
    $number = chat_integer($_GET[$name] ?? null);
    if ($number === null) {
        chat_error('invalid_input', 'Invalid ' . $name . '.', 422);
    }

    return $number;
}

function chat_uuid(mixed $value): ?string
{
    if (!is_string($value) || preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $value) !== 1) {
        return null;
    }

    return $value;
}

function chat_body(mixed $body): ?string
{
    if (!is_string($body) || str_contains($body, "\0")) {
        return null;
    }

    // Match the Unicode White_Space characters trimmed by the PostgreSQL RPC.
    $space = '[\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]';
    $body = preg_replace('/\A' . $space . '++|(?<!' . $space . ')' . $space . '++\z/u', '', $body);

    return $body !== null && preg_match('/\A.{1,2000}\z/su', $body) === 1 ? $body : null;
}

function chat_rpc(string $name, array $arguments): never
{
    try {
        $result = supabase_request(
            'rpc/' . $name, method: 'POST', body: $arguments, serverOnly: true, responseStatus: $status
        );
    } catch (SupabaseNotConfigured) {
        chat_error('unavailable', 'Messaging is temporarily unavailable.', 503);
    }

    if ($status === 423) {
        chat_error('account_suspended', 'Your account is restricted and cannot send messages.', 403);
    }
    if ($status === 404) {
        chat_error('not_found', 'Listing or conversation not found.', 404);
    }
    if (($result['ok'] ?? null) === true && is_array($result['data'] ?? null)) {
        $data = $result['data'];
        if ($name === 'chat_listing_context') {
            $data = profile_photo_for_response($data);
        } elseif ($name === 'chat_inbox') {
            $data['items'] = array_map(profile_photo_for_response(...), $data['items']);
        } elseif ($name === 'chat_thread') {
            $data['conversation'] = profile_photo_for_response($data['conversation']);
        }
        json_response(['ok' => true, 'data' => $data]);
    }
    if (($result['ok'] ?? null) === false) {
        match ($result['code'] ?? null) {
            'invalid_input' => chat_error('invalid_input', 'Invalid messaging request.', 422),
            'not_found' => chat_error('not_found', 'Listing or conversation not found.', 404),
            'request_conflict' => chat_error('request_conflict', 'This message request was already used.', 409),
            default => null,
        };
    }

    chat_error('upstream_error', 'Messaging is temporarily unavailable.', 502);
}

function require_visible_chat_listing(int $productId): void
{
    $rows = supabase_request('products', [
        'id' => 'eq.' . $productId,
        'select' => 'id',
        'deletion_started_at' => 'is.null',
        'moderated_at' => 'is.null',
        'limit' => 1,
    ]);
    if ($rows === null) {
        chat_error('unavailable', 'Messaging is temporarily unavailable.', 503);
    }
    if ($rows === []) {
        chat_error('not_found', 'Listing not found.', 404);
    }
}

function chat_listing_context_action(): never
{
    $user = require_chat_user('GET');

    $productId = chat_query_integer('product_id');
    require_visible_chat_listing($productId);
    chat_rpc('chat_listing_context', [
        'p_actor_id' => (int) $user['id'],
        'p_product_id' => $productId,
    ]);
}

function chat_inbox_action(): never
{
    $user = require_chat_user('GET');

    chat_rpc('chat_inbox', [
        'p_actor_id' => (int) $user['id'],
        'p_before_id' => isset($_GET['before_id']) ? chat_query_integer('before_id') : null,
    ]);
}

function chat_thread_action(): never
{
    $user = require_chat_user('GET');
    $conversationId = chat_uuid($_GET['conversation_id'] ?? null);
    if ($conversationId === null || isset($_GET['before_id'], $_GET['after_id'])) {
        chat_error('invalid_input', 'Invalid conversation ID or pagination cursor.', 422);
    }

    chat_rpc('chat_thread', [
        'p_actor_id' => (int) $user['id'],
        'p_conversation_id' => $conversationId,
        'p_before_id' => isset($_GET['before_id']) ? chat_query_integer('before_id') : null,
        'p_after_id' => isset($_GET['after_id']) ? chat_query_integer('after_id') : null,
    ]);
}

function chat_send_action(): never
{
    $user = require_chat_user('POST');
    $token = $_SESSION['chat_csrf'] ?? null;
    $submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($token, $submittedToken)) {
        chat_error('csrf_failed', 'Your messaging session expired. Reload the page and try again.', 403);
    }

    $contentType = trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]);
    if (strcasecmp($contentType, 'application/json') !== 0) {
        chat_error('unsupported_media_type', 'Send messages as application/json.', 415);
    }

    $maxRequestBytes = 32 * 1024;
    $raw = file_get_contents('php://input', length: $maxRequestBytes + 1);
    if ($raw !== false && strlen($raw) > $maxRequestBytes) {
        chat_error('payload_too_large', 'Message request is too large.', 413);
    }
    $payload = $raw === false ? null : json_decode($raw);
    if (!$payload instanceof stdClass) {
        chat_error('invalid_input', 'Invalid JSON message.', 422);
    }

    $hasProduct = property_exists($payload, 'product_id');
    $hasConversation = property_exists($payload, 'conversation_id');
    if ($hasProduct === $hasConversation) {
        chat_error('invalid_input', 'Supply one listing or conversation ID.', 422);
    }

    $productId = null;
    $expectedSellerId = null;
    $conversationId = null;
    if ($hasProduct) {
        $product = $payload->product_id;
        $seller = $payload->expected_seller_id ?? null;
        $productId = is_int($product) ? chat_integer($product) : null;
        $expectedSellerId = is_int($seller) ? chat_integer($seller) : null;
        if ($productId === null || $expectedSellerId === null) {
            chat_error('invalid_input', 'Invalid listing or seller ID.', 422);
        }
        require_visible_chat_listing($productId);
    } else {
        $conversationId = chat_uuid($payload->conversation_id);
        if ($conversationId === null || property_exists($payload, 'expected_seller_id')) {
            chat_error('invalid_input', 'Invalid conversation target.', 422);
        }
    }

    $body = chat_body($payload->body ?? null);
    $clientMessageId = chat_uuid($payload->client_message_id ?? null);
    if ($body === null || $clientMessageId === null) {
        chat_error('invalid_input', 'Enter a message of 1 to 2,000 characters and supply a valid message ID.', 422);
    }

    chat_rpc('chat_send', [
        'p_actor_id' => (int) $user['id'],
        'p_product_id' => $productId,
        'p_conversation_id' => $conversationId,
        'p_body' => $body,
        'p_client_message_id' => $clientMessageId,
        'p_expected_seller_id' => $expectedSellerId,
    ]);
}
