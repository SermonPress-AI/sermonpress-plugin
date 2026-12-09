<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\wordpress;

use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ensures capabilities and default settings option exist safely on init/activation.
 */
final class Installer
{
    public const SCHEMA_VERSION = '1';
    public const VERSION_OPTION = 'spia_settings_db_version';

    public static function register(): void
    {
        add_action('init', [self::class, 'maybeUpgrade'], 5);
    }

    public static function maybeUpgrade(): void
    {
        Capabilities::ensureRegistered();

        if (get_option(self::VERSION_OPTION) === self::SCHEMA_VERSION) {
            return;
        }

        self::install();
    }

    public static function install(): void
    {
        Capabilities::grantDefaultCapabilities();
        update_option(self::VERSION_OPTION, self::SCHEMA_VERSION, true);
    }
}
