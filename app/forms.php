<?php
declare(strict_types=1);

function input_text(array $input, string $name, string $default = ''): string
{
    $value = $input[$name] ?? $default;

    return is_scalar($value) ? trim((string) $value) : $default;
}

function inquiry_from_input(array $input, bool $fallback = false): array
{
    return [
        'name' => input_text($input, 'name'),
        'email' => input_text($input, 'email'),
        'category' => input_text($input, 'category', $fallback ? 'General Inquiry' : ''),
        'issue' => input_text($input, 'issue') ?: ($fallback ? 'General' : ''),
        'message' => input_text($input, 'message', $fallback ? input_text($input, 'inquiry') : ''),
    ];
}
