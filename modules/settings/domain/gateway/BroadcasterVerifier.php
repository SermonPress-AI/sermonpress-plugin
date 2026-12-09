<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\gateway;

use SermonPress\IA\Settings\domain\model\BroadcasterProfile;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Outbound port to verify a SermonAudio broadcaster & API key.
 */
interface BroadcasterVerifier
{
    public function verify(string $broadcasterId, string $apiKey): BroadcasterProfile;
}
