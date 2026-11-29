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
function supabase_request(string $resource, array $query = [], string $method = 'GET', ?array $body = null): ?array
{
    $baseUrl = env('SUPABASE_URL');
    $privateResources = ['users', 'pending_registrations', 'rpc/issue_registration_code', 'rpc/verify_registration_code'];
    $isPrivate = in_array($resource, $privateResources, true);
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
