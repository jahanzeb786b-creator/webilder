<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\User;

final class Request
{
    private ?User $user = null;

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $query
     * @param array<string, string> $params
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $body,
        public readonly array $query,
        public array $params = [],
    ) {
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $raw = (string) file_get_contents('php://input');
        $decoded = '' === $raw ? [] : json_decode($raw, true);

        /** @var array<string, string> $query */
        $query = array_map('strval', $_GET);

        return new self(
            $method,
            \is_string($path) ? $path : '/',
            \is_array($decoded) ? $decoded : [],
            $query,
        );
    }

    public function input(string $key, string $default = ''): string
    {
        $value = $this->body[$key] ?? null;

        return \is_scalar($value) ? trim((string) $value) : $default;
    }

    public function queryInt(string $key, int $default): int
    {
        $value = $this->query[$key] ?? null;

        return null !== $value && is_numeric($value) ? (int) $value : $default;
    }

    public function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (\is_string($header) && preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return trim($matches[1]);
        }
        // EventSource cannot set headers, so the SSE stream accepts ?token=.
        $token = $this->query['token'] ?? '';

        return '' === $token ? null : $token;
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function actor(): ?string
    {
        return $this->user?->username;
    }
}
