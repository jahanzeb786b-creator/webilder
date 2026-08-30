<?php

declare(strict_types=1);

namespace App\Devices;

use App\Config;
use App\Support\Clock;
use App\Support\LogRepository;
use App\Support\UrlAllowlist;

/**
 * Executes device commands against real browser sessions. Only the background
 * worker calls into this class; HTTP requests just enqueue work.
 */
final class DeviceService
{
    public function __construct(
        private readonly DeviceRepository $devices = new DeviceRepository(),
        private readonly SessionManager $sessions = new SessionManager(),
        private readonly LogRepository $logs = new LogRepository(),
    ) {
    }

    public function start(Device $device): void
    {
        if (null !== $device->sessionId && $this->sessions->isAlive($device->sessionId)) {
            $this->devices->update($device->id, ['status' => 'idle', 'last_error' => null]);

            return;
        }

        $this->devices->update($device->id, ['status' => 'starting', 'last_error' => null]);
        try {
            $driver = $this->sessions->start($device);
            $this->devices->update($device->id, [
                'status' => 'idle',
                'session_id' => $driver->getSessionID(),
                'started_at' => Clock::nowMs(),
                'current_url' => null,
                'last_error' => null,
            ]);
            $this->logs->info(\sprintf('Session started (%s).', DeviceProfiles::label($device->profileId)), $device->id);
        } catch (\Throwable $exception) {
            $this->markError($device->id, 'Failed to start session: '.$exception->getMessage());
        }
    }

    public function stop(Device $device): void
    {
        if (null !== $device->sessionId) {
            $this->sessions->quit($device->sessionId);
        }
        $this->devices->update($device->id, [
            'status' => 'stopped',
            'session_id' => null,
            'started_at' => null,
            'current_url' => null,
            'load_time_ms' => null,
        ]);
        $this->logs->info('Session stopped.', $device->id);
    }

    public function restart(Device $device): void
    {
        $this->stop($device);
        $this->start($this->devices->findOrFail($device->id));
    }

    public function navigate(Device $device, string $url): void
    {
        $verdict = UrlAllowlist::check($url);
        if (!$verdict->ok) {
            $this->markError($device->id, $verdict->reason);
            $this->logs->error('Navigation blocked: '.$verdict->reason, $device->id);

            return;
        }

        if (null === $device->sessionId || !$this->sessions->isAlive($device->sessionId)) {
            $this->start($device);
            $device = $this->devices->findOrFail($device->id);
            if (null === $device->sessionId) {
                return;
            }
        }

        $cooldown = Config::launchCooldownMs();
        $sinceLast = null === $device->lastNavigationAt ? PHP_INT_MAX : Clock::nowMs() - $device->lastNavigationAt;
        if ($sinceLast < $cooldown) {
            usleep(($cooldown - $sinceLast) * 1000);
        }

        $this->devices->update($device->id, ['status' => 'loading', 'last_error' => null]);
        $startedAt = Clock::nowMs();
        try {
            $driver = $this->sessions->attach($device->sessionId);
            $driver->get($verdict->url);
            $loadTime = Clock::nowMs() - $startedAt;
            $this->devices->update($device->id, [
                'status' => 'ready',
                'current_url' => $driver->getCurrentURL(),
                'load_time_ms' => $loadTime,
                'last_navigation_at' => Clock::nowMs(),
                'navigation_count' => $device->navigationCount + 1,
                'last_error' => null,
            ]);
            $this->logs->info(\sprintf('Loaded %s in %d ms.', $verdict->url, $loadTime), $device->id);
        } catch (\Throwable $exception) {
            $this->markError($device->id, 'Navigation failed: '.$exception->getMessage());
            $this->logs->error('Navigation failed: '.$exception->getMessage(), $device->id);
        }
    }

    public function screenshot(Device $device): ?string
    {
        if (null === $device->sessionId) {
            return null;
        }
        $directory = Config::screenshotPath();
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $path = \sprintf('%s/%s.png', $directory, $device->id);
        try {
            $this->sessions->attach($device->sessionId)->takeScreenshot($path);

            return $path;
        } catch (\Throwable $exception) {
            $this->logs->warn('Screenshot failed: '.$exception->getMessage(), $device->id);

            return null;
        }
    }

    /**
     * Reconciles stored state with the driver: sessions that died out of band
     * are marked stopped so the dashboard never shows a phantom device.
     */
    public function reconcile(): void
    {
        foreach ($this->devices->all() as $device) {
            if (null === $device->sessionId || 'stopped' === $device->status) {
                continue;
            }
            if (!$this->sessions->isAlive($device->sessionId)) {
                $this->devices->update($device->id, [
                    'status' => 'error',
                    'session_id' => null,
                    'started_at' => null,
                    'last_error' => 'Browser session ended unexpectedly.',
                ]);
                $this->logs->warn('Browser session ended unexpectedly; marked for restart.', $device->id);
            }
        }
    }

    private function markError(string $deviceId, string $message): void
    {
        $this->devices->update($deviceId, ['status' => 'error', 'last_error' => $message]);
    }
}
