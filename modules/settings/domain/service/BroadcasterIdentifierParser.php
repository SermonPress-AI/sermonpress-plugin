<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\service;

use SermonPress\IA\Settings\domain\exception\SettingsException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Extracts a normalized SermonAudio broadcaster ID/slug from either a raw ID or full SermonAudio URL.
 */
final class BroadcasterIdentifierParser
{
    private const RESERVED_SEGMENTS = [
        'broadcasters',
        'solo',
        'sermons',
        'speakers',
        'series',
        'dashboard',
        'search',
        'api',
        'webcasts',
    ];

    /**
     * Parse raw broadcaster ID/name or any SermonAudio broadcaster URL into a broadcaster ID.
     */
    public static function parse(string $input): string
    {
        $raw = trim($input);
        if ('' === $raw) {
            return '';
        }

        // Handle domain inputs entered without scheme (e.g. "www.sermonaudio.com/broadcasters/faith").
        if (
            !preg_match('#^https?://#i', $raw)
            && false !== stripos($raw, 'sermonaudio.com')
        ) {
            $raw = 'https://' . ltrim($raw, '/');
        }

        if (preg_match('#^https?://#i', $raw)) {
            $parts = parse_url($raw);
            if (!is_array($parts)) {
                throw new SettingsException('Invalid SermonAudio broadcaster URL format.', 422);
            }

            $host = strtolower((string) ($parts['host'] ?? ''));
            if ('' === $host || false === strpos($host, 'sermonaudio.com')) {
                throw new SettingsException('Please enter a valid sermonaudio.com URL or a broadcaster ID.', 422);
            }

            // 1. Query string parameters: ?sourceid=faith or ?broadcasterID=faith
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $query);
                foreach (['broadcasterID', 'broadcaster_id', 'sourceid', 'sourceID'] as $param) {
                    if (!empty($query[$param]) && is_string($query[$param])) {
                        return self::sanitizeIdentifier($query[$param]);
                    }
                }
            }

            // 2. Path formats: /broadcasters/{id}, /solo/{id}, /broadcasters/{id}/sermons
            $path = trim((string) ($parts['path'] ?? ''), '/');
            if ('' !== $path) {
                $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => '' !== $s));
                if (count($segments) >= 2 && in_array(strtolower($segments[0]), ['broadcasters', 'solo', 'broadcaster'], true)) {
                    return self::sanitizeIdentifier($segments[1]);
                }
                if (1 === count($segments) && !in_array(strtolower($segments[0]), self::RESERVED_SEGMENTS, true)) {
                    // Ignore legacy .asp/.php filenames without query id
                    if (!preg_match('/\.(asp|php|html?)$/i', $segments[0])) {
                        return self::sanitizeIdentifier($segments[0]);
                    }
                }
            }

            // 3. Subdomain format: {id}.sermonaudio.com
            if (preg_match('/^([a-z0-9_-]+)\.sermonaudio\.com$/i', $host, $m)) {
                $sub = strtolower($m[1]);
                if (!in_array($sub, ['www', 'api', 'media', 'vault', 'static'], true)) {
                    return self::sanitizeIdentifier($sub);
                }
            }

            throw new SettingsException(
                'Could not extract a broadcaster ID from that URL. Try https://www.sermonaudio.com/broadcasters/your-id or enter the broadcaster ID directly.',
                422
            );
        }

        return self::sanitizeIdentifier($raw);
    }

    private static function sanitizeIdentifier(string $value): string
    {
        $clean = trim($value);
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '', $clean) ?? '';
        if ('' === $clean) {
            throw new SettingsException('Broadcaster ID contains invalid characters.', 422);
        }
        return $clean;
    }
}
