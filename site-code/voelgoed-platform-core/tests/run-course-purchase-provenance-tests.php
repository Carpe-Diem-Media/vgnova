<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CoursePurchaseProvenance.php';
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
echo "PASS course purchase provenance contract\n";
