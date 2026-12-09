<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\application\service;

use SermonPress\IA\Settings\domain\exception\SettingsException;
use SermonPress\IA\Settings\domain\gateway\BroadcasterVerifier;
use SermonPress\IA\Settings\domain\gateway\DependencyChecker;
use SermonPress\IA\Settings\domain\model\BroadcasterProfile;
use SermonPress\IA\Settings\domain\model\ConnectionSettings;
use SermonPress\IA\Settings\domain\model\DependencyStatus;
use SermonPress\IA\Settings\domain\repository\SettingsRepository;
use SermonPress\IA\Settings\domain\schema\ConnectionSettingsSchema;
use SermonPress\IA\Settings\domain\service\BroadcasterIdentifierParser;
use SermonPress\IA\Shared\Clock;
use SermonPress\IA\Shared\Crypto;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Use-case service for managing SermonAudio credentials, broadcaster resolution, and dependency checks.
 */
final class ConnectionSettingsService
{
    public function __construct(
        private readonly SettingsRepository $repository,
        private readonly BroadcasterVerifier $verifier,
        private readonly DependencyChecker $dependencyChecker,
        private readonly Sanitizers $sanitizers,
        private readonly Clock $clock
    ) {
    }

    /**
     * Return safe settings state (never exposing raw API key) plus Church Content dependency status.
     *
     * @return array<string, mixed>
     */
    public function getState(): array
    {
        $settings = $this->repository->get();
        $apiKey = $this->repository->getApiKey();
        $dependency = $this->dependencyChecker->checkChurchContent();

        return [
            'settings'   => array_merge($settings->toArray(), [
                'api_key_configured'    => '' !== $apiKey,
                'api_key_hint'          => Crypto::mask($apiKey),
                'api_key_from_constant' => $this->repository->isApiKeyFromConstant(),
                'connected'             => '' !== $apiKey && '' !== $settings->broadcasterId && $settings->lastVerifiedAt > 0,
            ]),
            'dependency' => $dependency->toArray(),
        ];
    }

    public function getSettings(): ConnectionSettings
    {
        return $this->repository->get();
    }

    public function getApiKey(): string
    {
        return $this->repository->getApiKey();
    }

    public function getDependencyStatus(): DependencyStatus
    {
        return $this->dependencyChecker->checkChurchContent();
    }

    /**
     * Save settings and optionally verify connection against SermonAudio API v2.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function saveSettings(array $payload, bool $verifyAfterSave = true): array
    {
        $existing = $this->repository->get();
        $normalized = ConnectionSettingsSchema::normalize($payload, $this->sanitizers, $existing);

        if (!empty($payload['clear_api_key']) && !$this->repository->isApiKeyFromConstant()) {
            $this->repository->clearApiKey();
        } elseif (isset($payload['api_key']) && is_string($payload['api_key'])) {
            $newKey = trim($this->sanitizers->text($payload['api_key']));
            if ('' !== $newKey && !$this->repository->isApiKeyFromConstant()) {
                $this->repository->saveApiKey($newKey);
            }
        }

        $apiKey = $this->repository->getApiKey();
        $verifiedProfile = null;
        $warning = '';

        if ($verifyAfterSave && '' !== $normalized->broadcasterId && '' !== $apiKey) {
            try {
                $verifiedProfile = $this->verifier->verify($normalized->broadcasterId, $apiKey);
                $normalized = $normalized->withBroadcasterProfile(
                    $verifiedProfile->broadcasterId,
                    $verifiedProfile->displayName,
                    $verifiedProfile->location,
                    $verifiedProfile->imageUrl,
                    $verifiedProfile->numberOfSermons,
                    $this->clock->timestamp()
                );
            } catch (SettingsException $e) {
                $warning = $e->getMessage();
            }
        }

        $this->repository->save($normalized);

        $state = $this->getState();
        $state['message'] = '' === $warning
            ? ($verifiedProfile instanceof BroadcasterProfile
                ? sprintf('Settings saved and connected to %s.', $verifiedProfile->displayName)
                : 'Settings saved.')
            : 'Settings saved, but SermonAudio verification returned: ' . $warning;
        if ('' !== $warning) {
            $state['verification_warning'] = $warning;
        }

        return $state;
    }

    /**
     * Test SermonAudio API credentials & broadcaster URL/ID without requiring a prior save.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function testConnection(array $payload): array
    {
        $saved = $this->repository->get();

        $rawBroadcaster = isset($payload['broadcaster_input']) && is_string($payload['broadcaster_input'])
            ? trim($this->sanitizers->text($payload['broadcaster_input']))
            : $saved->broadcasterId;

        $broadcasterId = '' !== $rawBroadcaster
            ? BroadcasterIdentifierParser::parse($rawBroadcaster)
            : '';

        if ('' === $broadcasterId) {
            throw new SettingsException('Please enter a SermonAudio broadcaster URL or ID before testing.', 422);
        }

        $apiKey = '';
        if (isset($payload['api_key']) && is_string($payload['api_key'])) {
            $apiKey = trim($this->sanitizers->text($payload['api_key']));
        }
        if ('' === $apiKey) {
            $apiKey = $this->repository->getApiKey();
        }
        if ('' === $apiKey) {
            throw new SettingsException('Please enter your SermonAudio Broadcaster API Key.', 422);
        }

        $profile = $this->verifier->verify($broadcasterId, $apiKey);

        // Persist the verified broadcaster metadata when testing the currently saved broadcaster (or first setup).
        if ('' === $saved->broadcasterId || $saved->broadcasterId === $broadcasterId || !empty($payload['persist'])) {
            if (isset($payload['api_key']) && is_string($payload['api_key']) && '' !== trim($payload['api_key']) && !$this->repository->isApiKeyFromConstant()) {
                $this->repository->saveApiKey(trim($this->sanitizers->text($payload['api_key'])));
            }
            $updated = ConnectionSettingsSchema::normalize(
                array_merge($payload, [
                    'broadcaster_input' => '' !== $rawBroadcaster ? $rawBroadcaster : $profile->broadcasterId,
                ]),
                $this->sanitizers,
                $saved
            )->withBroadcasterProfile(
                $profile->broadcasterId,
                $profile->displayName,
                $profile->location,
                $profile->imageUrl,
                $profile->numberOfSermons,
                $this->clock->timestamp()
            );
            $this->repository->save($updated);
        }

        $state = $this->getState();
        $state['profile'] = $profile->toArray();
        $state['message'] = sprintf('Connected to SermonAudio broadcaster "%s" (%d sermons).', $profile->displayName, $profile->numberOfSermons);

        return $state;
    }
}
