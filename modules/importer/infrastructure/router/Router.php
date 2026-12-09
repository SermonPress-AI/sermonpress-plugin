<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\router;

use SermonPress\IA\Importer\infrastructure\controller\ImporterController;
use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers REST endpoints under sermonpress-ia/v1/importer.
 */
final class Router
{
    public function __construct(private readonly ImporterController $controller)
    {
    }

    public function register(): void
    {
        register_rest_route(SPIA_REST_NAMESPACE, '/importer/sermons', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'browse'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS),
                'args'                => [
                    'page'               => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    'page_size'          => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                    'search'             => ['type' => 'string', 'default' => ''],
                    'search_transcripts' => ['type' => 'boolean', 'default' => false],
                    'speaker'            => ['type' => 'string', 'default' => ''],
                    'series'             => ['type' => 'string', 'default' => ''],
                    'book'               => ['type' => 'string', 'default' => ''],
                    'event_type'         => ['type' => 'string', 'default' => ''],
                    'year'               => ['type' => 'integer', 'required' => false],
                    'date_from'          => ['type' => 'string', 'default' => ''],
                    'date_to'            => ['type' => 'string', 'default' => ''],
                    'require_audio'      => ['type' => 'boolean', 'default' => false],
                    'require_video'      => ['type' => 'boolean', 'default' => false],
                    'require_pdf'        => ['type' => 'boolean', 'default' => false],
                    'sort_by'            => ['type' => 'string', 'default' => 'newest'],
                ],
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/filters', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'filterOptions'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/import', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'importSingle'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
                'args'                => [
                    'sermon_id'   => ['type' => 'string', 'required' => true],
                    'post_status' => ['type' => 'string', 'enum' => ['publish', 'draft']],
                ],
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/selection', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'queueSelection'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/date-range', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'queueDateRange'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'listJobs'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/(?P<id>\d+)', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'getJob'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS),
                'args'                => [
                    'id' => ['type' => 'integer', 'minimum' => 1, 'required' => true],
                ],
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/(?P<id>\d+)/tick', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'tickJob'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/(?P<id>\d+)/pause', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'pauseJob'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/(?P<id>\d+)/resume', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'resumeJob'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/importer/jobs/(?P<id>\d+)/cancel', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'cancelJob'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::IMPORT_SERMONS),
            ],
        ]);
    }
}
