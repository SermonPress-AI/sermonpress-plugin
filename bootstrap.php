<?php
if (!defined('ABSPATH')) {
    exit;
}

define('SPIA_REST_NAMESPACE', 'sermonpress-ia/v1');
define('SPIA_TEXT_DOMAIN', 'sermonpress-ia');
define('SPIA_PREFIX', 'spia_');

// Optional local-only overrides in local environments.
if (
    function_exists('wp_get_environment_type')
    && 'local' === wp_get_environment_type()
    && is_readable(SPIA_PLUGIN_DIR . '/local-config.php')
) {
    require_once SPIA_PLUGIN_DIR . '/local-config.php';
}

// Minimal shared kernel autoloader.
spl_autoload_register(function (string $class): void {
    $prefix = 'SermonPress\\IA\\Shared\\';
    if (0 !== strpos($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = SPIA_PLUGIN_DIR . '/shared/' . str_replace('\\', '/', $relative) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

// Load feature vertical slices.
require_once SPIA_PLUGIN_DIR . '/modules/settings/settings.php';
require_once SPIA_PLUGIN_DIR . '/modules/importer/importer.php';
require_once SPIA_PLUGIN_DIR . '/modules/scheduler/scheduler.php';
require_once SPIA_PLUGIN_DIR . '/modules/admin/admin.php';

// Register activation / deactivation lifecycle hooks on the main plugin file.
register_activation_hook(SPIA_MAIN_FILE, static function (): void {
    \SermonPress\IA\Shared\Capabilities::grantDefaultCapabilities();
    \SermonPress\IA\Settings\infrastructure\wordpress\Installer::install();
    \SermonPress\IA\Importer\infrastructure\wordpress\Installer::install();
    \SermonPress\IA\Scheduler\infrastructure\wordpress\Installer::install();
});

register_deactivation_hook(SPIA_MAIN_FILE, static function (): void {
    \SermonPress\IA\Importer\infrastructure\wordpress\CronHooks::unscheduleAll();
    \SermonPress\IA\Scheduler\infrastructure\wordpress\CronHooks::unscheduleAll();
});
