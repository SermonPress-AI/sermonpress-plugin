<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure\wordpress;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ensures scheduler version option exists cleanly.
 */
final class Installer
{
    public const SCHEMA_VERSION = '1';
    public const VERSION_OPTION = 'spia_scheduler_db_version';

    public static function register(): void
    {
        add_action('init', [self::class, 'maybeUpgrade'], 5);
    }

    public static function maybeUpgrade(): void
    {
        if (get_option(self::VERSION_OPTION) === self::SCHEMA_VERSION) {
            return;
        }
        self::install();
    }

    public static function install(): void
    {
        update_option(self::VERSION_OPTION, self::SCHEMA_VERSION, true);
    }
}
