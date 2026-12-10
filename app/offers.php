<?php
declare(strict_types=1);

function require_offer_viewer(string $method): int
{
    header('Cache-Control: private, no-store');
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        api_error($method . ' request required.', 405);
    }

    $user = current_user();
    $actorId = listing_integer($user['id'] ?? null);
    if ($actorId === null) {
        api_error('Sign in to use offers.', 401);
    }
    if (listing_integer($_SERVER['HTTP_X_OFFER_VIEWER'] ?? null) !== $actorId) {
        api_error('Your session changed. Reload the page to continue.', 401);
    }
    if ($user['account_status'] !== 'Active') {
        json_response(['ok' => false, 'code' => 'access_revoked', 'message' => 'Your account is restricted and cannot use offers.'], 403);
    }

    return $actorId;
}

function offer_token_action(): never
{
    // Open the current session for writing before current_user() can open it read-only.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_COOKIE[session_name()])) {
        session_start(['use_strict_mode' => true]);
    }
    require_offer_viewer('POST');
    $_SESSION['offer_csrf'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['offer_csrf'];
    session_write_close();
    json_response(['ok' => true, 'token' => $token]);
}

function offers_inbox_action(): never
{
    $actorId = require_offer_viewer('GET');
    $productId = listing_integer($_GET['product_id'] ?? null);
    $beforeId = listing_integer($_GET['before_id'] ?? null);
    $offerId = listing_integer($_GET['offer_id'] ?? null);
    $history = $_GET['history'] ?? null;
    if ((isset($_GET['product_id']) && $productId === null) || (isset($_GET['before_id']) && $beforeId === null)) {
        api_error('Invalid listing or pagination cursor.', 422);
    }
    if (isset($_GET['offer_id']) && $offerId === null) {
        api_error('Invalid offer.', 422);
    }
    if ($history !== null && ($history !== 'removed' || $productId !== null || $offerId !== null)) {
        api_error('Invalid offer history filter.', 422);
    }

    $arguments = [
        'p_actor_id' => $actorId,
        'p_product_id' => $productId,
        'p_before_id' => $beforeId,
    ];
    if ($offerId !== null) {
        $arguments['p_offer_id'] = $offerId;
    }
    if ($history === 'removed') {
        $arguments['p_removed_only'] = true;
    }
    offer_rpc('offers_inbox', offer_side_filter($arguments));
}

function offer_side_filter(array $arguments): array
{
    if (!isset($_GET['side'])) {
        return $arguments;
    }

    $side = $_GET['side'];
    if (!in_array($side, ['received', 'sent'], true)) {
        api_error('Invalid offers view.', 422);
    }

    return $arguments + ['p_side' => $side];
}

function offers_listing_groups_action(): never
{
    $actorId = require_offer_viewer('GET');
    $beforeId = listing_integer($_GET['before_id'] ?? null);
    if (isset($_GET['before_id']) && $beforeId === null) {
        api_error('Invalid pagination cursor.', 422);
    }

    offer_rpc('offers_listing_groups', offer_side_filter(['p_actor_id' => $actorId, 'p_before_id' => $beforeId]));
}

function require_offer_mutation_user(): int
{
    $actorId = require_offer_viewer('POST');
    $token = $_SESSION['offer_csrf'] ?? null;
    if (!is_string($token) || !hash_equals($token, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        api_error('Your offer session expired. Reload the page and try again.', 403);
    }

    return $actorId;
}

function offer_mutation_action(string $action): never
{
    $actorId = require_offer_mutation_user();
    $body = post_body();
    $productId = $action === 'create' ? listing_integer($body['product_id'] ?? null) : null;
    $sellerId = $action === 'create' ? listing_integer($body['seller_id'] ?? null) : null;
    $offerId = $action === 'create' ? null : listing_integer($body['offer_id'] ?? null);
    if ($action === 'create' ? ($productId === null || $sellerId === null) : $offerId === null) {
        api_error('Invalid listing or offer.', 422);
    }

    $amount = null;
    $requestId = null;
    if (in_array($action, ['create', 'counter'], true)) {
        $amount = $body['amount'] ?? null;
        if (!is_string($amount) || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $amount)
            || (float) $amount <= 0) {
            api_error('Enter a positive peso amount with up to two decimal places.', 422);
        }
        $requestId = chat_uuid($body['request_id'] ?? null);
        if ($requestId === null) {
            api_error('Invalid offer request. Reload the page and try again.', 422);
        }
    }

    offer_rpc('offer_write', [
        'p_actor_id' => $actorId,
        'p_action' => $action,
        'p_product_id' => $productId,
        'p_expected_seller_id' => $sellerId,
        'p_offer_id' => $offerId,
        'p_amount' => $amount,
        'p_request_id' => $requestId,
    ]);
}

function offer_rpc(string $function, array $arguments): never
{
    $result = supabase_request('rpc/' . $function, method: 'POST', body: $arguments, serverOnly: true);
    if (($result['ok'] ?? false) === true) {
        if ($function === 'offers_inbox') {
            $result['data'] = array_map(profile_photo_for_response(...), $result['data']);
        }
        json_response($result);
    }

    [$status, $message] = match ($result['code'] ?? null) {
        'invalid_input' => [422, 'Invalid offer request.'],
        'not_found' => [404, 'Listing or offer not found.'],
        'account_restricted' => [403, 'An account restriction prevents this offer action.'],
        'wrong_turn' => [403, 'You cannot take this action on the current offer.'],
        'offer_closed' => [409, 'This offer has already changed. Refresh your offers to see its current status.'],
        'listing_unavailable' => [409, 'This listing is unavailable for offers.'],
        'pending_offer' => [409, 'You already have a pending offer for this listing. Open Offers to view it.'],
        'request_conflict' => [409, 'This request was already used. Open Offers to see its status.'],
        default => [502, 'Offers are temporarily unavailable. Please try again.'],
    };
    json_response(['ok' => false, 'code' => $result['code'] ?? 'unavailable', 'message' => $message], $status);
}
