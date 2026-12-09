<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\application\service;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\gateway\SermonAudioGateway;
use SermonPress\IA\Importer\domain\model\SermonSearchQuery;
use SermonPress\IA\Importer\domain\repository\SermonPostRepository;
use SermonPress\IA\Importer\domain\service\DateRangeWindowCalculator;
use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Shared\Clock;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lists and filters SermonAudio publications for the configured broadcaster,
 * enriching each entry with its local WordPress Church Content import status.
 */
final class SermonCatalogService
{
    public function __construct(
        private readonly SermonAudioGateway $gateway,
        private readonly SermonPostRepository $postRepository,
        private readonly ConnectionSettingsService $settingsService,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function browse(array $filters): array
    {
        $settings = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();

        if ('' === $settings->broadcasterId || '' === $apiKey) {
            throw new ImporterException(
                'Please configure and connect your SermonAudio API Key and Broadcaster first.',
                400
            );
        }

        $dateFrom = DateRangeWindowCalculator::normalizeDateString((string) ($filters['date_from'] ?? ''));
        $dateTo = DateRangeWindowCalculator::normalizeDateString((string) ($filters['date_to'] ?? ''));
        $window = DateRangeWindowCalculator::buildPaddedApiWindow($dateFrom, $dateTo, $this->clock->timezone());

        $page = max(1, (int) ($filters['page'] ?? 1));
        $pageSize = max(1, min(100, (int) ($filters['page_size'] ?? 20)));
        $searchKeyword = trim((string) ($filters['search'] ?? ''));

        $query = new SermonSearchQuery(
            broadcasterId: $settings->broadcasterId,
            page: $page,
            pageSize: $pageSize,
            searchKeyword: $searchKeyword,
            includeTranscripts: '' !== $searchKeyword && filter_var($filters['search_transcripts'] ?? false, FILTER_VALIDATE_BOOLEAN),
            speakerName: trim((string) ($filters['speaker'] ?? '')),
            series: trim((string) ($filters['series'] ?? '')),
            book: trim((string) ($filters['book'] ?? '')),
            eventType: trim((string) ($filters['event_type'] ?? '')),
            year: !empty($filters['year']) ? abs((int) $filters['year']) : null,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            requireAudio: filter_var($filters['require_audio'] ?? false, FILTER_VALIDATE_BOOLEAN),
            requireVideo: filter_var($filters['require_video'] ?? false, FILTER_VALIDATE_BOOLEAN),
            requirePdf: filter_var($filters['require_pdf'] ?? false, FILTER_VALIDATE_BOOLEAN),
            sortBy: trim((string) ($filters['sort_by'] ?? 'newest')) ?: 'newest',
            preachedAfterTimestamp: $window['after'],
            preachedBeforeTimestamp: $window['before']
        );

        $resultPage = $this->gateway->listSermons($query, $apiKey);
        $items = $resultPage->items;

        // Apply exact inclusive local date filtering when date range is specified.
        if ('' !== $dateFrom || '' !== $dateTo) {
            $items = array_values(array_filter(
                $items,
                fn($sermon): bool => DateRangeWindowCalculator::matchesDateRange(
                    $sermon,
                    $dateFrom,
                    $dateTo,
                    $this->clock->timezone()
                )
            ));
        }

        $sermonIds = array_map(static fn($s): string => $s->sermonId, $items);
        $importedMap = !empty($sermonIds) ? $this->postRepository->findImportedMap($sermonIds) : [];

        $enriched = array_map(static function ($sermon) use ($importedMap): array {
            $row = $sermon->toArray();
            $local = $importedMap[$sermon->sermonId] ?? null;
            $row['import_status'] = $local ? [
                'imported'       => true,
                'post_id'        => $local['post_id'],
                'post_status'    => $local['post_status'],
                'edit_url'       => $local['edit_url'],
                'view_url'       => $local['view_url'],
                'has_transcript' => $local['has_transcript'],
            ] : [
                'imported'       => false,
                'post_id'        => 0,
                'post_status'    => '',
                'edit_url'       => '',
                'view_url'       => '',
                'has_transcript' => false,
            ];
            return $row;
        }, $items);

        return [
            'items'       => $enriched,
            'total_count' => $resultPage->totalCount,
            'page'        => $resultPage->page,
            'page_size'   => $resultPage->pageSize,
            'total_pages' => $resultPage->totalPages(),
            'has_next'    => $resultPage->hasNext,
        ];
    }

    /**
     * Fetch filter dropdown options (speakers, series, books, event types, years) for the broadcaster.
     *
     * @return array<string, mixed>
     */
    public function getFilterOptions(): array
    {
        $settings = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();

        if ('' === $settings->broadcasterId || '' === $apiKey) {
            throw new ImporterException(
                'Please configure and connect your SermonAudio API Key and Broadcaster first.',
                400
            );
        }

        return $this->gateway->getFilterOptions($settings->broadcasterId, $apiKey)->toArray();
    }
}
