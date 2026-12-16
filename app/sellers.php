<?php
declare(strict_types=1);

require_once __DIR__ . '/profile.php';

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

    $sellers = supabase_request('active_seller_profiles', [
        'select' => 'id,name,profile_photo_path,active_listing_count',
        'id' => 'eq.' . $sellerId,
        'limit' => 1,
    ], serverOnly: true);
    if ($sellers === null) {
        api_error('Could not load the seller profile.', 502);
    }
    if ($sellers === [] || (int) ($sellers[0]['active_listing_count'] ?? 0) < 1) {
        api_error('Seller profile unavailable.', 404);
    }

    $visibility = [
        'user_id' => 'eq.' . $sellerId,
        'moderated_at' => 'is.null',
        'deletion_started_at' => 'is.null',
    ];
    $query = $visibility + [
        'select' => 'id,user_id,title,price,image,condition,location,status,specs,categories(name),listing_images(media_type)',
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
    $seller = [
        'id' => $sellerId,
        'name' => $sellers[0]['name'],
        'photo_url' => profile_photo_url($sellerId, $sellers[0]['profile_photo_path']),
    ];
    $listings = array_map(
        static fn (array $listing): array => normalize_product($listing, [$sellerId => $seller]),
        array_slice($rows, 0, SELLER_LISTINGS_PAGE_SIZE)
    );

    json_response(['ok' => true, 'data' => [
        'seller' => $seller,
        'listings' => $listings,
        'next_before_id' => $hasMore ? (int) end($listings)['id'] : null,
    ]]);
}
