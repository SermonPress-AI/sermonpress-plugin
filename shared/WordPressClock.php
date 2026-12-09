<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress-backed clock using the site's configured timezone.
 */
final class WordPressClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', $this->timezone());
    }

    public function timestamp(): int
    {
        return time();
    }

    public function timezone(): \DateTimeZone
    {
        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }

        return new \DateTimeZone('UTC');
    }
}
