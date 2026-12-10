<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const PROFILE_NAME_MAX_LENGTH = 100;
const PROFILE_PHOTO_MAX_BYTES = 2 * 1024 * 1024;
const PROFILE_PHOTO_BUCKET = 'website-images';

function profile_photo_path_is_owned(int $userId, ?string $path): bool
{
    return $path !== null
        && preg_match('~\Aprofiles/' . $userId . '/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $path) === 1;
}

function profile_photo_url(int $userId, ?string $path): ?string
{
    return profile_photo_path_is_owned($userId, $path) ? supabase_storage_public_url(PROFILE_PHOTO_BUCKET, $path) : null;
}

function profile_photo_csp_source(): ?string
{
    try {
        $source = supabase_storage_public_url(PROFILE_PHOTO_BUCKET, 'profiles/');
    } catch (SupabaseNotConfigured) {
        return null;
    }

    // A trailing slash restricts the CSP source to this folder and its descendants.
    return preg_match('~\Ahttps?://(?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::[0-9]{1,5})?(?:/[a-z0-9._%-]+)*/\z~i', $source) === 1
        ? $source
        : null;
}

function profile_cards(array $userIds, bool $activeOnly = true): array
{
    $ids = array_unique(array_filter(array_map('intval', $userIds), static fn (int $id): bool => $id > 0));
    $profiles = [];
    foreach (array_chunk($ids, 200) as $chunk) {
        $query = ['id' => 'in.(' . implode(',', $chunk) . ')', 'select' => 'id,name,profile_photo_path'];
        if ($activeOnly) {
            $query['account_status'] = 'eq.Active';
        }
        foreach (supabase_request('users', $query) ?? [] as $account) {
            $id = (int) $account['id'];
            $profiles[$id] = ['name' => $account['name'], 'photo_url' => profile_photo_url($id, $account['profile_photo_path'])];
        }
    }

    return $profiles;
}

function profile_photo_for_response(array $item): array
{
    $item['photo_url'] = profile_photo_url((int) ($item['avatar_user_id'] ?? 0), $item['avatar_photo_path'] ?? null);
    unset($item['avatar_user_id'], $item['avatar_photo_path']);

    return $item;
}

function save_profile(int $userId, int $sessionVersion, ?string $oldPhoto, string $name, array $photo): ?string
{
    if (preg_match('/\A[^\p{Cc}]{1,' . PROFILE_NAME_MAX_LENGTH . '}\z/u', $name) !== 1
        || preg_match('/[^\p{White_Space}\p{Cf}]/u', $name) !== 1) {
        return 'Enter a display name of up to 100 characters.';
    }

    $changes = ['name' => $name];
    $filter = [
        'id' => 'eq.' . $userId,
        'session_version' => 'eq.' . $sessionVersion,
        'account_status' => 'in.(Active,Suspended)',
        'select' => 'id',
    ];
    $newPhoto = null;

    $uploadError = $photo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        $file = $photo['tmp_name'] ?? null;
        if ($uploadError !== UPLOAD_ERR_OK || !is_string($file) || !is_uploaded_file($file)
            || ($photo['size'] ?? 0) < 1 || $photo['size'] > PROFILE_PHOTO_MAX_BYTES) {
            return 'Choose a profile photo up to 2 MB.';
        }

        $mime = (@getimagesize($file) ?: [])['mime'] ?? null;
        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if ($extension === null) {
            return 'Choose a JPG, PNG, or WebP image.';
        }

        $contents = file_get_contents($file);
        if (!is_string($contents)) {
            return 'Could not read the photo. Please try again.';
        }
        $newPhoto = 'profiles/' . $userId . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (!supabase_storage_upload(PROFILE_PHOTO_BUCKET, $newPhoto, $contents, $mime)) {
            supabase_storage_delete(PROFILE_PHOTO_BUCKET, [$newPhoto]);
            throw new RuntimeException('Could not upload the profile photo.');
        }
        $changes['profile_photo_path'] = $newPhoto;
        $filter['profile_photo_path'] = $oldPhoto === null ? 'is.null' : 'eq.' . $oldPhoto;
    }

    $status = null;
    $updated = supabase_request('users', $filter, 'PATCH', $changes, responseStatus: $status);
    if (empty($updated[0]['id'])) {
        // An interrupted response can still be a successful write. Preserve its photo.
        if ($newPhoto !== null && ($updated === [] || ($status >= 400 && $status < 500))) {
            supabase_storage_delete(PROFILE_PHOTO_BUCKET, [$newPhoto]);
        }
        if ($updated === []) {
            return 'Your profile changed in another session. Reload the page and try again.';
        }
        throw new RuntimeException('Could not save the profile.');
    }

    if ($newPhoto !== null && profile_photo_path_is_owned($userId, $oldPhoto)) {
        supabase_storage_delete(PROFILE_PHOTO_BUCKET, [$oldPhoto]);
    }

    return null;
}
