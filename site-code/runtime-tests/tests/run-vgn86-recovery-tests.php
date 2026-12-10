<?php
declare(strict_types=1);
require_once __DIR__ . '/../../runtime-tools/vgn86-recovery.php';
function check_recovery(bool $condition, string $message): void { if (! $condition) throw new RuntimeException($message); }
function rejects_recovery(callable $call): void { try { $call(); } catch (Vgn86RecoveryException) { return; } throw new RuntimeException('Expected rejection'); }
$baseline = [['id'=>'abc123','name'=>'code','parent'=>0,'settings'=>['code'=>'original']]];
$current = [['id'=>'abc123','name'=>'text','parent'=>0,'settings'=>[]]];
$plan = ['baseline'=>$baseline,'current'=>$current,'current_modified'=>'2026-12-10 10:00:00','current_modified_gmt'=>'2026-12-10 08:00:00','current_editor_mode'=>'bricks'];
$baselineHash = hash('sha256', serialize($baseline));
Vgn86Recovery::validate($plan, $baselineHash);
$bad = $plan; $bad['baseline'][0]['settings']['code'] = 'changed'; rejects_recovery(fn()=>Vgn86Recovery::validate($bad, $baselineHash));
$bad = $plan; $bad['target'] = 999; rejects_recovery(fn()=>Vgn86Recovery::validate($bad, $baselineHash));
$state = ['tree'=>$current,'modified'=>$plan['current_modified'],'modified_gmt'=>$plan['current_modified_gmt'],'editor_mode'=>'bricks'];
Vgn86Recovery::assertCurrent($plan, $state);
foreach (['tree','modified','modified_gmt','editor_mode'] as $key) { $bad=$state; $bad[$key]=null; rejects_recovery(fn()=>Vgn86Recovery::assertCurrent($plan,$bad)); }
$restored = ['trees'=>[$baseline], 'modified'=>Vgn86Recovery::BASELINE_MODIFIED, 'modified_gmt'=>Vgn86Recovery::BASELINE_MODIFIED_GMT, 'template_types'=>['wc_product'], 'editor_modes'=>['bricks']];
Vgn86Recovery::assertRestored($baseline, $restored);
foreach (array_keys($restored) as $key) { $bad=$restored; $bad[$key]=null; rejects_recovery(fn()=>Vgn86Recovery::assertRestored($baseline, $bad)); }
$working = Vgn86Recovery::baselineProfile('cfbcb2a6234e94e8bdab4a65c264007a334b23d809298137a60855f144925d2f');
check_recovery($working['modified'] === '2026-12-10 15:05:40' && $working['modified_gmt'] === '2026-12-10 15:05:40', 'Working baseline dates mismatch');
$original = Vgn86Recovery::baselineProfile(Vgn86Recovery::BASELINE_SHA256);
check_recovery($original['modified'] === Vgn86Recovery::BASELINE_MODIFIED && $original['modified_gmt'] === Vgn86Recovery::BASELINE_MODIFIED_GMT, 'Original baseline dates mismatch');
rejects_recovery(fn()=>Vgn86Recovery::baselineProfile(str_repeat('0', 64)));
$restored['modified'] = $working['modified']; $restored['modified_gmt'] = $working['modified_gmt'];
Vgn86Recovery::assertRestored($baseline, $restored, $working);
$restored['modified'] = Vgn86Recovery::BASELINE_MODIFIED;
rejects_recovery(fn()=>Vgn86Recovery::assertRestored($baseline, $restored, $working));
echo "VGN-86 recovery guard tests passed\n";
