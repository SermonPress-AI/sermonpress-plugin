<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\service;

use SermonPress\IA\Importer\domain\model\SermonDetail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Inspects existing WordPress sermon post_content and decides how to inject or update
 * Gutenberg transcript blocks cleanly without corrupting custom editorial blocks.
 */
final class TranscriptContentInspector
{
    public const MODE_SKIP = 'skip';
    public const MODE_INJECT_MISSING = 'inject_missing_transcript';
    public const MODE_OVERWRITE = 'overwrite';

    /**
     * Inspect whether post_content already contains a SermonPress transcript block or transcript heading.
     */
    public static function hasTranscriptBlock(string $postContent): bool
    {
        if ('' === trim($postContent)) {
            return false;
        }

        if (false !== strpos($postContent, GutenbergBlockBuilder::TRANSCRIPT_GROUP_CLASS)) {
            return true;
        }

        if (false !== strpos($postContent, 'id="sermon-transcript"')) {
            return true;
        }

        return (bool) preg_match('/<h[1-6][^>]*>\s*Sermon\s+Transcript\s*<\/h[1-6]>/i', $postContent);
    }

    /**
     * Compute the resulting post_content and whether an update should be written.
     *
     * @param string[] $transcriptParagraphs
     * @return array{should_update: bool, content: string, has_transcript: bool, reason: string}
     */
    public static function resolveUpdateContent(
        string $existingContent,
        SermonDetail $sermon,
        array $transcriptParagraphs,
        string $existingBehavior
    ): array {
        $alreadyHasTranscript = self::hasTranscriptBlock($existingContent);
        $hasNewTranscript = !empty($transcriptParagraphs);

        if (self::MODE_SKIP === $existingBehavior) {
            return [
                'should_update'  => false,
                'content'        => $existingContent,
                'has_transcript' => $alreadyHasTranscript,
                'reason'         => 'skipped_existing',
            ];
        }

        if (self::MODE_OVERWRITE === $existingBehavior) {
            $rebuilt = GutenbergBlockBuilder::buildFullContent($sermon, $transcriptParagraphs);
            return [
                'should_update'  => true,
                'content'        => $rebuilt,
                'has_transcript' => $hasNewTranscript,
                'reason'         => 'overwritten',
            ];
        }

        // Default: inject_missing_transcript
        if ('' === trim($existingContent)) {
            $rebuilt = GutenbergBlockBuilder::buildFullContent($sermon, $transcriptParagraphs);
            return [
                'should_update'  => true,
                'content'        => $rebuilt,
                'has_transcript' => $hasNewTranscript,
                'reason'         => 'filled_empty_content',
            ];
        }

        if ($alreadyHasTranscript || !$hasNewTranscript) {
            return [
                'should_update'  => false,
                'content'        => $existingContent,
                'has_transcript' => $alreadyHasTranscript,
                'reason'         => $alreadyHasTranscript ? 'transcript_already_present' : 'no_transcript_available',
            ];
        }

        // Preserve existing editorial blocks and append a Gutenberg separator + transcript group.
        $transcriptGroup = GutenbergBlockBuilder::buildTranscriptBlock($transcriptParagraphs);
        $combined = rtrim($existingContent)
            . "\n\n"
            . GutenbergBlockBuilder::buildSeparatorBlock()
            . "\n\n"
            . $transcriptGroup;

        return [
            'should_update'  => true,
            'content'        => $combined,
            'has_transcript' => true,
            'reason'         => 'injected_missing_transcript',
        ];
    }
}
