<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services {
    function nocache_headers(): void { $GLOBALS['organiser_wp_fixture']['private'] = true; }
    function wp_verify_nonce(string $nonce, string $action): bool { return $nonce === $action; }
    function wp_send_json(mixed $response, int $status): void {
        $GLOBALS['organiser_wp_fixture']['response'] = [$status, $response];
    }
    function get_current_blog_id(): int { return 12; }
    function wp_get_upload_dir(): array { return ['basedir' => __DIR__]; }
    function home_url(): string { return $GLOBALS['organiser_wp_fixture']['url']; }
    function fixture_metadata_filter(string $hook, int $id, string $key): mixed {
        $result = null;
        foreach ($GLOBALS['vgpc_filters'][$hook][PHP_INT_MAX] ?? [] as $entry) {
            $result = ($entry['callback'])($result, $id, $key);
        }
        return $result;
    }
    function get_userdata(int $id): object|false { return $id === 17 ? (object) ['ID' => $id] : false; }
    function user_can(int $id, string $cap): bool { return $id === 17 && $cap === OrganiserReportAccess::CAPABILITY; }
    function wp_cache_delete(int $id, string $group): void {
        $GLOBALS['organiser_wp_fixture']['cache'][] = [$id, $group];
        unset($GLOBALS['organiser_wp_fixture']['cached_rows']);
    }
    function add_user_meta(int $id, string $key, array $scope, bool $unique): void {
        if (fixture_metadata_filter('add_user_metadata', $id, $key) === false) return;
        update_user_meta($id, $key, $scope);
    }
    function update_user_meta(int $id, string $key, array $scope): void {
        if (fixture_metadata_filter('update_user_metadata', $id, $key) === false) return;
        $f = &$GLOBALS['organiser_wp_fixture'];
        if (($f['mutation'] ?? '') === 'before') {
            throw new \RuntimeException('secret before-write message');
        }
        if (($f['mutation'] ?? '') === 'refuse') {
            return;
        }
        $f['rows'] = [$scope];
        if (($f['mutation'] ?? '') === 'outcome') {
            chmod($f['journal_file'], 0644);
        }
        if (($f['mutation'] ?? '') === 'after') {
            throw new \RuntimeException('secret after-write message');
        }
    }
    function delete_user_meta(int $id, string $key): void {
        if (fixture_metadata_filter('delete_user_metadata', $id, $key) !== false) {
            $GLOBALS['organiser_wp_fixture']['rows'] = [];
        }
    }
}

namespace {
use Voelgoed\PlatformCore\Services\OrganiserAssignmentAdministration;
use Voelgoed\PlatformCore\Services\OrganiserAuditJournal;
use Voelgoed\PlatformCore\Services\OrganiserReportAccess;

require_once dirname(__DIR__, 2) . '/includes/Services/OrganiserAuditJournal.php';
require_once dirname(__DIR__, 2) . '/includes/Services/OrganiserAssignmentAdministration.php';
require_once __DIR__ . '/OrganiserReportAccessTest.php';

define('Voelgoed\PlatformCore\Services\ABSPATH', __DIR__);
define('Voelgoed\PlatformCore\Services\WP_CONTENT_DIR', __DIR__);

final class OrganiserAssignmentTest
{
    public function test_missing_journal_denies_operation(): void
    {
        $called = false;
        try {
            (new OrganiserAuditJournal(sys_get_temp_dir().'/missing-vgpc-'.bin2hex(random_bytes(8)), 'test', [__DIR__]))
                ->locked(static function () use (&$called): void { $called = true; });
        } catch (RuntimeException) {
            assert_false($called);
            return;
        }
        assert_true(false);
    }

    private function with_fixture(Closure $test): void
    {
        $path = sys_get_temp_dir() . '/vgpc-assignment-' . bin2hex(random_bytes(8));
        mkdir($path, 0700);
        $site = str_repeat('a',32);
        $file = $path . '/organiser-' . $site . '.jsonl';
        touch($file);
        chmod($file, 0600);
        $journal = new OrganiserAuditJournal($file, $site, [__DIR__]);
        $old_filters = $GLOBALS['vgpc_filters'] ?? [];
        $old_root = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = __DIR__;
        $previous = $GLOBALS['wpdb'] ?? null;
        $wpdb = new class {
            public string $prefix = 'wp_12_';
            public bool $busy = false;
            public bool $lost = false;
            public int $releases = 0;
            public int $lose_at = 0;
            public int $lock_checks = 0;
            public ?string $lock_name = null;
            public function get_blog_prefix(): string { return $this->prefix; }
            public function prepare(string $sql, mixed ...$args): string {
                if (str_contains($sql, 'GET_LOCK')) $this->lock_name = $args[0];
                return $sql;
            }
            public function get_var(string $sql): ?string {
                if (str_contains($sql, 'GET_LOCK')) return $this->busy ? '0' : '1';
                if (str_contains($sql, 'IS_USED_LOCK') && ($this->lost || ++$this->lock_checks === $this->lose_at)) return null;
                if (str_contains($sql, 'RELEASE_LOCK')) ++$this->releases;
                return '7';
            }
        };
        $GLOBALS['wpdb'] = $wpdb;
        $fixture = ['actor'=>2, 'caps'=>['manage_options','edit_user'], 'rows'=>[], 'cache'=>[], 'journal_file'=>$file, 'url'=>'http://example.invalid',
            'posts'=>[31=>['tc_events','publish'],47=>['tc_events','publish'],90=>['tc_events','draft']]];
        $GLOBALS['organiser_wp_fixture'] = &$fixture;
        $service = OrganiserAssignmentAdministration::for_wordpress($path, $site, [2]);
        try {
            $test($service, $journal, $file, $fixture, $wpdb);
        } finally {
            unset($GLOBALS['organiser_wp_fixture']);
            $GLOBALS['vgpc_filters']=$old_filters;
            if ($old_root === null) unset($_SERVER['DOCUMENT_ROOT']);
            else $_SERVER['DOCUMENT_ROOT']=$old_root;
            $GLOBALS['wpdb'] = $previous;
            if (is_link($file) || is_file($file)) unlink($file);
            rmdir($path);
        }
    }

    public function test_attendance_action_checks_every_request_and_returns_only_the_aggregate(): void
    {
        $this->with_fixture(static function ($service, $journal, $file, array &$f): void {
            $oldActions = $GLOBALS['vgpc_actions'];
            $oldGet = $_GET;
            $oldServer = $_SERVER;
            try {
                $calls = [];
                $service->register_attendance_action(static function (int $event) use (&$calls): array {
                    $calls[] = $event;
                    return ['attendance_count' => 7, 'customer' => 'private'];
                });
                $action = $GLOBALS['vgpc_actions']['wp_ajax_vg_organiser_attendance'][0]['callback'];
                assert_false(isset($GLOBALS['vgpc_actions']['wp_ajax_nopriv_vg_organiser_attendance']));
                $f['actor'] = 17;
                $f['caps'] = [OrganiserReportAccess::CAPABILITY];
                $f['rows'] = [[31]];
                foreach ([
                    ['GET', '31', '31', 200],
                    ['GET', '47', '47', 403],
                    ['GET', '31', '47', 403],
                    ['POST', '31', '31', 403],
                    ['GET', ['31'], '31', 403],
                ] as [$method, $event, $nonce, $status]) {
                    $_SERVER['REQUEST_METHOD'] = $method;
                    $_GET = ['event' => $event, '_ajax_nonce' => 'vg_organiser_attendance_' . $nonce];
                    $f['private'] = false;
                    $action();
                    assert_true($f['private']);
                    assert_same([$status, $status === 200 ? ['attendance_count' => 7] : null], $f['response']);
                }
                $_GET['event'] = '31';
                $f['rows'] = [];
                $action();
                assert_same([403, null], $f['response']);
                assert_same([31], $calls);
                assert_same(6, count(file($file)));
                assert_false(str_contains(file_get_contents($file), 'customer'));
            } finally {
                $_SERVER = $oldServer;
                $_GET = $oldGet;
                $GLOBALS['vgpc_actions'] = $oldActions;
            }
        });
    }

    public function test_native_administration_and_revocation(): void
    {
        $this->with_fixture(static function ($service, $journal, $file, array &$f, $db): void {
            foreach ([0,17,99] as $actor) {
                $f['actor'] = $actor;
                $f['caps'] = [OrganiserReportAccess::CAPABILITY, 'edit_user'];
                assert_same('unauthorized',$service->replace(17,[],[31]));
            }
            $f['actor']=2;
            assert_same('unauthorized',$service->replace(17,[],[31]));
            $f['caps']=['manage_options','edit_user'];
            assert_same('invalid_target',$service->replace(18,[],[31]));
            $key='wp_12_vg_event_report_assignments';
            foreach (['auth_user_meta_'.$key,'add_user_metadata','update_user_metadata','delete_user_metadata'] as $hook) {
                assert_true(isset($GLOBALS['vgpc_filters'][$hook][PHP_INT_MAX]));
            }
            $auth=$GLOBALS['vgpc_filters']['auth_user_meta_'.$key][PHP_INT_MAX][0]['callback'];
            assert_same(false,$auth());
            \Voelgoed\PlatformCore\Services\add_user_meta(17,$key,[31],true);
            \Voelgoed\PlatformCore\Services\update_user_meta(17,$key,[31]);
            \Voelgoed\PlatformCore\Services\delete_user_meta(17,$key);
            assert_same([],$f['rows']);
            assert_same(null,\Voelgoed\PlatformCore\Services\fixture_metadata_filter('update_user_metadata',17,'other_key'));
            assert_same('invalid_scope',$service->replace(17,[],[31,31]));
            assert_same('invalid_event',$service->replace(17,[],[90]));
            assert_same('applied',$service->replace(17,[],[47,31]));
            assert_same([[31,47]],$f['rows']);
            assert_same('stale_assignment',$service->replace(17,[31],[47]));
            $db->prefix='wp_13_';
            assert_same('journal_or_state_unavailable',$service->replace(17,[31,47],[31]));
            $db->prefix='wp_12_';
            $db->busy=true;
            assert_same('lock_unavailable',$service->replace(17,[31,47],[31]));
            $db->busy=false;
            $db->lost=true;
            assert_same('lock_lost',$service->replace(17,[31,47],[31]));
            $db->lost=false;
            $f['rows']=[[31,47],[90]];
            assert_same('invalid_assignment',$service->replace(17,[31,47],[31]));
            $f['rows']=[[31,47]];
            assert_same('applied',$service->replace(17,[47,31],[31]));
            $f['actor']=17;
            $f['caps']=[OrganiserReportAccess::CAPABILITY];
            $reader=static fn (): array => ['attendance_count'=>2,'secret'=>'do not log'];
            assert_same(['attendance_count'=>2],$service->report('read_report',31,$reader));
            $f['actor']=2;
            $f['caps']=['manage_options','edit_user'];
            assert_same('applied',$service->replace(17,[31],[]));
            $f['actor']=17;
            $f['caps']=[OrganiserReportAccess::CAPABILITY];
            assert_same(null,$service->report('read_report',31,$reader));
            assert_true(in_array([17,'user_meta'],$f['cache'],true));
            $contents=file_get_contents($file);
            assert_false(str_contains($contents,'do not log'));
            $lines=array_map(static fn ($line) => json_decode($line,true), file($file,FILE_IGNORE_NEW_LINES));
            $attempts=array_values(array_filter($lines,static fn ($r)=>$r['phase']==='attempt'));
            foreach (['unauthorized','invalid_scope','invalid_event','stale_assignment','invalid_assignment'] as $outcome) {
                assert_true(in_array($outcome,array_column($attempts,'outcome'),true));
            }
            $intent=array_values(array_filter($lines,static fn ($r)=>$r['phase']==='intent'))[0];
            $outcome=array_values(array_filter($lines,static fn ($r)=>$r['phase']==='outcome'))[0];
            assert_same([31,47],$intent['intended']);
            assert_same([31,47],$outcome['actual']);
            assert_same($intent['operation'],$outcome['operation']);
        });
    }

    public function test_interruption_reconciliation_and_audit_failure(): void
    {
        $this->with_fixture(static function ($service, $journal, $file, array &$f): void {
            chmod($file,0644);
            assert_same('journal_or_state_unavailable',$service->replace(17,[],[31]));
            assert_same([],$f['rows']);
            chmod($file,0600);
            $f['mutation']='refuse';
            assert_same('not_applied',$service->replace(17,[],[31]));
            foreach (['before'=>'current_prior','after'=>'current_intended'] as $failure=>$outcome) {
                $f['mutation']=$failure;
                assert_same('reconciliation_required',$service->replace(17,[],[31]));
                assert_same('reconciliation_required',$service->replace(17,[],[47]));
                $actual=$f['rows'];
                $f['actor']=17;
                $f['caps']=[OrganiserReportAccess::CAPABILITY];
                $reads=0;
                assert_same(null,$service->report('read_report',31,static function () use (&$reads): array {
                    ++$reads;
                    return ['attendance_count'=>5];
                }));
                assert_same(0,$reads);
                $f['actor']=2;
                $f['caps']=['manage_options','edit_user'];
                $f['rows']=[[47]];
                assert_same('reconciliation_required',$service->reconcile(17));
                $f['rows']=$actual;
                chmod($file,0644);
                assert_same('reconciliation_required',$service->reconcile(17));
                chmod($file,0600);
                assert_same($outcome,$service->reconcile(17));
                assert_same('nothing_pending',$service->reconcile(17));
            }
            $f['mutation']='outcome';
            assert_same('outcome_write_failed',$service->replace(17,[31],[47]));
            assert_same([[47]],$f['rows']);
            chmod($file,0600);
            $f['actor']=17;
            $f['caps']=[OrganiserReportAccess::CAPABILITY];
            $reads=0;
            assert_same(null,$service->report('read_report',47,static function () use (&$reads): array {
                ++$reads;
                return ['attendance_count'=>5];
            }));
            assert_same(0,$reads);
            $f['actor']=2;
            $f['caps']=['manage_options','edit_user'];
            assert_same('reconciliation_required',$service->replace(17,[47],[31]));
            assert_same('current_intended',$service->reconcile(17));
            assert_false(str_contains(file_get_contents($file),'secret'));
            file_put_contents($file,'{"partial":',FILE_APPEND);
            assert_same('journal_or_state_unavailable',$service->replace(17,[31],[47]));
        });
    }

    public function test_readiness_denials_and_failed_report_audit(): void
    {
        $this->with_fixture(static function ($service,$journal,$file,array &$f): void {
            assert_same('applied',$service->replace(17,[],[31]));
            $f['actor']=17;
            $f['caps']=[OrganiserReportAccess::CAPABILITY];
            $reads=0;
            $reader=static function () use (&$reads): array {
                ++$reads;
                return ['attendance_count'=>5];
            };
            $standalone=OrganiserReportAccess::for_wordpress($reader,static fn (array $record) => null);
            assert_same(null,$standalone->read('read_report',31));
            assert_same(null,$service->report('read_report',47,$reader));
            assert_same(null,$service->report('export',31,$reader));
            $f['caps']=[];
            assert_same(null,$service->report('read_report',31,$reader));
            $f['caps']=[OrganiserReportAccess::CAPABILITY];
            $f['rows']=[[31],[47]];
            assert_same(null,$service->report('read_report',31,$reader));
            $f['rows']=[];
            $f['cached_rows']=[[31]];
            assert_same(null,$service->report('read_report',31,$reader));
            assert_same(0,$reads);
            $f['rows']=[[31]];
            $actual=$service->report('read_report',31,static function () use (&$reads,$file): array {
                ++$reads;
                chmod($file,0644);
                return ['attendance_count'=>5];
            });
            assert_same(1,$reads);
            assert_same(null,$actual);
            chmod($file,0600);
        });
    }

    public function test_lock_loss_after_intent_and_after_native_mutation(): void
    {
        foreach ([3=>['current_prior',[]],4=>['current_intended',[[31]]]] as $when=>[$outcome,$rows]) {
            $this->with_fixture(static function ($service,$journal,$file,array &$f,$db) use ($when,$outcome,$rows): void {
                $db->lose_at=$when;
                assert_same('lock_lost_reconciliation_required',$service->replace(17,[],[31]));
                $db->lose_at=0;
                assert_same($rows,$f['rows']);
                assert_same('reconciliation_required',$service->replace(17,[],[47]));
                assert_same($outcome,$service->reconcile(17));
                assert_same('nothing_pending',$service->reconcile(17));
            });
        }
    }

    public function test_stable_namespace_and_site_mismatch(): void
    {
        $this->with_fixture(static function ($service,$journal,$file,array &$f,$db): void {
            $f['mutation']='after';
            assert_same('reconciliation_required',$service->replace(17,[],[31]));
            $lock=$db->lock_name;
            $f['url']='https://moved.example.invalid';
            $same=OrganiserAssignmentAdministration::for_wordpress(dirname($file),str_repeat('a',32),[2]);
            assert_same('reconciliation_required',$same->replace(17,[31],[47]));
            assert_same($lock,$db->lock_name);
            $foreign=OrganiserAssignmentAdministration::for_wordpress(dirname($file),str_repeat('b',32),[2]);
            assert_same('journal_or_state_unavailable',$foreign->replace(17,[31],[47]));
            assert_same($lock,$db->lock_name);
            $wrong_path=new OrganiserAuditJournal($file,str_repeat('b',32),[__DIR__]);
            $rejected=false;
            try {
                $wrong_path->locked(static fn () => null);
            } catch (RuntimeException) {
                $rejected=true;
            }
            assert_true($rejected);
        });
    }

    public function test_shared_append_and_replay_validation(): void
    {
        $this->with_fixture(static function ($service,$journal,$file): void {
            $id=str_repeat('c',32);
            $intent=['operation'=>$id,'actor'=>2,'target'=>17,'phase'=>'intent','action'=>'replace_assignment',
                'outcome'=>'pending','prior'=>[],'intended'=>[31]];
            $report=['operation'=>str_repeat('d',32),'actor'=>null,'event'=>null,'phase'=>'report',
                'scope'=>OrganiserReportAccess::CAPABILITY,'action'=>'read_report','outcome'=>'dependency_failure'];
            $journal->locked(static function (array $pending,Closure $append) use ($file,$intent,$report):void {
                $assert_rejected=static function (array $record) use ($append,$file):void {
                    $before=file_get_contents($file);
                    $rejected=false;
                    try {
                        $append($record);
                    } catch (RuntimeException) {
                        $rejected=true;
                    }
                    assert_true($rejected);
                    assert_same($before,file_get_contents($file));
                };
                $assert_rejected(array_diff_key($report,['event'=>true]));
                $assert_rejected(array_replace($report,['event'=>'31']));
                $assert_rejected(array_replace($report,['scope'=>'invalid']));
                $assert_rejected($report+['credentials'=>'do not persist']);
                $outcome=array_replace($intent,['actor'=>3,'phase'=>'outcome','outcome'=>'applied','actual'=>[31]]);
                $assert_rejected($outcome);
                $append($intent+['schema'=>99,'site'=>'wrong','time'=>'wrong']);
                $assert_rejected($intent);
                $assert_rejected($outcome);
                $append(array_replace($outcome,['actor'=>2]));
                $append($report);
                $assert_rejected($report);
            });
            $journal->locked(static function (array $pending): void { assert_same([],$pending); });
            $rows=array_map(static fn ($row)=>json_decode($row,true),file($file,FILE_IGNORE_NEW_LINES));
            assert_same(str_repeat('a',32),$rows[0]['site']);
            assert_same(1,$rows[0]['schema']);
            assert_true(str_ends_with($rows[0]['time'],'+00:00'));
            foreach ([['time'=>'invalid'],['scope'=>'wrong'],['site'=>'wrong']] as $wrong) {
                $persistent=array_replace($rows[2],['operation'=>bin2hex(random_bytes(16))],$wrong);
                $saved=file_get_contents($file);
                file_put_contents($file,json_encode($persistent)."\n",FILE_APPEND);
                $rejected=false;
                try {
                    $journal->locked(static fn () => null);
                } catch (RuntimeException) {
                    $rejected=true;
                }
                assert_true($rejected);
                file_put_contents($file,$saved);
            }
        });
    }

    public function test_journal_rejects_competing_append_and_symlink(): void
    {
        $this->with_fixture(static function ($service,$journal,$file): void {
            $journal->locked(static function () use ($journal): void {
                $busy=false;
                try {
                    $journal->locked(static fn () => null);
                } catch (RuntimeException) {
                    $busy=true;
                }
                assert_true($busy);
            });
            $link=$file.'.link';
            symlink($file,$link);
            try {
                $called=false;
                try {
                    (new OrganiserAuditJournal($link,'test-site',[__DIR__]))->locked(static function () use (&$called): void { $called=true; });
                } catch (RuntimeException) {
                    assert_false($called);
                    return;
                }
                assert_true(false);
            } finally {
                unlink($link);
            }
        });
    }
}
}
