<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Services {
    function get_userdata(int $id): object|false { return $id === 17 ? (object) ['ID' => $id] : false; }
    function user_can(int $id, string $cap): bool { return $id === 17 && $cap === OrganiserReportAccess::CAPABILITY; }
    function wp_cache_delete(int $id, string $group): void { $GLOBALS['organiser_wp_fixture']['cache'][] = [$id, $group]; }
    function add_user_meta(int $id, string $key, array $scope, bool $unique): void { update_user_meta($id, $key, $scope); }
    function update_user_meta(int $id, string $key, array $scope): void {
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
    function delete_user_meta(int $id, string $key): void { $GLOBALS['organiser_wp_fixture']['rows'] = []; }
}

namespace {
use Voelgoed\PlatformCore\Services\OrganiserAssignmentAdministration;
use Voelgoed\PlatformCore\Services\OrganiserAuditJournal;
use Voelgoed\PlatformCore\Services\OrganiserReportAccess;

require_once dirname(__DIR__, 2) . '/includes/Services/OrganiserAuditJournal.php';
require_once dirname(__DIR__, 2) . '/includes/Services/OrganiserAssignmentAdministration.php';
require_once __DIR__ . '/OrganiserReportAccessTest.php';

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
        $file = $path . '/journal.jsonl';
        touch($file);
        chmod($file, 0600);
        $journal = new OrganiserAuditJournal($file, 'test-site', [__DIR__]);
        $previous = $GLOBALS['wpdb'] ?? null;
        $wpdb = new class {
            public string $prefix = 'wp_12_';
            public bool $busy = false;
            public bool $lost = false;
            public int $releases = 0;
            public function get_blog_prefix(): string { return $this->prefix; }
            public function prepare(string $sql, mixed ...$args): string { return $sql; }
            public function get_var(string $sql): ?string {
                if (str_contains($sql, 'GET_LOCK')) return $this->busy ? '0' : '1';
                if (str_contains($sql, 'IS_USED_LOCK') && $this->lost) return null;
                if (str_contains($sql, 'RELEASE_LOCK')) ++$this->releases;
                return '7';
            }
        };
        $GLOBALS['wpdb'] = $wpdb;
        $fixture = ['actor'=>2, 'caps'=>['manage_options','edit_user'], 'rows'=>[], 'cache'=>[], 'journal_file'=>$file,
            'posts'=>[31=>['tc_events','publish'],47=>['tc_events','publish'],90=>['tc_events','draft']]];
        $GLOBALS['organiser_wp_fixture'] = &$fixture;
        // Exercise the native adapter with an isolated journal and faithful WordPress API doubles.
        $factory = new ReflectionClass(OrganiserAssignmentAdministration::class);
        $service = $factory->newInstanceWithoutConstructor();
        $factory->getConstructor()->invoke($service, $journal, 'wp_12_vg_event_report_assignments', 'test-site', '7', [2]);
        try {
            $test($service, $journal, $file, $fixture, $wpdb);
        } finally {
            unset($GLOBALS['organiser_wp_fixture']);
            $GLOBALS['wpdb'] = $previous;
            if (is_link($file) || is_file($file)) unlink($file);
            rmdir($path);
        }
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
            assert_same('unauthorized',$service->replace(18,[],[31]));
            assert_same(false,$service->protect_metadata(null,17,'wp_12_vg_event_report_assignments'));
            assert_same(null,$service->protect_metadata(null,17,'other_key'));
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
            assert_same([31,47],$lines[0]['intended']);
            assert_same([31,47],$lines[1]['actual']);
            assert_same($lines[0]['operation'],$lines[1]['operation']);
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
                assert_same(null,$service->report('read_report',31,static function (): array { throw new \LogicException('Unexpected reader'); }));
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
            assert_same('reconciliation_required',$service->replace(17,[47],[31]));
            assert_same('current_intended',$service->reconcile(17));
            assert_false(str_contains(file_get_contents($file),'secret'));
            file_put_contents($file,'{"partial":',FILE_APPEND);
            assert_same('journal_or_state_unavailable',$service->replace(17,[31],[47]));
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
