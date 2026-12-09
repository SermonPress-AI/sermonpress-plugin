<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure\repository;

use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;
use SermonPress\IA\Scheduler\domain\repository\ScheduleRepository;
use SermonPress\IA\Scheduler\domain\schema\ScheduleSettingsSchema;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress options-backed repository for auto-sync schedule settings.
 */
final class OptionScheduleRepository implements ScheduleRepository
{
    public const OPTION_SCHEDULE = 'spia_schedule_settings';

    public function __construct(private readonly Sanitizers $sanitizers)
    {
    }

    public function get(): ScheduleSettings
    {
        $raw = get_option(self::OPTION_SCHEDULE, []);
        if (!is_array($raw)) {
            return ScheduleSettings::defaults();
        }

        return ScheduleSettingsSchema::normalize($raw, $this->sanitizers);
    }

    public function save(ScheduleSettings $settings): void
    {
        update_option(self::OPTION_SCHEDULE, $settings->toArray(), false);
    }
}
