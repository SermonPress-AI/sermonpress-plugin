<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\gateway;

use SermonPress\IA\Settings\domain\model\DependencyStatus;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Port to inspect required WordPress plugin dependencies (Church Content).
 */
interface DependencyChecker
{
    public function checkChurchContent(): DependencyStatus;
}
