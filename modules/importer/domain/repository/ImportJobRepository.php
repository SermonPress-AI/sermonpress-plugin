<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\repository;

use SermonPress\IA\Importer\domain\model\ImportJob;
use SermonPress\IA\Importer\domain\model\ImportJobItem;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistence contract for background import jobs and queued sermon items.
 */
interface ImportJobRepository
{
    /**
     * @param ImportJobItem[] $items
     */
    public function createJob(ImportJob $job, array $items): int;

    public function getJob(int $jobId): ?ImportJob;

    /**
     * @return ImportJob[]
     */
    public function listJobs(int $limit = 20): array;

    /**
     * @return ImportJobItem[]
     */
    public function listJobItems(int $jobId, int $limit = 50, int $offset = 0): array;

    /**
     * @return ImportJobItem[]
     */
    public function getPendingItems(int $jobId, int $limit): array;

    /**
     * @param ImportJobItem[] $items
     */
    public function appendItems(int $jobId, array $items): int;

    public function updateJob(ImportJob $job): void;

    public function updateJobItem(ImportJobItem $item): void;

    public function acquireLock(int $jobId, int $ttlSeconds = 55): bool;

    public function releaseLock(int $jobId): void;
}
