<?php

declare(strict_types=1);

namespace App\Devices;

use App\Config;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\Remote\WebDriverCapabilityType;

/**
 * Owns the WebDriver lifecycle for a virtual device.
 *
 * Every device gets its own Chrome user-data directory, so cookies, cache,
 * localStorage, IndexedDB and service workers are fully isolated between
 * sessions — which is what makes each device a clean QA environment.
 */
final class SessionManager
{
    public function start(Device $device): RemoteWebDriver
    {
        $profile = DeviceProfiles::get($device->profileId);
        $userDataDir = $this->userDataDir($device->id);
        if (!is_dir($userDataDir)) {
            mkdir($userDataDir, 0775, true);
        }

        $arguments = [
            '--user-data-dir='.$userDataDir,
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-dev-shm-usage',
            '--no-sandbox',
            '--disable-gpu',
            '--lang='.$device->locale,
            \sprintf('--window-size=%d,%d', $profile['width'], $profile['height']),
            '--user-agent='.$profile['userAgent'],
        ];
        if (Config::headless()) {
            $arguments[] = '--headless=new';
        }

        $options = new ChromeOptions();
        $options->addArguments($arguments);
        if ('' !== Config::chromeBinary()) {
            $options->setBinary(Config::chromeBinary());
        }
        if ($profile['mobile']) {
            $options->setExperimentalOption('mobileEmulation', [
                'deviceMetrics' => [
                    'width' => $profile['width'],
                    'height' => $profile['height'],
                    'pixelRatio' => $profile['scale'],
                    'touch' => true,
                ],
                'userAgent' => $profile['userAgent'],
            ]);
        }

        $capabilities = DesiredCapabilities::chrome();
        $capabilities->setCapability(ChromeOptions::CAPABILITY_W3C, $options);
        $capabilities->setCapability(WebDriverCapabilityType::ACCEPT_SSL_CERTS, true);

        $driver = RemoteWebDriver::create(
            Config::chromedriverUrl(),
            $capabilities,
            60000,
            Config::navigationTimeoutMs() + 15000
        );
        $driver->manage()->timeouts()->pageLoadTimeout(
            (int) ceil(Config::navigationTimeoutMs() / 1000)
        );
        $this->applyTimezone($driver, $device->timezoneId);

        return $driver;
    }

    /**
     * Re-attaches to a session created by an earlier request or by the worker.
     */
    public function attach(string $sessionId): RemoteWebDriver
    {
        // Args 5/6 are $isW3cCompliant and $existingCapabilities. Without the
        // capabilities php-webdriver tries to read them back from a Selenium
        // Grid API that a bare chromedriver does not expose.
        return RemoteWebDriver::createBySessionID(
            $sessionId,
            Config::chromedriverUrl(),
            60000,
            Config::navigationTimeoutMs() + 15000,
            true,
            DesiredCapabilities::chrome()
        );
    }

    public function quit(string $sessionId): void
    {
        try {
            $this->attach($sessionId)->quit();
        } catch (\Throwable) {
            // Session already gone on the driver side; nothing left to release.
        }
    }

    public function isAlive(string $sessionId): bool
    {
        try {
            $this->attach($sessionId)->getCurrentURL();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function userDataDir(string $deviceId): string
    {
        return Config::profilesPath().'/'.$deviceId;
    }

    public function purgeUserData(string $deviceId): void
    {
        $directory = $this->userDataDir($deviceId);
        if (!is_dir($directory)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /* @var \SplFileInfo $item */
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($directory);
    }

    /**
     * Timezone emulation is a CDP-only capability; failure is non-fatal because
     * it only affects locale-sensitive rendering, not the session itself.
     */
    private function applyTimezone(RemoteWebDriver $driver, string $timezoneId): void
    {
        try {
            $driver->executeCustomCommand(
                '/session/:sessionId/goog/cdp/execute',
                'POST',
                ['cmd' => 'Emulation.setTimezoneOverride', 'params' => ['timezoneId' => $timezoneId]]
            );
        } catch (\Throwable) {
            // Driver does not expose CDP; the device still runs in the host timezone.
        }
    }
}
