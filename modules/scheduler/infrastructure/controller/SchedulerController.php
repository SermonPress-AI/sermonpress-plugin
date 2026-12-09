<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure\controller;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Scheduler\application\service\AutoSyncService;
use SermonPress\IA\Scheduler\domain\exception\SchedulerException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Thin REST controller for automated SermonAudio sync scheduling.
 */
final class SchedulerController
{
    public function __construct(private readonly AutoSyncService $service)
    {
    }

    public function getState(): \WP_REST_Response
    {
        return new \WP_REST_Response($this->service->getState(), 200);
    }

    public function saveSettings(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            return new \WP_REST_Response($this->service->saveSettings($params), 200);
        } catch (SchedulerException $e) {
            return new \WP_Error('spia_scheduler_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Schedule save failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while saving schedule.', ['status' => 500]);
        }
    }

    public function runNow(): \WP_REST_Response|\WP_Error
    {
        try {
            return new \WP_REST_Response($this->service->runEvaluation(true), 200);
        } catch (ImporterException|SchedulerException $e) {
            return new \WP_Error('spia_scheduler_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Manual sync evaluation failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while running sync evaluation.', ['status' => 500]);
        }
    }
}
