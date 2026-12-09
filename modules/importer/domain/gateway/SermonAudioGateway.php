<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\gateway;

use SermonPress\IA\Importer\domain\model\FilterOptions;
use SermonPress\IA\Importer\domain\model\SermonDetail;
use SermonPress\IA\Importer\domain\model\SermonPage;
use SermonPress\IA\Importer\domain\model\SermonSearchQuery;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Outbound gateway port for SermonAudio API v2 sermon queries and transcript downloads.
 */
interface SermonAudioGateway
{
    public function listSermons(SermonSearchQuery $query, string $apiKey): SermonPage;

    public function getSermon(string $sermonId, string $apiKey): SermonDetail;

    public function getFilterOptions(string $broadcasterId, string $apiKey): FilterOptions;

    public function fetchTranscript(string $downloadUrl, string $apiKey): string;
}
