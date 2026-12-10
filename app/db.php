<?php
declare(strict_types=1);

final class Environment
{
    /** @var array<string, string> */
    private array $local = [];

    public function __construct(string $path)
    {
        if (!is_readable($path)) {
            return;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (!preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=(.*)$/', $line, $parts)) {
                continue;
            }

            $value = trim($parts[2]);
            if (preg_match('/^(["\x27])(.*)\1(?:\s+#.*)?$/', $value, $quoted)) {
                $this->local[$parts[1]] = $quoted[2];
                continue;
            }

            $this->local[$parts[1]] = preg_replace('/(?:^|\s+)#.*$/', '', $value);
        }
    }

    public function get(string $name): ?string
    {
        $value = getenv($name);
        if ($value === false) {
            $value = $this->local[$name] ?? '';
        }

        return $value === '' ? null : $value;
    }
}

function env(string $name): ?string
{
    static $environment;
    $environment ??= new Environment(dirname(__DIR__) . '/.env');

    return $environment->get($name);
}

final class SupabaseNotConfigured extends RuntimeException
{
}

/**
 * @param array<string, int|string> $query
 */
function supabase_request(
    string $resource,
    array $query = [],
    string $method = 'GET',
    ?array $body = null,
    bool $serverOnly = false,
    ?int &$responseStatus = null
): ?array {
    $responseStatus = null;
    $baseUrl = env('SUPABASE_URL');
    $method = strtoupper($method);
    $privateResources = [
        'users', 'roles', 'pending_registrations', 'inquiries', 'messages',
        'rpc/issue_registration_code', 'rpc/verify_registration_code',
    ];
    $isPrivate = $serverOnly || in_array($resource, $privateResources, true)
        || !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
    $keySetting = $isPrivate ? 'SUPABASE_SECRET_KEY' : 'SUPABASE_KEY';
    $key = env($keySetting);
    if ($baseUrl === null || $key === null) {
        throw new SupabaseNotConfigured('Set SUPABASE_URL and ' . $keySetting . '.');
    }

    $url = rtrim($baseUrl, '/') . '/rest/v1/' . $resource;
    if ($query !== []) {
        $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    $headers = [
        'apikey: ' . $key,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ];

    // Legacy project keys are JWTs and carry their PostgREST role in the token.
    if (str_starts_with($key, 'eyJ')) {
        $headers[] = 'Authorization: Bearer ' . $key;
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ];
    if ($body !== null) {
        $json = json_encode($body);
        if ($json === false) {
            return null;
        }
        $options[CURLOPT_POSTFIELDS] = $json;
    }

    $request = curl_init($url);
    if ($request === false) {
        return null;
    }
    curl_setopt_array($request, $options);
    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($response !== false) {
        $responseStatus = $status;
    }

    if ($response === false || $status < 200 || $status >= 300) {
        if ($isPrivate) {
            error_log("RigMarket PH: Supabase {$resource} request failed (HTTP {$status}).");
        }
        return null;
    }

    $decoded = json_decode($response, true);

    return is_array($decoded) ? $decoded : null;
}

function supabase_insert(string $table, array $data): ?array
{
    return supabase_request($table, method: 'POST', body: $data)[0] ?? null;
}

function supabase_storage_path_encode(string $path): string
{
    return implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
}

function supabase_storage_public_url(string $bucket, string $path): string
{
    $baseUrl = env('SUPABASE_URL');
    if ($baseUrl === null) {
        throw new SupabaseNotConfigured('Set SUPABASE_URL.');
    }

    return rtrim($baseUrl, '/') . '/storage/v1/object/public/' . rawurlencode($bucket) . '/' . supabase_storage_path_encode($path);
}

function supabase_storage_upload(string $bucket, string $path, string $contents, string $mime): bool
{
    $baseUrl = env('SUPABASE_URL');
    $key = env('SUPABASE_SECRET_KEY');
    if ($baseUrl === null || $key === null) {
        throw new SupabaseNotConfigured('Set SUPABASE_URL and SUPABASE_SECRET_KEY.');
    }

    $url = rtrim($baseUrl, '/') . '/storage/v1/object/' . rawurlencode($bucket) . '/' . supabase_storage_path_encode($path);
    $headers = ['apikey: ' . $key, 'Content-Type: ' . $mime];
    if (str_starts_with($key, 'eyJ')) {
        $headers[] = 'Authorization: Bearer ' . $key;
    }

    $request = curl_init($url);
    if ($request === false) {
        return false;
    }
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $contents,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    return $response !== false && $status >= 200 && $status < 300;
}

/**
 * Issue a short-lived signed upload URL for direct browser-to-Supabase PUT upload.
 *
 * @return array{upload_url: string, public_url: string, bucket: string, storage_path: string}|null
 */
function supabase_storage_sign_upload(string $bucket, string $path): ?array
{
    $baseUrl = env('SUPABASE_URL');
    $key = env('SUPABASE_SECRET_KEY');
    if ($baseUrl === null || $key === null) {
        throw new SupabaseNotConfigured('Set SUPABASE_URL and SUPABASE_SECRET_KEY.');
    }

    $encodedPath = supabase_storage_path_encode($path);
    $url = rtrim($baseUrl, '/') . '/storage/v1/object/upload/sign/' . rawurlencode($bucket) . '/' . $encodedPath;

    $headers = [
        'apikey: ' . $key,
        'Content-Type: application/json',
    ];
    if (str_starts_with($key, 'eyJ')) {
        $headers[] = 'Authorization: Bearer ' . $key;
    }

    $request = curl_init($url);
    if ($request === false) {
        return null;
    }

    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => '{}',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($response === false || $status < 200 || $status >= 300) {
        error_log("RigMarket PH: Supabase Storage sign upload failed for {$bucket}/{$path} (HTTP {$status}).");
        return null;
    }

    $decoded = json_decode($response, true);
    $signedUrl = is_array($decoded) ? ($decoded['url'] ?? null) : null;
    if (!is_string($signedUrl) || $signedUrl === '') {
        return null;
    }

    if (str_starts_with($signedUrl, 'http://') || str_starts_with($signedUrl, 'https://')) {
        $fullUploadUrl = $signedUrl;
    } elseif (str_starts_with($signedUrl, '/storage/v1/')) {
        $fullUploadUrl = rtrim($baseUrl, '/') . $signedUrl;
    } else {
        $fullUploadUrl = rtrim($baseUrl, '/') . '/storage/v1/' . ltrim($signedUrl, '/');
    }

    return [
        'upload_url' => $fullUploadUrl,
        'public_url' => supabase_storage_public_url($bucket, $path),
        'bucket' => $bucket,
        'storage_path' => ltrim($path, '/'),
    ];
}

/**
 * Delete uploaded objects from a Supabase Storage bucket (used for rollback on failure).
 *
 * @param list<string> $paths
 */
function supabase_storage_delete(string $bucket, array $paths): bool
{
    if ($paths === []) {
        return true;
    }

    $baseUrl = env('SUPABASE_URL');
    $key = env('SUPABASE_SECRET_KEY');
    if ($baseUrl === null || $key === null) {
        return false;
    }

    $url = rtrim($baseUrl, '/') . '/storage/v1/object/' . rawurlencode($bucket);
    $headers = [
        'apikey: ' . $key,
        'Content-Type: application/json',
    ];
    if (str_starts_with($key, 'eyJ')) {
        $headers[] = 'Authorization: Bearer ' . $key;
    }

    $payload = json_encode(['prefixes' => array_values($paths)]);
    if ($payload === false) {
        return false;
    }

    $request = curl_init($url);
    if ($request === false) {
        return false;
    }

    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);

    return $response !== false && $status >= 200 && $status < 300;
}

function get_pdo_connection(): PDO
{
    $host = env('SUPABASE_DB_HOST');
    $port = env('SUPABASE_DB_PORT');
    $database = env('SUPABASE_DB_NAME');
    $user = env('SUPABASE_DB_USER');
    $password = env('SUPABASE_DB_PASSWORD');

    if ($host === null || $port === null || $database === null || $user === null || $password === null) {
        throw new SupabaseNotConfigured('Set all SUPABASE_DB_* settings for direct PostgreSQL access.');
    }

    $dsn = "pgsql:host={$host};port={$port};dbname={$database};sslmode=require";

    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
