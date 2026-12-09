<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\domain\service;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure calculator that finds the next scheduled UTC timestamp matching a preferred
 * site-local HH:MM time and daily frequency (1..24 times per day).
 */
final class CronNextRunCalculator
{
    public static function calculateNextTimestamp(
        string $preferredTime,
        int $timesPerDay,
        int $nowTimestamp,
        \DateTimeZone $siteTimezone
    ): int {
        $perDay = max(1, min(24, $timesPerDay));
        $interval = max(3600, (int) round(86400 / $perDay));

        $time = preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($preferredTime))
            ? trim($preferredTime)
            : '06:00';

        $nowLocal = (new \DateTimeImmutable('@' . $nowTimestamp))->setTimezone($siteTimezone);
        $todayStr = $nowLocal->format('Y-m-d');
        $anchor = new \DateTimeImmutable($todayStr . ' ' . $time . ':00', $siteTimezone);
        $candidate = $anchor->getTimestamp();

        // Walk backward first if anchor is far ahead (covers early morning hours when timesPerDay > 1).
        while ($candidate - $interval > $nowTimestamp) {
            $candidate -= $interval;
        }

        // Walk forward until strictly in the future.
        while ($candidate <= $nowTimestamp) {
            $candidate += $interval;
        }

        return $candidate;
    }
}
