<?php

declare(strict_types=1);

/**
 * Normalises PostgreSQL timestamptz strings ("2026-12-18 16:28:04.07+07")
 * into ISO 8601 ("2026-12-18T16:28:04.07+07:00") so browsers (incl. Safari)
 * parse them reliably. Only touches values under known time-field keys, so
 * user-supplied message bodies are never rewritten.
 */
final class TimeIso
{
    private const TIME_KEYS = [
        'created_at', 'last_at', 'expires_at', 'server_time', 'modified', 'time',
    ];

    private const PATTERN = '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(\.\d+)?([+-]\d{2})(:?\d{2})?$/';

    public static function normalize(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::normalize($value);
            } elseif (is_string($value) && in_array((string) $key, self::TIME_KEYS, true)) {
                $data[$key] = self::toIso($value);
            }
        }
        return $data;
    }

    private static function toIso(string $value): string
    {
        if (!preg_match(self::PATTERN, $value, $m)) {
            return $value;
        }
        $offset = $m[4];
        $minutes = $m[5] ?? ':00';
        if ($minutes !== '' && $minutes[0] !== ':') {
            $minutes = ':' . $minutes;
        }
        return $m[1] . 'T' . $m[2] . ($m[3] ?? '') . $offset . $minutes;
    }
}