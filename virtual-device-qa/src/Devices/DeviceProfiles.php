<?php

declare(strict_types=1);

namespace App\Devices;

/**
 * Catalogue of real device presets used for responsive/compatibility QA.
 *
 * These are published, well-known device characteristics — the point is to
 * reproduce how a page renders on common hardware, not to disguise sessions as
 * distinct real users.
 */
final class DeviceProfiles
{
    /**
     * @return array<string, array{label: string, userAgent: string, width: int, height: int, scale: float, mobile: bool}>
     */
    public static function all(): array
    {
        return [
            'desktop-chrome-1080' => [
                'label' => 'Desktop Chrome 1920x1080',
                'userAgent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36',
                'width' => 1920,
                'height' => 1080,
                'scale' => 1.0,
                'mobile' => false,
            ],
            'desktop-chrome-720' => [
                'label' => 'Desktop Chrome 1366x768',
                'userAgent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36',
                'width' => 1366,
                'height' => 768,
                'scale' => 1.0,
                'mobile' => false,
            ],
            'ipad-air' => [
                'label' => 'iPad Air (landscape-safe)',
                'userAgent' => 'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
                'width' => 820,
                'height' => 1180,
                'scale' => 2.0,
                'mobile' => true,
            ],
            'pixel-7' => [
                'label' => 'Google Pixel 7',
                'userAgent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Mobile Safari/537.36',
                'width' => 412,
                'height' => 915,
                'scale' => 2.625,
                'mobile' => true,
            ],
            'iphone-14' => [
                'label' => 'iPhone 14',
                'userAgent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
                'width' => 390,
                'height' => 844,
                'scale' => 3.0,
                'mobile' => true,
            ],
            'galaxy-s21' => [
                'label' => 'Samsung Galaxy S21',
                'userAgent' => 'Mozilla/5.0 (Linux; Android 13; SM-G991B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Mobile Safari/537.36',
                'width' => 360,
                'height' => 800,
                'scale' => 3.0,
                'mobile' => true,
            ],
        ];
    }

    public static function exists(string $id): bool
    {
        return \array_key_exists($id, self::all());
    }

    /**
     * @return array{label: string, userAgent: string, width: int, height: int, scale: float, mobile: bool}
     */
    public static function get(string $id): array
    {
        $profiles = self::all();
        if (!isset($profiles[$id])) {
            throw new \InvalidArgumentException(\sprintf('Unknown device profile "%s".', $id));
        }

        return $profiles[$id];
    }

    public static function label(string $id): string
    {
        return self::exists($id) ? self::get($id)['label'] : $id;
    }

    public static function defaultId(): string
    {
        return 'desktop-chrome-1080';
    }
}
