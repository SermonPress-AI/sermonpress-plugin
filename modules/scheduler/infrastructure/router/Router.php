<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure\router;

use SermonPress\IA\Scheduler\infrastructure\controller\SchedulerController;
use SermonPress\IA\Shared\Capabilities;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers REST endpoints under sermonpress-ia/v1/scheduler.
 */
final class Router
{
    public function __construct(private readonly SchedulerController $controller)
    {
    }

    public function register(): void
    {
        register_rest_route(SPIA_REST_NAMESPACE, '/scheduler', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [$this->controller, 'getState'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::VIEW_SERMONS)
                    || current_user_can(Capabilities::MANAGE_SCHEDULE),
            ],
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'saveSettings'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::MANAGE_SCHEDULE),
                'args'                => [
                    'enabled'             => ['type' => 'boolean'],
                    'times_per_day'       => ['type' => 'integer', 'minimum' => 1, 'maximum' => 24],
                    'preferred_time'      => ['type' => 'string'],
                    'lookback_days'       => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                    'post_status'         => ['type' => 'string', 'enum' => ['publish', 'draft']],
                    'include_transcripts' => ['type' => 'boolean'],
                    'existing_behavior'   => ['type' => 'string', 'enum' => ['skip', 'inject_missing_transcript', 'overwrite']],
                ],
            ],
        ]);

        register_rest_route(SPIA_REST_NAMESPACE, '/scheduler/run-now', [
            [
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => [$this->controller, 'runNow'],
                'permission_callback' => static fn(): bool => current_user_can(Capabilities::MANAGE_SCHEDULE),
            ],
        ]);
    }
}
