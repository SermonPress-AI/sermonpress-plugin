<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\application\service;

use SermonPress\IA\Importer\application\service\BackgroundImportService;
use SermonPress\IA\Importer\domain\model\ImportJob;
use SermonPress\IA\Scheduler\domain\gateway\CronManager;
use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;
use SermonPress\IA\Scheduler\domain\repository\ScheduleRepository;
use SermonPress\IA\Scheduler\domain\schema\ScheduleSettingsSchema;
use SermonPress\IA\Scheduler\domain\service\CronNextRunCalculator;
use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Shared\Clock;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manages the scheduled SermonAudio evaluation cron job and triggers incremental background imports.
 */
final class AutoSyncService
{
    public function __construct(
        private readonly ScheduleRepository $repository,
        private readonly CronManager $cronManager,
        private readonly BackgroundImportService $backgroundService,
        private readonly ConnectionSettingsService $settingsService,
        private readonly Sanitizers $sanitizers,
        private readonly Clock $clock
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getState(): array
    {
        $schedule = $this->repository->get();
        $nextScheduled = $this->cronManager->nextScheduledTimestamp();
        $tz = $this->clock->timezone();

        return [
            'schedule' => array_merge($schedule->toArray(), [
                'next_run_at'        => $nextScheduled ?? 0,
                'next_run_formatted' => $nextScheduled
                    ? (new \DateTimeImmutable('@' . $nextScheduled))->setTimezone($tz)->format('Y-m-d H:i:s T')
                    : '',
                'last_run_formatted' => $schedule->lastRunAt > 0
                    ? (new \DateTimeImmutable('@' . $schedule->lastRunAt))->setTimezone($tz)->format('Y-m-d H:i:s T')
                    : '',
                'site_timezone'      => $tz->getName(),
                'current_site_time'  => $this->clock->now()->format('Y-m-d H:i:s T'),
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveSettings(array $payload): array
    {
        $existing = $this->repository->get();
        $updated = ScheduleSettingsSchema::normalize($payload, $this->sanitizers, $existing);
        $this->repository->save($updated);

        if ($updated->enabled) {
            $nextRun = CronNextRunCalculator::calculateNextTimestamp(
                $updated->preferredTime,
                $updated->timesPerDay,
                $this->clock->timestamp(),
                $this->clock->timezone()
            );
            $this->cronManager->syncSchedule($updated, $nextRun);
        } else {
            $this->cronManager->unschedule();
        }

        $state = $this->getState();
        $state['message'] = $updated->enabled
            ? sprintf(
                'Auto-sync schedule saved (%d time(s)/day anchored at %s).',
                $updated->timesPerDay,
                $updated->preferredTime
            )
            : 'Auto-sync schedule saved and paused.';

        return $state;
    }

    /**
     * Evaluate SermonAudio and enqueue a background import job based on schedule configuration.
     *
     * @return array<string, mixed>
     */
    public function runEvaluation(bool $manualTrigger = false): array
    {
        $schedule = $this->repository->get();
        $now = $this->clock->timestamp();

        if (!$manualTrigger && !$schedule->enabled) {
            return $this->getState();
        }

        $dependency = $this->settingsService->getDependencyStatus();
        $conn = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();

        if (!$dependency->active) {
            $updated = $schedule->withRunResult($now, 'skipped', 'Church Content plugin is not active.', 0);
            $this->repository->save($updated);
            return array_merge($this->getState(), ['message' => 'Skipped: Church Content plugin is not active.']);
        }

        if ('' === $conn->broadcasterId || '' === $apiKey) {
            $updated = $schedule->withRunResult($now, 'skipped', 'SermonAudio broadcaster or API key is not configured.', 0);
            $this->repository->save($updated);
            return array_merge($this->getState(), ['message' => 'Skipped: SermonAudio is not connected.']);
        }

        $tz = $this->clock->timezone();
        $today = $this->clock->now()->format('Y-m-d');
        $dateFrom = '';
        $dateTo = '';

        if ($schedule->lookbackDays > 0) {
            $fromDt = (new \DateTimeImmutable($today . ' 00:00:00', $tz))
                ->modify('-' . $schedule->lookbackDays . ' days');
            $dateFrom = $fromDt->format('Y-m-d');
            $dateTo = $today;
        }

        try {
            $job = $this->backgroundService->queueDateRange(
                $dateFrom,
                $dateTo,
                [
                    'post_status'           => $schedule->postStatus,
                    'include_transcripts'   => $schedule->includeTranscripts,
                    'existing_behavior'     => $schedule->existingBehavior,
                    'import_featured_image' => $conn->importFeaturedImage,
                    'map_taxonomies'        => $conn->mapTaxonomies,
                ],
                ImportJob::TYPE_AUTO_SYNC
            );

            $msg = sprintf(
                'Queued auto-sync job #%d (%s).',
                $job->id,
                '' !== $dateFrom ? sprintf('from %s to %s', $dateFrom, $dateTo) : 'full catalog'
            );

            $updated = $schedule->withRunResult($now, 'queued', $msg, $job->id);
            $this->repository->save($updated);

            return array_merge($this->getState(), [
                'message' => $msg,
                'job'     => $job->toArray(),
            ]);
        } catch (\Throwable $e) {
            $updated = $schedule->withRunResult($now, 'error', $e->getMessage(), 0);
            $this->repository->save($updated);
            throw $e;
        }
    }
}
