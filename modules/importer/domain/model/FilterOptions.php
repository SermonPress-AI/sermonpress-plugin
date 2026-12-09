<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Available SermonAudio filter options for a broadcaster.
 */
final class FilterOptions
{
    /**
     * @param array<int, array{name: string, count: int}> $speakers
     * @param array<int, array{name: string, count: int}> $series
     * @param array<int, array{id: string, name: string, count: int}> $books
     * @param string[] $eventTypes
     * @param int[] $years
     */
    public function __construct(
        public readonly array $speakers,
        public readonly array $series,
        public readonly array $books,
        public readonly array $eventTypes,
        public readonly array $years
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'speakers'    => $this->speakers,
            'series'      => $this->series,
            'books'       => $this->books,
            'event_types' => $this->eventTypes,
            'years'       => $this->years,
        ];
    }
}
