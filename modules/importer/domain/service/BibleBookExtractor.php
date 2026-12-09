<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\service;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Extracts canonical Bible book names from SermonAudio scripture reference strings.
 */
final class BibleBookExtractor
{
    /** @var array<string, string> */
    private const BOOK_ALIASES = [
        'genesis' => 'Genesis',
        'exodus' => 'Exodus',
        'leviticus' => 'Leviticus',
        'numbers' => 'Numbers',
        'deuteronomy' => 'Deuteronomy',
        'joshua' => 'Joshua',
        'judges' => 'Judges',
        'ruth' => 'Ruth',
        '1 samuel' => '1 Samuel',
        '2 samuel' => '2 Samuel',
        '1 kings' => '1 Kings',
        '2 kings' => '2 Kings',
        '1 chronicles' => '1 Chronicles',
        '2 chronicles' => '2 Chronicles',
        'ezra' => 'Ezra',
        'nehemiah' => 'Nehemiah',
        'esther' => 'Esther',
        'job' => 'Job',
        'psalms' => 'Psalms',
        'psalm' => 'Psalms',
        'proverbs' => 'Proverbs',
        'ecclesiastes' => 'Ecclesiastes',
        'song of solomon' => 'Song of Solomon',
        'song of songs' => 'Song of Solomon',
        'isaiah' => 'Isaiah',
        'jeremiah' => 'Jeremiah',
        'lamentations' => 'Lamentations',
        'ezekiel' => 'Ezekiel',
        'daniel' => 'Daniel',
        'hosea' => 'Hosea',
        'joel' => 'Joel',
        'amos' => 'Amos',
        'obadiah' => 'Obadiah',
        'jonah' => 'Jonah',
        'micah' => 'Micah',
        'nahum' => 'Nahum',
        'habakkuk' => 'Habakkuk',
        'zephaniah' => 'Zephaniah',
        'haggai' => 'Haggai',
        'zechariah' => 'Zechariah',
        'malachi' => 'Malachi',
        'matthew' => 'Matthew',
        'mark' => 'Mark',
        'luke' => 'Luke',
        'john' => 'John',
        'acts' => 'Acts',
        'romans' => 'Romans',
        '1 corinthians' => '1 Corinthians',
        '2 corinthians' => '2 Corinthians',
        'galatians' => 'Galatians',
        'ephesians' => 'Ephesians',
        'philippians' => 'Philippians',
        'colossians' => 'Colossians',
        '1 thessalonians' => '1 Thessalonians',
        '2 thessalonians' => '2 Thessalonians',
        '1 timothy' => '1 Timothy',
        '2 timothy' => '2 Timothy',
        'titus' => 'Titus',
        'philemon' => 'Philemon',
        'hebrews' => 'Hebrews',
        'james' => 'James',
        '1 peter' => '1 Peter',
        '2 peter' => '2 Peter',
        '1 john' => '1 John',
        '2 john' => '2 John',
        '3 john' => '3 John',
        'jude' => 'Jude',
        'revelation' => 'Revelation',
    ];

    /**
     * Extract unique Bible book names from e.g. "Romans 8:1-11; Psalm 23:1-6".
     *
     * @return string[]
     */
    public static function extract(string $bibleText): array
    {
        $trimmed = trim($bibleText);
        if ('' === $trimmed) {
            return [];
        }

        $parts = preg_split('/[;,]+/', $trimmed) ?: [];
        $found = [];

        foreach ($parts as $part) {
            $segment = strtolower(trim($part));
            if ('' === $segment) {
                continue;
            }
            // Strip chapter/verse suffix like "8:1-11" or "23"
            $bookCandidate = trim((string) preg_replace('/\s+\d+.*$/', '', $segment));
            if (isset(self::BOOK_ALIASES[$bookCandidate])) {
                $found[self::BOOK_ALIASES[$bookCandidate]] = true;
            }
        }

        return array_keys($found);
    }
}
