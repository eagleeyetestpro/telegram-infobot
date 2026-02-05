<?php
declare(strict_types=1);

namespace App;

function storage_path(string $file): string
{
    return __DIR__ . '/storage/' . $file;
}

function ensure_storage_file(string $file, array $default = []): void
{
    $path = storage_path($file);
    if (!is_file($path)) {
        file_put_contents($path, json_encode($default, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }
}

function read_json(string $file, array $default = []): array
{
    ensure_storage_file($file, $default);
    $path = storage_path($file);
    $content = file_get_contents($path);

    if ($content === false || $content === '') {
        return $default;
    }

    $decoded = json_decode($content, true);
    return is_array($decoded) ? $decoded : $default;
}

function write_json(string $file, array $data): void
{
    $path = storage_path($file);
    $tmp = $path . '.tmp';
    file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    rename($tmp, $path);
}

function now(): int
{
    return time();
}

function random_id(string $prefix): string
{
    return $prefix . '-' . bin2hex(random_bytes(4));
}
