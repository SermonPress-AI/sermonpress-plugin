<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates outbound HTTP(S) URLs against SSRF targets (private, loopback, link-local, metadata IPs).
 */
final class SsrfGuard
{
    /**
     * Check whether a remote URL is safe to fetch server-side.
     */
    public static function isSafeUrl(string $url, bool $resolveDns = true): bool
    {
        $trimmed = trim($url);
        if ('' === $trimmed) {
            return false;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ('' === $host) {
            return false;
        }

        if (
            'localhost' === $host
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublicIp($host);
        }

        if (!$resolveDns) {
            return true;
        }

        $ips = @gethostbynamel($host);
        if (is_array($ips) && !empty($ips)) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function isPublicIp(string $ip): bool
    {
        return false !== filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}
