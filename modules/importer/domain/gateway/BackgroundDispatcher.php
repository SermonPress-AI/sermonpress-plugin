<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\gateway;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schedules asynchronous background batch processing for an import job.
 */
interface BackgroundDispatcher
{
    public function scheduleJobBatch(int $jobId, int $delaySeconds = 0): void;
}
