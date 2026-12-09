<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\gateway;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\gateway\SermonAudioGateway;
use SermonPress\IA\Importer\domain\model\FilterOptions;
use SermonPress\IA\Importer\domain\model\SermonDetail;
use SermonPress\IA\Importer\domain\model\SermonPage;
use SermonPress\IA\Importer\domain\model\SermonSearchQuery;
use SermonPress\IA\Shared\SsrfGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * HTTP client adapter for SermonAudio API v2.
 */
final class SermonAudioHttpGateway implements SermonAudioGateway
{
    private const API_BASE = 'https://api.sermonaudio.com/v2';

    public function listSermons(SermonSearchQuery $query, string $apiKey): SermonPage
    {
        $params = [
            'broadcasterID' => $query->broadcasterId,
            'page'          => $query->page,
            'pageSize'      => $query->pageSize,
            'lite'          => 'false',
            'sortBy'        => $query->sortBy,
        ];

        if ('' !== $query->searchKeyword) {
            $params['searchKeyword'] = $query->searchKeyword;
            if ($query->includeTranscripts) {
                $params['includeTranscripts'] = 'true';
                $params['cache'] = 'true';
            }
        }

        if ('' !== $query->speakerName) {
            $params['speakerName'] = $query->speakerName;
        }
        if ('' !== $query->series) {
            $params['series'] = $query->series;
        }
        if ('' !== $query->book) {
            $params['book'] = $query->book;
        }
        if ('' !== $query->eventType) {
            $params['eventType'] = $query->eventType;
        }
        if (null !== $query->year && $query->year > 0) {
            $params['year'] = $query->year;
        }
        if ($query->requireAudio) {
            $params['requireAudio'] = 'true';
        }
        if ($query->requireVideo) {
            $params['requireVideo'] = 'true';
        }
        if ($query->requirePdf) {
            $params['requirePDF'] = 'true';
        }
        if (null !== $query->preachedAfterTimestamp) {
            $params['preachedAfterTimestamp'] = $query->preachedAfterTimestamp;
        }
        if (null !== $query->preachedBeforeTimestamp) {
            $params['preachedBeforeTimestamp'] = $query->preachedBeforeTimestamp;
        }

        $url = self::API_BASE . '/node/sermons?' . http_build_query($params);
        $data = $this->requestJson($url, $apiKey);

        $results = is_array($data['results'] ?? null) ? $data['results'] : [];
        $items = [];
        foreach ($results as $row) {
            if (is_array($row)) {
                $items[] = $this->mapSermon($row, $query->broadcasterId);
            }
        }

        return new SermonPage(
            items: $items,
            totalCount: (int) ($data['totalCount'] ?? count($items)),
            page: $query->page,
            pageSize: $query->pageSize,
            hasNext: !empty($data['next'])
        );
    }

    public function getSermon(string $sermonId, string $apiKey): SermonDetail
    {
        $url = self::API_BASE . '/node/sermons/' . rawurlencode($sermonId) . '?lite=false';
        $data = $this->requestJson($url, $apiKey);

        return $this->mapSermon($data, '');
    }

    public function getFilterOptions(string $broadcasterId, string $apiKey): FilterOptions
    {
        $url = self::API_BASE . '/node/broadcasters/' . rawurlencode($broadcasterId) . '/filter_options';
        $data = $this->requestJson($url, $apiKey);

        $speakers = [];
        $speakerCounts = [];
        if (is_array($data['sermonCountsForSpeakers'] ?? null)) {
            foreach ($data['sermonCountsForSpeakers'] as $row) {
                if (is_array($row) && isset($row['speakerID'])) {
                    $speakerCounts[(string) $row['speakerID']] = (int) ($row['count'] ?? 0);
                }
            }
        }

        if (is_array($data['speakers'] ?? null)) {
            foreach ($data['speakers'] as $sp) {
                if (!is_array($sp)) {
                    continue;
                }
                $name = trim((string) ($sp['displayName'] ?? $sp['speaker'] ?? ''));
                if ('' === $name) {
                    continue;
                }
                $id = (string) ($sp['speakerID'] ?? '');
                $speakers[] = [
                    'name'  => $name,
                    'count' => (int) ($sp['sermonCount'] ?? ($speakerCounts[$id] ?? 0)),
                ];
            }
        }

        $series = [];
        if (is_array($data['series'] ?? null)) {
            foreach ($data['series'] as $sr) {
                if (!is_array($sr)) {
                    continue;
                }
                $title = trim((string) ($sr['title'] ?? ''));
                if ('' === $title) {
                    continue;
                }
                $series[] = [
                    'name'  => $title,
                    'count' => (int) ($sr['count'] ?? 0),
                ];
            }
        }

        $books = [];
        if (is_array($data['bibleBooks'] ?? null)) {
            foreach ($data['bibleBooks'] as $bk) {
                if (!is_array($bk)) {
                    continue;
                }
                $id = trim((string) ($bk['book'] ?? $bk['id'] ?? $bk['osisID'] ?? ''));
                $name = trim((string) ($bk['displayName'] ?? $bk['name'] ?? $id));
                if ('' === $id && '' === $name) {
                    continue;
                }
                $books[] = [
                    'id'    => '' !== $id ? $id : $name,
                    'name'  => '' !== $name ? $name : $id,
                    'count' => (int) ($bk['sermonCount'] ?? $bk['count'] ?? 0),
                ];
            }
        }

        $eventTypes = [];
        if (is_array($data['sermonEventTypes'] ?? null)) {
            foreach ($data['sermonEventTypes'] as $ev) {
                if (is_string($ev) && '' !== trim($ev)) {
                    $eventTypes[] = trim($ev);
                } elseif (is_array($ev)) {
                    $label = trim((string) ($ev['displayName'] ?? $ev['eventType'] ?? $ev['name'] ?? ''));
                    if ('' !== $label) {
                        $eventTypes[] = $label;
                    }
                }
            }
        }

        $years = [];
        if (is_array($data['years'] ?? null)) {
            foreach ($data['years'] as $yr) {
                if (is_numeric($yr)) {
                    $years[] = (int) $yr;
                } elseif (is_array($yr) && isset($yr['year'])) {
                    $years[] = (int) $yr['year'];
                }
            }
        }
        rsort($years);

        return new FilterOptions(
            speakers: $speakers,
            series: $series,
            books: $books,
            eventTypes: array_values(array_unique($eventTypes)),
            years: array_values(array_unique($years))
        );
    }

    public function fetchTranscript(string $downloadUrl, string $apiKey): string
    {
        if (!SsrfGuard::isSafeUrl($downloadUrl)) {
            throw new ImporterException('Blocked unsafe transcript download URL.', 400);
        }

        $response = wp_safe_remote_get($downloadUrl, [
            'timeout' => 20,
            'headers' => [
                'X-Api-Key' => $apiKey,
                'Accept'    => 'text/plain, text/vtt, application/json, */*',
            ],
        ]);

        if (is_wp_error($response)) {
            throw new ImporterException('Failed to download transcript: ' . $response->get_error_message(), 502);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            throw new ImporterException('SermonAudio transcript download returned HTTP ' . $code, 502);
        }

        return (string) wp_remote_retrieve_body($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestJson(string $url, string $apiKey): array
    {
        $response = wp_safe_remote_get($url, [
            'timeout' => 20,
            'headers' => [
                'X-Api-Key' => $apiKey,
                'Accept'    => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            throw new ImporterException('Unable to reach SermonAudio API: ' . $response->get_error_message(), 502);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $decoded = json_decode($body, true);

        if (401 === $code || 403 === $code) {
            throw new ImporterException('SermonAudio API authentication failed. Please check your API Key.', 401);
        }
        if (404 === $code) {
            throw new ImporterException('Requested SermonAudio resource was not found.', 404);
        }
        if ($code < 200 || $code >= 300 || !is_array($decoded)) {
            $detail = is_array($decoded) && isset($decoded['detail']) ? (string) $decoded['detail'] : ('HTTP ' . $code);
            throw new ImporterException('SermonAudio API error: ' . $detail, 502);
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapSermon(array $row, string $fallbackBroadcasterId): SermonDetail
    {
        $sermonId = (string) ($row['sermonID'] ?? '');
        $broadcaster = is_array($row['broadcaster'] ?? null) ? $row['broadcaster'] : [];
        $broadcasterId = (string) ($broadcaster['broadcasterID'] ?? $fallbackBroadcasterId);

        $speaker = is_array($row['speaker'] ?? null) ? $row['speaker'] : [];
        $speakerName = trim((string) ($speaker['displayName'] ?? $speaker['name'] ?? ''));

        $series = is_array($row['series'] ?? null) ? $row['series'] : [];
        $seriesTitle = trim((string) ($series['title'] ?? ''));

        $media = is_array($row['media'] ?? null) ? $row['media'] : [];
        $audioList = is_array($media['audio'] ?? null) ? $media['audio'] : [];
        $videoList = is_array($media['video'] ?? null) ? $media['video'] : [];
        $textList = is_array($media['text'] ?? null) ? $media['text'] : [];

        $audioUrl = $this->pickBestAudioUrl($audioList);
        $videoUrl = $this->pickBestVideoUrl($videoList);
        $pdfUrl = $this->pickBestPdfUrl($textList);

        $thumbnailUrl = '';
        if (!empty($videoList[0]['thumbnailImageURL']) && is_string($videoList[0]['thumbnailImageURL'])) {
            $thumbnailUrl = $videoList[0]['thumbnailImageURL'];
        } elseif (!empty($row['videoThumbnail']) && is_string($row['videoThumbnail'])) {
            $thumbnailUrl = $row['videoThumbnail'];
        } elseif (!empty($broadcaster['albumArtURL']) && is_string($broadcaster['albumArtURL'])) {
            $thumbnailUrl = str_replace('{size}', '600', $broadcaster['albumArtURL']);
        } elseif (!empty($broadcaster['imageURL']) && is_string($broadcaster['imageURL'])) {
            $thumbnailUrl = $broadcaster['imageURL'];
        }

        $transcript = is_array($row['transcript'] ?? null) ? $row['transcript'] : [];
        $transcriptUrl = trim((string) ($transcript['downloadURL'] ?? ''));

        return new SermonDetail(
            sermonId: $sermonId,
            broadcasterId: $broadcasterId,
            displayTitle: (string) ($row['displayTitle'] ?? ''),
            fullTitle: (string) ($row['fullTitle'] ?? $row['displayTitle'] ?? ''),
            subtitle: (string) ($row['subtitle'] ?? ''),
            bibleText: (string) ($row['bibleText'] ?? ''),
            moreInfoText: (string) ($row['moreInfoText'] ?? ''),
            eventType: (string) ($row['displayEventType'] ?? $row['eventType'] ?? ''),
            preachDate: (string) ($row['preachDate'] ?? ''),
            publishTimestamp: (int) ($row['publishTimestamp'] ?? 0),
            updateTimestamp: (int) ($row['updateDate'] ?? 0),
            speakerName: $speakerName,
            seriesTitle: $seriesTitle,
            languageCode: (string) ($row['languageCode'] ?? ''),
            hasAudio: !empty($row['hasAudio']),
            hasVideo: !empty($row['hasVideo']),
            hasPdf: !empty($row['hasPDF']),
            audioUrl: esc_url_raw($audioUrl),
            videoUrl: esc_url_raw($videoUrl),
            pdfUrl: esc_url_raw($pdfUrl),
            thumbnailUrl: esc_url_raw($thumbnailUrl),
            audioDurationSeconds: (int) ($row['audioDurationSeconds'] ?? 0),
            videoDurationSeconds: (int) ($row['videoDurationSeconds'] ?? 0),
            hasTranscript: '' !== $transcriptUrl,
            transcriptDownloadUrl: esc_url_raw($transcriptUrl),
            transcriptLanguage: (string) ($transcript['language'] ?? ''),
            transcriptAutoGenerated: !empty($transcript['autoGenerated']),
            keywords: (string) ($row['keywords'] ?? ''),
            sermonAudioUrl: '' !== $sermonId ? 'https://www.sermonaudio.com/sermons/' . rawurlencode($sermonId) : ''
        );
    }

    /**
     * Prefer streamURL for audio so browsers and podcast enclosures receive audio/mpeg without attachment headers.
     *
     * @param array<int, mixed> $mediaItems
     */
    private function pickBestAudioUrl(array $mediaItems): string
    {
        foreach ($mediaItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $url = (string) ($item['streamURL'] ?? $item['downloadURL'] ?? '');
            if ('' !== trim($url)) {
                return trim($url);
            }
        }
        return '';
    }

    /**
     * Prefer H.264 MP4 for universal native <video> playback across Church Content themes, falling back to HLS streamURL.
     *
     * @param array<int, mixed> $mediaItems
     */
    private function pickBestVideoUrl(array $mediaItems): string
    {
        foreach ($mediaItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $codec = strtolower((string) ($item['videoCodec'] ?? ''));
            $dl = trim((string) ($item['downloadURL'] ?? ''));
            if ('h264' === $codec && '' !== $dl) {
                return $dl;
            }
        }

        foreach ($mediaItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $dl = trim((string) ($item['downloadURL'] ?? ''));
            if ('' !== $dl) {
                return $dl;
            }
        }

        foreach ($mediaItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $stream = trim((string) ($item['streamURL'] ?? ''));
            if ('' !== $stream) {
                return $stream;
            }
        }

        return '';
    }

    /**
     * @param array<int, mixed> $mediaItems
     */
    private function pickBestPdfUrl(array $mediaItems): string
    {
        foreach ($mediaItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $url = (string) ($item['downloadURL'] ?? $item['streamURL'] ?? '');
            if ('' !== trim($url)) {
                return trim($url);
            }
        }
        return '';
    }
}
