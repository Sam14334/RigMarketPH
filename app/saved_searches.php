<?php
declare(strict_types=1);

function require_saved_search_user(): array
{
    header('Cache-Control: private, no-store');
    $user = current_user();
    if ($user === null) {
        api_error('Sign in to manage saved searches.', 401);
    }
    return $user;
}

function saved_searches_action(): never
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        api_error('GET request required.', 405);
    }
    session_start(['use_strict_mode' => true]);
    $user = require_saved_search_user();
    $_SESSION['saved_search_csrf'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['saved_search_csrf'];
    session_write_close();

    $rows = supabase_request('saved_searches', [
        'user_id' => 'eq.' . (int) $user['id'],
        'select' => 'id,filters',
        'order' => 'id.desc',
    ], serverOnly: true);
    if ($rows === null) {
        api_error('Could not load saved searches.', 502);
    }
    json_response(['ok' => true, 'data' => $rows, 'token' => $token]);
}

function require_saved_search_mutation(): int
{
    require_post();
    $user = require_saved_search_user();
    $token = $_SESSION['saved_search_csrf'] ?? null;
    if (!is_string($token) || !hash_equals($token, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        api_error('Your saved search session expired. Reload the page and try again.', 403);
    }
    return (int) $user['id'];
}

function save_search_action(): never
{
    $ownerId = require_saved_search_mutation();
    $input = post_body();
    $filters = [];
    foreach (['keyword' => 255, 'location' => 150] as $field => $limit) {
        $filters[$field] = input_text($input, $field);
        if (preg_match('/^[^\x00]{0,' . $limit . '}$/usD', $filters[$field]) !== 1) {
            api_error('The saved search keyword or location is too long.', 422);
        }
    }
    foreach (['categories', 'conditions', 'brands'] as $field) {
        $values = $input[$field] ?? [];
        if (!is_array($values) || !array_is_list($values) || count($values) > 100) {
            api_error('Invalid saved search filters.', 422);
        }
        foreach ($values as $value) {
            if (!is_string($value) || preg_match('/^[^\x00]{1,100}$/usD', $value) !== 1) {
                api_error('Invalid saved search filters.', 422);
            }
        }
        $filters[$field] = $values;
    }
    foreach (['minPrice', 'maxPrice'] as $field) {
        $price = $input[$field] ?? null;
        if ($price !== null && ((!is_int($price) && !is_float($price)) || $price < 0
            || $price > MARKET_PRICE_LIMIT || round($price, 2) != $price)) {
            api_error('Enter a valid price range.', 422);
        }
        $filters[$field] = $price;
    }
    if ($filters['maxPrice'] !== null && $filters['minPrice'] > $filters['maxPrice']) {
        api_error('Maximum price must be at least the minimum.', 422);
    }
    $filters['sort'] = $input['sort'] ?? 'newest';
    if (!in_array($filters['sort'], ['newest', 'price-asc', 'price-desc'], true)) {
        api_error('Invalid saved search sort order.', 422);
    }

    $saved = supabase_insert('saved_searches', ['user_id' => $ownerId, 'filters' => $filters]);
    if ($saved === null) {
        api_error('Could not save the search.', 502);
    }
    json_response(['ok' => true, 'data' => $saved]);
}

function delete_saved_search_action(): never
{
    $ownerId = require_saved_search_mutation();
    $id = listing_integer(post_body()['id'] ?? null);
    if ($id === null) {
        api_error('Invalid saved search ID.', 422);
    }
    $rows = supabase_request('saved_searches', ['id' => 'eq.' . $id, 'user_id' => 'eq.' . $ownerId],
        method: 'DELETE');
    if ($rows === null) {
        api_error('Could not remove the saved search.', 502);
    }
    if ($rows === []) {
        api_error('Saved search not found.', 404);
    }
    json_response(['ok' => true]);
}
