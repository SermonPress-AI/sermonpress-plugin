<?php
declare(strict_types=1);

namespace SermonPress\IA\Admin\infrastructure\wordpress;

use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Auto-discovers and enqueues the zero-build Atomic Design layers in strict dependency order.
 */
final class AssetLoader
{
    private const LAYERS = ['foundation', 'atoms', 'molecules', 'organisms', 'templates', 'pages'];

    public static function register(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
    }

    public static function enqueue(string $hookSuffix): void
    {
        if ('toplevel_page_' . AdminPage::MENU_SLUG !== $hookSuffix) {
            return;
        }

        $uiDir = dirname(__DIR__, 2) . '/ui';
        $uiUrl = plugin_dir_url(dirname(__DIR__, 2) . '/admin.php') . 'ui';

        $rootJs = $uiDir . '/ui.js';
        if (!is_readable($rootJs)) {
            return;
        }

        $rootHandle = 'spia-ui-root';
        wp_enqueue_script(
            $rootHandle,
            $uiUrl . '/ui.js',
            [],
            (string) filemtime($rootJs),
            true
        );

        wp_localize_script($rootHandle, 'spiaAdminConfig', [
            'api_base'      => rest_url(SPIA_REST_NAMESPACE),
            'nonce'         => wp_create_nonce('wp_rest'),
            'can'           => Capabilities::currentUserMap(),
            'site_timezone' => wp_timezone_string(),
            'admin_url'     => admin_url(),
            'plugin_version'=> SPIA_VERSION,
        ]);

        $prevJsHandles = [$rootHandle];
        $prevCssHandles = [];

        foreach (self::LAYERS as $layer) {
            $layerDir = $uiDir . '/' . $layer;
            if (!is_dir($layerDir)) {
                continue;
            }

            $files = self::discoverLayerFiles($layerDir);
            $currentJsHandles = [];
            $currentCssHandles = [];

            foreach ($files['css'] as $relPath) {
                $abs = $layerDir . '/' . $relPath;
                $handle = 'spia-ui-' . $layer . '-' . sanitize_key(str_replace(['/', '.css'], ['-', ''], $relPath));
                wp_enqueue_style(
                    $handle,
                    $uiUrl . '/' . $layer . '/' . $relPath,
                    $prevCssHandles,
                    (string) filemtime($abs)
                );
                $currentCssHandles[] = $handle;
            }

            foreach ($files['js'] as $relPath) {
                $abs = $layerDir . '/' . $relPath;
                $handle = 'spia-ui-' . $layer . '-' . sanitize_key(str_replace(['/', '.js'], ['-', ''], $relPath));
                wp_enqueue_script(
                    $handle,
                    $uiUrl . '/' . $layer . '/' . $relPath,
                    $prevJsHandles,
                    (string) filemtime($abs),
                    true
                );
                $currentJsHandles[] = $handle;
            }

            if (!empty($currentCssHandles)) {
                $prevCssHandles = array_merge($prevCssHandles, $currentCssHandles);
            }
            if (!empty($currentJsHandles)) {
                $prevJsHandles = array_merge($prevJsHandles, $currentJsHandles);
            }
        }
    }

    /**
     * @return array{css: string[], js: string[]}
     */
    private static function discoverLayerFiles(string $layerDir): array
    {
        $css = [];
        $js = [];

        $dirs = glob($layerDir . '/*', GLOB_ONLYDIR) ?: [];
        sort($dirs, SORT_STRING);

        foreach ($dirs as $componentDir) {
            $component = basename($componentDir);
            $entries = scandir($componentDir) ?: [];
            sort($entries, SORT_STRING);

            foreach ($entries as $entry) {
                if ('.' === $entry || '..' === $entry) {
                    continue;
                }
                if (str_ends_with($entry, '.css')) {
                    $css[] = $component . '/' . $entry;
                } elseif (str_ends_with($entry, '.js')) {
                    $js[] = $component . '/' . $entry;
                }
            }
        }

        return ['css' => $css, 'js' => $js];
    }
}
