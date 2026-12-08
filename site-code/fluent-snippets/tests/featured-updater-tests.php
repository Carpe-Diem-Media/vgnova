<?php
declare(strict_types=1);
define('VG_FLUENT_SNIPPET_UPDATER_TESTING', true);
require dirname(__DIR__, 2) . '/bin/update-featured-content-snippet.php';
$approved = vg_fcm84_load_approved_source();
if ($approved['metadata']['file_name'] !== '2-vg-article-dynamic-tags.php') throw new RuntimeException('Wrong target');
try { vg_fcm84_update_through_fluentsnippets('other.php', '', []); throw new LogicException('Arbitrary target accepted'); } catch (RuntimeException $e) { if ($e->getMessage() !== 'Unapproved snippet target.') throw $e; }
$before = file_get_contents(__DIR__ . '/fixtures/featured-content-preimage.php.txt');
if (!is_string($before) || vg_fcm84_legacy_rollback_source($before) !== $before) throw new RuntimeException('Rollback baseline mismatch');
$meta = $approved['metadata'];
$wrapper = "<?php\n// <Internal Doc Start>\n/* @name: fixture */\n?>\n<?php if (!defined(\"ABSPATH\")) { return; } // <Internal Doc End> ?>\n" . $before;
$state = ['record'=>['status'=>'published','code'=>$before], 'storage_contents'=>$wrapper, 'stable_metadata'=>$meta, 'draft_index_entry'=>null, 'published_index_entry'=>$meta];
vg_fcm84_assert_pre_change_baseline($state, $approved['source'], $meta);
$state['record']['code'] .= "\n";
try { vg_fcm84_assert_pre_change_baseline($state, $approved['source'], $meta); throw new LogicException('Drift accepted'); } catch (RuntimeException $e) {}
echo "PASS featured updater source, target, preimage and rollback guards\n";

$state = ['record'=>['status'=>'published','code'=>$before,'meta'=>$meta], 'storage_contents'=>$wrapper,
 'stable_metadata'=>$meta, 'storage_sha256'=>hash('sha256',$wrapper), 'index_sha256'=>str_repeat('a',64),
 'storage_path'=>VG_FCM84_WP_ROOT . '/wp-content/fluent-snippet-storage/' . VG_FCM84_FILE_NAME,
 'siblings'=>['other.php'=>str_repeat('b',64)], 'draft_index_entry'=>null,
 'published_index_entry'=>$meta, 'conflicting_draft_entries'=>[]];
vg_fcm84_assert_current_integrity_state($state, $approved, true);
$expectReject = function(callable $fn, string $name): void {
 try { $fn(); } catch (RuntimeException $e) { echo "PASS $name\n"; return; }
 throw new LogicException("Accepted $name");
};
$bad = $state; $bad['conflicting_draft_entries'] = [['title'=>$meta['title']]];
$expectReject(fn()=>vg_fcm84_assert_current_integrity_state($bad,$approved,true), 'conflicting draft');
$bad = $state; $bad['record']['meta']['load_as_file'] = 'yes';
$expectReject(fn()=>vg_fcm84_assert_current_integrity_state($bad,$approved,true), 'load settings mismatch');
$bad = $state; $bad['siblings']['other.php'] = str_repeat('c',64);
$expectReject(fn()=>vg_fcm84_assert_state_unchanged($state,$bad), 'sibling change');

// Exercise rollback through the supported API using an isolated storage fixture.
function vg_runtime_mutation_assert_session($target) {}
function is_wp_error($value) { return false; }
eval('namespace FluentSnippets\\App\\Helpers; class Helper {
 public static function updateSnippet($data) {
  $GLOBALS["rollback_record"]["code"] = "<?php\\n" . $data["code"];
  file_put_contents($GLOBALS["rollback_path"], $GLOBALS["rollback_wrapper"] . $GLOBALS["rollback_record"]["code"]);
  return $data["file_name"];
 }
 public static function getIndexedConfig($unused) { return ["published"=>[\\VG_FCM84_FILE_NAME=>$GLOBALS["rollback_meta"]],"draft"=>[]]; }
}');
eval('namespace FluentSnippets\\App\\Model; class Snippet { public function findByFileName($name) { return $GLOBALS["rollback_record"]; } }');
$dir = sys_get_temp_dir() . '/vgn84-test-' . bin2hex(random_bytes(8));
mkdir($dir);
try {
 $GLOBALS['rollback_path'] = $dir . '/' . VG_FCM84_FILE_NAME;
 $GLOBALS['rollback_wrapper'] = substr($wrapper, 0, -strlen($before));
 $GLOBALS['rollback_meta'] = $meta;
 $GLOBALS['rollback_record'] = ['file'=>$GLOBALS['rollback_path'],'status'=>'published','code'=>$approved['source'],'meta'=>$meta];
 file_put_contents($dir . '/index.php', '<?php');
 file_put_contents($GLOBALS['rollback_path'], $GLOBALS['rollback_wrapper'] . $approved['source']);
 $previous = $state; $previous['record']['meta'] = $meta; $previous['siblings'] = [];
 vg_fcm84_semantic_rollback($dir, $previous, $meta);
 if (hash_file('sha256', $GLOBALS['rollback_path']) !== $previous['storage_sha256']) throw new RuntimeException('Rollback storage hash differs');
 $previous['storage_sha256'] = str_repeat('0', 64);
 $expectReject(fn()=>vg_fcm84_semantic_rollback($dir, $previous, $meta), 'rollback storage hash mismatch');
 echo "PASS rollback restores code and storage hash\n";
} finally {
 unlink($GLOBALS['rollback_path']); unlink($dir . '/index.php'); rmdir($dir);
}
