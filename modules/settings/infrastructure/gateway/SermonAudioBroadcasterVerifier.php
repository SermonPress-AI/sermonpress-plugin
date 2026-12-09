<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\gateway;

use SermonPress\IA\Settings\domain\exception\SettingsException;
use SermonPress\IA\Settings\domain\gateway\BroadcasterVerifier;
use SermonPress\IA\Settings\domain\model\BroadcasterProfile;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verifies a SermonAudio broadcaster ID and API key against GET /v2/node/broadcasters/{id}.
 */
final class SermonAudioBroadcasterVerifier implements BroadcasterVerifier
{
    private const API_BASE = 'https://api.sermonaudio.com/v2';

    public function verify(string $broadcasterId, string $apiKey): BroadcasterProfile
    {
        $url = self::API_BASE . '/node/broadcasters/' . rawurlencode($broadcasterId);

        $response = wp_safe_remote_get($url, [
            'timeout' => 15,
            'headers' => [
                'X-Api-Key' => $apiKey,
                'Accept'    => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            throw new SettingsException('Unable to reach SermonAudio API: ' . $response->get_error_message(), 502);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (401 === $code || 403 === $code) {
            throw new SettingsException('SermonAudio rejected the API key. Please verify your Broadcaster API Key.', 401);
        }

        if (404 === $code) {
            throw new SettingsException(sprintf('Broadcaster "%s" was not found on SermonAudio.', $broadcasterId), 404);
        }

        if ($code < 200 || $code >= 300 || !is_array($data)) {
            $detail = is_array($data) && isset($data['detail']) ? (string) $data['detail'] : ('HTTP ' . $code);
            throw new SettingsException('SermonAudio API error: ' . $detail, 502);
        }

        $imageUrl = (string) ($data['albumArtURL'] ?? $data['imageURL'] ?? '');
        if ('' !== $imageUrl && false !== strpos($imageUrl, '{size}')) {
            $imageUrl = str_replace('{size}', '300', $imageUrl);
        }

        return new BroadcasterProfile(
            broadcasterId: (string) ($data['broadcasterID'] ?? $broadcasterId),
            displayName: (string) ($data['displayName'] ?? $data['shortName'] ?? $broadcasterId),
            location: (string) ($data['location'] ?? ''),
            imageUrl: esc_url_raw($imageUrl),
            numberOfSermons: (int) ($data['numberOfSermons'] ?? 0),
            homePageUrl: esc_url_raw((string) ($data['homePageURL'] ?? ''))
        );
    }
}
