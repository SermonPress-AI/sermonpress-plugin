<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\service;

use SermonPress\IA\Importer\domain\model\SermonDetail;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generates clean, valid WordPress Gutenberg block markup for sermon intro & transcript sections.
 */
final class GutenbergBlockBuilder
{
    public const TRANSCRIPT_GROUP_CLASS = 'spia-sermon-transcript';
    public const INTRO_GROUP_CLASS = 'spia-sermon-intro';

    /**
     * Build complete Gutenberg block post_content for a sermon.
     *
     * @param string[] $transcriptParagraphs
     */
    public static function buildFullContent(SermonDetail $sermon, array $transcriptParagraphs): string
    {
        $blocks = [];

        $introBlock = self::buildIntroBlock($sermon);
        if ('' !== $introBlock) {
            $blocks[] = $introBlock;
        }

        if (!empty($transcriptParagraphs)) {
            if ('' !== $introBlock) {
                $blocks[] = self::buildSeparatorBlock();
            }
            $blocks[] = self::buildTranscriptBlock($transcriptParagraphs);
        }

        return implode("\n\n", $blocks);
    }

    /**
     * Build the Gutenberg group block containing the Sermon Transcript heading and paragraphs.
     *
     * @param string[] $paragraphs
     */
    public static function buildTranscriptBlock(array $paragraphs): string
    {
        if (empty($paragraphs)) {
            return '';
        }

        $inner = [];
        $inner[] = self::buildHeadingBlock('Sermon Transcript', 2);

        foreach ($paragraphs as $paragraph) {
            $clean = trim($paragraph);
            if ('' !== $clean) {
                $inner[] = self::buildParagraphBlock($clean);
            }
        }

        $innerHtml = implode("\n\n", $inner);

        return sprintf(
            "<!-- wp:group {\"className\":\"%s\",\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group %s\" id=\"sermon-transcript\">\n%s\n</div>\n<!-- /wp:group -->",
            self::TRANSCRIPT_GROUP_CLASS,
            self::TRANSCRIPT_GROUP_CLASS,
            $innerHtml
        );
    }

    public static function buildIntroBlock(SermonDetail $sermon): string
    {
        $inner = [];
        $metaParts = [];

        if ('' !== trim($sermon->bibleText)) {
            $metaParts[] = 'Scripture: ' . trim($sermon->bibleText);
        }
        if ('' !== trim($sermon->speakerName)) {
            $metaParts[] = 'Speaker: ' . trim($sermon->speakerName);
        }
        if ('' !== trim($sermon->seriesTitle)) {
            $metaParts[] = 'Series: ' . trim($sermon->seriesTitle);
        }

        if (!empty($metaParts)) {
            $inner[] = self::buildParagraphBlock(implode(' · ', $metaParts));
        }

        $notes = trim($sermon->moreInfoText);
        if ('' !== $notes) {
            foreach (TranscriptParser::parseParagraphs($notes) as $p) {
                $inner[] = self::buildParagraphBlock($p);
            }
        }

        if (empty($inner)) {
            return '';
        }

        return sprintf(
            "<!-- wp:group {\"className\":\"%s\",\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group %s\">\n%s\n</div>\n<!-- /wp:group -->",
            self::INTRO_GROUP_CLASS,
            self::INTRO_GROUP_CLASS,
            implode("\n\n", $inner)
        );
    }

    public static function buildHeadingBlock(string $text, int $level = 2): string
    {
        $level = max(1, min(6, $level));
        $escaped = self::escapeHtml($text);

        return sprintf(
            "<!-- wp:heading {\"level\":%d} -->\n<h%d class=\"wp-block-heading\">%s</h%d>\n<!-- /wp:heading -->",
            $level,
            $level,
            $escaped,
            $level
        );
    }

    public static function buildParagraphBlock(string $text): string
    {
        $escaped = self::escapeHtml($text);

        return sprintf(
            "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->",
            $escaped
        );
    }

    public static function buildSeparatorBlock(): string
    {
        return "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";
    }

    private static function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
