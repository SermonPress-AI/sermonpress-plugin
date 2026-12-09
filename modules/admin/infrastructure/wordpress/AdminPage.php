<?php
declare(strict_types=1);

namespace SermonPress\IA\Admin\infrastructure\wordpress;

use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the SermonPress AI top-level WordPress admin page and dependency notice.
 */
final class AdminPage
{
    public const MENU_SLUG = 'sermonpress-ia';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'addMenu']);
        add_action('admin_notices', [self::class, 'renderDependencyNotice']);
        add_filter('plugin_row_meta', [self::class, 'addPluginRowMeta'], 10, 2);
    }

    /**
     * @param string[] $links
     * @return string[]
     */
    public static function addPluginRowMeta(array $links, string $file): array
    {
        if (plugin_basename(SPIA_MAIN_FILE) !== $file) {
            return $links;
        }

        $links[] = '<a href="https://sermonpress.ai/directors-of-sermonpress-ai/" target="_blank" rel="noopener noreferrer">' . esc_html__('Team & Directors', 'sermonpress-ia') . '</a>';
        $links[] = '<a href="https://sermonpress.ai/contact-us/" target="_blank" rel="noopener noreferrer">' . esc_html__('Support', 'sermonpress-ia') . '</a>';
        $links[] = '<a href="https://github.com/SermonPress-AI" target="_blank" rel="noopener noreferrer">' . esc_html__('GitHub', 'sermonpress-ia') . '</a>';

        return $links;
    }

    public static function addMenu(): void
    {
        add_menu_page(
            'SermonPress AI',
            'SermonPress AI',
            Capabilities::VIEW_SERMONS,
            self::MENU_SLUG,
            [self::class, 'renderPage'],
            'dashicons-microphone',
            26
        );
    }

    public static function renderPage(): void
    {
        if (!current_user_can(Capabilities::VIEW_SERMONS)) {
            wp_die(esc_html__('You do not have permission to access SermonPress AI.', 'sermonpress-ia'));
        }

        $viewFile = dirname(__DIR__, 2) . '/ui/pages/dashboard/dashboard.php';
        if (is_readable($viewFile)) {
            require $viewFile;
        }
    }

    public static function renderDependencyNotice(): void
    {
        if (!current_user_can('install_plugins') && !current_user_can('activate_plugins')) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && false !== strpos((string) $screen->id, self::MENU_SLUG)) {
            // The SPA renders a dedicated dependency card on the SermonPress AI screen.
            return;
        }

        $dep = spia_settings()->dependencyChecker()->checkChurchContent();
        if ($dep->active) {
            return;
        }

        echo '<div class="notice notice-warning is-dismissible"><p>';
        echo '<strong>SermonPress AI:</strong> ';
        if ($dep->installed && '' !== $dep->activateUrl) {
            echo esc_html__('Church Content – Sermons, Events and More is installed but inactive. ', 'sermonpress-ia');
            echo '<a href="' . esc_url($dep->activateUrl) . '">' . esc_html__('Activate Church Content', 'sermonpress-ia') . '</a>';
        } else {
            echo esc_html__('SermonPress AI requires the "Church Content – Sermons, Events and More" plugin to publish sermons. ', 'sermonpress-ia');
            if ('' !== $dep->installUrl) {
                echo '<a href="' . esc_url($dep->installUrl) . '">' . esc_html__('Install Church Content', 'sermonpress-ia') . '</a>';
            }
        }
        echo '</p></div>';
    }
}
