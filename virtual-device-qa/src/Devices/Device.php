<?php

declare(strict_types=1);

namespace App\Devices;

use App\Support\Clock;

final class Device
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $profileId,
        public readonly string $locale,
        public readonly string $timezoneId,
        public readonly string $status,
        public readonly ?string $sessionId,
        public readonly ?string $currentUrl,
        public readonly ?string $lastError,
        public readonly ?int $startedAt,
        public readonly ?int $lastNavigationAt,
        public readonly int $navigationCount,
        public readonly ?int $loadTimeMs,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['id'],
            (string) $row['name'],
            (string) $row['profile_id'],
            (string) $row['locale'],
            (string) $row['timezone_id'],
            (string) $row['status'],
            isset($row['session_id']) ? (string) $row['session_id'] : null,
            isset($row['current_url']) ? (string) $row['current_url'] : null,
            isset($row['last_error']) ? (string) $row['last_error'] : null,
            isset($row['started_at']) ? (int) $row['started_at'] : null,
            isset($row['last_navigation_at']) ? (int) $row['last_navigation_at'] : null,
            (int) $row['navigation_count'],
            isset($row['load_time_ms']) ? (int) $row['load_time_ms'] : null,
        );
    }

    public function isRunning(): bool
    {
        return !\in_array($this->status, ['stopped', 'starting'], true) && null !== $this->sessionId;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $profile = DeviceProfiles::exists($this->profileId) ? DeviceProfiles::get($this->profileId) : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'profileId' => $this->profileId,
            'profileLabel' => DeviceProfiles::label($this->profileId),
            'viewport' => null === $profile ? null : ['width' => $profile['width'], 'height' => $profile['height']],
            'userAgent' => $profile['userAgent'] ?? null,
            'locale' => $this->locale,
            'timezoneId' => $this->timezoneId,
            'status' => $this->status,
            'currentUrl' => $this->currentUrl,
            'lastError' => $this->lastError,
            'startedAt' => $this->startedAt,
            'sessionDurationMs' => null === $this->startedAt ? 0 : max(0, Clock::nowMs() - $this->startedAt),
            'lastNavigationAt' => $this->lastNavigationAt,
            'navigationCount' => $this->navigationCount,
            'loadTimeMs' => $this->loadTimeMs,
        ];
    }
}
