<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\repository;

use SermonPress\IA\Importer\domain\model\ImportJob;
use SermonPress\IA\Importer\domain\model\ImportJobItem;
use SermonPress\IA\Importer\domain\repository\ImportJobRepository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Custom-table repository for background import jobs and queued sermon items.
 */
final class TableImportJobRepository implements ImportJobRepository
{
    public static function jobsTable(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'spia_import_jobs';
    }

    public static function itemsTable(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'spia_import_items';
    }

    public function createJob(ImportJob $job, array $items): int
    {
        global $wpdb;

        $wpdb->insert(
            self::jobsTable(),
            [
                'job_type'              => $job->jobType,
                'status'                => $job->status,
                'broadcaster_id'        => $job->broadcasterId,
                'post_status'           => $job->postStatus,
                'include_transcripts'   => $job->includeTranscripts ? 1 : 0,
                'existing_behavior'     => $job->existingBehavior,
                'import_featured_image' => $job->importFeaturedImage ? 1 : 0,
                'map_taxonomies'        => $job->mapTaxonomies ? 1 : 0,
                'date_from'             => $job->dateFrom,
                'date_to'               => $job->dateTo,
                'total_items'           => $job->totalItems,
                'processed_items'       => $job->processedItems,
                'imported_count'        => $job->importedCount,
                'updated_count'         => $job->updatedCount,
                'skipped_count'         => $job->skippedCount,
                'failed_count'          => $job->failedCount,
                'cursor_page'           => $job->cursorPage,
                'cursor_done'           => $job->cursorDone ? 1 : 0,
                'current_sermon_id'     => $job->currentSermonId,
                'current_sermon_title'  => $job->currentSermonTitle,
                'last_error'            => $job->lastError,
                'created_at'            => $job->createdAt,
                'updated_at'            => $job->updatedAt,
                'completed_at'          => $job->completedAt,
            ],
            [
                '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d',
                '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d',
                '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%d',
            ]
        );

        $jobId = (int) $wpdb->insert_id;
        if ($jobId > 0 && !empty($items)) {
            $this->appendItems($jobId, $items);
        }

        return $jobId;
    }

    public function getJob(int $jobId): ?ImportJob
    {
        global $wpdb;

        $table = self::jobsTable();
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $jobId),
            ARRAY_A
        );

        return is_array($row) ? $this->hydrateJob($row) : null;
    }

    public function listJobs(int $limit = 20): array
    {
        global $wpdb;

        $table = self::jobsTable();
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", max(1, min(100, $limit))),
            ARRAY_A
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map([$this, 'hydrateJob'], $rows);
    }

    public function listJobItems(int $jobId, int $limit = 50, int $offset = 0): array
    {
        global $wpdb;

        $table = self::itemsTable();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE job_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
                $jobId,
                max(1, min(200, $limit)),
                max(0, $offset)
            ),
            ARRAY_A
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map([$this, 'hydrateItem'], $rows);
    }

    public function getPendingItems(int $jobId, int $limit): array
    {
        global $wpdb;

        $table = self::itemsTable();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE job_id = %d AND status = %s ORDER BY id ASC LIMIT %d",
                $jobId,
                ImportJobItem::STATUS_PENDING,
                max(1, min(50, $limit))
            ),
            ARRAY_A
        );

        if (!is_array($rows)) {
            return [];
        }

        return array_map([$this, 'hydrateItem'], $rows);
    }

    public function appendItems(int $jobId, array $items): int
    {
        global $wpdb;

        $added = 0;
        $table = self::itemsTable();

        foreach ($items as $item) {
            $ok = $wpdb->insert(
                $table,
                [
                    'job_id'        => $jobId,
                    'sermon_id'     => $item->sermonId,
                    'sermon_title'  => $item->sermonTitle,
                    'preach_date'   => $item->preachDate,
                    'status'        => $item->status,
                    'wp_post_id'    => $item->wpPostId,
                    'error_message' => $item->errorMessage,
                    'processed_at'  => $item->processedAt,
                ],
                ['%d', '%s', '%s', '%s', '%s', '%d', '%s', '%d']
            );
            if ($ok) {
                $added++;
            }
        }

        return $added;
    }

    public function updateJob(ImportJob $job): void
    {
        global $wpdb;

        $wpdb->update(
            self::jobsTable(),
            [
                'status'               => $job->status,
                'total_items'          => $job->totalItems,
                'processed_items'      => $job->processedItems,
                'imported_count'       => $job->importedCount,
                'updated_count'        => $job->updatedCount,
                'skipped_count'        => $job->skippedCount,
                'failed_count'         => $job->failedCount,
                'cursor_page'          => $job->cursorPage,
                'cursor_done'          => $job->cursorDone ? 1 : 0,
                'current_sermon_id'    => $job->currentSermonId,
                'current_sermon_title' => $job->currentSermonTitle,
                'last_error'           => $job->lastError,
                'updated_at'           => $job->updatedAt,
                'completed_at'         => $job->completedAt,
            ],
            ['id' => $job->id],
            ['%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d'],
            ['%d']
        );
    }

    public function updateJobItem(ImportJobItem $item): void
    {
        global $wpdb;

        $wpdb->update(
            self::itemsTable(),
            [
                'sermon_title'  => $item->sermonTitle,
                'status'        => $item->status,
                'wp_post_id'    => $item->wpPostId,
                'error_message' => $item->errorMessage,
                'processed_at'  => $item->processedAt,
            ],
            ['id' => $item->id],
            ['%s', '%s', '%d', '%s', '%d'],
            ['%d']
        );
    }

    public function acquireLock(int $jobId, int $ttlSeconds = 55): bool
    {
        $key = 'spia_job_lock_' . $jobId;
        if (false !== get_transient($key)) {
            return false;
        }
        return set_transient($key, time(), $ttlSeconds);
    }

    public function releaseLock(int $jobId): void
    {
        delete_transient('spia_job_lock_' . $jobId);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateJob(array $row): ImportJob
    {
        return new ImportJob(
            id: (int) $row['id'],
            jobType: (string) $row['job_type'],
            status: (string) $row['status'],
            broadcasterId: (string) $row['broadcaster_id'],
            postStatus: (string) $row['post_status'],
            includeTranscripts: !empty($row['include_transcripts']),
            existingBehavior: (string) $row['existing_behavior'],
            importFeaturedImage: !empty($row['import_featured_image']),
            mapTaxonomies: !empty($row['map_taxonomies']),
            dateFrom: (string) $row['date_from'],
            dateTo: (string) $row['date_to'],
            totalItems: (int) $row['total_items'],
            processedItems: (int) $row['processed_items'],
            importedCount: (int) $row['imported_count'],
            updatedCount: (int) $row['updated_count'],
            skippedCount: (int) $row['skipped_count'],
            failedCount: (int) $row['failed_count'],
            cursorPage: (int) $row['cursor_page'],
            cursorDone: !empty($row['cursor_done']),
            currentSermonId: (string) $row['current_sermon_id'],
            currentSermonTitle: (string) $row['current_sermon_title'],
            lastError: (string) $row['last_error'],
            createdAt: (int) $row['created_at'],
            updatedAt: (int) $row['updated_at'],
            completedAt: (int) $row['completed_at']
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateItem(array $row): ImportJobItem
    {
        return new ImportJobItem(
            id: (int) $row['id'],
            jobId: (int) $row['job_id'],
            sermonId: (string) $row['sermon_id'],
            sermonTitle: (string) $row['sermon_title'],
            preachDate: (string) $row['preach_date'],
            status: (string) $row['status'],
            wpPostId: (int) $row['wp_post_id'],
            errorMessage: (string) $row['error_message'],
            processedAt: (int) $row['processed_at']
        );
    }
}
