<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\router;

use SermonPress\IA\Settings\infrastructure\controller\SettingsController;
use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers REST endpoints under sermonpress-ia/v1/settings.
 */
final class Router
{
    public function __construct(private readonly SettingsController $controller)
    {
    }

    public function register(): void
    {
        register_rest_route(SPIA_REST_NAMESPACE, '/settings', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'getState'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS)
                    || current_user_can(Capabilities::MANAGE_SETTINGS),
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'saveSettings'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::MANAGE_SETTINGS),
                'args'                => [
                    'broadcaster_input' => ['type' => 'string', 'required' => false],
                    'api_key'           => ['type' => 'string', 'required' => false],
                    'clear_api_key'     => ['type' => 'boolean', 'required' => false],
                    'default_post_status' => [
                        'type' => 'string',
                        'enum' => ['publish', 'draft'],
                    ],
                    'include_transcripts' => ['type' => 'boolean', 'required' => false],
                    'existing_behavior' => [
                        'type' => 'string',
                        'enum' => ['skip', 'inject_missing_transcript', 'overwrite'],
                    ],
                    'import_featured_image' => ['type' => 'boolean', 'required' => false],
                    'map_taxonomies'        => ['type' => 'boolean', 'required' => false],
                ],
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/settings/test-connection', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'testConnection'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::MANAGE_SETTINGS),
                'args'                => [
                    'broadcaster_input' => ['type' => 'string', 'required' => false],
                    'api_key'           => ['type' => 'string', 'required' => false],
                    'persist'           => ['type' => 'boolean', 'required' => false],
                ],
            ],
        ]);
    }
}
