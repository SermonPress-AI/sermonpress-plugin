<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\schema;

use SermonPress\IA\Settings\domain\model\ConnectionSettings;
use SermonPress\IA\Settings\domain\service\BroadcasterIdentifierParser;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Declarative schema and normalizer for connection & import settings.
 */
final class ConnectionSettingsSchema
{
    public const VALID_POST_STATUSES = ['publish', 'draft'];
    public const VALID_EXISTING_BEHAVIORS = ['skip', 'inject_missing_transcript', 'overwrite'];

    /**
     * Normalize untrusted input against schema rules and safe defaults.
     *
     * @param array<string, mixed> $raw
     */
    public static function normalize(array $raw, Sanitizers $sanitizers, ?ConnectionSettings $existing = null): ConnectionSettings
    {
        $base = $existing ?? ConnectionSettings::defaults();

        $broadcasterInput = array_key_exists('broadcaster_input', $raw)
            ? $sanitizers->text((string) $raw['broadcaster_input'])
            : $base->broadcasterInput;

        $broadcasterId = $base->broadcasterId;
        if (array_key_exists('broadcaster_input', $raw)) {
            $broadcasterId = '' === trim($broadcasterInput)
                ? ''
                : BroadcasterIdentifierParser::parse($broadcasterInput);
        } elseif (array_key_exists('broadcaster_id', $raw)) {
            $parsedId = $sanitizers->text((string) $raw['broadcaster_id']);
            $broadcasterId = '' === trim($parsedId) ? '' : BroadcasterIdentifierParser::parse($parsedId);
        }

        // Reset cached profile metadata only when an existing saved broadcaster is switched to a different one.
        $broadcasterChanged = (null !== $existing) && ('' !== $existing->broadcasterId) && ($broadcasterId !== $existing->broadcasterId);

        $broadcasterName = $broadcasterChanged
            ? ''
            : (array_key_exists('broadcaster_name', $raw)
                ? $sanitizers->text((string) $raw['broadcaster_name'])
                : $base->broadcasterName);

        $broadcasterLocation = $broadcasterChanged
            ? ''
            : (array_key_exists('broadcaster_location', $raw)
                ? $sanitizers->text((string) $raw['broadcaster_location'])
                : $base->broadcasterLocation);

        $broadcasterImageUrl = $broadcasterChanged
            ? ''
            : (array_key_exists('broadcaster_image_url', $raw)
                ? $sanitizers->url((string) $raw['broadcaster_image_url'])
                : $base->broadcasterImageUrl);

        $broadcasterSermonCount = $broadcasterChanged
            ? 0
            : (array_key_exists('broadcaster_sermon_count', $raw)
                ? $sanitizers->absInt($raw['broadcaster_sermon_count'])
                : $base->broadcasterSermonCount);

        $lastVerifiedAt = $broadcasterChanged
            ? 0
            : (array_key_exists('last_verified_at', $raw)
                ? $sanitizers->absInt($raw['last_verified_at'])
                : $base->lastVerifiedAt);

        $postStatus = array_key_exists('default_post_status', $raw)
            ? $sanitizers->key((string) $raw['default_post_status'])
            : $base->defaultPostStatus;
        if (!in_array($postStatus, self::VALID_POST_STATUSES, true)) {
            $postStatus = 'publish';
        }

        $includeTranscripts = array_key_exists('include_transcripts', $raw)
            ? filter_var($raw['include_transcripts'], FILTER_VALIDATE_BOOLEAN)
            : $base->includeTranscripts;

        $existingBehavior = array_key_exists('existing_behavior', $raw)
            ? $sanitizers->key((string) $raw['existing_behavior'])
            : $base->existingBehavior;
        if (!in_array($existingBehavior, self::VALID_EXISTING_BEHAVIORS, true)) {
            $existingBehavior = 'inject_missing_transcript';
        }

        $importFeaturedImage = array_key_exists('import_featured_image', $raw)
            ? filter_var($raw['import_featured_image'], FILTER_VALIDATE_BOOLEAN)
            : $base->importFeaturedImage;

        $mapTaxonomies = array_key_exists('map_taxonomies', $raw)
            ? filter_var($raw['map_taxonomies'], FILTER_VALIDATE_BOOLEAN)
            : $base->mapTaxonomies;

        return new ConnectionSettings(
            broadcasterInput: $broadcasterInput,
            broadcasterId: $broadcasterId,
            broadcasterName: $broadcasterName,
            broadcasterLocation: $broadcasterLocation,
            broadcasterImageUrl: $broadcasterImageUrl,
            broadcasterSermonCount: $broadcasterSermonCount,
            defaultPostStatus: $postStatus,
            includeTranscripts: $includeTranscripts,
            existingBehavior: $existingBehavior,
            importFeaturedImage: $importFeaturedImage,
            mapTaxonomies: $mapTaxonomies,
            lastVerifiedAt: $lastVerifiedAt
        );
    }
}
