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
