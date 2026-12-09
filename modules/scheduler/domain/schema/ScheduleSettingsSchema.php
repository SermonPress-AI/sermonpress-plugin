<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\schema;

use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schema normalizer for automated sync schedule settings.
 */
final class ScheduleSettingsSchema
{
    public const VALID_STATUSES = ['publish', 'draft'];
    public const VALID_EXISTING_BEHAVIORS = ['skip', 'inject_missing_transcript', 'overwrite'];

    /**
     * @param array<string, mixed> $raw
     */
    public static function normalize(array $raw, Sanitizers $sanitizers, ?ScheduleSettings $existing = null): ScheduleSettings
    {
        $base = $existing ?? ScheduleSettings::defaults();

        $enabled = array_key_exists('enabled', $raw)
            ? filter_var($raw['enabled'], FILTER_VALIDATE_BOOLEAN)
            : $base->enabled;

        $timesPerDay = array_key_exists('times_per_day', $raw)
            ? max(1, min(24, $sanitizers->absInt($raw['times_per_day'])))
            : $base->timesPerDay;

        $preferredTime = array_key_exists('preferred_time', $raw)
            ? trim($sanitizers->text((string) $raw['preferred_time']))
            : $base->preferredTime;
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $preferredTime)) {
            $preferredTime = $base->preferredTime;
        }

        $lookbackDays = array_key_exists('lookback_days', $raw)
            ? min(3650, $sanitizers->absInt($raw['lookback_days']))
            : $base->lookbackDays;

        $postStatus = array_key_exists('post_status', $raw)
            ? $sanitizers->key((string) $raw['post_status'])
            : $base->postStatus;
        if (!in_array($postStatus, self::VALID_STATUSES, true)) {
            $postStatus = $base->postStatus;
        }

        $includeTranscripts = array_key_exists('include_transcripts', $raw)
            ? filter_var($raw['include_transcripts'], FILTER_VALIDATE_BOOLEAN)
            : $base->includeTranscripts;

        $existingBehavior = array_key_exists('existing_behavior', $raw)
            ? $sanitizers->key((string) $raw['existing_behavior'])
            : $base->existingBehavior;
        if (!in_array($existingBehavior, self::VALID_EXISTING_BEHAVIORS, true)) {
            $existingBehavior = $base->existingBehavior;
        }

        $lastRunAt = array_key_exists('last_run_at', $raw)
            ? $sanitizers->absInt($raw['last_run_at'])
            : $base->lastRunAt;

        $lastRunStatus = array_key_exists('last_run_status', $raw)
            ? $sanitizers->key((string) $raw['last_run_status'])
            : $base->lastRunStatus;
        if ('' === $lastRunStatus) {
            $lastRunStatus = 'idle';
        }

        $lastRunMessage = array_key_exists('last_run_message', $raw)
            ? $sanitizers->text((string) $raw['last_run_message'])
            : $base->lastRunMessage;

        $lastRunJobId = array_key_exists('last_run_job_id', $raw)
            ? $sanitizers->absInt($raw['last_run_job_id'])
            : $base->lastRunJobId;

        return new ScheduleSettings(
            enabled: $enabled,
            timesPerDay: $timesPerDay,
            preferredTime: $preferredTime,
            lookbackDays: $lookbackDays,
            postStatus: $postStatus,
            includeTranscripts: $includeTranscripts,
            existingBehavior: $existingBehavior,
            lastRunAt: $lastRunAt,
            lastRunStatus: $lastRunStatus,
            lastRunMessage: $lastRunMessage,
            lastRunJobId: $lastRunJobId
        );
    }
}
