<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

require_once dirname(__DIR__) . '/shared/Clock.php';
require_once dirname(__DIR__) . '/shared/Sanitizers.php';

spl_autoload_register(static function (string $class): void {
    foreach (['Settings' => 'settings', 'Importer' => 'importer', 'Scheduler' => 'scheduler'] as $ns => $dir) {
        $prefix = "SermonPress\\IA\\{$ns}\\";
        if (0 === strpos($class, $prefix)) {
            $file = dirname(__DIR__) . "/modules/{$dir}/" . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_readable($file)) {
                require_once $file;
            }
            return;
        }
    }
});

use SermonPress\IA\Importer\application\service\BackgroundImportService;
use SermonPress\IA\Importer\application\service\SermonImportService;
use SermonPress\IA\Importer\domain\gateway\BackgroundDispatcher;
use SermonPress\IA\Importer\domain\gateway\SermonAudioGateway;
use SermonPress\IA\Importer\domain\model\FilterOptions;
use SermonPress\IA\Importer\domain\model\ImportJob;
use SermonPress\IA\Importer\domain\model\ImportJobItem;
use SermonPress\IA\Importer\domain\model\SermonDetail;
use SermonPress\IA\Importer\domain\model\SermonPage;
use SermonPress\IA\Importer\domain\model\SermonSearchQuery;
use SermonPress\IA\Importer\domain\repository\ImportJobRepository;
use SermonPress\IA\Importer\domain\repository\SermonPostRepository;
use SermonPress\IA\Scheduler\application\service\AutoSyncService;
use SermonPress\IA\Scheduler\domain\gateway\CronManager;
use SermonPress\IA\Scheduler\domain\model\ScheduleSettings;
use SermonPress\IA\Scheduler\domain\repository\ScheduleRepository;
use SermonPress\IA\Scheduler\domain\service\CronNextRunCalculator;
use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Settings\domain\gateway\BroadcasterVerifier;
use SermonPress\IA\Settings\domain\gateway\DependencyChecker;
use SermonPress\IA\Settings\domain\model\BroadcasterProfile;
use SermonPress\IA\Settings\domain\model\ConnectionSettings;
use SermonPress\IA\Settings\domain\model\DependencyStatus;
use SermonPress\IA\Settings\domain\repository\SettingsRepository;
use SermonPress\IA\Shared\Clock;
use SermonPress\IA\Shared\Sanitizers;

$failures = 0;
function assertTrue(bool $cond, string $label): void
{
    global $failures;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failures++;
    }
}
function assertSame(mixed $expected, mixed $actual, string $label): void
{
    global $failures;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$label} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n");
        $failures++;
    }
}

$tz = new \DateTimeZone('America/New_York');

// 1. CronNextRunCalculator tests
$fiveAm = (new \DateTimeImmutable('2025-05-01 05:00:00', $tz))->getTimestamp();
$next1x = CronNextRunCalculator::calculateNextTimestamp('06:00', 1, $fiveAm, $tz);
assertSame('2025-05-01 06:00:00', (new \DateTimeImmutable('@' . $next1x))->setTimezone($tz)->format('Y-m-d H:i:s'), '1x/day before anchor picks today');

$sevenAm = (new \DateTimeImmutable('2025-05-01 07:00:00', $tz))->getTimestamp();
$nextTomorrow = CronNextRunCalculator::calculateNextTimestamp('06:00', 1, $sevenAm, $tz);
assertSame('2025-05-02 06:00:00', (new \DateTimeImmutable('@' . $nextTomorrow))->setTimezone($tz)->format('Y-m-d H:i:s'), '1x/day after anchor picks tomorrow');

$noon = (new \DateTimeImmutable('2025-05-01 12:00:00', $tz))->getTimestamp();
$next2x = CronNextRunCalculator::calculateNextTimestamp('08:00', 2, $noon, $tz);
assertSame('2025-05-01 20:00:00', (new \DateTimeImmutable('@' . $next2x))->setTimezone($tz)->format('Y-m-d H:i:s'), '2x/day anchored at 08:00 picks 20:00 when now is 12:00');

$tenAm = (new \DateTimeImmutable('2025-05-01 10:00:00', $tz))->getTimestamp();
$next4x = CronNextRunCalculator::calculateNextTimestamp('06:00', 4, $tenAm, $tz);
assertSame('2025-05-01 12:00:00', (new \DateTimeImmutable('@' . $next4x))->setTimezone($tz)->format('Y-m-d H:i:s'), '4x/day anchored at 06:00 picks 12:00 when now is 10:00');

// 2. AutoSyncService integration test
$schedRepo = new class implements ScheduleRepository {
    public ScheduleSettings $s;
    public function __construct() { $this->s = ScheduleSettings::defaults(); }
    public function get(): ScheduleSettings { return $this->s; }
    public function save(ScheduleSettings $settings): void { $this->s = $settings; }
};
$cronMgr = new class implements CronManager {
    public ?int $next = null;
    public bool $unscheduled = false;
    public function syncSchedule(ScheduleSettings $settings, int $nextRunTimestamp): void { $this->next = $nextRunTimestamp; $this->unscheduled = false; }
    public function unschedule(): void { $this->next = null; $this->unscheduled = true; }
    public function nextScheduledTimestamp(): ?int { return $this->next; }
};
$sanitizers = new class implements Sanitizers {
    public function text(string $value): string { return trim($value); }
    public function key(string $value): string { return strtolower($value); }
    public function url(string $value): string { return $value; }
    public function absInt(mixed $value): int { return max(0, (int) $value); }
};
$clock = new class($noon, $tz) implements Clock {
    public function __construct(private int $ts, private \DateTimeZone $tz) {}
    public function now(): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $this->ts))->setTimezone($this->tz); }
    public function timestamp(): int { return $this->ts; }
    public function timezone(): \DateTimeZone { return $this->tz; }
};

$connService = new ConnectionSettingsService(
    new class implements SettingsRepository {
        public function get(): ConnectionSettings { return new ConnectionSettings('faith', 'faith', 'Faith', '', '', 10, 'publish', true, 'skip', false, true, 100); }
        public function save(ConnectionSettings $settings): void {}
        public function getApiKey(): string { return 'key'; }
        public function saveApiKey(string $apiKey): void {}
        public function clearApiKey(): void {}
        public function isApiKeyFromConstant(): bool { return false; }
    },
    new class implements BroadcasterVerifier {
        public function verify(string $id, string $key): BroadcasterProfile { return new BroadcasterProfile($id, 'Faith', '', '', 10, ''); }
    },
    new class implements DependencyChecker {
        public function checkChurchContent(): DependencyStatus { return new DependencyStatus(true, true, '', '', '', ''); }
    },
    $sanitizers,
    $clock
);

$gateway = new class implements SermonAudioGateway {
    public function listSermons(SermonSearchQuery $query, string $apiKey): SermonPage {
        return new SermonPage([], 0, 1, 100, false);
    }
    public function getSermon(string $sermonId, string $apiKey): SermonDetail { throw new \RuntimeException('unused'); }
    public function getFilterOptions(string $broadcasterId, string $apiKey): FilterOptions { return new FilterOptions([], [], [], [], []); }
    public function fetchTranscript(string $downloadUrl, string $apiKey): string { return ''; }
};
$postRepo = new class implements SermonPostRepository {
    public function findImportedMap(array $sermonIds): array { return []; }
    public function findBySermonAudioId(string $sermonId): ?array { return null; }
    public function saveSermon(SermonDetail $sermon, string $gutenbergContent, array $dates, string $postStatus, bool $hasTranscript, bool $mapTaxonomies, bool $importFeaturedImage, ?int $existingPostId = null): array {
        return ['post_id' => 1, 'action' => 'imported', 'edit_url' => '', 'view_url' => ''];
    }
};
$jobRepo = new class implements ImportJobRepository {
    public array $jobs = [];
    public function createJob(ImportJob $job, array $items): int {
        $this->jobs[1] = new ImportJob(
            1, $job->jobType, $job->status, $job->broadcasterId, $job->postStatus, $job->includeTranscripts,
            $job->existingBehavior, $job->importFeaturedImage, $job->mapTaxonomies, $job->dateFrom, $job->dateTo,
            $job->totalItems, 0, 0, 0, 0, 0, 1, true, '', '', '', $job->createdAt, $job->updatedAt, $job->completedAt
        );
        return 1;
    }
    public function getJob(int $jobId): ?ImportJob { return $this->jobs[$jobId] ?? null; }
    public function listJobs(int $limit = 20): array { return array_values($this->jobs); }
    public function listJobItems(int $jobId, int $limit = 50, int $offset = 0): array { return []; }
    public function getPendingItems(int $jobId, int $limit): array { return []; }
    public function appendItems(int $jobId, array $items): int { return 0; }
    public function updateJob(ImportJob $job): void {}
    public function updateJobItem(ImportJobItem $item): void {}
    public function acquireLock(int $jobId, int $ttlSeconds = 55): bool { return true; }
    public function releaseLock(int $jobId): void {}
};
$bgService = new BackgroundImportService(
    $jobRepo,
    $gateway,
    new SermonImportService($gateway, $postRepo, $connService, $clock),
    $connService,
    new class implements BackgroundDispatcher {
        public function scheduleJobBatch(int $jobId, int $delaySeconds = 0): void {}
    },
    $clock
);

$autoSync = new AutoSyncService($schedRepo, $cronMgr, $bgService, $connService, $sanitizers, $clock);
$savedState = $autoSync->saveSettings([
    'enabled'        => true,
    'times_per_day'  => 2,
    'preferred_time' => '08:00',
    'post_status'    => 'draft',
]);
assertTrue($savedState['schedule']['enabled'], 'schedule enabled');
assertSame($next2x, $cronMgr->nextScheduledTimestamp(), 'schedules exact next run timestamp');

$eval = $autoSync->runEvaluation(false);
assertSame('queued', $eval['schedule']['last_run_status'], 'auto-sync evaluation records queued status');
assertSame(1, $eval['schedule']['last_run_job_id'], 'auto-sync evaluation links created job id');

$disabled = $autoSync->saveSettings(['enabled' => false]);
assertTrue($cronMgr->unscheduled && !$disabled['schedule']['enabled'], 'disabling unschedules cron');

if ($failures > 0) {
    exit(1);
}
echo "OK: scheduler-test passed\n";
