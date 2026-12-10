<?php
declare(strict_types=1);

final class Vgn86RecoveryException extends RuntimeException {}

/** Pure validation for the separately guarded, fixed-target VGN-86 restore. */
final class Vgn86Recovery
{
    public const BASELINE_SHA256 = '788c9e4b04a57091d5b6e2fafff6e38b374307b5fa8e0eb22f6c320910fb3088';
    public const BASELINE_MODIFIED = '2026-04-20 10:38:43';
    public const BASELINE_MODIFIED_GMT = '2026-04-20 10:38:43';

    public static function validate(array $plan, string $baselineHash = self::BASELINE_SHA256): void
    {
        $keys = array_keys($plan);
        sort($keys);
        if ($keys !== ['baseline', 'current', 'current_editor_mode', 'current_modified', 'current_modified_gmt']
            || ! is_array($plan['baseline']) || ! array_is_list($plan['baseline']) || $plan['baseline'] === []
            || ! is_array($plan['current']) || ! array_is_list($plan['current']) || $plan['current'] === []
            || ! hash_equals($baselineHash, hash('sha256', serialize($plan['baseline'])))
            || ! is_string($plan['current_editor_mode']) || $plan['current_editor_mode'] !== 'bricks') {
            throw new Vgn86RecoveryException('Invalid fixed-baseline recovery plan.');
        }
        foreach (['current_modified', 'current_modified_gmt'] as $key) {
            if (! is_string($plan[$key]) || preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $plan[$key]) !== 1) {
                throw new Vgn86RecoveryException('Invalid reviewed current timestamp.');
            }
        }
    }

    public static function assertCurrent(array $plan, array $state): void
    {
        if (($state['tree'] ?? null) !== $plan['current']
            || ($state['modified'] ?? null) !== $plan['current_modified']
            || ($state['modified_gmt'] ?? null) !== $plan['current_modified_gmt']
            || ($state['editor_mode'] ?? null) !== $plan['current_editor_mode']) {
            throw new Vgn86RecoveryException('Reviewed current state changed.');
        }
    }
    public static function assertRestored(array $baseline, array $state): void
    {
        if (($state['trees'] ?? null) !== [$baseline]
            || ($state['modified'] ?? null) !== self::BASELINE_MODIFIED
            || ($state['modified_gmt'] ?? null) !== self::BASELINE_MODIFIED_GMT
            || ($state['template_types'] ?? null) !== ['wc_product']
            || ($state['editor_modes'] ?? null) !== ['bricks']) {
            throw new Vgn86RecoveryException('Committed recovery readback failed; stop and inspect read-only.');
        }
    }

}
