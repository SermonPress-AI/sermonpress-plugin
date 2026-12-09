<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\application\service;

use SermonPress\IA\Importer\domain\exception\ImporterException;
use SermonPress\IA\Importer\domain\gateway\SermonAudioGateway;
use SermonPress\IA\Importer\domain\model\SermonDetail;
use SermonPress\IA\Importer\domain\repository\SermonPostRepository;
use SermonPress\IA\Importer\domain\service\DateRangeWindowCalculator;
use SermonPress\IA\Importer\domain\service\GutenbergBlockBuilder;
use SermonPress\IA\Importer\domain\service\TranscriptContentInspector;
use SermonPress\IA\Importer\domain\service\TranscriptParser;
use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Shared\Clock;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Orchestrates importing a single SermonAudio sermon into Church Content (ctc_sermon),
 * including transcript inspection and Gutenberg block generation.
 */
final class SermonImportService
{
    public function __construct(
        private readonly SermonAudioGateway $gateway,
        private readonly SermonPostRepository $postRepository,
        private readonly ConnectionSettingsService $settingsService,
        private readonly Clock $clock
    ) {
    }

    /**
     * Import or update a single SermonAudio sermon immediately.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function importSingle(string $sermonId, array $options = []): array
    {
        $dependency = $this->settingsService->getDependencyStatus();
        if (!$dependency->active) {
            throw new ImporterException(
                'Church Content – Sermons, Events and More must be installed and activated before importing sermons.',
                409
            );
        }

        $settings = $this->settingsService->getSettings();
        $apiKey = $this->settingsService->getApiKey();
        if ('' === $apiKey) {
            throw new ImporterException('SermonAudio API Key is not configured.', 400);
        }

        $cleanId = trim($sermonId);
        if ('' === $cleanId) {
            throw new ImporterException('A valid SermonAudio sermon ID is required.', 422);
        }

        $postStatus = isset($options['post_status']) && in_array($options['post_status'], ['publish', 'draft'], true)
            ? (string) $options['post_status']
            : $settings->defaultPostStatus;

        $includeTranscripts = array_key_exists('include_transcripts', $options)
            ? filter_var($options['include_transcripts'], FILTER_VALIDATE_BOOLEAN)
            : $settings->includeTranscripts;

        $existingBehavior = isset($options['existing_behavior']) && in_array($options['existing_behavior'], ['skip', 'inject_missing_transcript', 'overwrite'], true)
            ? (string) $options['existing_behavior']
            : $settings->existingBehavior;

        $importFeaturedImage = array_key_exists('import_featured_image', $options)
            ? filter_var($options['import_featured_image'], FILTER_VALIDATE_BOOLEAN)
            : $settings->importFeaturedImage;

        $mapTaxonomies = array_key_exists('map_taxonomies', $options)
            ? filter_var($options['map_taxonomies'], FILTER_VALIDATE_BOOLEAN)
            : $settings->mapTaxonomies;

        $sermon = $this->gateway->getSermon($cleanId, $apiKey);
        $existing = $this->postRepository->findBySermonAudioId($sermon->sermonId);

        if ($existing && TranscriptContentInspector::MODE_SKIP === $existingBehavior) {
            return [
                'action'         => 'skipped',
                'sermon_id'      => $sermon->sermonId,
                'sermon_title'   => $sermon->effectiveTitle(),
                'post_id'        => $existing['post_id'],
                'post_status'    => $existing['post_status'],
                'has_transcript' => TranscriptContentInspector::hasTranscriptBlock($existing['post_content']),
                'edit_url'       => admin_url('post.php?post=' . $existing['post_id'] . '&action=edit'),
                'view_url'       => get_permalink($existing['post_id']) ?: '',
                'message'        => sprintf('Skipped "%s" (already imported).', $sermon->effectiveTitle()),
            ];
        }

        $transcriptParagraphs = $this->loadTranscriptParagraphs($sermon, $includeTranscripts, $apiKey);
        $dates = DateRangeWindowCalculator::resolveWordPressPostDates(
            $sermon,
            $this->clock->timezone(),
            $this->clock->timestamp()
        );

        if ($existing) {
            $inspection = TranscriptContentInspector::resolveUpdateContent(
                $existing['post_content'],
                $sermon,
                $transcriptParagraphs,
                $existingBehavior
            );

            $contentToWrite = $inspection['content'];
            $hasTranscript = $inspection['has_transcript'];

            $saved = $this->postRepository->saveSermon(
                sermon: $sermon,
                gutenbergContent: $contentToWrite,
                dates: $dates,
                postStatus: $postStatus,
                hasTranscript: $hasTranscript,
                mapTaxonomies: $mapTaxonomies,
                importFeaturedImage: $importFeaturedImage,
                existingPostId: $existing['post_id']
            );

            return [
                'action'         => 'updated',
                'sermon_id'      => $sermon->sermonId,
                'sermon_title'   => $sermon->effectiveTitle(),
                'post_id'        => $saved['post_id'],
                'post_status'    => $postStatus,
                'has_transcript' => $hasTranscript,
                'edit_url'       => $saved['edit_url'],
                'view_url'       => $saved['view_url'],
                'reason'         => $inspection['reason'],
                'message'        => sprintf('Updated "%s" (%s).', $sermon->effectiveTitle(), str_replace('_', ' ', $inspection['reason'])),
            ];
        }

        $gutenbergContent = GutenbergBlockBuilder::buildFullContent($sermon, $transcriptParagraphs);
        $hasTranscript = !empty($transcriptParagraphs);

        $saved = $this->postRepository->saveSermon(
            sermon: $sermon,
            gutenbergContent: $gutenbergContent,
            dates: $dates,
            postStatus: $postStatus,
            hasTranscript: $hasTranscript,
            mapTaxonomies: $mapTaxonomies,
            importFeaturedImage: $importFeaturedImage,
            existingPostId: null
        );

        return [
            'action'         => 'imported',
            'sermon_id'      => $sermon->sermonId,
            'sermon_title'   => $sermon->effectiveTitle(),
            'post_id'        => $saved['post_id'],
            'post_status'    => $postStatus,
            'has_transcript' => $hasTranscript,
            'edit_url'       => $saved['edit_url'],
            'view_url'       => $saved['view_url'],
            'message'        => sprintf('Imported "%s" as %s.', $sermon->effectiveTitle(), $postStatus),
        ];
    }

    /**
     * @return string[]
     */
    private function loadTranscriptParagraphs(SermonDetail $sermon, bool $includeTranscripts, string $apiKey): array
    {
        if (!$includeTranscripts || '' === trim($sermon->transcriptDownloadUrl)) {
            return [];
        }

        try {
            $raw = $this->gateway->fetchTranscript($sermon->transcriptDownloadUrl, $apiKey);
            return TranscriptParser::parseParagraphs($raw);
        } catch (\Throwable $e) {
            // Transcript failure should not block importing audio/video/metadata; log server-side.
            if (function_exists('error_log')) {
                error_log(sprintf('[SermonPress AI] Transcript fetch skipped for sermon %s: %s', $sermon->sermonId, $e->getMessage()));
            }
            return [];
        }
    }
}
