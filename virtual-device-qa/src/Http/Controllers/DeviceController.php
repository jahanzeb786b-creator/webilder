<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Config;
use App\Devices\DeviceProfiles;
use App\Devices\DeviceRepository;
use App\Devices\SessionManager;
use App\Http\Request;
use App\Http\Response;
use App\Queue\CommandQueue;
use App\Support\LogRepository;

final class DeviceController
{
    public function __construct(
        private readonly DeviceRepository $devices = new DeviceRepository(),
        private readonly CommandQueue $queue = new CommandQueue(),
        private readonly LogRepository $logs = new LogRepository(),
        private readonly SessionManager $sessions = new SessionManager(),
    ) {
    }

    public function index(Request $request): void
    {
        unset($request);
        Response::json([
            'devices' => array_map(
                static fn ($device): array => $device->toArray(),
                $this->devices->all()
            ),
        ]);
    }

    public function store(Request $request): void
    {
        $count = max(1, min((int) ($request->body['count'] ?? 1), Config::maxDevices()));
        $profileId = $request->input('profileId', DeviceProfiles::defaultId());
        if (!DeviceProfiles::exists($profileId)) {
            Response::error(\sprintf('Unknown device profile "%s".', $profileId), 422);

            return;
        }

        $existing = $this->devices->count();
        if ($existing + $count > Config::maxDevices()) {
            Response::error(\sprintf(
                'Fleet limit reached: %d of %d devices already exist. Raise MAX_DEVICES only if your hardware and test plan justify it.',
                $existing,
                Config::maxDevices()
            ), 409);

            return;
        }

        $locale = $request->input('locale', 'en-US');
        $timezoneId = $request->input('timezoneId', 'UTC');
        $baseName = $request->input('name');

        $created = [];
        for ($index = 0; $index < $count; ++$index) {
            $name = '' === $baseName
                ? \sprintf('%s #%d', DeviceProfiles::label($profileId), $existing + $index + 1)
                : (1 === $count ? $baseName : \sprintf('%s %d', $baseName, $index + 1));
            $device = $this->devices->create($name, $profileId, $locale, $timezoneId);
            $created[] = $device->toArray();
            $this->logs->info(\sprintf('Device "%s" created.', $name), $device->id, $request->actor());
        }

        Response::json(['devices' => $created], 201);
    }

    public function destroy(Request $request): void
    {
        $device = $this->devices->find($request->params['id'] ?? '');
        if (null === $device) {
            Response::error('Device not found.', 404);

            return;
        }
        if (null !== $device->sessionId) {
            $this->sessions->quit($device->sessionId);
        }
        $this->sessions->purgeUserData($device->id);
        $this->devices->delete($device->id);
        $this->logs->info(\sprintf('Device "%s" removed.', $device->name), $device->id, $request->actor());
        Response::json(['ok' => true]);
    }

    public function action(Request $request): void
    {
        $action = $request->params['action'] ?? '';
        if (!\in_array($action, [CommandQueue::START, CommandQueue::STOP, CommandQueue::RESTART], true)) {
            Response::error('Unsupported device action.', 422);

            return;
        }
        $device = $this->devices->find($request->params['id'] ?? '');
        if (null === $device) {
            Response::error('Device not found.', 404);

            return;
        }

        $this->queue->push($device->id, $action);
        $this->logs->info(\sprintf('Queued "%s".', $action), $device->id, $request->actor());
        Response::json(['ok' => true, 'queued' => 1]);
    }

    public function bulkAction(Request $request): void
    {
        $action = $request->params['action'] ?? '';
        if (!\in_array($action, [CommandQueue::START, CommandQueue::STOP, CommandQueue::RESTART], true)) {
            Response::error('Unsupported fleet action.', 422);

            return;
        }

        $devices = $this->devices->all();
        foreach ($devices as $device) {
            $this->queue->push($device->id, $action);
        }
        $this->logs->info(
            \sprintf('Queued "%s" for %d device(s).', $action, \count($devices)),
            null,
            $request->actor()
        );
        Response::json(['ok' => true, 'queued' => \count($devices)]);
    }

    public function screenshot(Request $request): void
    {
        $device = $this->devices->find($request->params['id'] ?? '');
        if (null === $device) {
            Response::error('Device not found.', 404);

            return;
        }

        $path = \sprintf('%s/%s.png', Config::screenshotPath(), $device->id);
        if (!is_file($path)) {
            $this->queue->push($device->id, CommandQueue::SCREENSHOT);
            Response::error('No screenshot captured yet — one has been queued.', 404);

            return;
        }

        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        readfile($path);
    }

    public function requestScreenshot(Request $request): void
    {
        $device = $this->devices->find($request->params['id'] ?? '');
        if (null === $device) {
            Response::error('Device not found.', 404);

            return;
        }
        $this->queue->push($device->id, CommandQueue::SCREENSHOT);
        Response::json(['ok' => true]);
    }
}
