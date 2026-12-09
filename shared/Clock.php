<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure clock abstraction for deterministic time and timezone logic.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;

    public function timestamp(): int;

    public function timezone(): \DateTimeZone;
}
