<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CoursePurchaseProvenance.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseCheckout.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
use Voelgoed\PlatformCore\Commerce\CoursePurchaseProvenance as Provenance;
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function rejects(callable $fn, string $message): void { try { $fn(); } catch (InvalidArgumentException|DomainException $e) { return; } throw new RuntimeException($message); }
$offering = ['product_id' => 12, 'variation_id' => 34, 'course_id' => 56, 'terms_revision' => 'rev-1', 'duration_seconds' => 2592000];
$captured = Provenance::capture($offering, 12, 34, 78, '2026-12-04T12:00:00Z');
check($captured['duration_basis'] === 'verified_payment_activation', 'duration starts at verified-payment activation');
check(Provenance::validateFrozen($captured) === $captured, 'historical snapshot validates independently of current offering');
check(Provenance::replay(array_reverse($captured, true), 12, 34, 78) === array_reverse($captured, true), 'replay preserves original fields independent of current offering and key order');
rejects(fn () => Provenance::replay($captured, 12, 34, 79), 'beneficiary conflict must fail');
rejects(fn () => Provenance::replay($captured, 12, 35, 78), 'variation conflict must fail');
rejects(fn () => Provenance::validateFrozen(array_replace($captured, ['duration_basis' => 'activation'])), 'ambiguous activation trigger must fail');
rejects(fn () => Provenance::validateFrozen(array_replace($captured, ['captured_at' => '2026-02-30T12:00:00Z'])), 'invalid frozen instant must fail');
rejects(fn () => Provenance::validateFrozen(['course_id' => 56]), 'partial historical metadata must fail');
rejects(fn () => Provenance::capture($offering, 12, 35, 78, '2026-12-04T12:00:00Z'), 'variation mismatch must fail');
rejects(fn () => Provenance::capture($offering, 12, 34, 0, '2026-12-04T12:00:00Z'), 'guest must fail');
rejects(fn () => Provenance::capture(array_replace($offering, ['duration_seconds' => 0]), 12, 34, 78, '2026-12-04T12:00:00Z'), 'invalid duration must fail');
rejects(fn () => Provenance::capture([], 12, 34, 78, '2026-12-04T12:00:00Z'), 'missing configuration must fail');
rejects(fn () => Provenance::capture($offering, 12, 34, 78, '2026-02-30T12:00:00Z'), 'invalid capture instant must fail');

class TestProduct {
    public function __construct(private int $id, private string $type, private int $parent, private array $meta) {}
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return $this->type; }
    public function get_parent_id(string $context = 'view'): int { return $context === 'edit' ? $this->parent : 999; }
    public function stored(string $key): array
    {
        return array_map(static fn (mixed $value): string => is_array($value) ? serialize($value) : (string) $value, $this->meta[$key] ?? []);
    }
    public function get_meta(string $key, bool $single = true, string $context = 'view'): mixed
    {
        $values = $this->meta[$key] ?? [];
        if ($context !== 'edit') {
            return 'presentation-filtered';
        }
        return $single ? ($values[0] ?? '') : array_map(static fn (mixed $value): object => (object) ['value' => $value], $values);
    }
}
function wc_get_price_decimals() { return 2; }
function wc_format_decimal($value, $precision) { return number_format((float) $value, $precision, '.', ''); }
$products = [];
function wc_get_product(int $id): mixed { global $products; return $products[$id] ?? false; }
function get_post_type(int $id): string|false { return $id === 56 ? 'mto-course' : false; }
function get_post_meta(int $id, string $key, bool $single): mixed
{
    throw new RuntimeException('Filtered reciprocal metadata must not be read.');
}
$wpdb = new class {
    public string $postmeta = 'wp_postmeta';
    public string $last_error = '';
    private int $id;
    private string $key;

    public function prepare(string $query, int $id, string $key): string
    {
        check($id > 0 && str_contains($query, 'WHERE post_id = %d AND meta_key = %s LIMIT 2'), 'stored lookup must be scoped and bounded');
        $this->id = $id;
        $this->key = $key;
        return $query;
    }

    public function get_col(string $query): array
    {
        if ($this->id === 56 && $this->key === '_wc_product_id') {
            return $GLOBALS['reciprocal'];
        }
        return $GLOBALS['stored_override'][$this->id][$this->key] ?? $GLOBALS['products'][$this->id]->stored($this->key);
    }
};
function maybe_unserialize(string $value): mixed
{
    return str_starts_with($value, 'a:') ? unserialize($value, ['allowed_classes' => false]) : $value;
}
function get_post_stati(): array { return ['publish', 'private', 'draft', 'trash']; }
$reciprocal = ['12'];
function get_posts(array $args): array
{
    check($args['post_type'] === 'mto-course' && $args['post_status'] === get_post_stati()
        && $args['posts_per_page'] === 2 && $args['suppress_filters'] === true, 'reverse mapping query must be bounded and cover all course statuses');
    return $GLOBALS['course_matches'];
}
$course_matches = [56];
$terms = ['_vgpc_course_terms_v1' => [['revision' => 'rev-1', 'duration_seconds' => 2592000]]];
$products[12] = new TestProduct(12, 'mto_course', 0, ['_masteriyo_course_id' => ['56']] + $terms);
$products[34] = new TestProduct(34, 'variation', 12, $terms);
check(Provenance::readOffering(12, 0) === array_replace($offering, ['variation_id' => 0]), 'simple offering uses native reciprocal mapping');
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']]);
check(Provenance::readOffering(12, 34) === $offering, 'variation terms use parent native mapping');
$course_matches = [56, 57];
rejects(fn () => Provenance::readOffering(12, 34), 'ambiguous reverse mapping must fail');
$course_matches = [56];
$products[34] = new TestProduct(34, 'variation', 99, $terms);
rejects(fn () => Provenance::readOffering(12, 34), 'wrong variation parent must fail');
$products[34] = new TestProduct(34, 'variation', 12, ['_masteriyo_course_id' => ['57']] + $terms);
rejects(fn () => Provenance::readOffering(12, 34), 'variation mapping override must fail');
$products[34] = new TestProduct(34, 'variation', 12, []);
rejects(fn () => Provenance::readOffering(12, 34), 'missing versioned variation terms must fail');
$submitted = Provenance::capture($offering, 12, 34, 78, '2026-12-05T12:00:00Z');
check(Provenance::replaySubmitted($captured, $submitted) === $captured, 'submitted replay preserves original capture instant');
foreach (['course_id' => 57, 'terms_revision' => 'rev-2', 'duration_seconds' => 1] as $key => $value) {
    rejects(fn () => Provenance::replaySubmitted($captured, array_replace($submitted, [$key => $value])), 'submitted changed terms must fail');
}
$products[12] = new TestProduct(12, 'mto_course', 0, ['_masteriyo_course_id' => ['56']]);
$products[34] = new TestProduct(34, 'variation', 12, $terms);
rejects(fn () => Provenance::readOffering(12, 34), 'non-variable parent with variation must fail');
$products[12] = new TestProduct(12, 'mto_course', 0, ['_masteriyo_course_id' => ['999999999999999999999999999999']] + $terms);
rejects(fn () => Provenance::readOffering(12, 0), 'overflowed course ID must fail');
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']]);
$products[34] = new TestProduct(34, 'variation', 12, $terms);
foreach ([['56', '56'], ['56', '57'], []] as $rows) {
    $products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => $rows]);
    rejects(fn () => Provenance::readOffering(12, 34), 'mapping requires one authoritative row');
}
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']]);
foreach ([['12', '12'], ['12', '99'], [], ['012']] as $rows) {
    $reciprocal = $rows;
    rejects(fn () => Provenance::readOffering(12, 34), 'reciprocal cardinality and canonical identity required');
}
$reciprocal = ['12'];
foreach ([$terms['_vgpc_course_terms_v1'][0], ['revision' => 'rev-2', 'duration_seconds' => 2592000]] as $extra) {
    $products[34] = new TestProduct(34, 'variation', 12, ['_vgpc_course_terms_v1' => [...$terms['_vgpc_course_terms_v1'], $extra]]);
    rejects(fn () => Provenance::readOffering(12, 34), 'terms require one authoritative row');
}
$products[34] = new TestProduct(34, 'variation', 12, ['_masteriyo_course_id' => ['']] + $terms);
rejects(fn () => Provenance::readOffering(12, 34), 'an empty variation override is still an override row');
$products[34] = new TestProduct(34, 'variation', 12, $terms);
$stored_override[12]['_masteriyo_course_id'] = ['57'];
rejects(fn () => Provenance::readOffering(12, 34), 'a Woo edit value differing from stored data must fail');
$stored_override[12]['_masteriyo_course_id'] = ['56', '56'];
rejects(fn () => Provenance::readOffering(12, 34), 'a filtered-out duplicate stored row must fail');
$stored_override = [];
$wpdb->last_error = 'read failed';
rejects(fn () => Provenance::readOffering(12, 34), 'stored metadata read failure must fail closed');
$wpdb->last_error = '';
$products[12] = new TestProduct(12, 'simple', 0, ['_masteriyo_course_id' => ['56']] + $terms);
$products[81] = new TestProduct(81, 'variable-subscription', 0, []);
$products[82] = new TestProduct(82, 'subscription_variation', 81, []);
check(Provenance::readOptionalOffering(81, 82) === null, 'ordinary subscription variation stays with Woo');
$products[82] = new TestProduct(82, 'subscription_variation', 81, $terms);
rejects(fn () => Provenance::readOptionalOffering(81, 82), 'subscription variation cannot opt into a one-time course');
check(Provenance::readOptionalOffering(12, 0) === array_replace($offering, ['variation_id' => 0]), 'optional simple offering');
$products[12] = new TestProduct(12, 'simple', 0, ['_masteriyo_course_id' => ['56']]);
check(Provenance::readOptionalOffering(12, 0) === null, 'legacy mapping does not opt in');
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']]);
$products[34] = new TestProduct(34, 'variation', 12, $terms);
$products[35] = new TestProduct(35, 'variation', 12, []);
check(Provenance::readOptionalOffering(12, 34) === $offering, 'optional variation offering');
check(Provenance::readOptionalOffering(12, 35) === null, 'sibling marker does not opt in');
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']] + $terms);
rejects(fn () => Provenance::readOptionalOffering(12, 35), 'parent-only terms cannot opt in variation');
$products[12] = new TestProduct(12, 'variable', 0, ['_masteriyo_course_id' => ['56']]);
$products[34] = new TestProduct(34, 'variation', 12, ['_vgpc_course_terms_v1' => ['']]);
rejects(fn () => Provenance::readOptionalOffering(12, 34), 'malformed marker fails');
$products[34] = new TestProduct(34, 'variation', 12, $terms);
$stored_override[34]['_vgpc_course_terms_v1'] = [];
rejects(fn () => Provenance::readOptionalOffering(12, 34), 'filtered marker fails');
$stored_override[34]['_vgpc_course_terms_v1'] = [$products[34]->stored('_vgpc_course_terms_v1')[0], $products[34]->stored('_vgpc_course_terms_v1')[0]];
rejects(fn () => Provenance::readOptionalOffering(12, 34), 'duplicate marker fails');
$stored_override = [];
$reciprocal = [];
rejects(fn () => Provenance::readOptionalOffering(12, 34), 'opted-in missing reciprocal mapping fails');
$reciprocal = ['12'];
$wpdb->last_error = 'read failed';
rejects(fn () => Provenance::readOptionalOffering(12, 34), 'optional lookup fails closed on storage error');
$wpdb->last_error = '';
class WC_Order {
    public array $meta = [];
    public function __construct(public array $items, public int $customer = 78) {}
    public function get_id(): int { return 123; }
    public function get_items(): array { return $this->items; }
    public function get_customer_id(string $context): int { return $this->customer; }
    public function get_payment_method(string $context): string { return 'paystack'; }
    public function get_currency(string $context): string { return 'ZAR'; }
    public function get_total(string $context): string { return '30.00'; }
    public function get_meta(string $key, bool $single, string $context): array { return isset($this->meta[$key]) ? [(object) ['value' => $this->meta[$key]]] : []; }
}
class CheckoutLine {
    public function __construct(private int $id, private int $product, private int $variation, public string $total) {}
    public function get_id(): int { return $this->id; }
    public function get_product_id(string $context = 'view'): int { return $this->product; }
    public function get_variation_id(string $context = 'view'): int { return $this->variation; }
    public function get_quantity(string $context = 'view'): int { return 1; }
    public function get_total(string $context): string { return $this->total; }
    public function get_total_tax(string $context): string { return '0'; }
}
$products[35] = new TestProduct(35, 'variation', 12, []);
$paid = new CheckoutLine(100, 12, 34, '10.00');
$ordinary = new CheckoutLine(101, 12, 35, '20.00');
$order = new WC_Order([$paid, $ordinary]);
$map = \Voelgoed\PlatformCore\Commerce\CourseCheckout::captureLines($order, 78, '2026-12-04T12:00:00Z');
check(array_keys($map) === [100] && $map[100]['beneficiary_user_id'] === 78, 'mixed basket captures only the opted-in line');
$stored_override[91]['_vgpc_course_terms_v1'] = [];
check(Provenance::readOptionalOffering(91, 0) === null, 'ordinary deleted product');
$stored_override[91]['_vgpc_course_terms_v1'] = ['broken'];
rejects(fn () => Provenance::readOptionalOffering(91, 0), 'missing configured product');
$paid->total = '86.9565';
$taxContext = \Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-04T12:00:00Z');
check($taxContext['snapshot']['lines'][100][3] === '86.9565', 'tax-inclusive net retained exactly');
$paid->total = '0.004';
rejects(fn () => \Voelgoed\PlatformCore\Commerce\CourseCheckout::captureLines($order, 78, '2026-12-04T12:00:00Z'), 'below currency precision');
$paid->total = '0.00';
rejects(fn () => \Voelgoed\PlatformCore\Commerce\CourseCheckout::captureLines($order, 78, '2026-12-04T12:00:00Z'), 'zero-total opted-in course must fail');
$paid->total = '10.00';
rejects(fn () => \Voelgoed\PlatformCore\Commerce\CourseCheckout::captureLines($order, 79, '2026-12-04T12:00:00Z'), 'customer identity mismatch must fail');
$context = \Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-04T12:00:00Z');
$order->meta['_vgpc_paystack_v1'] = ['snapshot' => $context['snapshot'], 'attempts' => ['123_1' => ['state' => 'declined']], 'course_lines' => $context['course_lines']];
$retry = \Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-05T12:00:00Z');
check($retry['course_lines'] === $context['course_lines'], 'retry preserves original capture instant');
$products[34] = new TestProduct(34, 'variation', 12, ['_vgpc_course_terms_v1' => [['revision' => 'rev-2', 'duration_seconds' => 2592000]]]);
rejects(fn () => \Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-05T12:00:00Z'), 'changed terms fail retry');
$products[34] = new TestProduct(34, 'variation', 12, $terms);
$products[35] = new TestProduct(35, 'variation', 12, $terms);
rejects(fn () => \Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-05T12:00:00Z'), 'changed eligible line set fails retry');
$products[35] = new TestProduct(35, 'variation', 12, []);
unset($order->meta['_vgpc_paystack_v1']['course_lines']);
check(\Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-05T12:00:00Z') === null, 'historical records retain legacy shape');

// The worker suite exercises installation of the native writer guard separately.
class ReadyCourseWriter { public static function requireReady(): void {} }
class_alias(ReadyCourseWriter::class, Voelgoed\PlatformCore\Commerce\CourseFulfilment::class);
require __DIR__ . '/course-lesson-fixture.php';
define('VGPC_PAID_COURSE_FULFILMENT', true);
function masteriyo_get_course_contents(int $id): array {
    check($id === 56, 'inspect the mapped course');
    return $GLOBALS['curriculum'];
}
setup();
$rows = []; // A first-time buyer has no enrolment yet.
$fixture_user = 78;
$_COOKIE['auth'] = 'fixture';
$course->v['id'] = $lesson->v['course_id'] = $section->v['course_id'] = $section->v['parent_id'] = 56;
$order = new WC_Order([$paid, $ordinary]);
$prepare = fn () => Voelgoed\PlatformCore\Commerce\CourseCheckout::prepare($order, 78, 'merchant', 'test', '2026-12-04T12:00:00Z');
$curriculum = [];
rejects($prepare, 'empty curriculum must fail before payment');
$curriculum = [$section, new Model(['post_type'=>'mto-lesson', 'id'=>30])];
$lesson->v['enable_preview'] = true;
rejects($prepare, 'a preview alone cannot fulfil a paid course');
$lesson->v['enable_preview'] = false;
check($prepare()['course_lines'] === $context['course_lines'] && $fixture_user === 78, 'protected lesson preserves purchaser and terms');
$order->meta['_vgpc_paystack_v1'] = ['snapshot' => $context['snapshot'], 'attempts' => ['123_1' => ['state' => 'declined']], 'course_lines' => $context['course_lines']];
$lesson->v['description'] = '<p>&nbsp;</p>';
rejects($prepare, 'retry must recheck teaching content even when the frozen terms match');
echo "PASS course purchase provenance contract\n";
