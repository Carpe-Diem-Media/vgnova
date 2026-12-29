<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
require_once dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/CourseRefundAttribution.php';
use Voelgoed\PlatformCore\Commerce\CourseRefundAttribution as Attribution;
use Voelgoed\PlatformCore\Commerce\CoursePurchaseProvenance as Provenance;

class Item {
    public function __construct(public string $type, public int $product, public int $variation, public int $quantity, public string $total, public string $tax, public array $refs = []) {}
    public function get_type() { return $this->type; }
    public function get_product_id($context = 'view') { return $this->product; }
    public function get_variation_id($context = 'view') { return $this->variation; }
    public function get_quantity($context = 'view') { return $this->quantity; }
    public function get_total($context = 'view') { return $this->total; }
    public function get_total_tax($context = 'view') { return $this->tax; }
    public function get_meta($key, $single = true, $context = 'view') { return array_map(fn ($v) => (object) ['value' => $v], $this->refs); }
}
class WC_Order {
    public array $refunds = [];
    public array $items = [];
    public function get_id() { return 10; }
    public function get_transaction_id($context = 'view') { return 'payment-ref'; }
    public function get_date_paid($context = 'view') { return 'paid'; }
    public function get_customer_id($context = 'view') { return 78; }
    public function get_currency($context = 'view') { return 'ZAR'; }
    public function get_refunds() { return $this->refunds; }
    public function get_items($types = 'line_item') { return array_filter($this->items, fn ($i) => in_array($i->type, (array) $types, true)); }
}
class WC_Order_Refund {
    public array $items = [];
    public int $id = 20;
    public int $parent = 10;
    public string $amount = '115.00';
    public function get_id() { return $this->id; }
    public function get_parent_id($context = 'view') { return $this->parent; }
    public function get_currency($context = 'view') { return 'ZAR'; }
    public function get_amount($context = 'view') { return $this->amount; }
    public function get_items($types = 'line_item') { return array_filter($this->items, fn ($i) => in_array($i->type, (array) $types, true)); }
}
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function fixture(): array {
    $order = new WC_Order();
    $order->items = [11 => new Item('line_item', 12, 34, 1, '100.00', '15.00'), 12 => new Item('line_item', 13, 0, 1, '30.00', '4.50'), 13 => new Item('shipping', 0, 0, 0, '10.00', '1.50')];
    $refund = new WC_Order_Refund();
    $refund->items = [21 => new Item('line_item', 12, 34, -1, '-100.00', '-15.00', [3=>11])];
    $order->refunds = [$refund];
    $frozen = Provenance::capture(['product_id'=>12, 'variation_id'=>34, 'course_id'=>56, 'terms_revision'=>'rev-1', 'duration_seconds'=>86400], 12, 34, 78, '2026-12-04T12:00:00Z');
    $record = ['snapshot'=>['order'=>10, 'customer'=>78, 'merchant'=>'merchant', 'domain'=>'live', 'currency'=>'ZAR', 'amount'=>16100, 'lines'=>[11=>[12,34,1,'100.00','15.00'],12=>[13,0,1,'30.00','4.50']]], 'course_lines'=>[11=>$frozen], 'attempts'=>['payment-ref'=>['state'=>'paid','transaction'=>101]]];
    $verified = ['woo_refund_id'=>20, 'provider_refund_id'=>'provider-20', 'status'=>'processed', 'transaction'=>101, 'reference'=>'payment-ref', 'merchant'=>'merchant', 'domain'=>'live', 'amount'=>11500, 'currency'=>'ZAR'];
    return [$order,$refund,$record,$verified];
}
[$o,$r,$record,$v] = fixture();
$expected = ['status'=>'attributed', 'lines'=>[11=>'refund:20:line:11']];
check(Attribution::decide($o,$r,$record,$v) === $expected, 'full course line in mixed order');
check(Attribution::decide($o,$r,$record,$v) === $expected, 'replay is deterministic');
$r->items[] = new Item('shipping', 0, 0, 0, '-10.00', '-1.50', [13]);
$r->amount = '126.50'; $v['amount'] = 12650;
check(Attribution::decide($o,$r,$record,$v) === $expected, 'shipping and tax are accounted for');
foreach ([['-40.00', '0.00', '155.00', 15500], ['-25.00', '-5.00', '145.00', 14500]] as [$net, $tax, $amount, $minor]) {
    [$o,$r,$record,$v] = fixture();
    $r->items[] = new Item('line_item',13,0,-1,$net,$tax,[12]);
    $r->amount = $amount;
    $v['amount'] = $minor;
    check(Attribution::decide($o,$r,$record,$v) === ['status'=>'review','lines'=>[]], 'invalid physical allocation');
}
[$o,$r,$record,$v] = fixture();
$prior = new WC_Order_Refund();
$prior->id = 19;
$prior->items = [new Item('line_item',13,0,0,'-12.00','0.00',[12])];
$o->refunds[] = $prior;
$r->items[] = new Item('line_item',13,0,-1,'-18.00','0.00',[12]);
$r->amount = '133.00';
$v['amount'] = 13300;
check(Attribution::decide($o,$r,$record,$v) === $expected, 'exact remaining physical balance');
$prior->items[0]->total = '-12.01';
check(Attribution::decide($o,$r,$record,$v) === ['status'=>'review','lines'=>[]], 'prior partial exceeds balance');
foreach (['status'=>'pending', 'transaction'=>102, 'reference'=>'other', 'merchant'=>'other', 'domain'=>'test', 'amount'=>1, 'currency'=>'USD', 'woo_refund_id'=>21, 'provider_refund_id'=>''] as $key=>$value) {
    [$o,$r,$record,$v] = fixture(); $v[$key]=$value;
    check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'provider mismatch '.$key);
}
foreach (['quantity', 'total', 'tax', 'variation', 'refs'] as $field) {
    [$o,$r,$record,$v] = fixture();
    $r->items[21]->$field = match ($field) { 'quantity'=>0, 'total'=>'-99.00', 'tax'=>'-14.00', 'variation'=>35, 'refs'=>[11,11] };
    check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'partial or ambiguous '.$field);
}
[$o,$r,$record,$v] = fixture(); $r->items[] = clone $r->items[21];
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'duplicate allocation');
[$o,$r,$record,$v] = fixture(); $prior = new WC_Order_Refund(); $prior->id = 19; $prior->items = [new Item('line_item',12,34,0,'-1.00','0.00',[11])]; $o->refunds[] = $prior;
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'prior partial reversal');
[$o,$r,$record,$v] = fixture(); $o->items[11]->total = '101.00';
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'original line drift');
[$o,$r,$record,$v] = fixture(); $r->parent = 99;
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'wrong parent');
[$o,$r,$record,$v] = fixture(); unset($record['course_lines']);
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'no historical terms inference');
[$o,$r,$record,$v] = fixture(); $r->items = []; $r->amount = '115.00';
check(Attribution::decide($o,$r,$record,$v)['status'] === 'review', 'unallocated amount');
echo "course refund attribution tests: PASS\n";
