<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\wordpress;

use SermonPress\IA\Importer\application\service\BackgroundImportService;
use SermonPress\IA\Importer\domain\gateway\BackgroundDispatcher;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP-Cron dispatcher and hook handler for background import batches.
 */
final class CronHooks implements BackgroundDispatcher
{
    public const HOOK_PROCESS_BATCH = 'spia_process_import_job';

    /**
     * @param callable(): BackgroundImportService $serviceResolver
     */
    public static function register(callable $serviceResolver): void
    {
        add_action(self::HOOK_PROCESS_BATCH, static function (int $jobId) use ($serviceResolver): void {
            if ($jobId <= 0) {
                return;
            }
            $serviceResolver()->processBatch($jobId);
        }, 10, 1);
    }

    public function scheduleJobBatch(int $jobId, int $delaySeconds = 0): void
    {
        if ($jobId <= 0) {
            return;
        }

        $when = time() + max(0, $delaySeconds);
        if (!wp_next_scheduled(self::HOOK_PROCESS_BATCH, [$jobId])) {
            wp_schedule_single_event($when, self::HOOK_PROCESS_BATCH, [$jobId]);
        }

        if (0 === $delaySeconds && function_exists('spawn_cron')) {
            spawn_cron();
        }
    }

    public static function unscheduleAll(): void
    {
        $crons = _get_cron_array();
        if (!is_array($crons)) {
            return;
        }

        foreach ($crons as $timestamp => $hooks) {
            if (!is_array($hooks) || empty($hooks[self::HOOK_PROCESS_BATCH])) {
                continue;
            }
            foreach ($hooks[self::HOOK_PROCESS_BATCH] as $entry) {
                $args = is_array($entry['args'] ?? null) ? $entry['args'] : [];
                wp_unschedule_event((int) $timestamp, self::HOOK_PROCESS_BATCH, $args);
            }
        }
    }
}
