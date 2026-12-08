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

// Exercise rollback through the supported API using an isolated storage fixture. The double
// reproduces FluentSnippets 10.58 Snippet::updateSnippet(), which regenerates updated_at.
function vg_runtime_mutation_assert_session($target) {}
function is_wp_error($value) { return false; }
eval('namespace FluentSnippets\\App\\Helpers; class Helper {
 public static function updateSnippet($data) {
  $meta = $data["meta"]; $meta["updated_at"] = "2026-12-08 12:00:00";
  $drift = $GLOBALS["rollback_drift"];
  $code = "<?php\\n" . $data["code"] . ($drift === "code" ? "\\n" : "");
  if ($drift === "metadata") { $meta["created_at"] = "2000-01-01 00:00:00"; }
  if ($drift === "stable") { $meta["tags"] = "drift"; }
  $GLOBALS["rollback_record"]["meta"] = $meta;
  $GLOBALS["rollback_record"]["code"] = $code;
  $wrapper = "<?php\\n// <Internal Doc Start>\\n/* @name: fixture\\n* @updated_at: " . $meta["updated_at"] . " */\\n"
   . ($drift === "wrapper" ? "exit;\\n" : "") . "?>\\n<?php if (!defined(\\"ABSPATH\\")) { return; } // <Internal Doc End> ?>\\n";
  file_put_contents($GLOBALS["rollback_path"], $wrapper . $code);
  if ($drift === "sibling") { file_put_contents(dirname($GLOBALS["rollback_path"]) . "/sibling.php", "<?php"); }
  file_put_contents(dirname($GLOBALS["rollback_path"]) . "/index.php", "<?php // " . $meta["updated_at"]);
  return $data["file_name"];
 }
 public static function getIndexedConfig($unused) {
  $entry = $GLOBALS["rollback_meta"];
  if ($GLOBALS["rollback_drift"] === "index") { $entry["status"] = "draft"; }
  $draft = $GLOBALS["rollback_drift"] === "draft" ? ["copy.php"=>["file_name"=>"copy.php","title"=>$entry["title"]]] : [];
  return ["published"=>[\\VG_FCM84_FILE_NAME=>$entry],"draft"=>$draft];
 }
}');
eval('namespace FluentSnippets\\App\\Model; class Snippet { public function findByFileName($name) { return $GLOBALS["rollback_record"]; } }');
$dir = sys_get_temp_dir() . '/vgn84-test-' . bin2hex(random_bytes(8));
mkdir($dir);
$originalMeta = $meta + ['name' => $meta['title'], 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];
$originalWrapper = "<?php\n// <Internal Doc Start>\n/* @name: fixture\n* @updated_at: 2026-01-01 00:00:00 */\n?>\n<?php if (!defined(\"ABSPATH\")) { return; } // <Internal Doc End> ?>\n";
$runRollback = function (string $drift) use ($dir, $approved, $meta, $originalMeta, $originalWrapper, $before): array {
 foreach (glob($dir . '/*') ?: [] as $file) { unlink($file); }
 $GLOBALS['rollback_drift'] = $drift;
 $GLOBALS['rollback_path'] = $dir . '/' . VG_FCM84_FILE_NAME;
 $GLOBALS['rollback_meta'] = $meta;
 $GLOBALS['rollback_record'] = ['file'=>$GLOBALS['rollback_path'],'status'=>'published','code'=>$approved['source'],'meta'=>$originalMeta];
 file_put_contents($dir . '/index.php', '<?php // original');
 file_put_contents($GLOBALS['rollback_path'], $originalWrapper . $approved['source']);
 $previous = [
  'record' => ['status'=>'published','code'=>$before,'meta'=>$originalMeta],
  'stable_metadata' => $meta,
  'storage_sha256' => hash('sha256', $originalWrapper . $before),
  'index_sha256' => hash('sha256', '<?php // original'),
  'siblings' => [],
 ];
 return vg_fcm84_semantic_rollback($dir, $previous, $meta);
};
try {
 $evidence = $runRollback('none');
 if ($evidence['byte_identical'] !== false
  || $evidence['original_storage_sha256'] === $evidence['restored_storage_sha256']
  || $evidence['original_index_sha256'] === $evidence['restored_index_sha256']
  || $evidence['code_sha256'] !== VG_FCM84_PRE_CODE_SHA256
  || $GLOBALS['rollback_record']['code'] !== $before) {
  throw new RuntimeException('Semantic rollback evidence is wrong');
 }
 echo "PASS semantic rollback restores code with regenerated updated_at and records both storage hashes\n";
 $driftMessages = [
  'code' => 'did not restore the previous code',
  'metadata' => 'beyond provider-generated volatile fields',
  'stable' => 'did not restore the previous code',
  'wrapper' => 'metadata wrapper contains unexpected executable code',
  'index' => 'index does not contain the expected published snippet',
  'draft' => 'did not restore the previous code',
  'sibling' => 'did not restore the previous code',
 ];
 foreach ($driftMessages as $drift => $message) {
  try { $runRollback($drift); } catch (RuntimeException $e) {
   if (! str_contains($e->getMessage(), $message)) throw new LogicException("rollback $drift drift failed for the wrong reason: " . $e->getMessage());
   echo "PASS rollback $drift drift\n"; continue;
  }
  throw new LogicException("Accepted rollback $drift drift");
 }
} finally {
 foreach (glob($dir . '/*') ?: [] as $file) { unlink($file); }
 rmdir($dir);
}

$identity = ['target'=>VG_FCM84_TARGET,'wp_root'=>VG_FCM84_WP_ROOT,'abspath'=>VG_FCM84_WP_ROOT,'home_url'=>VG_FCM84_HOME_URL,
 'site_url'=>VG_FCM84_SITE_URL,'plugin_version'=>'10.58','storage_dir'=>VG_FCM84_WP_ROOT . '/wp-content/fluent-snippet-storage'];
vg_fcm84_assert_runtime_identity($identity);
echo "PASS runtime identity accepts installed FluentSnippets 10.58\n";
foreach (['10.56', '10.59'] as $version) {
 $bad = $identity; $bad['plugin_version'] = $version;
 $expectReject(fn()=>vg_fcm84_assert_runtime_identity($bad), "runtime identity rejects FluentSnippets $version");
}
