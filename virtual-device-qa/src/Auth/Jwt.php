<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config;

/**
 * Minimal HS256 JWT encoder/decoder — no external dependency required for the
 * single-issuer, single-audience use case here.
 */
final class Jwt
{
    /**
     * @param array<string, mixed> $claims
     */
    public static function encode(array $claims, int $ttlSeconds): string
    {
        $issuedAt = time();
        $payload = $claims + ['iat' => $issuedAt, 'exp' => $issuedAt + $ttlSeconds];

        $header = self::base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = self::base64UrlEncode((string) json_encode($payload));
        $signature = self::sign($header.'.'.$body);

        return $header.'.'.$body.'.'.$signature;
    }

    /**
     * @return array<string, mixed>|null Null when the token is malformed, has a
     *                                   bad signature, or has expired
     */
    public static function decode(string $token): ?array
    {
        $segments = explode('.', $token);
        if (3 !== \count($segments)) {
            return null;
        }
        [$header, $body, $signature] = $segments;

        if (!hash_equals(self::sign($header.'.'.$body), $signature)) {
            return null;
        }

        $decoded = json_decode(self::base64UrlDecode($body), true);
        if (!\is_array($decoded)) {
            return null;
        }
        $expiry = $decoded['exp'] ?? 0;
        if (!\is_int($expiry) || $expiry < time()) {
            return null;
        }

        /* @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function sign(string $data): string
    {
        return self::base64UrlEncode(hash_hmac('sha256', $data, Config::jwtSecret(), true));
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $padded = str_pad(strtr($value, '-_', '+/'), (int) (4 * ceil(\strlen($value) / 4)), '=');

        return (string) base64_decode($padded, true);
    }
}
