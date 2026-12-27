<?php
declare(strict_types=1);

// Each case runs in a fresh PHP process because the opt-in and target are constants.
if ($argc === 1) {
    foreach (['unmarked', 'marked', 'wrong-root', 'wrong-db', 'wrong-host', 'wrong-env', 'wrong-home', 'wrong-site'] as $case) {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($case);
        passthru($command, $status);
        if ($status !== 0) {
            throw new RuntimeException('Case failed: ' . $case);
        }
    }
    echo "All synthetic containment tests passed.\n";
    exit(0);
}

$case = $argv[1];
if ($case !== 'unmarked') {
    define('VGN_SYNTHETIC_REQUEST', true);
}
define('ABSPATH', $case === 'wrong-root' ? '/other/' : '/home/jcschoeman96/Local Sites/voelgoed-novamira/app/public/');
define('DB_NAME', $case === 'wrong-db' ? 'other' : 'local');
define('DB_HOST', $case === 'wrong-host' ? 'other' : 'localhost');
$filters = [];
function wp_get_environment_type(): string { global $case; return $case === 'wrong-env' ? 'production' : 'local'; }
function get_option(string $name): string {
    global $case;
    return $case === 'wrong-' . ($name === 'siteurl' ? 'site' : $name) ? 'http://other' : 'http://localhost:10039';
}
function add_filter(string $name, callable $callback, int $priority): void {
    global $filters;
    $filters[$name] = [$callback, $priority];
}
function add_action(string $name, callable $callback): void {
    add_filter($name, $callback, 10);
}
class ActionScheduler {
    public static bool $detached = false;
    public static function runner(): self { return new self(); }
    public function unhook_dispatch_async_request(): void { self::$detached = true; }
}
class WP_Error {
    public function __construct(public string $code, public string $message) {}
}
function check(bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
}

try {
    require __DIR__ . '/../synthetic-request-containment.php';
    check($case === 'marked' || $case === 'unmarked', 'Wrong target was accepted.');
} catch (RuntimeException $exception) {
    check(str_starts_with($case, 'wrong-'), 'Unexpected refusal.');
    check($exception->getMessage() === 'Synthetic request containment refused: wrong local target.', 'Wrong refusal.');
    check($filters === [], 'Refusal registered filters.');
    exit(0);
}
if ($case === 'unmarked') {
    check($filters === [], 'Unmarked request registered filters.');
    exit(0);
}
check(isset($filters['action_scheduler_init']), 'Missing runner hook.');
$filters['action_scheduler_init'][0]();
check(ActionScheduler::$detached, 'Async runner still attached.');
unset($filters['action_scheduler_init']);
check(count($filters) === 4, 'Expected four containment filters.');
foreach ($filters as [$callback, $priority]) {
    check($priority === PHP_INT_MAX, 'Incorrect filter priority.');
}
check($filters['pre_wp_mail'][0](null, []) === false, 'Mail was not refused.');
$error = $filters['pre_http_request'][0](null, [], 'http://example.test');
check($error instanceof WP_Error && $error->code === 'vgn_synthetic_http_blocked', 'HTTP was not refused.');
check($filters['woocommerce_webhook_should_deliver'][0](true, null, null) === false, 'Webhook was not refused.');
check($filters['pre_get_ready_cron_jobs'][0](null) === [], 'Cron jobs were not hidden.');
