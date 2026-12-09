<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\repository;

use SermonPress\IA\Settings\domain\model\ConnectionSettings;
use SermonPress\IA\Settings\domain\repository\SettingsRepository;
use SermonPress\IA\Settings\domain\schema\ConnectionSettingsSchema;
use SermonPress\IA\Shared\Crypto;
use SermonPress\IA\Shared\Sanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress options-backed settings repository with encrypted API key storage.
 */
final class OptionSettingsRepository implements SettingsRepository
{
    public const OPTION_SETTINGS = 'spia_connection_settings';
    public const OPTION_API_KEY = 'spia_sermonaudio_api_key';

    public function __construct(private readonly Sanitizers $sanitizers)
    {
    }

    public function get(): ConnectionSettings
    {
        $raw = get_option(self::OPTION_SETTINGS, []);
        if (!is_array($raw)) {
            return ConnectionSettings::defaults();
        }

        return ConnectionSettingsSchema::normalize($raw, $this->sanitizers);
    }

    public function save(ConnectionSettings $settings): void
    {
        update_option(self::OPTION_SETTINGS, $settings->toArray(), false);
    }

    public function getApiKey(): string
    {
        if ($this->isApiKeyFromConstant()) {
            return trim((string) constant('SPIA_SERMONAUDIO_API_KEY'));
        }

        $encrypted = get_option(self::OPTION_API_KEY, '');
        if (!is_string($encrypted) || '' === $encrypted) {
            return '';
        }

        return Crypto::decrypt($encrypted);
    }

    public function saveApiKey(string $apiKey): void
    {
        $encrypted = Crypto::encrypt($apiKey);
        update_option(self::OPTION_API_KEY, $encrypted, false);
    }

    public function clearApiKey(): void
    {
        delete_option(self::OPTION_API_KEY);
    }

    public function isApiKeyFromConstant(): bool
    {
        return defined('SPIA_SERMONAUDIO_API_KEY') && '' !== trim((string) constant('SPIA_SERMONAUDIO_API_KEY'));
    }
}
