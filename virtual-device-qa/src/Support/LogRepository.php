<?php

declare(strict_types=1);

namespace App\Support;

use App\Database;

final class LogRepository
{
    public function write(string $level, string $message, ?string $deviceId = null, ?string $actor = null): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO logs (ts, level, device_id, actor, message) VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([Clock::nowMs(), $level, $deviceId, $actor, $message]);
    }

    public function info(string $message, ?string $deviceId = null, ?string $actor = null): void
    {
        $this->write('info', $message, $deviceId, $actor);
    }

    public function warn(string $message, ?string $deviceId = null, ?string $actor = null): void
    {
        $this->write('warn', $message, $deviceId, $actor);
    }

    public function error(string $message, ?string $deviceId = null, ?string $actor = null): void
    {
        $this->write('error', $message, $deviceId, $actor);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 200, int $afterId = 0): array
    {
        $limit = max(1, min($limit, 1000));
        $statement = Database::connection()->prepare(
            'SELECT * FROM logs WHERE id > ? ORDER BY id DESC LIMIT '.$limit
        );
        $statement->execute([$afterId]);
        $rows = array_reverse($statement->fetchAll());

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'ts' => (int) $row['ts'],
            'level' => (string) $row['level'],
            'deviceId' => isset($row['device_id']) ? (string) $row['device_id'] : null,
            'actor' => isset($row['actor']) ? (string) $row['actor'] : null,
            'message' => (string) $row['message'],
        ], $rows);
    }

    /** Keeps the activity log bounded so long-running fleets do not grow the DB without limit. */
    public function prune(int $keep = 5000): void
    {
        $statement = Database::connection()->prepare(
            'DELETE FROM logs WHERE id <= (SELECT MAX(id) FROM logs) - ?'
        );
        $statement->execute([$keep]);
    }
}
