<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Immutable search and pagination query for SermonAudio sermons.
 */
final class SermonSearchQuery
{
    public function __construct(
        public readonly string $broadcasterId,
        public readonly int $page = 1,
        public readonly int $pageSize = 20,
        public readonly string $searchKeyword = '',
        public readonly bool $includeTranscripts = false,
        public readonly string $speakerName = '',
        public readonly string $series = '',
        public readonly string $book = '',
        public readonly string $eventType = '',
        public readonly ?int $year = null,
        public readonly string $dateFrom = '',
        public readonly string $dateTo = '',
        public readonly bool $requireAudio = false,
        public readonly bool $requireVideo = false,
        public readonly bool $requirePdf = false,
        public readonly string $sortBy = 'newest',
        public readonly ?int $preachedAfterTimestamp = null,
        public readonly ?int $preachedBeforeTimestamp = null
    ) {
    }

    public function withPage(int $page): self
    {
        return new self(
            broadcasterId: $this->broadcasterId,
            page: max(1, $page),
            pageSize: $this->pageSize,
            searchKeyword: $this->searchKeyword,
            includeTranscripts: $this->includeTranscripts,
            speakerName: $this->speakerName,
            series: $this->series,
            book: $this->book,
            eventType: $this->eventType,
            year: $this->year,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            requireAudio: $this->requireAudio,
            requireVideo: $this->requireVideo,
            requirePdf: $this->requirePdf,
            sortBy: $this->sortBy,
            preachedAfterTimestamp: $this->preachedAfterTimestamp,
            preachedBeforeTimestamp: $this->preachedBeforeTimestamp
        );
    }

    public function withTimestampBounds(?int $after, ?int $before): self
    {
        return new self(
            broadcasterId: $this->broadcasterId,
            page: $this->page,
            pageSize: $this->pageSize,
            searchKeyword: $this->searchKeyword,
            includeTranscripts: $this->includeTranscripts,
            speakerName: $this->speakerName,
            series: $this->series,
            book: $this->book,
            eventType: $this->eventType,
            year: $this->year,
            dateFrom: $this->dateFrom,
            dateTo: $this->dateTo,
            requireAudio: $this->requireAudio,
            requireVideo: $this->requireVideo,
            requirePdf: $this->requirePdf,
            sortBy: $this->sortBy,
            preachedAfterTimestamp: $after,
            preachedBeforeTimestamp: $before
        );
    }
}
