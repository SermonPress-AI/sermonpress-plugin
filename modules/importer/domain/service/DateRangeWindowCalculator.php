<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\service;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\model\SermonDetail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure date, hour, and timezone calculator for SermonAudio date-range queries and WP post dates.
 */
final class DateRangeWindowCalculator
{
    /**
     * Validate YYYY-MM-DD format and return normalized string, or empty string if blank.
     */
    public static function normalizeDateString(string $date): string
    {
        $trimmed = trim($date);
        if ('' === $trimmed) {
            return '';
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            throw new ImporterException(sprintf('Invalid date "%s". Expected YYYY-MM-DD format.', $trimmed), 422);
        }

        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, new \DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d') !== $trimmed) {
            throw new ImporterException(sprintf('Invalid calendar date "%s".', $trimmed), 422);
        }

        return $trimmed;
    }

    /**
     * Compute padded UTC UNIX timestamp bounds for SermonAudio API queries so timezone differences
     * or inclusive/exclusive API edge conditions never drop sermons on boundary dates.
     *
     * @return array{after: ?int, before: ?int}
     */
    public static function buildPaddedApiWindow(string $dateFrom, string $dateTo, \DateTimeZone $siteTimezone): array
    {
        $from = self::normalizeDateString($dateFrom);
        $to = self::normalizeDateString($dateTo);

        if ('' !== $from && '' !== $to && $from > $to) {
            throw new ImporterException('Start date must be on or before the end date.', 422);
        }

        $after = null;
        if ('' !== $from) {
            $startLocal = new \DateTimeImmutable($from . ' 00:00:00', $siteTimezone);
            // Subtract 24h buffer to safely span any broadcaster timezone west/east of UTC.
            $after = $startLocal->getTimestamp() - 86400;
        }

        $before = null;
        if ('' !== $to) {
            $endLocal = new \DateTimeImmutable($to . ' 23:59:59', $siteTimezone);
            // Add 24h buffer so sermons preached late in western timezones are always included.
            $before = $endLocal->getTimestamp() + 86400;
        }

        return [
            'after'  => $after,
            'before' => $before,
        ];
    }

    /**
     * Determine the sermon's canonical local YYYY-MM-DD date.
     */
    public static function resolveSermonDate(SermonDetail $sermon, \DateTimeZone $siteTimezone): string
    {
        $preachDate = trim($sermon->preachDate);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $preachDate, $m)) {
            return $m[0];
        }

        if ($sermon->publishTimestamp > 0) {
            return (new \DateTimeImmutable('@' . $sermon->publishTimestamp))
                ->setTimezone($siteTimezone)
                ->format('Y-m-d');
        }

        return '';
    }

    /**
     * Precisely filter a sermon against an inclusive [dateFrom, dateTo] range.
     */
    public static function matchesDateRange(
        SermonDetail $sermon,
        string $dateFrom,
        string $dateTo,
        \DateTimeZone $siteTimezone
    ): bool {
        $from = self::normalizeDateString($dateFrom);
        $to = self::normalizeDateString($dateTo);

        if ('' === $from && '' === $to) {
            return true;
        }

        $sermonDate = self::resolveSermonDate($sermon, $siteTimezone);
        if ('' === $sermonDate) {
            return false;
        }

        if ('' !== $from && $sermonDate < $from) {
            return false;
        }
        if ('' !== $to && $sermonDate > $to) {
            return false;
        }

        return true;
    }

    /**
     * Resolve exact WordPress post_date (local) and post_date_gmt (UTC) strings.
     * Uses publishTimestamp time-of-day when it falls on the same preachDate, otherwise 12:00:00
     * in site timezone to avoid midnight UTC conversion shifts.
     *
     * @return array{post_date: string, post_date_gmt: string}
     */
    public static function resolveWordPressPostDates(
        SermonDetail $sermon,
        \DateTimeZone $siteTimezone,
        int $fallbackTimestamp
    ): array {
        $preachDate = trim($sermon->preachDate);
        $hasValidPreachDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $preachDate);

        if ($hasValidPreachDate) {
            $timePart = '12:00:00';
            if ($sermon->publishTimestamp > 0) {
                $pubLocal = (new \DateTimeImmutable('@' . $sermon->publishTimestamp))->setTimezone($siteTimezone);
                if ($pubLocal->format('Y-m-d') === $preachDate) {
                    $timePart = $pubLocal->format('H:i:s');
                }
            }
            $local = new \DateTimeImmutable($preachDate . ' ' . $timePart, $siteTimezone);
        } elseif ($sermon->publishTimestamp > 0) {
            $local = (new \DateTimeImmutable('@' . $sermon->publishTimestamp))->setTimezone($siteTimezone);
        } else {
            $local = (new \DateTimeImmutable('@' . $fallbackTimestamp))->setTimezone($siteTimezone);
        }

        $utc = $local->setTimezone(new \DateTimeZone('UTC'));

        return [
            'post_date'     => $local->format('Y-m-d H:i:s'),
            'post_date_gmt' => $utc->format('Y-m-d H:i:s'),
        ];
    }
}
