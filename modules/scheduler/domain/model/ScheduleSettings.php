<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Immutable configuration and run summary for the automated SermonAudio sync cron job.
 */
final class ScheduleSettings
{
    public function __construct(
        public readonly bool $enabled,
        public readonly int $timesPerDay,
        public readonly string $preferredTime,
        public readonly int $lookbackDays,
        public readonly string $postStatus,
        public readonly bool $includeTranscripts,
        public readonly string $existingBehavior,
        public readonly int $lastRunAt,
        public readonly string $lastRunStatus,
        public readonly string $lastRunMessage,
        public readonly int $lastRunJobId
    ) {
    }

    public static function defaults(): self
    {
        return new self(
            enabled: false,
            timesPerDay: 2,
            preferredTime: '06:00',
            lookbackDays: 14,
            postStatus: 'publish',
            includeTranscripts: true,
            existingBehavior: 'inject_missing_transcript',
            lastRunAt: 0,
            lastRunStatus: 'idle',
            lastRunMessage: '',
            lastRunJobId: 0
        );
    }

    public function intervalSeconds(): int
    {
        $perDay = max(1, min(24, $this->timesPerDay));
        return max(3600, (int) round(86400 / $perDay));
    }

    public function withRunResult(int $timestamp, string $status, string $message, int $jobId): self
    {
        return new self(
            enabled: $this->enabled,
            timesPerDay: $this->timesPerDay,
            preferredTime: $this->preferredTime,
            lookbackDays: $this->lookbackDays,
            postStatus: $this->postStatus,
            includeTranscripts: $this->includeTranscripts,
            existingBehavior: $this->existingBehavior,
            lastRunAt: $timestamp,
            lastRunStatus: $status,
            lastRunMessage: $message,
            lastRunJobId: $jobId
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enabled'             => $this->enabled,
            'times_per_day'       => $this->timesPerDay,
            'preferred_time'      => $this->preferredTime,
            'lookback_days'       => $this->lookbackDays,
            'post_status'         => $this->postStatus,
            'include_transcripts' => $this->includeTranscripts,
            'existing_behavior'   => $this->existingBehavior,
            'interval_seconds'    => $this->intervalSeconds(),
            'last_run_at'         => $this->lastRunAt,
            'last_run_status'     => $this->lastRunStatus,
            'last_run_message'    => $this->lastRunMessage,
            'last_run_job_id'     => $this->lastRunJobId,
        ];
    }
}
