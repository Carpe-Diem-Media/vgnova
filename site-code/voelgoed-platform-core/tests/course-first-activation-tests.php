<?php
declare(strict_types=1);

use Voelgoed\PlatformCore\Commerce\CourseFirstActivation;
use Voelgoed\PlatformCore\Commerce\PaystackAttempt;

require __DIR__ . '/course-lesson-fixture.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseFirstActivation.php';

function get_userdata(int $id) { return $id === 78 ? (object) ['user_email'=>'fixture@example.invalid'] : false; }

final class GrantDatabase
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public bool $unique = true;
    public bool $available = true;
    public bool $held = false;
    public array $rows = [];
    public int $writes = 0;
    public bool $race = false;
    public bool $interrupt = false;
    public int $promotions = 0;
    public bool $refundHeld = false;
    public ?int $refund = null;

    public function prepare($sql, ...$args) {
        if (str_contains($sql, 'user_items')) {
            check(array_slice($args, -2) === [78, 56], 'exact learner and course');
        }
        return str_starts_with((string) ($args[0] ?? ''), 'vgpc_refund_') ? $sql . ' refund-lock' : $sql;
    }

    public function get_var($sql) {
        if (str_contains($sql, 'wc_orders')) return $this->refund;
        if (str_contains($sql, 'refund-lock')) {
            if (str_contains($sql, 'IS_USED_LOCK')) return (int) $this->refundHeld;
            $this->refundHeld = str_contains($sql, 'GET_LOCK');
            return 1;
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            $this->held = false;
            return '1';
        }
        if (str_contains($sql, 'IS_USED_LOCK')) return (string) (int) $this->held;
        if (str_contains($sql, 'GET_LOCK')) return (string) (int) ($this->held = $this->available);
        throw new RuntimeException('Unexpected lock operation');
    }

    public function get_results($sql) {
        if (str_contains($sql, 'SHOW INDEX')) {
            return array_map(fn($field) => (object) [
                'Key_name' => 'idx_user_item_unique', 'Non_unique' => (int) !$this->unique, 'Column_name' => $field,
            ], ['user_id', 'item_id', 'item_type']);
        }
        if (str_contains($sql, 'LOCATE(')) {
            return array_values(array_filter($this->rows, fn($row) => isset($row->meta_key)));
        }
        return $this->rows;
    }
}

final class GrantModel
{
    public int $id = 0;
    private array $values = [];
    private string $marker = '';

    public function get_id(): int { return $this->id; }
    public function get_status($context) { return $this->values['set_status']; }
    public function __call($method, $args) { $this->values[$method] = $args[0]; }
    public function add_meta_data($key, $value, $unique): void {
        check($key === '_vgpc_activation_123_51' && $unique, 'exact activation marker');
        $this->marker = $value;
    }
    public function save(): int {
        global $wpdb;
        if ($this->id) {
            check($wpdb->held && $this->values['set_object_read'] && $this->values['set_status'] === 'active'
                && $wpdb->rows[0]->marker === $this->marker, 'promote only our inactive row');
            $wpdb->promotions++;
            $wpdb->rows[0]->status = 'active';
            return $this->id;
        }
        check($wpdb->held && !$this->id && $this->values['set_user_id'] === 78
            && $this->values['set_course_id'] === 56 && $this->values['set_type'] === 'user_course'
            && $this->values['set_status'] === 'inactive', 'new native grant under lock');
        $wpdb->writes++;
        $this->id = 907;
        $wpdb->rows[] = (object) [
            'id' => 907, 'status' => $wpdb->race ? 'active' : 'inactive', 'date_start' => gmdate('Y-m-d H:i:s', $this->values['set_date_start']),
            'marker' => $wpdb->race ? null : $this->marker,
            'meta_key' => '_vgpc_activation_123_51', 'meta_value' => $this->marker,
        ];
        if ($wpdb->interrupt) {
            $wpdb->rows[0]->marker = null;
            unset($wpdb->rows[0]->meta_key, $wpdb->rows[0]->meta_value);
            throw new RuntimeException('Interrupted before native marker write');
        }
        return $this->id;
    }
}
class_alias(GrantModel::class, 'Masteriyo\Models\UserCourse');

function firstPurchase(): void {
    global $wpdb, $order, $frozen, $course, $lesson, $section, $rows, $response;
    setup();
    $wpdb = new GrantDatabase();
    $order = paidReceiptOrder($frozen);
    $course->v['id'] = $lesson->v['course_id'] = $section->v['parent_id'] = $section->v['course_id'] = 56;
    $rows[0]->v['course_id'] = 56;
    $rows[0]->v['user_id'] = 78;
    $rows[0]->v['id'] = 907;
    $response = new WP_REST_Response(array_replace($response->get_data(), ['course_id'=>56]));
}

$activate = fn() => CourseFirstActivation::activate(123, 51, 78, '123_222', 30);
foreach ([
    'order unavailable' => fn() => OrderLock::$available = false,
    'wrong purchaser' => fn() => $GLOBALS['order']->customer = 79,
    'refund' => fn() => $GLOBALS['order']->refunds = [new stdClass()],
    'preview' => fn() => $GLOBALS['lesson']->v['enable_preview'] = true,
    'wrong course' => fn() => $GLOBALS['lesson']->v['course_id'] = 999,
    'unsupported text' => fn() => $GLOBALS['lesson']->v['description'] = '[restricted]',
    'pair busy' => fn() => $GLOBALS['wpdb']->available = false,
    'missing unique key' => fn() => $GLOBALS['wpdb']->unique = false,
    'inactive row' => fn() => $GLOBALS['wpdb']->rows = [(object)['status'=>'inactive']],
    'independent row' => fn() => $GLOBALS['wpdb']->rows = [(object)['status'=>'active']],
] as $case => $change) {
    firstPurchase();
    $change();
    $before = $order->meta;
    check(!$activate() && !$wpdb->writes && !$wpdb->held && $before === $order->meta, $case);
    OrderLock::$available = true;
}
firstPurchase();
check(!CourseFirstActivation::activate(123, 52, 78, '123_222', 30)
    && !CourseFirstActivation::activate(123, 51, 78, '123_111', 30) && !$wpdb->writes, 'line and reference');
PaystackAttempt::beginCourseActivation(123, 51, "123_222");
check(!$activate() && !$wpdb->writes, "orphan intent cannot backdate a new grant");
firstPurchase();
$wpdb->race = true;
check(!$activate() && $wpdb->writes === 1 && !PaystackAttempt::read($order)['course_activations'][51]['verified'],
    'foreign duplicate ID cannot confirm');
check(!$activate() && $wpdb->writes === 1 && !$wpdb->promotions, 'foreign row never adopted or overwritten');
firstPurchase();
$GLOBALS['permission'] = false;
check(!$activate() && $wpdb->writes === 1 && !$wpdb->held, 'failed access requires review');
$GLOBALS['permission'] = true;
check($activate() && $wpdb->writes === 1, 'correlated pending activation recovered without reinsertion');
firstPurchase();
$before = PaystackAttempt::read($order);
check($activate() && !$wpdb->held && $wpdb->writes === 1, 'first purchase');
$after = PaystackAttempt::read($order);
check($after['course_activations'][51]['verified'] && $after['course_activations'][51]['enrolment'] === 907, 'native proof');
unset($after['course_activations']);
check($after === $before && !$activate() && $wpdb->writes === 1, 'no receipt, payment mutation or repeated grant');
echo "First course activation checks passed.\n";
