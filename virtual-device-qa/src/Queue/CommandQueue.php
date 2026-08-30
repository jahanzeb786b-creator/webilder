<?php

declare(strict_types=1);

namespace App\Queue;

use App\Database;
use App\Support\Clock;

/**
 * SQLite-backed work queue. API requests enqueue device commands and return
 * immediately; the background worker claims and executes them, so a fleet-wide
 * launch never blocks the dashboard.
 */
final class CommandQueue
{
    public const START = 'start';
    public const STOP = 'stop';
    public const RESTART = 'restart';
    public const NAVIGATE = 'navigate';
    public const SCREENSHOT = 'screenshot';

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $deviceId, string $action, array $payload = []): int
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO commands (device_id, action, payload, created_at) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$deviceId, $action, (string) json_encode($payload), Clock::nowMs()]);

        return (int) Database::connection()->lastInsertId();
    }

    /**
     * Atomically claims the next pending command.
     *
     * @return array<string, mixed>|null
     */
    public function claim(): ?array
    {
        $pdo = Database::connection();
        // BEGIN IMMEDIATE takes the write lock up front: a deferred transaction
        // that upgrades read->write returns SQLITE_BUSY without honouring
        // busy_timeout, which races the other workers.
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $row = $pdo->query('SELECT * FROM commands WHERE state = \'pending\' ORDER BY id ASC LIMIT 1')->fetch();
            if (!\is_array($row)) {
                $pdo->exec('COMMIT');

                return null;
            }
            $update = $pdo->prepare(
                'UPDATE commands SET state = \'running\', claimed_at = ?, attempts = attempts + 1 WHERE id = ? AND state = \'pending\''
            );
            $update->execute([Clock::nowMs(), $row['id']]);
            $claimed = $update->rowCount() > 0;
            $pdo->exec('COMMIT');

            return $claimed ? $row : null;
        } catch (\Throwable $exception) {
            $pdo->exec('ROLLBACK');

            throw $exception;
        }
    }

    public function complete(int $id): void
    {
        $statement = Database::connection()->prepare(
            'UPDATE commands SET state = \'done\', completed_at = ?, error = NULL WHERE id = ?'
        );
        $statement->execute([Clock::nowMs(), $id]);
    }

    public function fail(int $id, string $error): void
    {
        $statement = Database::connection()->prepare(
            'UPDATE commands SET state = \'failed\', completed_at = ?, error = ? WHERE id = ?'
        );
        $statement->execute([Clock::nowMs(), $error, $id]);
    }

    public function pendingCount(): int
    {
        return (int) Database::connection()
            ->query('SELECT COUNT(*) FROM commands WHERE state IN (\'pending\', \'running\')')
            ->fetchColumn();
    }

    public function pruneCompleted(int $olderThanMs = 3600000): void
    {
        $statement = Database::connection()->prepare(
            'DELETE FROM commands WHERE state IN (\'done\', \'failed\') AND completed_at < ?'
        );
        $statement->execute([Clock::nowMs() - $olderThanMs]);
    }
}
