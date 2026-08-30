<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Devices\DeviceRepository;
use App\Http\Request;
use App\Http\Response;
use App\Queue\CommandQueue;
use App\Support\LogRepository;
use App\Support\Settings;
use App\Support\UrlAllowlist;

final class TargetController
{
    public function __construct(
        private readonly DeviceRepository $devices = new DeviceRepository(),
        private readonly CommandQueue $queue = new CommandQueue(),
        private readonly LogRepository $logs = new LogRepository(),
    ) {
    }

    public function show(Request $request): void
    {
        unset($request);
        Response::json(['targetUrl' => Settings::get(Settings::TARGET_URL)]);
    }

    public function update(Request $request): void
    {
        $url = $request->input('url');
        $verdict = UrlAllowlist::check($url);
        if (!$verdict->ok) {
            Response::error($verdict->reason, 422);

            return;
        }

        Settings::set(Settings::TARGET_URL, $verdict->url);
        $this->logs->info(\sprintf('Target URL set to %s.', $verdict->url), null, $request->actor());
        Response::json(['targetUrl' => $verdict->url]);
    }

    /**
     * Dispatches the current target to every device in the fleet. Each device
     * performs a single ordinary page load in its own isolated browser session.
     */
    public function launch(Request $request): void
    {
        $url = $request->input('url', (string) Settings::get(Settings::TARGET_URL, ''));
        $verdict = UrlAllowlist::check($url);
        if (!$verdict->ok) {
            Response::error($verdict->reason, 422);

            return;
        }
        Settings::set(Settings::TARGET_URL, $verdict->url);

        $devices = $this->devices->all();
        if ([] === $devices) {
            Response::error('No devices in the fleet. Create at least one device first.', 409);

            return;
        }

        foreach ($devices as $device) {
            $this->queue->push($device->id, CommandQueue::NAVIGATE, ['url' => $verdict->url]);
        }

        $this->logs->info(
            \sprintf('Launch dispatched to %d device(s): %s', \count($devices), $verdict->url),
            null,
            $request->actor()
        );
        Response::json(['ok' => true, 'queued' => \count($devices), 'targetUrl' => $verdict->url]);
    }
}
