<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\repository;

use SermonPress\IA\Settings\domain\model\ConnectionSettings;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistence contract for SermonAudio connection settings and credentials.
 */
interface SettingsRepository
{
    public function get(): ConnectionSettings;

    public function save(ConnectionSettings $settings): void;

    public function getApiKey(): string;

    public function saveApiKey(string $apiKey): void;

    public function clearApiKey(): void;

    public function isApiKeyFromConstant(): bool;
}
