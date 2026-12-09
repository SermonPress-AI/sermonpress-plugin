<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress implementation of domain Sanitizers.
 */
final class WordPressSanitizers implements Sanitizers
{
    public function text(string $value): string
    {
        return sanitize_text_field($value);
    }

    public function key(string $value): string
    {
        return sanitize_key($value);
    }

    public function url(string $value): string
    {
        return esc_url_raw($value);
    }

    public function absInt(mixed $value): int
    {
        return absint($value);
    }
}
