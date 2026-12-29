<?php
function home_url() { return 'http://localhost:10039'; }
function wp_date($format, $timestamp, $zone) {
    return (new DateTimeImmutable('2027-01-01 22:30:00 UTC'))->setTimezone($zone)->format($format);
}
function add_filter($hook, $callback, $priority, $args) {
    if ($hook !== 'bricks/posts/query_vars' || $args !== 3) throw new RuntimeException('Wrong calendar hook');
    $GLOBALS['hooks'][$priority] = $callback;
}
require dirname(__DIR__) . '/vg-local-calendar.php';
$filter = $hooks[10];
$patch = json_decode(file_get_contents(__DIR__ . '/../../discovery/calendar.json'), true, flags: JSON_THROW_ON_ERROR);
$query = $patch['settings']['evloop']['query'];
$query['meta_query'][1] = ['key'=>'event_date_time', 'type'=>'DATE', 'compare'=>'<=', 'value'=>'2027-01-31'];
$expected = $query;
$expected['meta_query'][0]['value'] = '2027-01-02 00:30';
$expected['meta_query'][0]['compare'] = '>';
$expected['meta_query']['vg_upcoming'] = $expected['meta_query'][0];
unset($expected['meta_query'][0]);
if ($filter($query, [], 'evloop') !== $expected) throw new RuntimeException('Local midnight or range changed');
if ($filter($query, [], 'vgev05') !== $query) throw new RuntimeException('Topic hub changed');
$location = ['key' => 'event_location', 'value' => 'Pretoria, Suid-Afrika'];
$combined = array_replace_recursive($expected['meta_query'], [$location]);
if ($combined[0] !== $location || !isset($combined['vg_upcoming'])) throw new RuntimeException('Location overwritten');
unset($expected['meta_query']['vg_upcoming']['id']);
$snapshot = $query;
$snapshot['meta_query'] = [$expected['meta_query'], [$location]];
$snapshot['meta_query'][0]['vg_upcoming']['value'] = '2027-01-01 22:00';
define('REST_REQUEST', true);
$restored = $hooks[1000]($snapshot, [], 'evloop');
if ($restored['meta_query'] !== [$expected['meta_query'], [$location]]) throw new RuntimeException('Stale snapshot cutoff');
$query['post_type'] = ['post'];
if ($filter($query, [], 'evloop') !== $query) throw new RuntimeException('Other post type changed');
echo "PASS local calendar clock and query isolation\n";
