<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\application\service;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\gateway\BackgroundDispatcher;
use SermonPress\IA\Importer\domain\gateway\SermonAudioGateway;
use SermonPress\IA\Importer\domain\model\ImportJob;
use SermonPress\IA\Importer\domain\model\ImportJobItem;
use SermonPress\IA\Importer\domain\model\SermonSearchQuery;
use SermonPress\IA\Importer\domain\repository\ImportJobRepository;
use SermonPress\IA\Importer\domain\service\DateRangeWindowCalculator;
use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Shared\Clock;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manages background import jobs for large sermon archives, selections, and date ranges.
 */
final class BackgroundImportService
{
    public const DEFAULT_BATCH_SIZE = 5;
    public const PAGE_SIZE = 100;

    public function __construct(
        private readonly ImportJobRepository $jobRepository,
        private readonly SermonAudioGateway $gateway,
        private readonly SermonImportService $importService,
        private readonly ConnectionSettingsService $settingsService,
        private readonly BackgroundDispatcher $dispatcher,
        private readonly Clock $clock
    ) {
    }

    /**
     * Queue a background job for an explicit list of SermonAudio sermon IDs.
     *
     * @param array<int, array{sermon_id: string, title?: string, preach_date?: string}|string> $sermons
     * @param array<string, mixed> $options
     */
    public function queueSelection(array $sermons, array $options = [], bool $processFirstBatch = false): ImportJob
    {
        $this->assertReadyToQueue();
        $settings = $this->settingsService->getSettings();

        $items = [];
        $seen = [];
        foreach ($sermons as $entry) {
            $id = is_array($entry) ? trim((string) ($entry['sermon_id'] ?? '')) : trim((string) $entry);
            if ('' === $id || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $items[] = new ImportJobItem(
                id: 0,
                jobId: 0,
                sermonId: $id,
                sermonTitle: is_array($entry) ? trim((string) ($entry['title'] ?? '')) : '',
                preachDate: is_array($entry) ? trim((string) ($entry['preach_date'] ?? '')) : '',
                status: ImportJobItem::STATUS_PENDING,
                wpPostId: 0,
                errorMessage: '',
                processedAt: 0
            );
        }

        if (empty($items)) {
            throw new ImporterException('Please select at least one sermon to queue for import.', 422);
        }

        $now = $this->clock->timestamp();
        $job = $this->buildNewJob(
            jobType: ImportJob::TYPE_SELECTION,
            broadcasterId: $settings->broadcasterId,
            options: $options,
            dateFrom: '',
            dateTo: '',
            totalItems: count($items),
            cursorPage: 1,
            cursorDone: true,
            now: $now
        );

        $jobId = $this->jobRepository->createJob($job, $items);

        if ($processFirstBatch) {
            return $this->processBatch($jobId, self::DEFAULT_BATCH_SIZE)
                ?? ($this->jobRepository->getJob($jobId) ?? $job);
        }

        $this->dispatcher->scheduleJobBatch($jobId, 0);

        return $this->jobRepository->getJob($jobId) ?? $job;
    }

    /**
     * Queue a background job across a date range (or full broadcaster archive if dates are blank).
     * Fetches page 1 immediately and streams subsequent pages asynchronously in the background.
     *
     * @param array<string, mixed> $options
     */
    public function queueDateRange(
        string $dateFrom,
        string $dateTo,
        array $options = [],
        string $jobType = ImportJob::TYPE_DATE_RANGE
    ): ImportJob {
        $this->assertReadyToQueue();
        $settings = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();

        $from = DateRangeWindowCalculator::normalizeDateString($dateFrom);
        $to = DateRangeWindowCalculator::normalizeDateString($dateTo);
        $window = DateRangeWindowCalculator::buildPaddedApiWindow($from, $to, $this->clock->timezone());

        $query = new SermonSearchQuery(
            broadcasterId: $settings->broadcasterId,
            page: 1,
            pageSize: self::PAGE_SIZE,
            dateFrom: $from,
            dateTo: $to,
            sortBy: 'newest',
            preachedAfterTimestamp: $window['after'],
            preachedBeforeTimestamp: $window['before']
        );

        $firstPage = $this->gateway->listSermons($query, $apiKey);
        $items = $this->filterPageToItems($firstPage->items, $from, $to);

        $cursorDone = !$firstPage->hasNext;
        $estimatedTotal = ('' === $from && '' === $to && $firstPage->totalCount > 0)
            ? $firstPage->totalCount
            : ($cursorDone ? count($items) : max(count($items), $firstPage->totalCount));

        $now = $this->clock->timestamp();
        $status = ($cursorDone && empty($items)) ? ImportJob::STATUS_COMPLETED : ImportJob::STATUS_PENDING;

        $job = new ImportJob(
            id: 0,
            jobType: $jobType,
            status: $status,
            broadcasterId: $settings->broadcasterId,
            postStatus: $this->resolvePostStatus($options, $settings->defaultPostStatus),
            includeTranscripts: $this->resolveBool($options, 'include_transcripts', $settings->includeTranscripts),
            existingBehavior: $this->resolveExistingBehavior($options, $settings->existingBehavior),
            importFeaturedImage: $this->resolveBool($options, 'import_featured_image', $settings->importFeaturedImage),
            mapTaxonomies: $this->resolveBool($options, 'map_taxonomies', $settings->mapTaxonomies),
            dateFrom: $from,
            dateTo: $to,
            totalItems: $estimatedTotal,
            processedItems: 0,
            importedCount: 0,
            updatedCount: 0,
            skippedCount: 0,
            failedCount: 0,
            cursorPage: 1,
            cursorDone: $cursorDone,
            currentSermonId: '',
            currentSermonTitle: '',
            lastError: '',
            createdAt: $now,
            updatedAt: $now,
            completedAt: ImportJob::STATUS_COMPLETED === $status ? $now : 0
        );

        $jobId = $this->jobRepository->createJob($job, $items);
        if (ImportJob::STATUS_PENDING === $status) {
            $this->dispatcher->scheduleJobBatch($jobId, 0);
        }

        return $this->jobRepository->getJob($jobId) ?? $job;
    }

    /**
     * Execute one small batch of sermons for a job (called by WP-Cron or UI live-progress tick).
     */
    public function processBatch(int $jobId, int $batchSize = self::DEFAULT_BATCH_SIZE): ?ImportJob
    {
        $job = $this->jobRepository->getJob($jobId);
        if (!$job || $job->isTerminal() || ImportJob::STATUS_PAUSED === $job->status) {
            return $job;
        }

        if (!$this->jobRepository->acquireLock($jobId, 55)) {
            return $job;
        }

        try {
            $job = $this->jobRepository->getJob($jobId);
            if (!$job || $job->isTerminal() || ImportJob::STATUS_PAUSED === $job->status) {
                return $job;
            }

            $now = $this->clock->timestamp();
            $job = $this->withJobUpdate($job, ['status' => ImportJob::STATUS_RUNNING, 'updatedAt' => $now]);
            $this->jobRepository->updateJob($job);

            $pending = $this->jobRepository->getPendingItems($jobId, max(1, $batchSize));

            // If current page items are exhausted and more SermonAudio pages exist, pull next page!
            if (empty($pending) && !$job->cursorDone) {
                $job = $this->fetchNextCursorPage($job);
                $pending = $this->jobRepository->getPendingItems($jobId, max(1, $batchSize));
            }

            // If still empty and cursor is done, finalize the job!
            if (empty($pending) && $job->cursorDone) {
                $doneAt = $this->clock->timestamp();
                $job = $this->withJobUpdate($job, [
                    'status'             => ImportJob::STATUS_COMPLETED,
                    'totalItems'         => $job->processedItems,
                    'currentSermonId'    => '',
                    'currentSermonTitle' => '',
                    'updatedAt'          => $doneAt,
                    'completedAt'        => $doneAt,
                ]);
                $this->jobRepository->updateJob($job);
                return $job;
            }

            $imported = $job->importedCount;
            $updated = $job->updatedCount;
            $skipped = $job->skippedCount;
            $failed = $job->failedCount;
            $processed = $job->processedItems;
            $lastError = $job->lastError;

            foreach ($pending as $item) {
                $currentJobState = $this->jobRepository->getJob($jobId);
                if ($currentJobState && (ImportJob::STATUS_PAUSED === $currentJobState->status || ImportJob::STATUS_CANCELLED === $currentJobState->status)) {
                    return $currentJobState;
                }

                $job = $this->withJobUpdate($job, [
                    'currentSermonId'    => $item->sermonId,
                    'currentSermonTitle' => $item->sermonTitle !== '' ? $item->sermonTitle : $item->sermonId,
                    'updatedAt'          => $this->clock->timestamp(),
                ]);
                $this->jobRepository->updateJob($job);

                try {
                    $res = $this->importService->importSingle($item->sermonId, [
                        'post_status'           => $job->postStatus,
                        'include_transcripts'   => $job->includeTranscripts,
                        'existing_behavior'     => $job->existingBehavior,
                        'import_featured_image' => $job->importFeaturedImage,
                        'map_taxonomies'        => $job->mapTaxonomies,
                    ]);

                    $action = (string) ($res['action'] ?? 'imported');
                    if ('imported' === $action) {
                        $imported++;
                        $itemStatus = ImportJobItem::STATUS_IMPORTED;
                    } elseif ('updated' === $action) {
                        $updated++;
                        $itemStatus = ImportJobItem::STATUS_UPDATED;
                    } else {
                        $skipped++;
                        $itemStatus = ImportJobItem::STATUS_SKIPPED;
                    }

                    $this->jobRepository->updateJobItem(new ImportJobItem(
                        id: $item->id,
                        jobId: $item->jobId,
                        sermonId: $item->sermonId,
                        sermonTitle: (string) ($res['sermon_title'] ?? $item->sermonTitle),
                        preachDate: $item->preachDate,
                        status: $itemStatus,
                        wpPostId: (int) ($res['post_id'] ?? 0),
                        errorMessage: '',
                        processedAt: $this->clock->timestamp()
                    ));
                } catch (\Throwable $e) {
                    $failed++;
                    $lastError = $e->getMessage();
                    $this->jobRepository->updateJobItem(new ImportJobItem(
                        id: $item->id,
                        jobId: $item->jobId,
                        sermonId: $item->sermonId,
                        sermonTitle: $item->sermonTitle,
                        preachDate: $item->preachDate,
                        status: ImportJobItem::STATUS_FAILED,
                        wpPostId: 0,
                        errorMessage: $lastError,
                        processedAt: $this->clock->timestamp()
                    ));
                }

                $processed++;
                $job = $this->withJobUpdate($job, [
                    'processedItems' => $processed,
                    'importedCount'  => $imported,
                    'updatedCount'   => $updated,
                    'skippedCount'   => $skipped,
                    'failedCount'    => $failed,
                    'lastError'      => $lastError,
                    'updatedAt'      => $this->clock->timestamp(),
                ]);
                $this->jobRepository->updateJob($job);
            }

            // Check if anything remains (either pending items or unfetched pages)
            $remaining = $this->jobRepository->getPendingItems($jobId, 1);
            if (empty($remaining) && $job->cursorDone) {
                $doneAt = $this->clock->timestamp();
                $job = $this->withJobUpdate($job, [
                    'status'             => ImportJob::STATUS_COMPLETED,
                    'totalItems'         => max($job->totalItems, $processed),
                    'currentSermonId'    => '',
                    'currentSermonTitle' => '',
                    'updatedAt'          => $doneAt,
                    'completedAt'        => $doneAt,
                ]);
                $this->jobRepository->updateJob($job);
            } else {
                // Schedule next background tick with a gentle 2-second breath so server & API stay healthy.
                $this->dispatcher->scheduleJobBatch($jobId, 2);
            }

            return $job;
        } finally {
            $this->jobRepository->releaseLock($jobId);
        }
    }

    public function pauseJob(int $jobId): ImportJob
    {
        $job = $this->requireJob($jobId);
        if ($job->isTerminal()) {
            throw new ImporterException('Completed or cancelled jobs cannot be paused.', 409);
        }

        $updated = $this->withJobUpdate($job, [
            'status'    => ImportJob::STATUS_PAUSED,
            'updatedAt' => $this->clock->timestamp(),
        ]);
        $this->jobRepository->updateJob($updated);
        return $updated;
    }

    public function resumeJob(int $jobId): ImportJob
    {
        $job = $this->requireJob($jobId);
        if ($job->isTerminal()) {
            throw new ImporterException('Completed or cancelled jobs cannot be resumed.', 409);
        }

        $updated = $this->withJobUpdate($job, [
            'status'    => ImportJob::STATUS_PENDING,
            'updatedAt' => $this->clock->timestamp(),
        ]);
        $this->jobRepository->updateJob($updated);
        $this->dispatcher->scheduleJobBatch($jobId, 0);
        return $updated;
    }

    public function cancelJob(int $jobId): ImportJob
    {
        $job = $this->requireJob($jobId);
        if ($job->isTerminal()) {
            return $job;
        }

        $now = $this->clock->timestamp();
        $updated = $this->withJobUpdate($job, [
            'status'             => ImportJob::STATUS_CANCELLED,
            'currentSermonId'    => '',
            'currentSermonTitle' => '',
            'updatedAt'          => $now,
            'completedAt'        => $now,
        ]);
        $this->jobRepository->updateJob($updated);
        return $updated;
    }

    /**
     * @return array{jobs: array<int, array<string, mixed>>}
     */
    public function listJobs(int $limit = 20): array
    {
        $jobs = $this->jobRepository->listJobs($limit);
        return [
            'jobs' => array_map(static fn(ImportJob $j): array => $j->toArray(), $jobs),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getJobDetails(int $jobId, int $itemsLimit = 50, int $itemsOffset = 0): array
    {
        $job = $this->requireJob($jobId);
        $items = $this->jobRepository->listJobItems($jobId, $itemsLimit, $itemsOffset);

        return [
            'job'   => $job->toArray(),
            'items' => array_map(static fn(ImportJobItem $i): array => $i->toArray(), $items),
        ];
    }

    private function fetchNextCursorPage(ImportJob $job): ImportJob
    {
        $apiKey = $this->settingsService->getApiKey();
        if ('' === $apiKey) {
            $fail = $this->withJobUpdate($job, [
                'status'    => ImportJob::STATUS_FAILED,
                'lastError' => 'SermonAudio API Key is missing.',
                'updatedAt' => $this->clock->timestamp(),
            ]);
            $this->jobRepository->updateJob($fail);
            return $fail;
        }

        $nextPage = $job->cursorPage + 1;
        $window = DateRangeWindowCalculator::buildPaddedApiWindow(
            $job->dateFrom,
            $job->dateTo,
            $this->clock->timezone()
        );

        $query = new SermonSearchQuery(
            broadcasterId: $job->broadcasterId,
            page: $nextPage,
            pageSize: self::PAGE_SIZE,
            dateFrom: $job->dateFrom,
            dateTo: $job->dateTo,
            sortBy: 'newest',
            preachedAfterTimestamp: $window['after'],
            preachedBeforeTimestamp: $window['before']
        );

        $pageResult = $this->gateway->listSermons($query, $apiKey);
        $newItems = $this->filterPageToItems($pageResult->items, $job->dateFrom, $job->dateTo);
        $added = $this->jobRepository->appendItems($job->id, $newItems);

        $updated = $this->withJobUpdate($job, [
            'cursorPage' => $nextPage,
            'cursorDone' => !$pageResult->hasNext,
            'totalItems' => max($job->totalItems, $job->processedItems + $added),
            'updatedAt'  => $this->clock->timestamp(),
        ]);
        $this->jobRepository->updateJob($updated);

        return $updated;
    }

    /**
     * @param \SermonPress\IA\Importer\domain\model\SermonDetail[] $sermons
     * @return ImportJobItem[]
     */
    private function filterPageToItems(array $sermons, string $dateFrom, string $dateTo): array
    {
        $tz = $this->clock->timezone();
        $items = [];
        foreach ($sermons as $sermon) {
            if (('' !== $dateFrom || '' !== $dateTo) && !DateRangeWindowCalculator::matchesDateRange($sermon, $dateFrom, $dateTo, $tz)) {
                continue;
            }
            $items[] = new ImportJobItem(
                id: 0,
                jobId: 0,
                sermonId: $sermon->sermonId,
                sermonTitle: $sermon->effectiveTitle(),
                preachDate: $sermon->preachDate,
                status: ImportJobItem::STATUS_PENDING,
                wpPostId: 0,
                errorMessage: '',
                processedAt: 0
            );
        }
        return $items;
    }

    private function assertReadyToQueue(): void
    {
        $dependency = $this->settingsService->getDependencyStatus();
        if (!$dependency->active) {
            throw new ImporterException(
                'Church Content – Sermons, Events and More must be installed and activated before importing sermons.',
                409
            );
        }

        $settings = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();
        if ('' === $settings->broadcasterId || '' === $apiKey) {
            throw new ImporterException(
                'Please configure and connect your SermonAudio API Key and Broadcaster first.',
                400
            );
        }
    }

    private function requireJob(int $jobId): ImportJob
    {
        $job = $this->jobRepository->getJob($jobId);
        if (!$job) {
            throw new ImporterException('Import job not found.', 404);
        }
        return $job;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function buildNewJob(
        string $jobType,
        string $broadcasterId,
        array $options,
        string $dateFrom,
        string $dateTo,
        int $totalItems,
        int $cursorPage,
        bool $cursorDone,
        int $now
    ): ImportJob {
        $settings = $this->settingsService->getSettings();

        return new ImportJob(
            id: 0,
            jobType: $jobType,
            status: ImportJob::STATUS_PENDING,
            broadcasterId: $broadcasterId,
            postStatus: $this->resolvePostStatus($options, $settings->defaultPostStatus),
            includeTranscripts: $this->resolveBool($options, 'include_transcripts', $settings->includeTranscripts),
            existingBehavior: $this->resolveExistingBehavior($options, $settings->existingBehavior),
            importFeaturedImage: $this->resolveBool($options, 'import_featured_image', $settings->importFeaturedImage),
            mapTaxonomies: $this->resolveBool($options, 'map_taxonomies', $settings->mapTaxonomies),
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            totalItems: $totalItems,
            processedItems: 0,
            importedCount: 0,
            updatedCount: 0,
            skippedCount: 0,
            failedCount: 0,
            cursorPage: $cursorPage,
            cursorDone: $cursorDone,
            currentSermonId: '',
            currentSermonTitle: '',
            lastError: '',
            createdAt: $now,
            updatedAt: $now,
            completedAt: 0
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function resolvePostStatus(array $options, string $fallback): string
    {
        $val = isset($options['post_status']) ? (string) $options['post_status'] : $fallback;
        return in_array($val, ['publish', 'draft'], true) ? $val : 'publish';
    }

    /**
     * @param array<string, mixed> $options
     */
    private function resolveExistingBehavior(array $options, string $fallback): string
    {
        $val = isset($options['existing_behavior']) ? (string) $options['existing_behavior'] : $fallback;
        return in_array($val, ['skip', 'inject_missing_transcript', 'overwrite'], true) ? $val : 'inject_missing_transcript';
    }

    /**
     * @param array<string, mixed> $options
     */
    private function resolveBool(array $options, string $key, bool $fallback): bool
    {
        if (!array_key_exists($key, $options)) {
            return $fallback;
        }
        return filter_var($options[$key], FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $patch
     */
    private function withJobUpdate(ImportJob $job, array $patch): ImportJob
    {
        return new ImportJob(
            id: $job->id,
            jobType: $job->jobType,
            status: (string) ($patch['status'] ?? $job->status),
            broadcasterId: $job->broadcasterId,
            postStatus: $job->postStatus,
            includeTranscripts: $job->includeTranscripts,
            existingBehavior: $job->existingBehavior,
            importFeaturedImage: $job->importFeaturedImage,
            mapTaxonomies: $job->mapTaxonomies,
            dateFrom: $job->dateFrom,
            dateTo: $job->dateTo,
            totalItems: (int) ($patch['totalItems'] ?? $job->totalItems),
            processedItems: (int) ($patch['processedItems'] ?? $job->processedItems),
            importedCount: (int) ($patch['importedCount'] ?? $job->importedCount),
            updatedCount: (int) ($patch['updatedCount'] ?? $job->updatedCount),
            skippedCount: (int) ($patch['skippedCount'] ?? $job->skippedCount),
            failedCount: (int) ($patch['failedCount'] ?? $job->failedCount),
            cursorPage: (int) ($patch['cursorPage'] ?? $job->cursorPage),
            cursorDone: (bool) ($patch['cursorDone'] ?? $job->cursorDone),
            currentSermonId: (string) ($patch['currentSermonId'] ?? $job->currentSermonId),
            currentSermonTitle: (string) ($patch['currentSermonTitle'] ?? $job->currentSermonTitle),
            lastError: (string) ($patch['lastError'] ?? $job->lastError),
            createdAt: $job->createdAt,
            updatedAt: (int) ($patch['updatedAt'] ?? $job->updatedAt),
            completedAt: (int) ($patch['completedAt'] ?? $job->completedAt)
        );
    }
}
