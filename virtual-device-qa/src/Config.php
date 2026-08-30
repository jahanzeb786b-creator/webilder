<?php

declare(strict_types=1);

namespace App;

use Dotenv\Dotenv;

/**
 * Runtime configuration, resolved once per process from the environment.
 */
final class Config
{
    private static ?self $instance = null;

    /** @var array<string, string> */
    private array $values;

    private function __construct()
    {
        $root = \dirname(__DIR__);
        if (is_file($root.'/.env')) {
            Dotenv::createImmutable($root)->safeLoad();
        }
        // $_SERVER carries non-scalar entries such as argv; only env-style values are useful here.
        $merged = array_merge($_ENV, $_SERVER);
        $this->values = array_map(
            'strval',
            array_filter($merged, static fn ($value): bool => is_scalar($value))
        );
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public static function get(string $key, string $default = ''): string
    {
        $value = self::instance()->values[$key] ?? '';

        return '' === $value ? $default : $value;
    }

    public static function int(string $key, int $default): int
    {
        $value = self::get($key);
        if ('' === $value || !is_numeric($value)) {
            return $default;
        }

        return (int) $value;
    }

    public static function bool(string $key, bool $default): bool
    {
        $value = strtolower(self::get($key));
        if ('' === $value) {
            return $default;
        }

        return \in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    public static function rootPath(string $suffix = ''): string
    {
        return \dirname(__DIR__).('' === $suffix ? '' : '/'.ltrim($suffix, '/'));
    }

    public static function databasePath(): string
    {
        $configured = self::get('DATABASE_PATH');

        return '' === $configured ? self::rootPath('storage/app.sqlite') : $configured;
    }

    public static function jwtSecret(): string
    {
        return self::get('JWT_SECRET', 'change-me-in-production-please-use-a-long-random-string');
    }

    public static function tokenTtl(): int
    {
        return self::int('TOKEN_TTL_SECONDS', 28800);
    }

    /**
     * Hard ceiling on concurrent virtual devices. This is a QA fleet, not a
     * traffic generator, so the value is deliberately kept at testing scale.
     */
    public static function maxDevices(): int
    {
        return min(self::int('MAX_DEVICES', 25), 50);
    }

    public static function chromedriverUrl(): string
    {
        return rtrim(self::get('CHROMEDRIVER_URL', 'http://127.0.0.1:9515'), '/');
    }

    public static function chromeBinary(): string
    {
        return self::get('CHROME_BINARY');
    }

    public static function headless(): bool
    {
        return self::bool('HEADLESS', true);
    }

    public static function navigationTimeoutMs(): int
    {
        return self::int('NAVIGATION_TIMEOUT_MS', 30000);
    }

    /** Minimum spacing between navigations issued to a single device. */
    public static function launchCooldownMs(): int
    {
        return self::int('LAUNCH_COOLDOWN_MS', 2000);
    }

    public static function profilesPath(): string
    {
        $configured = self::get('PROFILES_PATH');

        return '' === $configured ? self::rootPath('storage/profiles') : $configured;
    }

    public static function screenshotPath(): string
    {
        $configured = self::get('SCREENSHOT_PATH');

        return '' === $configured ? self::rootPath('storage/screenshots') : $configured;
    }

    /**
     * Hosts the orchestrator may navigate to. Operators must list only domains
     * they own or are contractually authorised to test.
     *
     * @return list<string>
     */
    public static function allowedDomains(): array
    {
        $raw = self::get('ALLOWED_DOMAINS', 'localhost,127.0.0.1,example.com');
        $domains = array_filter(array_map(
            static fn (string $entry): string => strtolower(trim($entry)),
            explode(',', $raw)
        ));

        return array_values($domains);
    }
}
