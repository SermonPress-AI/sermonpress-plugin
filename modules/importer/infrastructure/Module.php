<?php
declare(strict_types=1);

namespace SermonPress\IA\Importer\infrastructure;

use SermonPress\IA\Importer\application\service\BackgroundImportService;
use SermonPress\IA\Importer\application\service\SermonCatalogService;
use SermonPress\IA\Importer\application\service\SermonImportService;
use SermonPress\IA\Importer\infrastructure\controller\ImporterController;
use SermonPress\IA\Importer\infrastructure\gateway\SermonAudioHttpGateway;
use SermonPress\IA\Importer\infrastructure\repository\TableImportJobRepository;
use SermonPress\IA\Importer\infrastructure\repository\WordPressSermonPostRepository;
use SermonPress\IA\Importer\infrastructure\router\Router;
use SermonPress\IA\Importer\infrastructure\wordpress\CronHooks;
use SermonPress\IA\Importer\infrastructure\wordpress\Installer;
use SermonPress\IA\Shared\WordPressClock;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lazy composition root for the Importer vertical slice.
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
        CronHooks::register(fn(): BackgroundImportService => $this->backgroundService());

        add_action('rest_api_init', function (): void {
            $router = new Router(new ImporterController(
                $this->catalogService(),
                $this->importService(),
                $this->backgroundService()
            ));
            $router->register();
        });
    }

    public function catalogService(): SermonCatalogService
    {
        return $this->shared[__FUNCTION__] ??= new SermonCatalogService(
            $this->gateway(),
            $this->postRepository(),
            spia_settings()->service(),
            $this->clock()
        );
    }

    public function importService(): SermonImportService
    {
        return $this->shared[__FUNCTION__] ??= new SermonImportService(
            $this->gateway(),
            $this->postRepository(),
            spia_settings()->service(),
            $this->clock()
        );
    }

    public function backgroundService(): BackgroundImportService
    {
        return $this->shared[__FUNCTION__] ??= new BackgroundImportService(
            $this->jobRepository(),
            $this->gateway(),
            $this->importService(),
            spia_settings()->service(),
            new CronHooks(),
            $this->clock()
        );
    }

    private function gateway(): SermonAudioHttpGateway
    {
        return $this->shared[__FUNCTION__] ??= new SermonAudioHttpGateway();
    }

    private function postRepository(): WordPressSermonPostRepository
    {
        return $this->shared[__FUNCTION__] ??= new WordPressSermonPostRepository();
    }

    private function jobRepository(): TableImportJobRepository
    {
        return $this->shared[__FUNCTION__] ??= new TableImportJobRepository();
    }

    private function clock(): WordPressClock
    {
        return $this->shared[__FUNCTION__] ??= new WordPressClock();
    }
}
