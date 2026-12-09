<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\controller;

use SermonPress\IA\Importer\application\service\BackgroundImportService;
use SermonPress\IA\Importer\application\service\SermonCatalogService;
use SermonPress\IA\Importer\application\service\SermonImportService;
use SermonPress\IA\Importer\domain\exception\ImporterException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Thin REST controller for SermonAudio browsing, single imports, and background job queues.
 */
final class ImporterController
{
    public function __construct(
        private readonly SermonCatalogService $catalogService,
        private readonly SermonImportService $importService,
        private readonly BackgroundImportService $backgroundService
    ) {
    }

    public function browse(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $data = $this->catalogService->browse($request->get_params());
            return new \WP_REST_Response($data, 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Catalog browse failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while loading sermons.', ['status' => 500]);
        }
    }

    public function filterOptions(): \WP_REST_Response|\WP_Error
    {
        try {
            $data = $this->catalogService->getFilterOptions();
            return new \WP_REST_Response($data, 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Filter options failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while loading filter options.', ['status' => 500]);
        }
    }

    public function importSingle(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            $sermonId = (string) ($params['sermon_id'] ?? $request->get_param('sermon_id') ?? '');
            $result = $this->importService->importSingle($sermonId, $params);
            return new \WP_REST_Response($result, 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Single import failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while importing sermon.', ['status' => 500]);
        }
    }

    public function queueSelection(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            $sermons = is_array($params['sermons'] ?? null) ? $params['sermons'] : [];
            $processNow = !empty($params['process_now']);
            $job = $this->backgroundService->queueSelection($sermons, $params, $processNow);
            $msg = 'completed' === $job->status
                ? sprintf(
                    'Imported %d sermon(s) (%d new, %d updated, %d skipped, %d failed).',
                    $job->processedItems,
                    $job->importedCount,
                    $job->updatedCount,
                    $job->skippedCount,
                    $job->failedCount
                )
                : sprintf('Started import job #%d for %d selected sermon(s).', $job->id, $job->totalItems);
            return new \WP_REST_Response([
                'message' => $msg,
                'job'     => $job->toArray(),
            ], 201);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Queue selection failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while queueing sermons.', ['status' => 500]);
        }
    }

    public function queueDateRange(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            $dateFrom = (string) ($params['date_from'] ?? '');
            $dateTo = (string) ($params['date_to'] ?? '');
            $job = $this->backgroundService->queueDateRange($dateFrom, $dateTo, $params);

            $message = 'completed' === $job->status && 0 === $job->totalItems
                ? 'No sermons matched the selected date range.'
                : sprintf('Background import job #%d started.', $job->id);

            return new \WP_REST_Response([
                'message' => $message,
                'job'     => $job->toArray(),
            ], 201);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Queue date range failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while queueing date range import.', ['status' => 500]);
        }
    }

    public function listJobs(): \WP_REST_Response|\WP_Error
    {
        try {
            return new \WP_REST_Response($this->backgroundService->listJobs(25), 200);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] List jobs failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while listing background jobs.', ['status' => 500]);
        }
    }

    public function getJob(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $jobId = (int) $request->get_param('id');
            $limit = (int) ($request->get_param('limit') ?? 50);
            $offset = (int) ($request->get_param('offset') ?? 0);
            return new \WP_REST_Response($this->backgroundService->getJobDetails($jobId, $limit, $offset), 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Get job failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while loading job details.', ['status' => 500]);
        }
    }

    public function tickJob(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $jobId = (int) $request->get_param('id');
            $job = $this->backgroundService->processBatch($jobId, 5);
            if (!$job) {
                return new \WP_Error('spia_not_found', 'Import job not found.', ['status' => 404]);
            }
            return new \WP_REST_Response(['job' => $job->toArray()], 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Job batch tick failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while processing batch.', ['status' => 500]);
        }
    }

    public function pauseJob(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $job = $this->backgroundService->pauseJob((int) $request->get_param('id'));
            return new \WP_REST_Response([
                'message' => sprintf('Job #%d paused.', $job->id),
                'job'     => $job->toArray(),
            ], 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        }
    }

    public function resumeJob(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $job = $this->backgroundService->resumeJob((int) $request->get_param('id'));
            return new \WP_REST_Response([
                'message' => sprintf('Job #%d resumed.', $job->id),
                'job'     => $job->toArray(),
            ], 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        }
    }

    public function cancelJob(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $job = $this->backgroundService->cancelJob((int) $request->get_param('id'));
            return new \WP_REST_Response([
                'message' => sprintf('Job #%d cancelled.', $job->id),
                'job'     => $job->toArray(),
            ], 200);
        } catch (ImporterException $e) {
            return new \WP_Error('spia_importer_error', $e->getMessage(), ['status' => $e->statusCode()]);
        }
    }
}
