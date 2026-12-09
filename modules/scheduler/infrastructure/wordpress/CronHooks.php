<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure\wordpress;

use SermonPress\IA\Scheduler\application\service\AutoSyncService;
use SermonPress\IA\Scheduler\domain\gateway\CronManager;
use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;
use SermonPress\IA\Scheduler\domain\repository\ScheduleRepository;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP-Cron integration for recurring SermonAudio sync evaluations.
 */
final class CronHooks implements CronManager
{
    public const HOOK_AUTO_SYNC = 'spia_auto_sync_evaluate';
    public const SCHEDULE_NAME = 'spia_auto_sync_interval';

    /**
     * @param callable(): ScheduleRepository $repoResolver
     * @param callable(): AutoSyncService $serviceResolver
     */
    public static function register(callable $repoResolver, callable $serviceResolver): void
    {
        add_filter('cron_schedules', static function (array $schedules) use ($repoResolver): array {
            $settings = $repoResolver()->get();
            $interval = $settings->intervalSeconds();
            $schedules[self::SCHEDULE_NAME] = [
                'interval' => $interval,
                'display'  => sprintf('SermonPress AI Auto-Sync (%d time(s) daily)', $settings->timesPerDay),
            ];
            return $schedules;
        });

        add_action(self::HOOK_AUTO_SYNC, static function () use ($serviceResolver): void {
            try {
                $serviceResolver()->runEvaluation(false);
            } catch (\Throwable $e) {
                error_log('[SermonPress AI] Scheduled sync evaluation failed: ' . $e->getMessage());
            }
        });
    }

    public function syncSchedule(ScheduleSettings $settings, int $nextRunTimestamp): void
    {
        $this->unschedule();
        if ($settings->enabled) {
            wp_schedule_event($nextRunTimestamp, self::SCHEDULE_NAME, self::HOOK_AUTO_SYNC);
        }
    }

    public function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK_AUTO_SYNC);
    }

    public function nextScheduledTimestamp(): ?int
    {
        $next = wp_next_scheduled(self::HOOK_AUTO_SYNC);
        return false === $next ? null : (int) $next;
    }

    public static function unscheduleAll(): void
    {
        wp_clear_scheduled_hook(self::HOOK_AUTO_SYNC);
    }
}
