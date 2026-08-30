<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Config;
use App\Devices\Device;
use App\Devices\DeviceProfiles;
use App\Devices\DeviceRepository;
use App\Http\Request;
use App\Http\Response;
use App\Queue\CommandQueue;
use App\Support\LogRepository;
use App\Support\Settings;

final class StateController
{
    public function __construct(
        private readonly DeviceRepository $devices = new DeviceRepository(),
        private readonly LogRepository $logs = new LogRepository(),
        private readonly CommandQueue $queue = new CommandQueue(),
    ) {
    }

    public function show(Request $request): void
    {
        Response::json($this->snapshot($request->queryInt('afterLogId', 0)));
    }

    /**
     * Server-Sent Events stream. EventSource reconnects on its own, which gives
     * the dashboard automatic reconnection with no client-side retry logic.
     */
    public function stream(Request $request): void
    {
        set_time_limit(0);
        ignore_user_abort(false);
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        $afterLogId = $request->queryInt('afterLogId', 0);
        $deadline = time() + 300; // Recycle the worker every 5 minutes; the client reconnects.
        $lastPayload = '';

        while (time() < $deadline) {
            if (connection_aborted()) {
                return;
            }

            $snapshot = $this->snapshot($afterLogId);
            foreach ($snapshot['logs'] as $entry) {
                $afterLogId = max($afterLogId, (int) $entry['id']);
            }

            $payload = (string) json_encode($snapshot, JSON_UNESCAPED_SLASHES);
            // Suppress duplicate frames unless there are fresh log lines.
            if ($payload !== $lastPayload || [] !== $snapshot['logs']) {
                echo 'event: state'."\n";
                echo 'data: '.$payload."\n\n";
                flush();
                $lastPayload = $payload;
            }

            usleep(1000000);
        }

        echo "event: reconnect\ndata: {}\n\n";
        flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(int $afterLogId): array
    {
        $devices = $this->devices->all();
        $byStatus = [];
        foreach ($devices as $device) {
            $byStatus[$device->status] = ($byStatus[$device->status] ?? 0) + 1;
        }

        return [
            'devices' => array_map(static fn (Device $device): array => $device->toArray(), $devices),
            'logs' => $this->logs->recent(150, $afterLogId),
            'targetUrl' => Settings::get(Settings::TARGET_URL),
            'stats' => [
                'total' => \count($devices),
                'running' => \count(array_filter($devices, static fn (Device $d): bool => $d->isRunning())),
                'byStatus' => $byStatus,
                'pendingCommands' => $this->queue->pendingCount(),
            ],
            'limits' => [
                'maxDevices' => Config::maxDevices(),
            ],
            'allowedDomains' => Config::allowedDomains(),
            'profiles' => array_map(
                static fn (string $id, array $profile): array => [
                    'id' => $id,
                    'label' => $profile['label'],
                    'width' => $profile['width'],
                    'height' => $profile['height'],
                    'mobile' => $profile['mobile'],
                ],
                array_keys(DeviceProfiles::all()),
                array_values(DeviceProfiles::all())
            ),
            'serverTime' => (int) round(microtime(true) * 1000),
        ];
    }
}
