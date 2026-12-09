<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\domain\model;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Represents the installation and activation status of the required Church Content plugin.
 */
final class DependencyStatus
{
    public function __construct(
        public readonly bool $active,
        public readonly bool $installed,
        public readonly string $pluginFile,
        public readonly string $installUrl,
        public readonly string $activateUrl,
        public readonly string $sermonsAdminUrl
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'church_content_active'      => $this->active,
            'church_content_installed'   => $this->installed,
            'church_content_plugin_file' => $this->pluginFile,
            'install_url'                => $this->installUrl,
            'activate_url'               => $this->activateUrl,
            'sermons_admin_url'          => $this->sermonsAdminUrl,
        ];
    }
}
