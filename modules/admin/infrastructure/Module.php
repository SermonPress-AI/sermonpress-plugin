<?php
declare(strict_types=1);

namespace SermonPress\IA\Admin\infrastructure;

use SermonPress\IA\Admin\infrastructure\wordpress\AdminPage;
use SermonPress\IA\Admin\infrastructure\wordpress\AssetLoader;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lazy composition root for the Admin UI slice.
 * Front-end requests pay zero cost.
 */
final class Module
{
    private static ?self $instance = null;

    private function __construct()
    {
    }

    public static function instance(string $file = ''): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot(): void
    {
        if (!is_admin()) {
            return;
        }

        AdminPage::register();
        AssetLoader::register();
    }
}
