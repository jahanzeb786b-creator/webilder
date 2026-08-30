<?php

declare(strict_types=1);

namespace App\Devices;

use App\Database;
use App\Support\Clock;

final class DeviceRepository
{
    public function create(string $name, string $profileId, string $locale, string $timezoneId): Device
    {
        $id = 'dev_'.bin2hex(random_bytes(6));
        $now = Clock::nowMs();
        $statement = Database::connection()->prepare(
            'INSERT INTO devices (id, name, profile_id, locale, timezone_id, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, \'stopped\', ?, ?)'
        );
        $statement->execute([$id, $name, $profileId, $locale, $timezoneId, $now, $now]);

        return $this->findOrFail($id);
    }

    /**
     * @return list<Device>
     */
    public function all(): array
    {
        $rows = Database::connection()->query('SELECT * FROM devices ORDER BY created_at ASC')->fetchAll();

        return array_map(static fn (array $row): Device => Device::fromRow($row), $rows);
    }

    public function find(string $id): ?Device
    {
        $statement = Database::connection()->prepare('SELECT * FROM devices WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return \is_array($row) ? Device::fromRow($row) : null;
    }

    public function findOrFail(string $id): Device
    {
        $device = $this->find($id);
        if (null === $device) {
            throw new \RuntimeException(\sprintf('Device "%s" not found.', $id));
        }

        return $device;
    }

    public function count(): int
    {
        return (int) Database::connection()->query('SELECT COUNT(*) FROM devices')->fetchColumn();
    }

    /**
     * @return list<Device>
     */
    public function running(): array
    {
        return array_values(array_filter($this->all(), static fn (Device $device): bool => $device->isRunning()));
    }

    /**
     * @param array<string, scalar|null> $fields
     */
    public function update(string $id, array $fields): void
    {
        $fields['updated_at'] = Clock::nowMs();
        $assignments = implode(', ', array_map(static fn (string $key): string => $key.' = ?', array_keys($fields)));
        $statement = Database::connection()->prepare(\sprintf('UPDATE devices SET %s WHERE id = ?', $assignments));
        $statement->execute([...array_values($fields), $id]);
    }

    public function delete(string $id): void
    {
        $statement = Database::connection()->prepare('DELETE FROM devices WHERE id = ?');
        $statement->execute([$id]);
    }
}
