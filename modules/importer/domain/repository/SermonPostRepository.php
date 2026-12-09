<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\repository;

use SermonPress\IA\Importer\domain\model\SermonDetail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistence contract for WordPress Church Content (ctc_sermon) posts.
 */
interface SermonPostRepository
{
    /**
     * Map SermonAudio sermon IDs to existing local WordPress post info.
     *
     * @param string[] $sermonIds
     * @return array<string, array{post_id: int, post_status: string, edit_url: string, view_url: string, has_transcript: bool}>
     */
    public function findImportedMap(array $sermonIds): array;

    /**
     * Find an existing local ctc_sermon post by its SermonAudio ID.
     *
     * @return ?array{post_id: int, post_status: string, post_content: string}
     */
    public function findBySermonAudioId(string $sermonId): ?array;

    /**
     * Create or update a ctc_sermon post with Church Content meta, taxonomies, and Gutenberg blocks.
     *
     * @param array{post_date: string, post_date_gmt: string} $dates
     * @return array{post_id: int, action: string, edit_url: string, view_url: string}
     */
    public function saveSermon(
        SermonDetail $sermon,
        string $gutenbergContent,
        array $dates,
        string $postStatus,
        bool $hasTranscript,
        bool $mapTaxonomies,
        bool $importFeaturedImage,
        ?int $existingPostId = null
    ): array;
}
