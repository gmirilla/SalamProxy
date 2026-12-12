<?php

namespace App\Services\Naicom;

/**
 * Only gateway endpoints documented in the NAICOM Postman collection may be
 * proxied. Patterns live in config/naicom_endpoints.php (':param' = one segment).
 */
class EndpointAllowlist
{
    public function allows(string $method, string $path): bool
    {
        $segments = explode('/', trim($path, '/'));

        // Reject traversal / odd characters before matching anything.
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..'
                || ! preg_match('/^[A-Za-z0-9._~-]+$/', $segment)) {
                return false;
            }
        }

        foreach (config('naicom_endpoints', []) as [$m, $pattern]) {
            if (strcasecmp($m, $method) === 0 && $this->matches(explode('/', $pattern), $segments)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  string[]  $pattern
     * @param  string[]  $segments
     */
    private function matches(array $pattern, array $segments): bool
    {
        if (count($pattern) !== count($segments)) {
            return false;
        }

        foreach ($pattern as $i => $part) {
            if (! str_starts_with($part, ':') && $part !== $segments[$i]) {
                return false;
            }
        }

        return true;
    }
}
