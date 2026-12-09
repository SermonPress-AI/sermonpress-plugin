<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure sanitization port so domain schemas remain WordPress-independent.
 */
interface Sanitizers
{
    public function text(string $value): string;

    public function key(string $value): string;

    public function url(string $value): string;

    public function absInt(mixed $value): int;
}
