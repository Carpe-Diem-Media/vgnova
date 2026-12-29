<?php
declare(strict_types=1);

class WC_Subscription {}
class WC_Subscriptions_Product {
    public static function is_subscription(int $id): bool { return $id === 22; }
}
class WC_Order
{
    public array $record;
    public string $status = 'completed';
    public bool $shipping = false;
    public array $refunds = [];
    public int $customer = 7;
    public string $currency = 'ZAR';
    public string $total = '150.00';
    public string $ref = '42_123';
    public string $transaction = '42_123';
    public ?DateTimeImmutable $created;
    public ?DateTimeImmutable $paid;
    public array $items;
    public function __construct() {
        $this->created = new DateTimeImmutable('2026-12-01T10:00:00Z');
        $this->paid = new DateTimeImmutable('2026-12-01T10:02:00Z');
        $this->items = [new Item(11, 21, '100.00'), new Item(12, 22, '50.00')];
        $this->record = ['snapshot' => ['order'=>42,'customer'=>7,'merchant'=>'merchant','domain'=>'test','currency'=>'ZAR','amount'=>15000,
            'lines'=>[11=>[21,0,1,'100.00','0.00'],12=>[22,0,1,'50.00','0.00']]],
            'attempts'=>['42_123'=>['state'=>'paid','transaction'=>876]],
            'course_lines'=>[11=>['product_id'=>21,'variation_id'=>0,'course_id'=>31,'terms_revision'=>'r1','duration_seconds'=>86400,
                'schema_version'=>1,'duration_basis'=>'verified_payment_activation','beneficiary_user_id'=>7,'captured_at'=>'2026-12-01T10:01:00Z']]];
    }
    public function get_id() { return 42; }
    public function get_payment_method($context = '') { return 'paystack'; }
    public function get_data_store() { return new class { public function get_current_class_name() { return \Voelgoed\PlatformCore\Commerce\PaystackOrderStore::class; } }; }
    public function read_meta_data($force = false) {}
    public function get_meta($key, $single = true, $context = '') { return $key === '_vgpc_paystack_v1' ? [(object)['value'=>$this->record]] : $this->ref; }
    public function get_transaction_id($context = '') { return $this->transaction; }
    public function get_customer_id($context = '') { return $this->customer; }
    public function get_currency($context = '') { return $this->currency; }
    public function get_total($context = '') { return $this->total; }
    public function get_items() { return $this->items; }
    public function is_paid() { return in_array($this->status, ['processing','completed'], true); }
    public function has_status($status) { return in_array($this->status, (array) $status, true); }
    public function needs_shipping() { return $this->shipping; }
    public function get_refunds() { return $this->refunds; }
    public function get_date_created($context = '') { return $this->created; }
    public function get_date_paid($context = '') { return $this->paid; }
}
class Item
{
    public function __construct(public int $id, public int $product, public string $total) {}
    public function get_id() { return $this->id; }
    public function get_product_id($context = '') { return $this->product; }
    public function get_variation_id($context = '') { return 0; }
    public function get_quantity($context = '') { return 1; }
    public function get_total($context = '') { return $this->total; }
    public function get_total_tax($context = '') { return '0.00'; }
}
function wc_get_order($id) { return $GLOBALS['order']; }
function wc_get_price_decimals() { return 2; }
function wc_format_decimal($value, $precision) { return number_format((float)$value, $precision, '.', ''); }
require_once __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CoursePaidEvidence.php';
use Voelgoed\PlatformCore\Commerce\CoursePaidEvidence;
function check(bool $value, string $name): void { if (!$value) { throw new RuntimeException($name); } }
function rejected(string $name, callable $change, int $user = 7, string $reference = '42_123'): void {
    $GLOBALS['order'] = new WC_Order();
    $change($GLOBALS['order']);
    try { CoursePaidEvidence::qualify(42, $user, $reference); } catch (DomainException $e) { return; }
    throw new RuntimeException('Accepted ' . $name);
}
$GLOBALS['order'] = new WC_Order();
$result = CoursePaidEvidence::qualify(42, 7, '42_123');
check(array_keys($result['course_lines']) === [11] && $result['transaction_id'] === 876, 'mixed order evidence');
$GLOBALS['order']->status = 'processing';
$GLOBALS['order']->shipping = true;
check(CoursePaidEvidence::qualify(42, 7, '42_123')['order_id'] === 42, 'paid processing with shipping');
$GLOBALS['order']->shipping = false;
check(CoursePaidEvidence::qualify(42, 7, '42_123')['order_id'] === 42, 'shipping is not an access condition');
rejected('unresolved partial refund', fn($o) => $o->refunds = [new stdClass()]);
rejected('refunded', fn($o) => $o->status = 'refunded');
rejected('applying', fn($o) => $o->record['attempts']['42_123']['state'] = 'applying');
rejected('missing transaction', fn($o) => $o->record['attempts']['42_123']['transaction'] = null);
rejected('wrong owner', fn($o) => null, 8);
rejected('wrong reference', fn($o) => null, 7, '42_124');
rejected('changed Woo reference', fn($o) => $o->ref = '42_124');
rejected('changed Woo transaction', fn($o) => $o->transaction = '42_124');
rejected('currency drift', fn($o) => $o->currency = 'USD');
rejected('total drift', fn($o) => $o->total = '149.00');
rejected('line drift', fn($o) => $o->items[1]->total = '49.00');
rejected('beneficiary drift', fn($o) => $o->customer = 8);
rejected('missing paid date', fn($o) => $o->paid = null);
rejected('paid before capture', fn($o) => $o->paid = new DateTimeImmutable('2026-12-01T10:00:30Z'));
rejected('invalid frozen line', fn($o) => $o->record['course_lines'][11]['course_id'] = 0);
rejected('no course evidence', fn($o) => $o->record = array_diff_key($o->record, ['course_lines'=>true]));
rejected('zero course line', function ($o) { $o->items[0]->total = '0.00'; $o->record['snapshot']['lines'][11][3] = '0.00'; });
$order = new WC_Order();
check(CoursePaidEvidence::qualify(42, 7, '42_123')['order_id'] === 42, 'catalogue change after payment');
try {
    \Voelgoed\PlatformCore\Commerce\PaystackAttempt::snapshot($order, 'merchant', 'test');
    throw new RuntimeException('issuance accepted a current subscription');
} catch (DomainException $e) {}
echo "PASS course paid evidence\n";
