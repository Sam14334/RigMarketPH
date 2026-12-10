<?php
declare(strict_types=1);

function listing_draft_filter(int $id, int $ownerId): array
{
    return ['id' => 'eq.' . $id, 'user_id' => 'eq.' . $ownerId];
}

function listing_draft_action(): never
{
    $user = require_listing_user('GET');
    $rows = supabase_request('listing_drafts', listing_draft_filter(require_listing_id($_GET), (int) $user['id']),
        serverOnly: true);
    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not load the draft.')]);
}

function listing_drafts_action(): never
{
    $user = require_listing_user('GET');
    $page = listing_integer($_GET['page'] ?? 1, intdiv(2147483647, MY_LISTINGS_PAGE_SIZE));
    if ($page === null) {
        api_error('Invalid page number.', 422);
    }
    $rows = supabase_request('listing_drafts', [
        'user_id' => 'eq.' . (int) $user['id'],
        'select' => 'id,title:fields->>title',
        'order' => 'id.desc',
        'limit' => MY_LISTINGS_PAGE_SIZE + 1,
        'offset' => ($page - 1) * MY_LISTINGS_PAGE_SIZE,
    ], serverOnly: true);
    if ($rows === null) {
        api_error('Could not load your drafts.', 502);
    }
    json_response([
        'ok' => true,
        'data' => array_slice($rows, 0, MY_LISTINGS_PAGE_SIZE),
        'has_more' => count($rows) > MY_LISTINGS_PAGE_SIZE,
    ]);
}

function save_listing_draft_action(): never
{
    $user = require_listing_mutation();
    $body = post_body();
    $fields = [];
    foreach (['title' => LISTING_TITLE_MAX_LENGTH, 'category_id' => 10, 'price' => 15,
        'condition' => 50, 'location' => 150, 'specs' => 10000] as $field => $limit) {
        $fields[$field] = input_text($body, $field);
        if (preg_match('/^[^\x00]{0,' . $limit . '}$/usD', $fields[$field]) !== 1) {
            api_error('A listing field is too long or invalid.', 422);
        }
    }
    $fields['negotiable'] = ($body['negotiable'] ?? false) === true;
    if (isset($body['id'])) {
        $rows = supabase_request('listing_drafts', listing_draft_filter(require_listing_id($body), (int) $user['id']),
            method: 'PATCH', body: ['fields' => $fields]);
    } else {
        $rows = supabase_request('listing_drafts', method: 'POST',
            body: ['user_id' => (int) $user['id'], 'fields' => $fields]);
    }
    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not save the draft.')]);
}

function delete_listing_draft_action(): never
{
    $user = require_listing_mutation();
    $rows = supabase_request('listing_drafts', listing_draft_filter(require_listing_id(post_body()), (int) $user['id']),
        method: 'DELETE');
    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not delete the draft.')]);
}
