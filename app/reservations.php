<?php
declare(strict_types=1);

function listing_reservation_action(): never
{
    $actorId = require_offer_viewer('GET');
    reservation_rpc('listing_reservation_context', [
        'p_actor_id' => $actorId,
        'p_product_id' => require_reservation_product($_GET),
    ]);
}

function listing_reservation_candidates_action(): never
{
    $actorId = require_offer_viewer('GET');
    $productId = require_reservation_product($_GET);
    $snapshotId = listing_integer($_GET['snapshot_id'] ?? null);
    $beforeId = listing_integer($_GET['before_id'] ?? null);
    if ((isset($_GET['snapshot_id']) && $snapshotId === null)
        || (isset($_GET['before_id']) && ($beforeId === null || $snapshotId === null || $beforeId > $snapshotId))) {
        api_error('Invalid reservation candidate cursor.', 422);
    }

    reservation_rpc('listing_reservation_candidates', [
        'p_actor_id' => $actorId,
        'p_product_id' => $productId,
        'p_snapshot_id' => $snapshotId,
        'p_before_id' => $beforeId,
    ]);
}

function reserve_listing_action(): never
{
    $actorId = require_offer_mutation_user();
    $body = post_body();
    $productId = require_reservation_product($body);
    $conversationId = chat_uuid($body['conversation_id'] ?? null);
    $expectedRevision = chat_uuid($body['expected_revision'] ?? null);
    $expectedStatus = $body['expected_status'] ?? null;
    if ((isset($body['conversation_id']) && $conversationId === null)
        || !array_key_exists('expected_revision', $body)
        || (isset($body['expected_revision']) && $expectedRevision === null)
        || !in_array($expectedStatus, ['Available', 'Reserved'], true)) {
        api_error('Invalid reservation request.', 422);
    }

    reservation_rpc('reserve_listing', [
        'p_actor_id' => $actorId,
        'p_product_id' => $productId,
        'p_conversation_id' => $conversationId,
        'p_expected_status' => $expectedStatus,
        'p_expected_revision' => $expectedRevision,
    ]);
}

function require_reservation_product(array $input): int
{
    $productId = listing_integer($input['product_id'] ?? null);
    if ($productId === null) {
        api_error('Invalid listing ID.', 422);
    }

    return $productId;
}

function reservation_rpc(string $function, array $arguments): never
{
    $result = supabase_request('rpc/' . $function, method: 'POST', body: $arguments, serverOnly: true);
    if (($result['ok'] ?? false) === true) {
        if ($function === 'listing_reservation_candidates') {
            $result['data']['items'] = array_map(profile_photo_for_response(...), $result['data']['items']);
        }
        json_response($result);
    }

    $code = $result['code'] ?? 'unavailable';
    [$status, $message] = match ($code) {
        'invalid_input' => [422, 'Invalid reservation request.'],
        'not_found' => [404, 'Reservation details are unavailable for this listing.'],
        'invalid_buyer' => [422, 'Choose an eligible buyer from this listing’s conversations.'],
        'reservation_changed' => [409, 'The reservation changed. Review the current listing before trying again.'],
        default => [502, 'Reservations are temporarily unavailable. Please try again.'],
    };
    json_response(['ok' => false, 'code' => $code, 'message' => $message], $status);
}
