<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\gateway;

use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;

if (!defined('ABSPATH')) {
    exit;
}

interface CronManager
{
    public function syncSchedule(ScheduleSettings $settings, int $nextRunTimestamp): void;

    public function unschedule(): void;

    public function nextScheduledTimestamp(): ?int;
}
