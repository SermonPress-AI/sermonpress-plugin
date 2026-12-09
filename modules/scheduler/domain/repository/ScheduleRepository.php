<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\repository;

use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;

if (!defined('ABSPATH')) {
    exit;
}

interface ScheduleRepository
{
    public function get(): ScheduleSettings;

    public function save(ScheduleSettings $settings): void;
}
