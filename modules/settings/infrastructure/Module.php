<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure;

use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Settings\infrastructure\controller\SettingsController;
use SermonPress\IA\Settings\infrastructure\gateway\SermonAudioBroadcasterVerifier;
use SermonPress\IA\Settings\infrastructure\repository\OptionSettingsRepository;
use SermonPress\IA\Settings\infrastructure\router\Router;
use SermonPress\IA\Settings\infrastructure\wordpress\Installer;
use SermonPress\IA\Settings\infrastructure\wordpress\WordPressDependencyChecker;
use SermonPress\IA\Shared\WordPressClock;
use SermonPress\IA\Shared\WordPressSanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lazy composition root for the Settings vertical slice.
 */
final class Module
{
    private static ?self $instance = null;

    /** @var array<string, object> */
    private array $shared = [];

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
        Installer::register();

        add_action('rest_api_init', function (): void {
            $router = new Router(new SettingsController($this->service()));
            $router->register();
        });
    }

    public function service(): ConnectionSettingsService
    {
        return $this->shared[__FUNCTION__] ??= new ConnectionSettingsService(
            $this->repository(),
            new SermonAudioBroadcasterVerifier(),
            $this->dependencyChecker(),
            new WordPressSanitizers(),
            new WordPressClock()
        );
    }

    public function repository(): OptionSettingsRepository
    {
        return $this->shared[__FUNCTION__] ??= new OptionSettingsRepository(new WordPressSanitizers());
    }

    public function dependencyChecker(): WordPressDependencyChecker
    {
        return $this->shared[__FUNCTION__] ??= new WordPressDependencyChecker();
    }
}
