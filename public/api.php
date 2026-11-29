<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/data.php';
require_once dirname(__DIR__) . '/app/forms.php';

header('Content-Type: application/json; charset=utf-8');

try {
    match (input_text($_GET, 'action')) {
        'session' => session_action(),
        'categories' => categories_action(),
        'products' => products_action(),
        'product' => product_action(),
        'create_listing' => create_listing_action(),
        'support_data' => support_data_action(),
        'contact' => contact_action(),
        default => api_error('Action not found.', 404),
    };
} catch (SupabaseNotConfigured) {
    api_error('The database connection is not configured.', 503);
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function api_error(string $message, int $status): never
{
    json_response(['ok' => false, 'message' => $message], $status);
}

function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        api_error('POST request required.', 405);
    }
}

function session_action(): never
{
    header('Cache-Control: private, no-store');
    json_response(['ok' => true, 'user' => current_user()]);
}

function categories_action(): never
{
    $categories = catalog_categories();
    if ($categories === null) {
        api_error('Could not load listing categories.', 502);
    }

    json_response(['ok' => true, 'data' => $categories]);
}

function products_action(): never
{
    $products = catalog_products();
    if ($products === null) {
        api_error('Could not load listings.', 502);
    }

    json_response(['ok' => true, 'data' => $products]);
}

function product_action(): never
{
    $id = (int) input_text($_GET, 'id');
    if ($id <= 0) {
        api_error('Invalid product ID.', 400);
    }

    $product = catalog_product($id);
    if ($product === null) {
        api_error('Could not load the listing.', 502);
    }
    if ($product === []) {
        api_error('Product not found.', 404);
    }

    json_response(['ok' => true, 'data' => $product]);
}

function create_listing_action(): never
{
    require_post();
    $user = current_user();
    if ($user === null) {
        api_error('You must be logged in to post a listing.', 401);
    }

    $body = post_body();
    $categoryId = input_text($body, 'category_id');
    $categoryName = input_text($body, 'category');
    $listing = [
        'title' => input_text($body, 'title'),
        'price' => (int) input_text($body, 'price'),
        'condition' => input_text($body, 'condition'),
        'location' => input_text($body, 'location'),
        'specs' => input_text($body, 'specs'),
        'description' => input_text($body, 'description'),
        'image' => input_text($body, 'image'),
    ];

    if ($listing['title'] === '' || $listing['price'] <= 0 || $listing['condition'] === ''
        || $listing['location'] === '' || ($categoryId === '' && $categoryName === '')) {
        api_error('Please fill in all required fields.', 422);
    }

    $categories = find_listing_category($categoryId, $categoryName);
    if ($categories === null) {
        api_error('Could not verify the listing category. Please try again.', 502);
    }
    if ($categories === []) {
        api_error('Please select a valid listing category.', 422);
    }

    $product = save_listing($user, (int) $categories[0]['id'], $listing);
    if ($product === null) {
        api_error('Failed to save product in database.', 500);
    }

    json_response(['ok' => true, 'message' => 'Listing successfully posted!', 'data' => $product]);
}

function support_data_action(): never
{
    require_post();
    $data = support_categories();

    match (input_text($_POST, 'type')) {
        'categories' => json_response(['ok' => true, 'items' => array_keys($data)]),
        'issues' => json_response(['ok' => true, 'items' => $data[input_text($_POST, 'category')] ?? []]),
        default => api_error('Unknown support request type.', 400),
    };
}

function contact_action(): never
{
    require_post();
    $inquiry = inquiry_from_input($_POST);

    if (in_array('', $inquiry, true)) {
        api_error('All fields are required.', 422);
    }
    if (!filter_var($inquiry['email'], FILTER_VALIDATE_EMAIL)) {
        api_error('Please provide a valid email address.', 422);
    }

    $inserted = supabase_insert('inquiries', $inquiry);
    if (empty($inserted['id'])) {
        api_error('Failed to save inquiry to the database. Please try again.', 500);
    }

    $name = $inquiry['name'];
    $ticketId = $inserted['id'];
    json_response([
        'ok' => true,
        'message' => "Thank you, {$name}! Your inquiry (Ticket #{$ticketId}) has been received.",
        'id' => $ticketId,
    ]);
}

function post_body(): array
{
    $body = json_decode(file_get_contents('php://input'), true);

    return is_array($body) ? $body : $_POST;
}

function current_user(): ?array
{
    $sessionId = $_COOKIE[session_name()] ?? '';
    if (!is_string($sessionId) || !preg_match('/^[A-Za-z0-9,-]{1,256}$/D', $sessionId)) {
        return null;
    }

    // A navbar request can finish while another page is opening a signup session.
    session_id($sessionId);
    session_start(['read_and_close' => true, 'use_cookies' => false, 'use_strict_mode' => true]);

    return $_SESSION['user'] ?? null;
}

function catalog_categories(): ?array
{
    return supabase_request('categories', ['select' => 'id,name,slug', 'order' => 'id.asc']);
}

function catalog_products(): ?array
{
    $rows = supabase_request('products', ['select' => '*,categories(name)', 'order' => 'id.desc']);

    return $rows === null ? null : array_map(normalize_product(...), $rows);
}

function catalog_product(int $id): ?array
{
    $rows = supabase_request('products', [
        'id' => 'eq.' . $id,
        'select' => '*,categories(name),listing_images(*)',
        'limit' => 1,
    ]);
    if ($rows === null || $rows === []) {
        return $rows;
    }

    return normalize_product($rows[0]);
}

function normalize_product(array $product): array
{
    $product['category'] = $product['categories']['name'] ?? $product['category'] ?? 'Other';

    return $product;
}

function find_listing_category(string $id, string $name): ?array
{
    if ($id !== '' && (!ctype_digit($id) || (int) $id <= 0)) {
        return [];
    }

    $filter = $id === '' ? ['name' => 'eq.' . $name] : ['id' => 'eq.' . (int) $id];

    return supabase_request('categories', $filter + ['select' => 'id', 'limit' => 1]);
}

function save_listing(array $user, int $categoryId, array $listing): ?array
{
    $image = $listing['image'] !== '' ? $listing['image'] : env('LISTING_DEFAULT_IMAGE_URL');
    $product = supabase_insert('products', [
        'user_id' => (int) $user['id'],
        'title' => $listing['title'],
        'price' => $listing['price'],
        'category_id' => $categoryId,
        'condition' => $listing['condition'],
        'location' => $listing['location'],
        'specs' => $listing['specs'],
        'description' => $listing['description'] !== '' ? $listing['description'] : 'No additional description provided.',
        'image' => $image,
        'seller_name' => $user['name'],
        'date_posted' => date('M d, Y'),
    ]);

    if (empty($product['id'])) {
        return null;
    }

    // The product row already contains its primary image if the gallery write fails.
    if ($image !== null) {
        $galleryImage = supabase_insert('listing_images', [
            'product_id' => (int) $product['id'],
            'image_url' => $image,
            'is_primary' => true,
            'display_order' => 1,
            'alt_text' => $listing['title'],
        ]);
        if ($galleryImage === null) {
            error_log('RigMarket PH could not save the gallery record for listing ' . (int) $product['id']);
        }
    }

    return $product;
}
