<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Represents a single queued sermon inside a background import job.
 */
final class ImportJobItem
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_UPDATED = 'updated';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        public readonly int $id,
        public readonly int $jobId,
        public readonly string $sermonId,
        public readonly string $sermonTitle,
        public readonly string $preachDate,
        public readonly string $status,
        public readonly int $wpPostId,
        public readonly string $errorMessage,
        public readonly int $processedAt
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'            => $this->id,
            'job_id'        => $this->jobId,
            'sermon_id'     => $this->sermonId,
            'sermon_title'  => $this->sermonTitle,
            'preach_date'   => $this->preachDate,
            'status'        => $this->status,
            'wp_post_id'    => $this->wpPostId,
            'error_message' => $this->errorMessage,
            'processed_at'  => $this->processedAt,
        ];
    }
}
