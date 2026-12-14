<?php
declare(strict_types=1);
// Standalone local ballot tests: no database, mail or WordPress runtime.
const HOUR_IN_SECONDS = 3600;
class WP_Post { public function __construct(public int $ID, public string $post_type = 'page') {} }
$posts = [1 => new WP_Post(1), 2 => new WP_Post(2, 'post'), 3 => new WP_Post(3, 'post'), 4 => new WP_Post(4, 'product')];
$fields = ['programme_vote_open' => '20270501', 'programme_vote_close' => '20270531', 'programme_finalists' => [2, 3, 4]];
$day = '20270501'; $environment = 'local'; $hidden = []; $hooks = [];
function add_action($name, $fn, ...$rest) { global $hooks; $hooks[$name] = $fn; }
function add_shortcode($name, $fn) { global $hooks; $hooks[$name] = $fn; }
function get_post($id) { global $posts; return $posts[$id] ?? null; }
function wp_get_environment_type() { global $environment; return $environment; }
function vg_programme_role($page) { return $page->ID === 1 ? 'edition' : ''; }
function vg_programme_visible($id) { global $hidden; return !in_array($id, $hidden, true); }
function get_field($key, $id, $format = true) { global $fields; return $fields[$key] ?? null; }
function current_time($format) { global $day; return $day; }
function wp_salt($scheme) { return 'test-only-secret'; }
function get_option($key, $default) { return $default; }
class FakeDB {
    function suppress_errors($enable = true) { return false; }
    public string $options = 'options'; public array $votes = [];
    function insert($table, $data, $formats) { if (isset($this->votes[$data['option_name']])) return false; $this->votes[$data['option_name']] = $data['option_value']; return 1; }
    function esc_like($value) { return addcslashes($value, '_%\\'); }
    function prepare($sql, $prefix) { return $prefix; }
    function get_results($prefix) { $prefix = stripcslashes(substr($prefix, 0, -1)); $counts = []; foreach ($this->votes as $key => $value) if (str_starts_with($key, $prefix)) $counts[$value] = ($counts[$value] ?? 0) + 1; return array_map(fn($key, $count) => (object) ['option_value' => $key, 'votes' => $count], array_keys($counts), $counts); }
}
$wpdb = new FakeDB();
require dirname(__DIR__) . '/fluent-snippets/vg-readers-choice.php';
function check(bool $condition, string $label): void { if (!$condition) throw new RuntimeException($label); echo "PASS $label\n"; }
check(vg_readers_choice_open(1), 'Opening day inclusive');
$day = '20270531'; check(vg_readers_choice_open(1), 'Closing day inclusive');
$day = '20270601'; check(!vg_readers_choice_open(1), 'After closing day');
$day = '20270501'; $fields['programme_vote_open'] = '20270230'; check(!vg_readers_choice_open(1), 'Invalid date rejected');
$fields['programme_vote_open'] = ''; check(!vg_readers_choice_open(1), 'Missing date rejected');
$fields['programme_vote_open'] = '20270501'; $environment = 'production'; check(!vg_readers_choice_open(1), 'Production disabled'); $environment = 'local';
$hidden = [3]; check(vg_readers_choice_finalists(1) === [2], 'Only visible post finalists accepted'); $hidden = [];
$token = vg_readers_choice_token(1, 2, 'Reader@Example.com'); $vote = vg_readers_choice_verify($token);
check($vote !== null && !str_contains($token, 'Reader'), 'Signed token contains no email');
check(vg_readers_choice_verify($token . 'a') === null, 'Tampered token rejected');
$payload = '1:2:' . (time() - 1) . ':' . str_repeat('a', 64);
$expired = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . hash_hmac('sha256', $payload, wp_salt('auth'));
check(vg_readers_choice_verify($expired) === null, 'Expired token rejected');
check(vg_readers_choice_record($vote), 'Verified vote recorded');
$again = vg_readers_choice_verify(vg_readers_choice_token(1, 3, 'reader@example.com'));
check(!vg_readers_choice_record($again), 'Same email cannot vote twice in edition');
$second = vg_readers_choice_verify(vg_readers_choice_token(1, 2, 'second@example.com'));
check(vg_readers_choice_record($second) && vg_readers_choice_totals(1) === [2 => 2], 'Votes grouped by finalist');
$hidden = [3]; $other = vg_readers_choice_verify(vg_readers_choice_token(1, 3, 'third@example.com'));
check(!vg_readers_choice_record($other), 'Withdrawn finalist cannot receive vote');

$first = vg_readers_choice_token(1, 2, 'tabs@example.test');
$later = vg_readers_choice_token(1, 3, 'tabs@example.test');
check(vg_readers_choice_confirmation($later, hash('sha256', $first)) === null, 'Stale tab cannot confirm a replaced ballot');
check(vg_readers_choice_confirmation($later, hash('sha256', $later))['finalist'] === 3, 'Matching tab confirms the displayed finalist');
