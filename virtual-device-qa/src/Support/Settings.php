<?php

declare(strict_types=1);

namespace App\Support;

use App\Database;

final class Settings
{
    public const TARGET_URL = 'target_url';

    public static function get(string $key, ?string $default = null): ?string
    {
        $statement = Database::connection()->prepare('SELECT value FROM settings WHERE key = ?');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();

        return false === $value ? $default : (string) $value;
    }

    public static function set(string $key, string $value): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value'
        );
        $statement->execute([$key, $value]);
    }
}
