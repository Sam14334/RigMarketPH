<?php
declare(strict_types=1);

const LISTING_STATUSES = ['Available', 'Reserved', 'Sold'];
const LISTING_TITLE_MAX_LENGTH = 200;
const MY_LISTINGS_PAGE_SIZE = 20;
const LISTING_EDIT_FIELDS = 'id,title,category_id,price,condition,location,specs,description,negotiable';

function require_listing_user(string $method): array
{
    header('Cache-Control: private, no-store');
    if ($method === 'POST') {
        require_post();
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        api_error('GET request required.', 405);
    }

    $user = current_user();
    if ($user === null) {
        api_error('You must be logged in to manage listings.', 401);
    }

    return $user;
}

function require_listing_mutation(): array
{
    $user = require_listing_user('POST');
    $token = $_SESSION['listing_csrf'] ?? null;
    if (!is_string($token) || !hash_equals($token, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        api_error('Your listing session expired. Reload the page and try again.', 403);
    }

    return $user;
}

function listing_integer(mixed $value, int $max = 2147483647): ?int
{
    if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
        return null;
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

    return $number === false ? null : $number;
}

function require_listing_id(array $input): int
{
    $id = listing_integer($input['id'] ?? null);
    if ($id === null) {
        api_error('Invalid listing ID.', 422);
    }

    return $id;
}

function owned_listing_filter(int $id, int $ownerId): array
{
    return ['id' => 'eq.' . $id, 'user_id' => 'eq.' . $ownerId, 'moderated_at' => 'is.null'];
}

function require_listing_result(?array $rows, string $failure): array
{
    if ($rows === null) {
        api_error($failure, 502);
    }
    if ($rows === []) {
        api_error('Listing not found.', 404);
    }

    return $rows[0];
}

function my_listings_action(): never
{
    $user = require_listing_user('GET');
    $page = listing_integer($_GET['page'] ?? 1, intdiv(2147483647, MY_LISTINGS_PAGE_SIZE));
    if ($page === null) {
        api_error('Invalid page number.', 422);
    }

    $status = $_GET['status'] ?? null;
    if ($status !== null && !in_array($status, LISTING_STATUSES, true)) {
        api_error('Invalid listing status.', 422);
    }

    $query = [
        'user_id' => 'eq.' . (int) $user['id'],
        'select' => 'id,title,price,image,condition,location,status,deletion_started_at,moderated_at',
        'order' => 'id.desc',
        'limit' => MY_LISTINGS_PAGE_SIZE + 1,
        'offset' => ($page - 1) * MY_LISTINGS_PAGE_SIZE,
    ];
    if ($status !== null) {
        $query += ['status' => 'eq.' . $status, 'deletion_started_at' => 'is.null', 'moderated_at' => 'is.null'];
    }
    $rows = supabase_request('products', $query, serverOnly: true);
    if ($rows === null) {
        api_error('Could not load your listings.', 502);
    }

    json_response([
        'ok' => true,
        'data' => array_slice($rows, 0, MY_LISTINGS_PAGE_SIZE),
        'has_more' => count($rows) > MY_LISTINGS_PAGE_SIZE,
    ]);
}

function owned_listing_action(): never
{
    $user = require_listing_user('GET');
    $id = require_listing_id($_GET);
    $rows = supabase_request('products', owned_listing_filter($id, (int) $user['id']) + [
        'select' => LISTING_EDIT_FIELDS,
        'deletion_started_at' => 'is.null',
    ], serverOnly: true);

    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not load the listing.')]);
}

function listing_title_is_valid(string $title): bool
{
    return !str_contains($title, "\0")
        && preg_match('/[^\p{White_Space}\p{Cc}\p{Cf}\p{Default_Ignorable_Code_Point}]/u', $title) === 1
        && preg_match('/\A.{1,' . LISTING_TITLE_MAX_LENGTH . '}\z/us', $title) === 1;
}

function listing_price(mixed $value): ?string
{
    if (is_float($value)) {
        $value = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
    }
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $price = trim((string) $value);
    if (str_starts_with($price, '.')) {
        $price = '0' . $price;
    }
    if (preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $price) !== 1 || (float) $price <= 0) {
        return null;
    }
    return $price;
}

function update_listing_action(): never
{
    $user = require_listing_mutation();
    $body = post_body();
    $id = require_listing_id($body);
    $categoryId = listing_integer($body['category_id'] ?? null);
    $price = listing_price($body['price'] ?? null);
    $fields = [
        'title' => input_text($body, 'title'),
        'condition' => input_text($body, 'condition'),
        'location' => input_text($body, 'location'),
        'specs' => input_text($body, 'specs'),
        'description' => input_text($body, 'description'),
    ];

    if (!listing_title_is_valid($fields['title'])) {
        api_error('Enter a listing title of up to ' . LISTING_TITLE_MAX_LENGTH . ' characters.', 422);
    }
    foreach (['condition' => 50, 'location' => 150] as $field => $limit) {
        if (preg_match('/^.{1,' . $limit . '}$/usD', $fields[$field]) !== 1) {
            api_error('Enter a valid condition and location.', 422);
        }
    }
    if ($price === null) {
        api_error('Enter a positive price with up to two decimal places.', 422);
    }
    if ($categoryId === null) {
        api_error('Please select a valid listing category.', 422);
    }

    $categories = find_listing_category((string) $categoryId, '');
    if ($categories === null) {
        api_error('Could not verify the listing category.', 502);
    }
    if ($categories === []) {
        api_error('Please select a valid listing category.', 422);
    }

    if (array_key_exists('negotiable', $body)) {
        $fields['negotiable'] = $body['negotiable'] === true;
    }
    $rows = supabase_request('products', owned_listing_filter($id, (int) $user['id']) + [
        'select' => LISTING_EDIT_FIELDS,
        'deletion_started_at' => 'is.null',
    ], method: 'PATCH', body: $fields + ['category_id' => $categoryId, 'price' => $price]);

    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not update the listing.')]);
}

function set_listing_status_action(): never
{
    $user = require_listing_mutation();
    $body = post_body();
    $id = require_listing_id($body);
    $status = $body['status'] ?? null;
    if (!in_array($status, LISTING_STATUSES, true)) {
        api_error('Please select a valid listing status.', 422);
    }

    $rows = supabase_request('products', owned_listing_filter($id, (int) $user['id']) + [
        'select' => 'id,status',
        'deletion_started_at' => 'is.null',
    ], method: 'PATCH', body: ['status' => $status]);

    json_response(['ok' => true, 'data' => require_listing_result($rows, 'Could not update the listing status.')]);
}

function delete_listing_action(): never
{
    $user = require_listing_mutation();
    $id = require_listing_id(post_body());
    $ownerId = (int) $user['id'];
    $filters = owned_listing_filter($id, $ownerId);

    $started = supabase_request('products', $filters + [
        'select' => 'id',
        'deletion_started_at' => 'is.null',
    ], method: 'PATCH', body: ['deletion_started_at' => gmdate(DATE_ATOM)]);
    if ($started === null) {
        api_error('Could not start listing deletion. Reload My Listings and try again.', 502);
    }

    $pending = $filters + ['deletion_started_at' => 'not.is.null'];
    $rows = supabase_request('products', $pending + [
        'select' => 'id,image,listing_images(image_url,storage_path,media_type)',
    ], serverOnly: true);
    $listing = require_listing_result($rows, 'Could not load the listing for deletion.');

    $objects = listing_storage_objects($ownerId, $listing);
    $deleted = delete_unused_listing_objects($ownerId, $objects, activeReferencesOnly: true)
        && supabase_request('products', $pending + ['select' => 'id'], method: 'DELETE') !== null;

    json_response([
        'ok' => true,
        'data' => ['id' => $id, 'cleanup_pending' => !$deleted],
    ], $deleted ? 200 : 202);
}

function listing_media_path_matches(int $ownerId, string $bucket, string $path): bool
{
    $extensions = match ($bucket) {
        'listing-images' => 'jpg|png|webp',
        'listing-videos' => 'mp4|webm',
        default => null,
    };

    return $extensions !== null && preg_match('/^' . $ownerId . '\/[a-f0-9]{32}\.(' . $extensions . ')$/D', $path) === 1;
}

/**
 * @return array<string, list<string>>
 */
function listing_storage_objects(int $ownerId, array $listing): array
{
    $items = $listing['listing_images'] ?? [];
    $items[] = ['media_type' => 'image', 'image_url' => $listing['image'] ?? null];
    $objects = [];

    foreach ($items as $item) {
        $bucket = match ($item['media_type'] ?? null) {
            'image' => 'listing-images',
            'video' => 'listing-videos',
            default => null,
        };
        $url = $item['image_url'] ?? null;
        if ($bucket === null || !is_string($url)) {
            continue;
        }

        $prefix = supabase_storage_public_url($bucket, '');
        if (!str_starts_with($url, $prefix)) {
            continue;
        }
        $path = substr($url, strlen($prefix));
        $storedPath = $item['storage_path'] ?? '';
        if (listing_media_path_matches($ownerId, $bucket, $path) && ($storedPath === '' || $storedPath === $path)) {
            $objects[$bucket][$path] = true;
        }
    }

    return array_map('array_keys', $objects);
}

/**
 * @param array<string, list<string>> $objects
 */
function delete_unused_listing_objects(int $ownerId, array $objects, bool $activeReferencesOnly = false): bool
{
    $candidates = [];
    foreach ($objects as $bucket => $paths) {
        foreach ($paths as $path) {
            $candidates[] = [
                'bucket' => $bucket,
                'storage_path' => $path,
                'image_url' => supabase_storage_public_url($bucket, $path),
            ];
        }
    }
    if ($candidates === []) {
        return true;
    }

    $reserved = supabase_request('rpc/reserve_listing_media_cleanup', method: 'POST', body: [
        'p_owner_id' => $ownerId,
        'p_objects' => $candidates,
        'p_active_references_only' => $activeReferencesOnly,
    ]);
    if ($reserved === null) {
        return false;
    }

    $pathsByBucket = [];
    foreach ($reserved as $object) {
        $pathsByBucket[$object['bucket']][] = $object['storage_path'];
    }
    $complete = true;
    foreach ($pathsByBucket as $bucket => $paths) {
        if (!supabase_storage_delete($bucket, $paths)) {
            $complete = false;
        }
    }

    return $complete;
}
