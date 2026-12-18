<?php

declare(strict_types=1);

/**
 * Validasi & sanitasi dasar untborder message body.
 */
final class Validator
{
    public static function requiredString(mixed $value, string $field, int $max): string
    {
        if (!is_string($value)) {
            Response::error("$field harus berupa teks.", 422);
        }
        $value = trim($value);
        if ($value === '') {
            Response::error("$field wajib diisi.", 422);
        }
        if (mb_strlen($value) > $max) {
            Response::error("$field maksimal $max karakter.", 422);
        }
        return $value;
    }

    public static function uuid(mixed $value, string $field): string
    {
        $value = is_string($value) ? trim($value) : '';
        if (!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $value)) {
            Response::error("$field bukan UUID valid.", 422);
        }
        return $value;
    }
}