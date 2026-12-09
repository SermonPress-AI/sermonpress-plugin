<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Represents a background import job.
 */
final class ImportJob
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    public const TYPE_SELECTION = 'selection';
    public const TYPE_DATE_RANGE = 'date_range';
    public const TYPE_AUTO_SYNC = 'auto_sync';

    public function __construct(
        public readonly int $id,
        public readonly string $jobType,
        public readonly string $status,
        public readonly string $broadcasterId,
        public readonly string $postStatus,
        public readonly bool $includeTranscripts,
        public readonly string $existingBehavior,
        public readonly bool $importFeaturedImage,
        public readonly bool $mapTaxonomies,
        public readonly string $dateFrom,
        public readonly string $dateTo,
        public readonly int $totalItems,
        public readonly int $processedItems,
        public readonly int $importedCount,
        public readonly int $updatedCount,
        public readonly int $skippedCount,
        public readonly int $failedCount,
        public readonly int $cursorPage,
        public readonly bool $cursorDone,
        public readonly string $currentSermonId,
        public readonly string $currentSermonTitle,
        public readonly string $lastError,
        public readonly int $createdAt,
        public readonly int $updatedAt,
        public readonly int $completedAt
    ) {
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED, self::STATUS_CANCELLED], true);
    }

    public function progressPercent(): int
    {
        if ($this->totalItems <= 0) {
            return $this->status === self::STATUS_COMPLETED ? 100 : 0;
        }
        return min(100, (int) round(($this->processedItems / $this->totalItems) * 100));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'                    => $this->id,
            'job_type'              => $this->jobType,
            'status'                => $this->status,
            'broadcaster_id'        => $this->broadcasterId,
            'post_status'           => $this->postStatus,
            'include_transcripts'   => $this->includeTranscripts,
            'existing_behavior'     => $this->existingBehavior,
            'import_featured_image' => $this->importFeaturedImage,
            'map_taxonomies'        => $this->mapTaxonomies,
            'date_from'             => $this->dateFrom,
            'date_to'               => $this->dateTo,
            'total_items'           => $this->totalItems,
            'processed_items'       => $this->processedItems,
            'imported_count'        => $this->importedCount,
            'updated_count'         => $this->updatedCount,
            'skipped_count'         => $this->skippedCount,
            'failed_count'          => $this->failedCount,
            'cursor_page'           => $this->cursorPage,
            'cursor_done'           => $this->cursorDone,
            'current_sermon_id'     => $this->currentSermonId,
            'current_sermon_title'  => $this->currentSermonTitle,
            'last_error'            => $this->lastError,
            'progress_percent'      => $this->progressPercent(),
            'created_at'            => $this->createdAt,
            'updated_at'            => $this->updatedAt,
            'completed_at'          => $this->completedAt,
        ];
    }
}
