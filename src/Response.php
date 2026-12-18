<?php

declare(strict_types=1);

/**
 * Simple JSON response + request helpers.
 */
final class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(TimeIso::normalize($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, mixed $extra = null): never
    {
        $payload = ['error' => $message];
        if ($extra !== null) {
            $payload['details'] = $extra;
        }
        self::json($payload, $status);
    }

    /** @return array<string,mixed> */
    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::error('Body JSON tidak valid.', 400);
        }
        return $decoded;
    }
}