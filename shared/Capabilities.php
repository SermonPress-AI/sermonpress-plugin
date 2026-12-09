<?php
declare(strict_types=1);

namespace SermonPress\IA\Shared;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central catalog of SermonPress AI capabilities.
 */
final class Capabilities
{
    public const VIEW_SERMONS = 'spia_view_sermons';
    public const IMPORT_SERMONS = 'spia_import_sermons';
    public const MANAGE_SETTINGS = 'spia_manage_settings';
    public const MANAGE_SCHEDULE = 'spia_manage_schedule';

    public const VERSION_OPTION = 'spia_caps_version';
    public const VERSION = '1';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::VIEW_SERMONS,
            self::IMPORT_SERMONS,
            self::MANAGE_SETTINGS,
            self::MANAGE_SCHEDULE,
        ];
    }

    /**
     * Grant all plugin capabilities to the Administrator role.
     */
    public static function grantDefaultCapabilities(): void
    {
        $admin = get_role('administrator');
        if (!$admin instanceof \WP_Role) {
            return;
        }

        foreach (self::all() as $cap) {
            if (!$admin->has_cap($cap)) {
                $admin->add_cap($cap);
            }
        }
    }

    /**
     * Ensure capabilities are registered once per version on init.
     */
    public static function ensureRegistered(): void
    {
        if (get_option(self::VERSION_OPTION) === self::VERSION) {
            return;
        }

        self::grantDefaultCapabilities();
        update_option(self::VERSION_OPTION, self::VERSION, true);
    }

    /**
     * Return an advisory capability map for the current user.
     *
     * @return array<string, bool>
     */
    public static function currentUserMap(): array
    {
        return [
            'view_sermons'    => current_user_can(self::VIEW_SERMONS),
            'import_sermons'  => current_user_can(self::IMPORT_SERMONS),
            'manage_settings' => current_user_can(self::MANAGE_SETTINGS),
            'manage_schedule' => current_user_can(self::MANAGE_SCHEDULE),
        ];
    }
}
