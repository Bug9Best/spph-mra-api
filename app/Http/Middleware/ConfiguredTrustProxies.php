<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Trusts the reverse proxies listed in config('app.trust_proxy') (env TRUST_PROXY): "*" or a comma-separated
 * list of IPs/CIDR ranges. Empty means none, so forwarded headers from arbitrary clients are ignored.
 */
class ConfiguredTrustProxies extends TrustProxies
{
    protected function proxies(): array|string|null
    {
        $value = trim((string) config('app.trust_proxy', ''));

        return match (true) {
            $value === '' => [],
            $value === '*' => '*',
            default => array_values(array_filter(array_map('trim', explode(',', $value)))),
        };
    }

    protected function headers(): int
    {
        return Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO;
    }
}
