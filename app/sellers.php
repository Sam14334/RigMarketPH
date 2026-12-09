<?php
declare(strict_types=1);

const SELLER_LISTINGS_PAGE_SIZE = 12;

function seller_profile_action(): never
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        api_error('GET request required.', 405);
    }

    $sellerId = listing_integer($_GET['id'] ?? null);
    $beforeId = listing_integer($_GET['before_id'] ?? null);
    if ($sellerId === null || (isset($_GET['before_id']) && $beforeId === null)) {
        api_error('Invalid seller or pagination cursor.', 422);
    }

    $sellers = supabase_request('users', [
        'select' => 'id,name',
        'id' => 'eq.' . $sellerId,
        'account_status' => 'eq.Active',
        'limit' => 1,
    ], serverOnly: true);
    if ($sellers === null) {
        api_error('Could not load the seller profile.', 502);
    }
    if ($sellers === []) {
        api_error('Seller profile unavailable.', 404);
    }

    $visibility = [
        'user_id' => 'eq.' . $sellerId,
        'moderated_at' => 'is.null',
        'deletion_started_at' => 'is.null',
    ];
    $query = $visibility + [
        'select' => 'id,title,price,image,condition,location,status,specs,categories(name),listing_images(media_type)',
        'order' => 'id.desc',
        'limit' => SELLER_LISTINGS_PAGE_SIZE + 1,
    ];
    if ($beforeId !== null) {
        $query['id'] = 'lt.' . $beforeId;
    }

    $rows = supabase_request('products', $query);
    if ($rows === null) {
        api_error('Could not load the seller’s listings.', 502);
    }
    if ($rows === []) {
        $published = $beforeId === null ? [] : supabase_request('products', $visibility + ['select' => 'id', 'limit' => 1]);
        if ($published === null) {
            api_error('Could not load the seller’s listings.', 502);
        }
        if ($published === []) {
            api_error('Seller profile unavailable.', 404);
        }
    }

    $hasMore = count($rows) > SELLER_LISTINGS_PAGE_SIZE;
    $listings = array_map(normalize_product(...), array_slice($rows, 0, SELLER_LISTINGS_PAGE_SIZE));

    json_response(['ok' => true, 'data' => [
        'seller' => ['id' => $sellerId, 'name' => $sellers[0]['name']],
        'listings' => $listings,
        'next_before_id' => $hasMore ? (int) end($listings)['id'] : null,
    ]]);
}
