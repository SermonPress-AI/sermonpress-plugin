<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Immutable value object representing SermonAudio connection and import defaults.
 */
final class ConnectionSettings
{
    public function __construct(
        public readonly string $broadcasterInput,
        public readonly string $broadcasterId,
        public readonly string $broadcasterName,
        public readonly string $broadcasterLocation,
        public readonly string $broadcasterImageUrl,
        public readonly int $broadcasterSermonCount,
        public readonly string $defaultPostStatus,
        public readonly bool $includeTranscripts,
        public readonly string $existingBehavior,
        public readonly bool $importFeaturedImage,
        public readonly bool $mapTaxonomies,
        public readonly int $lastVerifiedAt
    ) {
    }

    public static function defaults(): self
    {
        return new self(
            broadcasterInput: '',
            broadcasterId: '',
            broadcasterName: '',
            broadcasterLocation: '',
            broadcasterImageUrl: '',
            broadcasterSermonCount: 0,
            defaultPostStatus: 'publish',
            includeTranscripts: true,
            existingBehavior: 'inject_missing_transcript',
            importFeaturedImage: true,
            mapTaxonomies: true,
            lastVerifiedAt: 0
        );
    }

    public function withBroadcasterProfile(
        string $broadcasterId,
        string $name,
        string $location,
        string $imageUrl,
        int $sermonCount,
        int $verifiedAt
    ): self {
        return new self(
            broadcasterInput: $this->broadcasterInput !== '' ? $this->broadcasterInput : $broadcasterId,
            broadcasterId: $broadcasterId,
            broadcasterName: $name,
            broadcasterLocation: $location,
            broadcasterImageUrl: $imageUrl,
            broadcasterSermonCount: $sermonCount,
            defaultPostStatus: $this->defaultPostStatus,
            includeTranscripts: $this->includeTranscripts,
            existingBehavior: $this->existingBehavior,
            importFeaturedImage: $this->importFeaturedImage,
            mapTaxonomies: $this->mapTaxonomies,
            lastVerifiedAt: $verifiedAt
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'broadcaster_input'        => $this->broadcasterInput,
            'broadcaster_id'           => $this->broadcasterId,
            'broadcaster_name'         => $this->broadcasterName,
            'broadcaster_location'     => $this->broadcasterLocation,
            'broadcaster_image_url'    => $this->broadcasterImageUrl,
            'broadcaster_sermon_count' => $this->broadcasterSermonCount,
            'default_post_status'      => $this->defaultPostStatus,
            'include_transcripts'      => $this->includeTranscripts,
            'existing_behavior'        => $this->existingBehavior,
            'import_featured_image'    => $this->importFeaturedImage,
            'map_taxonomies'           => $this->mapTaxonomies,
            'last_verified_at'         => $this->lastVerifiedAt,
        ];
    }
}
