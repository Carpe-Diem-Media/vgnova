<?php
/** Read-only LocalWP check. Supply synthetic levels to the installed Member Perks resolver. */

use Voelgoed\MemberPerks\Membership\EligibilityChecker;
use Voelgoed\MemberPerks\Membership\MembershipProfileResolver;
use Voelgoed\MemberPerks\Membership\ProgrammeMappingRepository;

defined('WP_CLI') && WP_CLI || exit(1);

if (home_url() !== 'http://localhost:10039' || !class_exists(ProgrammeMappingRepository::class)) {
    WP_CLI::error('Expected LocalWP with Member Perks active.');
}

// Business order from lowest to highest, independent of the configured ranks.
$programmes = [
    'vriendinneklub' => ['brons', 'silwer', 'goud'],
    'voelgoednetwerk' => ['brons', 'silwer', 'goud', 'platinum'],
];
$mapping = new ProgrammeMappingRepository();
$cases = [[]];
$rules = [];
foreach ($programmes as $programme => $tiers) {
    $previous = $cases;
    foreach ($tiers as $index => $tier) {
        $level = $mapping->get_level($programme, $tier);
        if (!$level || !$level->enabled() || count($level->pmpro_level_ids()) !== 1) {
            WP_CLI::error("Expected one enabled PMPro mapping for {$programme}/{$tier}.");
        }
        foreach ($previous as $case) {
            $cases[] = $case + [$programme => ['index' => $index, 'id' => $level->pmpro_level_ids()[0]]];
        }
        $rules[] = [
            'programme_key' => $programme,
            'level_selection_mode' => 'minimum',
            'minimum_level_key' => $tier,
        ];
    }
}

$failed = 0;
foreach ($cases as $case) {
    $resolver = new MembershipProfileResolver($mapping, static fn() => array_column($case, 'id'), true);
    $checker = new EligibilityChecker($resolver, $mapping);
    foreach ($rules as $rule) {
        $programme = $rule['programme_key'];
        $minimum = array_search($rule['minimum_level_key'], $programmes[$programme], true);
        $actual = $checker->is_user_eligible_for_audience_rules(1, [$rule]);
        $index = $case[$programme]['index'] ?? -1;
        if ($actual !== ($index >= $minimum)) {
            ++$failed;
            if (count($case) <= 1) {
                $tier = $programmes[$programme][$index] ?? 'none';
                WP_CLI::warning("{$programme}/{$tier} failed minimum {$rule['minimum_level_key']}.");
            }
        }
    }
}
WP_CLI::log('Checked ' . count($cases) . ' synthetic profiles against ' . count($rules) . ' minimum-tier rules.');
if ($failed) {
    WP_CLI::error("{$failed} eligibility mismatches.");
}
