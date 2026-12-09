<?php
declare(strict_types=1);

namespace SermonPress\IA\Scheduler\infrastructure;

use SermonPress\IA\Scheduler\application\service\AutoSyncService;
use SermonPress\IA\Scheduler\infrastructure\controller\SchedulerController;
use SermonPress\IA\Scheduler\infrastructure\repository\OptionScheduleRepository;
use SermonPress\IA\Scheduler\infrastructure\router\Router;
use SermonPress\IA\Scheduler\infrastructure\wordpress\CronHooks;
use SermonPress\IA\Scheduler\infrastructure\wordpress\Installer;
use SermonPress\IA\Shared\WordPressClock;
use SermonPress\IA\Shared\WordPressSanitizers;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lazy composition root for the Auto-Sync Scheduler slice.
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
        CronHooks::register(
            fn(): OptionScheduleRepository => $this->repository(),
            fn(): AutoSyncService => $this->service()
        );

        add_action('rest_api_init', function (): void {
            $router = new Router(new SchedulerController($this->service()));
            $router->register();
        });
    }

    public function service(): AutoSyncService
    {
        return $this->shared[__FUNCTION__] ??= new AutoSyncService(
            $this->repository(),
            new CronHooks(),
            spia_importer()->backgroundService(),
            spia_settings()->service(),
            new WordPressSanitizers(),
            new WordPressClock()
        );
    }

    private function repository(): OptionScheduleRepository
    {
        return $this->shared[__FUNCTION__] ??= new OptionScheduleRepository(new WordPressSanitizers());
    }
}
