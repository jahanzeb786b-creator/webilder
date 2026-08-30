<?php

declare(strict_types=1);

namespace App\Support;

final class AllowlistResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $url,
        public readonly string $host,
        public readonly string $reason,
    ) {
    }

    public static function allowed(string $url, string $host): self
    {
        return new self(true, $url, $host, '');
    }

    public static function rejected(string $reason): self
    {
        return new self(false, '', '', $reason);
    }
}
