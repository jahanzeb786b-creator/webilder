<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * Thin PDO/SQLite wrapper. SQLite is used so the API workers, the SSE stream
 * and the background command worker all share one consistent view of state.
 */
final class Database
{
    private static ?\PDO $pdo = null;

    public static function connection(): \PDO
    {
        if (null !== self::$pdo) {
            return self::$pdo;
        }

        $path = Config::databasePath();
        $directory = \dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $pdo = new \PDO('sqlite:'.$path, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA foreign_keys = ON');

        return self::$pdo = $pdo;
    }

    public static function migrate(): void
    {
        $pdo = self::connection();
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS users (
                id            TEXT PRIMARY KEY,
                username      TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role          TEXT NOT NULL CHECK (role IN ('admin', 'viewer')),
                created_at    INTEGER NOT NULL
            );
        SQL);

        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS devices (
                id                 TEXT PRIMARY KEY,
                name               TEXT NOT NULL,
                profile_id         TEXT NOT NULL,
                locale             TEXT NOT NULL DEFAULT 'en-US',
                timezone_id        TEXT NOT NULL DEFAULT 'UTC',
                status             TEXT NOT NULL DEFAULT 'stopped',
                session_id         TEXT,
                current_url        TEXT,
                last_error         TEXT,
                started_at         INTEGER,
                last_navigation_at INTEGER,
                navigation_count   INTEGER NOT NULL DEFAULT 0,
                load_time_ms       INTEGER,
                created_at         INTEGER NOT NULL,
                updated_at         INTEGER NOT NULL
            );
        SQL);

        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS commands (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                device_id    TEXT NOT NULL,
                action       TEXT NOT NULL,
                payload      TEXT NOT NULL DEFAULT '{}',
                state        TEXT NOT NULL DEFAULT 'pending',
                attempts     INTEGER NOT NULL DEFAULT 0,
                error        TEXT,
                created_at   INTEGER NOT NULL,
                claimed_at   INTEGER,
                completed_at INTEGER
            );
        SQL);
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commands_state ON commands (state, id)');

        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS logs (
                id        INTEGER PRIMARY KEY AUTOINCREMENT,
                ts        INTEGER NOT NULL,
                level     TEXT NOT NULL,
                device_id TEXT,
                actor     TEXT,
                message   TEXT NOT NULL
            );
        SQL);
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_logs_id ON logs (id DESC)');

        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS settings (
                key   TEXT PRIMARY KEY,
                value TEXT NOT NULL
            );
        SQL);
    }
}
