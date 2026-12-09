<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\wordpress;

use SermonPress\IA\Settings\domain\gateway\DependencyChecker;
use SermonPress\IA\Settings\domain\model\DependencyStatus;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks whether "Church Content – Sermons, Events and More" is installed and active.
 */
final class WordPressDependencyChecker implements DependencyChecker
{
    public const PLUGIN_SLUG = 'church-theme-content';

    public function checkChurchContent(): DependencyStatus
    {
        $active = post_type_exists('ctc_sermon') || defined('CTC_VERSION') || class_exists('Church_Theme_Content');
        $installed = $active;
        $pluginFile = '';

        if (is_admin() || function_exists('get_plugins')) {
            if (!function_exists('get_plugins')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            $plugins = get_plugins();
            foreach ($plugins as $file => $info) {
                $name = strtolower((string) ($info['Name'] ?? ''));
                if (
                    0 === strpos($file, self::PLUGIN_SLUG . '/')
                    || false !== strpos($name, 'church content')
                    || false !== strpos($name, 'church theme content')
                ) {
                    $installed = true;
                    $pluginFile = $file;
                    if (is_plugin_active($file)) {
                        $active = true;
                    }
                    break;
                }
            }
        }

        $installUrl = '';
        $activateUrl = '';

        if (!$installed && current_user_can('install_plugins')) {
            $installUrl = wp_nonce_url(
                self_admin_url('update.php?action=install-plugin&plugin=' . self::PLUGIN_SLUG),
                'install-plugin_' . self::PLUGIN_SLUG
            );
        } elseif (!$installed) {
            $installUrl = admin_url('plugin-install.php?s=Church+Content&tab=search&type=term');
        }

        if ($installed && !$active && '' !== $pluginFile && current_user_can('activate_plugins')) {
            $activateUrl = wp_nonce_url(
                self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($pluginFile)),
                'activate-plugin_' . $pluginFile
            );
        }

        $sermonsAdminUrl = $active ? admin_url('edit.php?post_type=ctc_sermon') : '';

        return new DependencyStatus(
            active: $active,
            installed: $installed,
            pluginFile: $pluginFile,
            installUrl: $installUrl,
            activateUrl: $activateUrl,
            sermonsAdminUrl: $sermonsAdminUrl
        );
    }
}
