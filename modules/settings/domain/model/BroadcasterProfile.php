<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verified broadcaster summary returned by SermonAudio API v2.
 */
final class BroadcasterProfile
{
    public function __construct(
        public readonly string $broadcasterId,
        public readonly string $displayName,
        public readonly string $location,
        public readonly string $imageUrl,
        public readonly int $numberOfSermons,
        public readonly string $homePageUrl
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'broadcaster_id'    => $this->broadcasterId,
            'display_name'      => $this->displayName,
            'location'          => $this->location,
            'image_url'         => $this->imageUrl,
            'number_of_sermons' => $this->numberOfSermons,
            'home_page_url'     => $this->homePageUrl,
        ];
    }
}
