<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

require_once dirname(__DIR__) . '/shared/Capabilities.php';
require_once dirname(__DIR__) . '/shared/Clock.php';
require_once dirname(__DIR__) . '/shared/Sanitizers.php';
require_once dirname(__DIR__) . '/shared/Crypto.php';
require_once dirname(__DIR__) . '/shared/SsrfGuard.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'SermonPress\\IA\\Settings\\';
    if (0 !== strpos($class, $prefix)) {
        return;
    }
    $file = dirname(__DIR__) . '/modules/settings/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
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
use SermonPress\IA\Shared\SsrfGuard;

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

final class FakeSanitizers implements Sanitizers
{
    public function text(string $value): string { return trim(strip_tags($value)); }
    public function key(string $value): string { return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $value)); }
    public function url(string $value): string { return filter_var(trim($value), FILTER_VALIDATE_URL) ?: ''; }
    public function absInt(mixed $value): int { return max(0, (int) $value); }
}

final class FakeClock implements Clock
{
    public function __construct(private int $ts = 1765200000, private string $tz = 'America/New_York') {}
    public function now(): \DateTimeImmutable { return (new \DateTimeImmutable('@' . $this->ts))->setTimezone($this->timezone()); }
    public function timestamp(): int { return $this->ts; }
    public function timezone(): \DateTimeZone { return new \DateTimeZone($this->tz); }
}

final class InMemorySettingsRepo implements SettingsRepository
{
    private ConnectionSettings $settings;
    private string $apiKey = '';
    public function __construct() { $this->settings = ConnectionSettings::defaults(); }
    public function get(): ConnectionSettings { return $this->settings; }
    public function save(ConnectionSettings $settings): void { $this->settings = $settings; }
    public function getApiKey(): string { return $this->apiKey; }
    public function saveApiKey(string $apiKey): void { $this->apiKey = $apiKey; }
    public function clearApiKey(): void { $this->apiKey = ''; }
    public function isApiKeyFromConstant(): bool { return false; }
}

// 1. BroadcasterIdentifierParser tests
assertSame('faith', BroadcasterIdentifierParser::parse('faith'), 'raw broadcaster id');
assertSame('faith', BroadcasterIdentifierParser::parse('https://www.sermonaudio.com/broadcasters/faith'), 'broadcasters path URL');
assertSame('faith', BroadcasterIdentifierParser::parse('https://www.sermonaudio.com/broadcasters/faith/sermons'), 'broadcasters sub-path URL');
assertSame('gracechurch', BroadcasterIdentifierParser::parse('https://www.sermonaudio.com/solo/gracechurch/'), 'solo path URL');
assertSame('bethel', BroadcasterIdentifierParser::parse('https://www.sermonaudio.com/source_detail.asp?sourceid=bethel'), 'legacy sourceid query URL');
assertSame('calvary', BroadcasterIdentifierParser::parse('www.sermonaudio.com/broadcasters/calvary'), 'schemeless sermonaudio URL');
assertSame('trinity', BroadcasterIdentifierParser::parse('https://trinity.sermonaudio.com/'), 'subdomain URL');

$threwInvalidHost = false;
try {
    BroadcasterIdentifierParser::parse('https://example.com/broadcasters/faith');
} catch (SettingsException $e) {
    $threwInvalidHost = true;
}
assertTrue($threwInvalidHost, 'rejects non-sermonaudio URL');

// 2. Schema normalization tests
$sanitizers = new FakeSanitizers();
$normalized = ConnectionSettingsSchema::normalize([
    'broadcaster_input'     => 'https://www.sermonaudio.com/broadcasters/faith',
    'default_post_status'   => 'invalid_status',
    'existing_behavior'     => 'unknown_mode',
    'include_transcripts'   => 'true',
    'unknown_injected_key'  => 'drop_me',
], $sanitizers);
assertSame('faith', $normalized->broadcasterId, 'schema parses broadcaster id');
assertSame('publish', $normalized->defaultPostStatus, 'invalid post status falls back to publish');
assertSame('inject_missing_transcript', $normalized->existingBehavior, 'invalid existing behavior falls back safely');
assertTrue($normalized->includeTranscripts, 'boolean flag normalized');
assertTrue(!array_key_exists('unknown_injected_key', $normalized->toArray()), 'unknown keys dropped');

// 3. Crypto & SSRF tests
define('AUTH_KEY', 'test-unit-auth-key-for-sermonpress-ia-crypto-32bytes');
$enc1 = Crypto::encrypt('sa_live_secret_123456');
$enc2 = Crypto::encrypt('sa_live_secret_123456');
assertTrue($enc1 !== $enc2 && '' !== $enc1, 'random IV produces distinct ciphertexts');
assertSame('sa_live_secret_123456', Crypto::decrypt($enc1), 'decrypt round-trip matches');
assertSame('••••••••3456', Crypto::mask('sa_live_secret_123456'), 'secret mask hides prefix');

assertTrue(SsrfGuard::isSafeUrl('https://www.sermonaudio.com/transcripts/123.txt', false), 'allows public sermonaudio URL');
assertTrue(!SsrfGuard::isSafeUrl('http://127.0.0.1/admin', false), 'blocks loopback IP');
assertTrue(!SsrfGuard::isSafeUrl('http://169.254.169.254/latest/meta-data/', false), 'blocks AWS metadata IP');
assertTrue(!SsrfGuard::isSafeUrl('http://10.0.0.5/secret', false), 'blocks RFC1918 10/8');
assertTrue(!SsrfGuard::isSafeUrl('http://localhost:8080/', false), 'blocks localhost');
assertTrue(!SsrfGuard::isSafeUrl('file:///etc/passwd', false), 'blocks file scheme');

// 4. ConnectionSettingsService tests
$repo = new InMemorySettingsRepo();
$verifier = new class implements BroadcasterVerifier {
    public function verify(string $broadcasterId, string $apiKey): BroadcasterProfile
    {
        if ('bad-key' === $apiKey) {
            throw new SettingsException('Invalid key', 401);
        }
        return new BroadcasterProfile($broadcasterId, 'Faith Baptist Church', 'Greenville, SC', 'https://cdn.sermonaudio.com/img.jpg', 420, 'https://faith.org');
    }
};
$depChecker = new class implements DependencyChecker {
    public function checkChurchContent(): DependencyStatus
    {
        return new DependencyStatus(true, true, 'church-theme-content/church-theme-content.php', '', '', '/wp-admin/edit.php?post_type=ctc_sermon');
    }
};

$service = new ConnectionSettingsService($repo, $verifier, $depChecker, $sanitizers, new FakeClock());
$saved = $service->saveSettings([
    'api_key'             => 'my-secret-api-key-9876',
    'broadcaster_input'   => 'https://www.sermonaudio.com/broadcasters/faith',
    'default_post_status' => 'draft',
]);
assertTrue(!isset($saved['settings']['api_key']), 'raw API key never leaked in state');
assertTrue($saved['settings']['api_key_configured'], 'api_key_configured is true');
assertSame('••••••••9876', $saved['settings']['api_key_hint'], 'masked hint returned');
assertTrue($saved['settings']['connected'], 'connected flag set after verification');
assertSame('Faith Baptist Church', $saved['settings']['broadcaster_name'], 'broadcaster display name stored');
assertSame('draft', $saved['settings']['default_post_status'], 'default post status saved as draft');

// Regression test: hydrating saved settings with $existing = null preserves verified broadcaster metadata
$rehydrated = ConnectionSettingsSchema::normalize($repo->get()->toArray(), $sanitizers, null);
assertSame('Faith Baptist Church', $rehydrated->broadcasterName, 'rehydration preserves broadcaster name');
assertSame(420, $rehydrated->broadcasterSermonCount, 'rehydration preserves sermon count');
assertTrue($rehydrated->lastVerifiedAt > 0, 'rehydration preserves lastVerifiedAt');

// Switching broadcaster resets stale profile metadata
$switched = ConnectionSettingsSchema::normalize(['broadcaster_input' => 'otherchurch'], $sanitizers, $rehydrated);
assertSame('otherchurch', $switched->broadcasterId, 'switch updates broadcasterId');
assertSame(0, $switched->lastVerifiedAt, 'switch resets lastVerifiedAt');
assertSame('', $switched->broadcasterName, 'switch resets stale broadcasterName');

if ($failures > 0) {
    exit(1);
}
echo "OK: settings-test passed\n";
