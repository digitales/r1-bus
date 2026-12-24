<?php

namespace App\Services;

/**
 * Finds a website's addresses. On its own so that tests need no network.
 */
class HostLookup
{
    /**
     * @return list<string> IPv4 addresses, none when there is no such host
     */
    public function addresses(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
