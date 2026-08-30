<?php

declare(strict_types=1);

use App\Config;
use App\Database;
use App\Devices\DeviceRepository;
use App\Devices\DeviceService;
use App\Queue\CommandQueue;
use App\Support\LogRepository;

require __DIR__.'/../vendor/autoload.php';

Config::instance();
Database::migrate();

$queue = new CommandQueue();
$devices = new DeviceRepository();
$service = new DeviceService();
$logs = new LogRepository();

$slot = (int) ($argv[1] ?? 0);
fwrite(STDOUT, \sprintf("[worker %d] started, polling %s\n", $slot, Config::chromedriverUrl()));

$running = true;
if (\function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running): void { $running = false; });
    pcntl_signal(SIGINT, static function () use (&$running): void { $running = false; });
}

$lastReconcile = 0;
$lastPrune = 0;

while ($running) {
    try {
        $command = $queue->claim();
    } catch (Throwable $exception) {
        // Transient storage contention must never take a worker down.
        fwrite(STDERR, sprintf("[worker %d] claim failed: %s\n", $slot, $exception->getMessage()));
        usleep(500000);
        continue;
    }

    if (null === $command) {
        $now = time();
        if ($now - $lastReconcile >= 10) {
            $service->reconcile();
            $lastReconcile = $now;
        }
        if ($now - $lastPrune >= 300) {
            $queue->pruneCompleted();
            $logs->prune();
            $lastPrune = $now;
        }
        usleep(250000);
        continue;
    }

    $id = (int) $command['id'];
    $action = (string) $command['action'];
    $deviceId = (string) $command['device_id'];
    $payload = json_decode((string) $command['payload'], true);
    $payload = \is_array($payload) ? $payload : [];

    try {
        $device = $devices->find($deviceId);
        if (null === $device) {
            $queue->fail($id, 'Device no longer exists.');
            continue;
        }

        match ($action) {
            CommandQueue::START => $service->start($device),
            CommandQueue::STOP => $service->stop($device),
            CommandQueue::RESTART => $service->restart($device),
            CommandQueue::NAVIGATE => $service->navigate($device, (string) ($payload['url'] ?? '')),
            CommandQueue::SCREENSHOT => (static function () use ($service, $device): void {
                $service->screenshot($device);
            })(),
            default => throw new RuntimeException(\sprintf('Unknown action "%s".', $action)),
        };

        $queue->complete($id);
    } catch (Throwable $exception) {
        $queue->fail($id, $exception->getMessage());
        $logs->error(\sprintf('Command "%s" failed: %s', $action, $exception->getMessage()), $deviceId);
    }
}

fwrite(STDOUT, \sprintf("[worker %d] shutting down\n", $slot));
