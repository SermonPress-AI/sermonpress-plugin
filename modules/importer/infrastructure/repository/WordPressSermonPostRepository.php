<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure\repository;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\model\SermonDetail;
use SermonPress\IA\Importer\domain\repository\SermonPostRepository;
use SermonPress\IA\Importer\domain\service\BibleBookExtractor;
use SermonPress\IA\Importer\domain\service\TranscriptContentInspector;
use SermonPress\IA\Shared\SsrfGuard;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persists imported SermonAudio sermons into Church Content (ctc_sermon) posts, meta, and taxonomies.
 */
final class WordPressSermonPostRepository implements SermonPostRepository
{
    public const POST_TYPE = 'ctc_sermon';
    public const META_SERMONAUDIO_ID = '_spia_sermonaudio_id';
    public const META_BROADCASTER_ID = '_spia_broadcaster_id';
    public const META_PREACH_DATE = '_spia_preach_date';
    public const META_PUBLISH_TIMESTAMP = '_spia_publish_timestamp';
    public const META_SERMONAUDIO_URL = '_spia_sermonaudio_url';
    public const META_AUDIO_URL = '_spia_audio_url';
    public const META_VIDEO_URL = '_spia_video_url';
    public const META_LAST_SYNCED_AT = '_spia_last_synced_at';

    public function findImportedMap(array $sermonIds): array
    {
        global $wpdb;

        $cleanIds = array_values(array_unique(array_filter(array_map('strval', $sermonIds))));
        if (empty($cleanIds)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($cleanIds), '%s'));
        $sql = $wpdb->prepare(
            "SELECT pm.meta_value AS sermon_id, p.ID AS post_id, p.post_status, p.post_content
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s
               AND pm.meta_value IN ($placeholders)
               AND p.post_type = %s
               AND p.post_status != 'trash'",
            array_merge([self::META_SERMONAUDIO_ID], $cleanIds, [self::POST_TYPE])
        );

        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (!is_array($rows)) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $sid = (string) $row['sermon_id'];
            $postId = (int) $row['post_id'];
            $map[$sid] = [
                'post_id'        => $postId,
                'post_status'    => (string) $row['post_status'],
                'edit_url'       => admin_url('post.php?post=' . $postId . '&action=edit'),
                'view_url'       => get_permalink($postId) ?: '',
                'has_transcript' => TranscriptContentInspector::hasTranscriptBlock((string) $row['post_content'])
                    || '1' === (string) get_post_meta($postId, '_ctc_sermon_has_full_text', true),
            ];
        }

        return $map;
    }

    public function findBySermonAudioId(string $sermonId): ?array
    {
        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT p.ID, p.post_status, p.post_content
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = %s
               AND pm.meta_value = %s
               AND p.post_type = %s
               AND p.post_status != 'trash'
             LIMIT 1",
            self::META_SERMONAUDIO_ID,
            $sermonId,
            self::POST_TYPE
        );

        $row = $wpdb->get_row($sql, ARRAY_A);
        if (!is_array($row)) {
            return null;
        }

        return [
            'post_id'      => (int) $row['ID'],
            'post_status'  => (string) $row['post_status'],
            'post_content' => (string) $row['post_content'],
        ];
    }

    public function saveSermon(
        SermonDetail $sermon,
        string $gutenbergContent,
        array $dates,
        string $postStatus,
        bool $hasTranscript,
        bool $mapTaxonomies,
        bool $importFeaturedImage,
        ?int $existingPostId = null
    ): array {
        $postarr = [
            'post_type'     => self::POST_TYPE,
            'post_title'    => sanitize_text_field($sermon->effectiveTitle()),
            'post_content'  => wp_slash($gutenbergContent),
            'post_excerpt'  => sanitize_textarea_field($sermon->moreInfoText),
            'post_status'   => in_array($postStatus, ['publish', 'draft'], true) ? $postStatus : 'publish',
            'post_date'     => $dates['post_date'],
            'post_date_gmt' => $dates['post_date_gmt'],
        ];

        if (null !== $existingPostId && $existingPostId > 0) {
            $postarr['ID'] = $existingPostId;
            $result = wp_update_post($postarr, true);
            $action = 'updated';
        } else {
            $result = wp_insert_post($postarr, true);
            $action = 'imported';
        }

        if (is_wp_error($result)) {
            throw new ImporterException('Failed to save WordPress sermon post: ' . $result->get_error_message(), 500);
        }

        $postId = (int) $result;

        // Church Content standard sermon meta keys (SermonAudio embeds when media exists).
        update_post_meta($postId, '_ctc_sermon_audio', $sermon->audioEmbedHtml());
        update_post_meta($postId, '_ctc_sermon_video', $sermon->videoEmbedHtml());
        update_post_meta($postId, '_ctc_sermon_pdf', '' !== $sermon->pdfUrl ? esc_url_raw($sermon->pdfUrl) : '');
        update_post_meta($postId, '_ctc_sermon_has_full_text', $hasTranscript ? '1' : '');

        // SermonPress tracking metadata.
        update_post_meta($postId, self::META_SERMONAUDIO_ID, sanitize_text_field($sermon->sermonId));
        update_post_meta($postId, self::META_BROADCASTER_ID, sanitize_text_field($sermon->broadcasterId));
        update_post_meta($postId, self::META_PREACH_DATE, sanitize_text_field($sermon->preachDate));
        update_post_meta($postId, self::META_PUBLISH_TIMESTAMP, $sermon->publishTimestamp);
        update_post_meta($postId, self::META_SERMONAUDIO_URL, esc_url_raw($sermon->sermonAudioUrl));
        update_post_meta($postId, self::META_AUDIO_URL, '' !== $sermon->audioUrl ? esc_url_raw($sermon->audioUrl) : '');
        update_post_meta($postId, self::META_VIDEO_URL, '' !== $sermon->videoUrl ? esc_url_raw($sermon->videoUrl) : '');
        update_post_meta($postId, self::META_LAST_SYNCED_AT, time());

        if ($mapTaxonomies) {
            $this->assignTaxonomies($postId, $sermon);
        }

        if ($importFeaturedImage && '' !== $sermon->thumbnailUrl && !has_post_thumbnail($postId)) {
            $this->maybeSideloadThumbnail($postId, $sermon->thumbnailUrl, $sermon->effectiveTitle());
        }

        // Allow Church Content to run its own post-save enclosure/media corrections.
        if (function_exists('ctc_correct_sermon')) {
            ctc_correct_sermon($postId);
        }

        return [
            'post_id'  => $postId,
            'action'   => $action,
            'edit_url' => admin_url('post.php?post=' . $postId . '&action=edit'),
            'view_url' => get_permalink($postId) ?: '',
        ];
    }

    private function assignTaxonomies(int $postId, SermonDetail $sermon): void
    {
        if ('' !== trim($sermon->speakerName) && taxonomy_exists('ctc_sermon_speaker')) {
            wp_set_object_terms($postId, [sanitize_text_field($sermon->speakerName)], 'ctc_sermon_speaker', false);
        }

        if ('' !== trim($sermon->seriesTitle) && taxonomy_exists('ctc_sermon_series')) {
            wp_set_object_terms($postId, [sanitize_text_field($sermon->seriesTitle)], 'ctc_sermon_series', false);
        }

        if ('' !== trim($sermon->bibleText) && taxonomy_exists('ctc_sermon_book')) {
            $books = BibleBookExtractor::extract($sermon->bibleText);
            if (!empty($books)) {
                wp_set_object_terms($postId, $books, 'ctc_sermon_book', false);
            }
        }

        if ('' !== trim($sermon->eventType) && taxonomy_exists('ctc_sermon_topic')) {
            wp_set_object_terms($postId, [sanitize_text_field($sermon->eventType)], 'ctc_sermon_topic', false);
        }

        if ('' !== trim($sermon->keywords) && taxonomy_exists('ctc_sermon_tag')) {
            $tags = array_values(array_filter(array_map(
                static fn(string $t): string => sanitize_text_field(trim($t)),
                preg_split('/[,;]+/', $sermon->keywords) ?: []
            )));
            if (!empty($tags)) {
                wp_set_object_terms($postId, array_slice($tags, 0, 15), 'ctc_sermon_tag', false);
            }
        }
    }

    private function maybeSideloadThumbnail(int $postId, string $url, string $title): void
    {
        if (!SsrfGuard::isSafeUrl($url)) {
            return;
        }

        try {
            if (!function_exists('media_sideload_image')) {
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
            }
            $attachmentId = media_sideload_image($url, $postId, $title, 'id');
            if (!is_wp_error($attachmentId) && is_numeric($attachmentId)) {
                set_post_thumbnail($postId, (int) $attachmentId);
            }
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Featured image sideload skipped: ' . $e->getMessage());
        }
    }
}
