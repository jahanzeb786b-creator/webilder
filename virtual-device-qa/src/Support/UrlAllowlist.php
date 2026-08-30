<?php

declare(strict_types=1);

namespace App\Support;

use App\Config;

/**
 * Guards every navigation the orchestrator performs.
 *
 * The platform is a QA tool for infrastructure the operator controls. Only
 * hosts present in ALLOWED_DOMAINS may be opened, which keeps the fleet from
 * being pointed at third-party services.
 */
final class UrlAllowlist
{
    public static function check(string $rawUrl): AllowlistResult
    {
        $rawUrl = trim($rawUrl);
        if ('' === $rawUrl) {
            return AllowlistResult::rejected('URL is empty.');
        }

        $parts = parse_url($rawUrl);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            return AllowlistResult::rejected('URL must be absolute, e.g. https://staging.example.com/page.');
        }

        $scheme = strtolower($parts['scheme']);
        if (!\in_array($scheme, ['http', 'https'], true)) {
            return AllowlistResult::rejected(\sprintf('Unsupported scheme "%s". Use http or https.', $scheme));
        }

        $host = strtolower($parts['host']);
        foreach (Config::allowedDomains() as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return AllowlistResult::allowed($rawUrl, $host);
            }
        }

        return AllowlistResult::rejected(\sprintf(
            'Host "%s" is not allowlisted. Add it to ALLOWED_DOMAINS only if you own it or are authorised to test it.',
            $host
        ));
    }
}
