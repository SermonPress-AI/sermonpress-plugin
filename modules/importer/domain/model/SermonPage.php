<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Paginated list of SermonAudio sermons.
 */
final class SermonPage
{
    /**
     * @param SermonDetail[] $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int $totalCount,
        public readonly int $page,
        public readonly int $pageSize,
        public readonly bool $hasNext
    ) {
    }

    public function totalPages(): int
    {
        if ($this->pageSize <= 0) {
            return 1;
        }
        return max(1, (int) ceil($this->totalCount / $this->pageSize));
    }
}
