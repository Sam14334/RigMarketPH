<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/data.php';
require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/listings.php';
require_once dirname(__DIR__) . '/app/drafts.php';
require_once dirname(__DIR__) . '/app/saved_searches.php';
require_once dirname(__DIR__) . '/app/sellers.php';
require_once dirname(__DIR__) . '/app/chat.php';
require_once dirname(__DIR__) . '/app/offers.php';
require_once dirname(__DIR__) . '/app/reservations.php';
require_once dirname(__DIR__) . '/app/moderation.php';

header('Content-Type: application/json; charset=utf-8');

const MAX_LISTING_IMAGES = 10;
const MAX_LISTING_VIDEOS = 1;
const MAX_IMAGE_BYTES = 5242880;   // 5 MB
const MAX_VIDEO_BYTES = 26214400;  // 25 MB

const ALLOWED_MEDIA_TYPES = [
    'image/jpeg' => ['media_type' => 'image', 'bucket' => 'listing-images', 'ext' => 'jpg',  'max_bytes' => MAX_IMAGE_BYTES],
    'image/png'  => ['media_type' => 'image', 'bucket' => 'listing-images', 'ext' => 'png',  'max_bytes' => MAX_IMAGE_BYTES],
    'image/webp' => ['media_type' => 'image', 'bucket' => 'listing-images', 'ext' => 'webp', 'max_bytes' => MAX_IMAGE_BYTES],
    'video/mp4'  => ['media_type' => 'video', 'bucket' => 'listing-videos', 'ext' => 'mp4',  'max_bytes' => MAX_VIDEO_BYTES],
    'video/webm' => ['media_type' => 'video', 'bucket' => 'listing-videos', 'ext' => 'webm', 'max_bytes' => MAX_VIDEO_BYTES],
];

try {
    match (input_text($_GET, 'action')) {
        'session' => session_action(),
        'categories' => categories_action(),
        'products' => products_action(),
        'saved_searches' => saved_searches_action(),
        'save_search' => save_search_action(),
        'delete_saved_search' => delete_saved_search_action(),
        'product' => product_action(),
        'seller_profile' => seller_profile_action(),
        'sign_upload' => sign_upload_action(),
        'create_listing' => create_listing_action(),
        'listing_draft' => listing_draft_action(),
        'listing_drafts' => listing_drafts_action(),
        'save_listing_draft' => save_listing_draft_action(),
        'delete_listing_draft' => delete_listing_draft_action(),
        'my_listings' => my_listings_action(),
        'owned_listing' => owned_listing_action(),
        'update_listing' => update_listing_action(),
        'set_listing_status' => set_listing_status_action(),
        'delete_listing' => delete_listing_action(),
        'chat_listing_context' => chat_listing_context_action(),
        'chat_inbox' => chat_inbox_action(),
        'chat_thread' => chat_thread_action(),
        'chat_send' => chat_send_action(),
        'offer_token' => offer_token_action(),
        'offers_inbox' => offers_inbox_action(),
        'listing_reservation' => listing_reservation_action(),
        'listing_reservation_candidates' => listing_reservation_candidates_action(),
        'reserve_listing' => reserve_listing_action(),
        'offers_listing_groups' => offers_listing_groups_action(),
        'create_offer' => offer_mutation_action('create'),
        'counter_offer' => offer_mutation_action('counter'),
        'accept_offer' => offer_mutation_action('accept'),
        'decline_offer' => offer_mutation_action('decline'),
        'withdraw_offer' => offer_mutation_action('withdraw'),
        'report_token' => report_token_action(),
        'submit_moderation_report' => submit_moderation_report_action(),
        'admin_moderation_data' => admin_moderation_data_action(),
        'admin_moderation_page' => admin_moderation_page_action(),
        'admin_contact_inquiries' => admin_contact_inquiries_action(),
        'admin_maintenance_overview' => admin_maintenance_overview_action(),
        'admin_purge_expired_registrations' => admin_purge_expired_registrations_action(),
        'admin_listing' => admin_listing_action(),
        'apply_moderation_action' => apply_moderation_action(),
        'support_data' => support_data_action(),
        'contact' => contact_action(),
        default => api_error('Action not found.', 404),
    };
} catch (AccountLookupUnavailable) {
    api_error('Could not verify your account. Please try again.', 503);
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
    $user = current_user();
    json_response(['ok' => true, 'user' => $user]);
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

function sign_upload_action(): never
{
    require_post();
    $user = current_user();
    if ($user === null) {
        api_error('You must be logged in to upload listing media.', 401);
    }
    if ($user['account_status'] === 'Suspended') {
        api_error('Your account is suspended and cannot upload listing media.', 403);
    }

    $body = post_body();
    $files = $body['files'] ?? null;
    if (!is_array($files) || $files === []) {
        api_error('Please select at least one photo to upload.', 422);
    }
    if (count($files) > MAX_LISTING_IMAGES + MAX_LISTING_VIDEOS) {
        api_error('Too many files selected. Upload up to 10 photos and 1 video.', 422);
    }

    $imageCount = 0;
    $videoCount = 0;
    $validated = [];

    foreach ($files as $file) {
        if (!is_array($file)) {
            api_error('Invalid file metadata.', 422);
        }
        $mime = strtolower(input_text($file, 'type'));
        $size = isset($file['size']) && is_numeric($file['size']) ? (int) $file['size'] : 0;

        $spec = ALLOWED_MEDIA_TYPES[$mime] ?? null;
        if ($spec === null) {
            api_error('Unsupported file type. Allowed: JPG, PNG, WebP images and MP4, WebM videos.', 422);
        }
        if ($size <= 0 || $size > $spec['max_bytes']) {
            $maxMb = (int) ($spec['max_bytes'] / 1048576);
            api_error("Each {$spec['media_type']} must be under {$maxMb} MB.", 422);
        }

        if ($spec['media_type'] === 'image') {
            $imageCount++;
        } else {
            $videoCount++;
        }

        $validated[] = $spec;
    }

    if ($imageCount < 1) {
        api_error('Please include at least 1 photo for your listing cover.', 422);
    }
    if ($imageCount > MAX_LISTING_IMAGES) {
        api_error('You can upload up to ' . MAX_LISTING_IMAGES . ' photos per listing.', 422);
    }
    if ($videoCount > MAX_LISTING_VIDEOS) {
        api_error('You can upload at most ' . MAX_LISTING_VIDEOS . ' video per listing.', 422);
    }

    $userId = (int) $user['id'];
    $uploads = [];
    foreach ($validated as $spec) {
        $path = $userId . '/' . bin2hex(random_bytes(16)) . '.' . $spec['ext'];
        $signed = supabase_storage_sign_upload($spec['bucket'], $path);
        if ($signed === null) {
            api_error('Could not prepare cloud upload. Please try again.', 502);
        }
        $uploads[] = $signed + ['media_type' => $spec['media_type']];
    }

    json_response(['ok' => true, 'uploads' => $uploads]);
}

function create_listing_action(): never
{
    require_post();
    $body = post_body();
    $draftId = isset($body['draft_id']) ? listing_integer($body['draft_id']) : null;
    $user = isset($body['draft_id']) ? require_listing_mutation() : current_user();
    if ($user === null) {
        api_error('You must be logged in to post a listing.', 401);
    }
    if ($user['account_status'] === 'Suspended') {
        api_error('Your account is suspended and cannot post listings.', 403);
    }

    if (isset($body['draft_id']) && $draftId === null) {
        api_error('Invalid listing draft ID.', 422);
    }
    $categoryId = input_text($body, 'category_id');
    $categoryName = input_text($body, 'category');
    $listing = [
        'title' => input_text($body, 'title'),
        'price' => listing_price($body['price'] ?? null),
        'condition' => input_text($body, 'condition'),
        'location' => input_text($body, 'location'),
        'specs' => input_text($body, 'specs'),
        'description' => input_text($body, 'description'),
        'negotiable' => ($body['negotiable'] ?? false) === true,
    ];

    $rawMedia = $body['media'] ?? null;
    if (is_string($rawMedia)) {
        $rawMedia = json_decode($rawMedia, true);
    }
    $ownerId = (int) $user['id'];
    [$media, $mediaError] = validate_listing_media($ownerId, $rawMedia);

    $validationError = match (true) {
        !listing_title_is_valid($listing['title']) => 'Enter a listing title of up to ' . LISTING_TITLE_MAX_LENGTH . ' characters.',
        $listing['price'] === null => 'Enter a positive price with up to two decimal places.',
        $listing['condition'] === '' || $listing['location'] === '' || ($categoryId === '' && $categoryName === '') => 'Please fill in all required fields.',
        default => null,
    };
    if ($validationError !== null) {
        if ($media !== []) {
            rollback_uploaded_media($ownerId, $media);
        }
        api_error($validationError, 422);
    }

    if ($mediaError !== null) {
        api_error($mediaError, 422);
    }

    $categories = find_listing_category($categoryId, $categoryName);
    if ($categories === null) {
        rollback_uploaded_media($ownerId, $media);
        api_error('Could not verify the listing category. Please try again.', 502);
    }
    if ($categories === []) {
        rollback_uploaded_media($ownerId, $media);
        api_error('Please select a valid listing category.', 422);
    }

    $responseStatus = null;
    $product = save_listing($user, (int) $categories[0]['id'], $listing, $media, $responseStatus, $draftId);
    if (empty($product['id'])) {
        if ($responseStatus === 403) {
            rollback_uploaded_media($ownerId, $media);
            api_error('Your account is unable to publish this listing.', 403);
        }
        if (in_array($responseStatus, [400, 401, 404, 405, 409, 422], true)) {
            rollback_uploaded_media($ownerId, $media);
            if ($responseStatus === 404 && $draftId !== null) {
                api_error('Listing draft not found.', 404);
            }
            if ($responseStatus === 422) {
                api_error('Please select a valid listing category.', 422);
            }
            api_error('Failed to save product in database.', 500);
        }

        api_error('Could not confirm the save. Check My Listings before trying again.', 502);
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
    if (!contact_email_is_valid($inquiry['email'])) {
        api_error('Please enter a valid email address of up to ' . CONTACT_EMAIL_MAX_LENGTH . ' characters.', 422);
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

function catalog_categories(): ?array
{
    return supabase_request('category_inventory_summary', [
        'select' => 'id,name,slug,total_listings,available_listings',
        'order' => 'id.asc',
    ]);
}

function catalog_products(): ?array
{
    $rows = supabase_request('products', [
        'select' => '*,categories(name),listing_images(media_type)',
        'moderated_at' => 'is.null',
        'deletion_started_at' => 'is.null',
        'order' => 'id.desc',
    ]);

    if ($rows === null) {
        return null;
    }

    $sellers = profile_cards(array_column($rows, 'user_id'));
    return array_map(static fn (array $product): array => normalize_product($product, $sellers), $rows);
}

function catalog_product(int $id, bool $includeModerated = false): ?array
{
    $query = [
        'id' => 'eq.' . $id,
        'select' => '*,categories(name),listing_images(*)',
        'deletion_started_at' => 'is.null',
        'limit' => 1,
    ];
    if (!$includeModerated) {
        $query['moderated_at'] = 'is.null';
    }

    $rows = supabase_request('products', $query, serverOnly: $includeModerated);
    if ($rows === null || $rows === []) {
        return $rows;
    }

    $sellers = profile_cards([$rows[0]['user_id']], activeOnly: !$includeModerated);
    return normalize_product($rows[0], $sellers);
}

function normalize_product(array $product, array $sellers = []): array
{
    $product['category'] = $product['categories']['name'] ?? $product['category'] ?? 'Other';
    $seller = $sellers[(int) ($product['user_id'] ?? 0)] ?? null;
    if ($seller !== null) {
        $product['seller_name'] = $seller['name'];
        $product['seller_photo_url'] = $seller['photo_url'];
    }
    $mediaItems = is_array($product['listing_images'] ?? null) ? $product['listing_images'] : [];
    $product['has_video'] = false;
    foreach ($mediaItems as $item) {
        if (($item['media_type'] ?? 'image') === 'video') {
            $product['has_video'] = true;
            break;
        }
    }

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

/**
 * Validate uploaded media items against the signed-upload path rules.
 *
 * @return array{0: list<array{bucket: string, storage_path: string, image_url: string, media_type: string, is_primary: bool}>, 1: ?string}
 */
function validate_listing_media(int $userId, mixed $rawMedia): array
{
    if (!is_array($rawMedia) || $rawMedia === []) {
        return [[], 'Please upload at least 1 photo for your listing.'];
    }
    if (count($rawMedia) > MAX_LISTING_IMAGES + MAX_LISTING_VIDEOS) {
        return [[], 'Too many media files. Upload up to 10 photos and 1 video.'];
    }

    $imageCount = 0;
    $videoCount = 0;
    $primaryIndex = null;
    $validated = [];
    $seenPaths = [];

    foreach ($rawMedia as $item) {
        if (!is_array($item)) {
            return [[], 'Invalid media item format.'];
        }

        $mediaType = input_text($item, 'media_type');
        $storagePath = ltrim(input_text($item, 'storage_path'), '/');
        $isPrimary = !empty($item['is_primary']);

        if ($mediaType === 'image') {
            $bucket = 'listing-images';
            $imageCount++;
        } elseif ($mediaType === 'video') {
            $bucket = 'listing-videos';
            $isPrimary = false;
            $videoCount++;
        } else {
            return [[], 'Invalid media type.'];
        }

        if (!listing_media_path_matches($userId, $bucket, $storagePath) || isset($seenPaths[$storagePath])) {
            return [[], 'Invalid or duplicate uploaded media path.'];
        }
        $seenPaths[$storagePath] = true;

        if ($isPrimary && $primaryIndex === null) {
            $primaryIndex = count($validated);
        }

        $validated[] = [
            'bucket' => $bucket,
            'storage_path' => $storagePath,
            'image_url' => supabase_storage_public_url($bucket, $storagePath),
            'media_type' => $mediaType,
            'is_primary' => false,
        ];
    }

    if ($imageCount < 1) {
        return [[], 'Please upload at least 1 photo for your listing cover.'];
    }
    if ($imageCount > MAX_LISTING_IMAGES) {
        return [[], 'You can upload up to ' . MAX_LISTING_IMAGES . ' photos per listing.'];
    }
    if ($videoCount > MAX_LISTING_VIDEOS) {
        return [[], 'You can upload at most ' . MAX_LISTING_VIDEOS . ' video per listing.'];
    }

    if ($primaryIndex === null) {
        foreach ($validated as $index => $item) {
            if ($item['media_type'] === 'image') {
                $primaryIndex = $index;
                break;
            }
        }
    }
    $validated[$primaryIndex]['is_primary'] = true;

    return [$validated, null];
}

/**
 * @param list<array{bucket: string, storage_path: string}> $media
 */
function rollback_uploaded_media(int $ownerId, array $media): void
{
    $byBucket = [];
    foreach ($media as $item) {
        $byBucket[$item['bucket']][] = $item['storage_path'];
    }
    delete_unused_listing_objects($ownerId, $byBucket);
}

/**
 * @param list<array{bucket: string, storage_path: string, image_url: string, media_type: string, is_primary: bool}> $media
 */
function save_listing(array $user, int $categoryId, array $listing, array $media, ?int &$responseStatus, ?int $draftId): ?array
{
    $coverUrl = null;
    foreach ($media as $item) {
        if ($item['is_primary']) {
            $coverUrl = $item['image_url'];
            break;
        }
    }

    $product = [
        'user_id' => (int) $user['id'],
        'title' => $listing['title'],
        'price' => $listing['price'],
        'category_id' => $categoryId,
        'condition' => $listing['condition'],
        'location' => $listing['location'],
        'specs' => $listing['specs'],
        'description' => $listing['description'] !== '' ? $listing['description'] : 'No additional description provided.',
        'image' => $coverUrl,
        'seller_name' => $user['name'],
        'date_posted' => date('M d, Y'),
        'negotiable' => $listing['negotiable'],
    ];

    $galleryRows = [];
    $order = 1;
    foreach ($media as $item) {
        $galleryRows[] = [
            'image_url' => $item['image_url'],
            'storage_path' => $item['storage_path'],
            'media_type' => $item['media_type'],
            'is_primary' => $item['is_primary'],
            'display_order' => $order++,
            'alt_text' => $listing['title'],
        ];
    }

    $arguments = [
        'p_product' => $product,
        'p_media' => $galleryRows,
    ];
    if ($draftId !== null) {
        return supabase_request('rpc/publish_listing_draft', method: 'POST',
            body: $arguments + ['p_draft_id' => $draftId], responseStatus: $responseStatus);
    }
    return supabase_request('rpc/create_listing_with_media', method: 'POST',
        body: $arguments, responseStatus: $responseStatus);
}
