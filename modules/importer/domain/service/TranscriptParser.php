<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\service;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Parses and cleans raw SermonAudio transcripts (plain text, SRT, WebVTT, JSON, or HTML)
 * into clean editorial paragraphs ready for Gutenberg blocks.
 */
final class TranscriptParser
{
    /**
     * Parse raw downloaded transcript content into an ordered list of non-empty paragraphs.
     *
     * @return string[]
     */
    public static function parseParagraphs(string $rawContent): array
    {
        $content = self::stripBomAndControl($rawContent);
        $trimmed = trim($content);
        if ('' === $trimmed) {
            return [];
        }

        // 1. JSON transcript formats
        if (0 === strpos($trimmed, '{') || 0 === strpos($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $extracted = self::extractTextFromJson($decoded);
                if ('' !== trim($extracted)) {
                    return self::segmentTextIntoParagraphs($extracted);
                }
            }
        }

        // 2. WebVTT / SRT subtitle formats
        if (self::looksLikeSubtitles($trimmed)) {
            $plain = self::extractTextFromSubtitles($trimmed);
            return self::segmentTextIntoParagraphs($plain);
        }

        // 3. HTML transcript formats
        if (preg_match('/<\s*(p|div|br|h[1-6]|span|article)\b/i', $trimmed)) {
            $normalizedHtml = preg_replace('/<\s*(br\s*\/?|\/p|\/div|\/h[1-6]|\/li)\s*>/i', "\n\n", $trimmed) ?? $trimmed;
            $plain = html_entity_decode(strip_tags($normalizedHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return self::segmentTextIntoParagraphs($plain);
        }

        return self::segmentTextIntoParagraphs($trimmed);
    }

    private static function stripBomAndControl(string $text): string
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
    }

    /**
     * @param array<mixed> $data
     */
    private static function extractTextFromJson(array $data): string
    {
        if (isset($data['text']) && is_string($data['text'])) {
            return $data['text'];
        }
        if (isset($data['transcript']) && is_string($data['transcript'])) {
            return $data['transcript'];
        }

        $chunks = [];
        $list = $data['segments'] ?? $data['results'] ?? $data['utterances'] ?? $data;
        if (is_array($list)) {
            foreach ($list as $item) {
                if (is_string($item)) {
                    $chunks[] = trim($item);
                } elseif (is_array($item)) {
                    $text = $item['text'] ?? $item['transcript'] ?? '';
                    if (is_string($text) && '' !== trim($text)) {
                        $chunks[] = trim($text);
                    }
                }
            }
        }

        return implode("\n", $chunks);
    }

    private static function looksLikeSubtitles(string $text): bool
    {
        if (0 === strpos($text, 'WEBVTT')) {
            return true;
        }
        return (bool) preg_match('/\d{2}:\d{2}:\d{2}[.,]\d{3}\s*-->\s*\d{2}:\d{2}:\d{2}[.,]\d{3}/', $text);
    }

    private static function extractTextFromSubtitles(string $text): string
    {
        $lines = explode("\n", $text);
        $kept = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ('' === $t || 'WEBVTT' === $t || 0 === strpos($t, 'NOTE ')) {
                continue;
            }
            if (ctype_digit($t)) {
                continue;
            }
            if (preg_match('/^\d{2}:\d{2}(:\d{2})?[.,]\d{3}\s*-->/', $t)) {
                continue;
            }
            $clean = trim(strip_tags($t));
            if ('' !== $clean) {
                $kept[] = $clean;
            }
        }

        return implode(' ', $kept);
    }

    /**
     * @return string[]
     */
    private static function segmentTextIntoParagraphs(string $text): array
    {
        $rawBlocks = preg_split('/\n\s*\n+/', trim($text)) ?: [];
        $paragraphs = [];

        foreach ($rawBlocks as $block) {
            $lines = array_values(array_filter(
                array_map(static fn(string $l): string => trim((string) preg_replace('/\s+/', ' ', $l)), explode("\n", $block)),
                static fn(string $l): bool => '' !== $l
            ));
            if (empty($lines)) {
                continue;
            }

            $joined = implode(' ', $lines);
            if (mb_strlen($joined) <= 750) {
                $paragraphs[] = $joined;
                continue;
            }

            // Break long continuous walls of text cleanly at sentence boundaries (~450-650 chars).
            foreach (self::splitLongTextAtSentences($joined, 520) as $chunk) {
                $paragraphs[] = $chunk;
            }
        }

        return $paragraphs;
    }

    /**
     * @return string[]
     */
    private static function splitLongTextAtSentences(string $text, int $targetLength): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+(?=[A-Z0-9"\'\(\[])/', $text) ?: [$text];
        $result = [];
        $current = '';

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if ('' === $sentence) {
                continue;
            }

            if ('' === $current) {
                $current = $sentence;
                continue;
            }

            if (mb_strlen($current) + 1 + mb_strlen($sentence) <= $targetLength) {
                $current .= ' ' . $sentence;
            } else {
                $result[] = $current;
                $current = $sentence;
            }
        }

        if ('' !== $current) {
            $result[] = $current;
        }

        return $result;
    }
}
