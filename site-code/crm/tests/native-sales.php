<?php
// CLI-only source probe. Never load WordPress, its autoloader or a transport.
namespace FluentCrm\App\Models {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
        exit(1);
    }

    final class Subscriber
    {
        public static ?self $contact = null;
        public int $invitations = 0;

        public function __construct(public string $status) {}

        public static function where($key, $email): self
        {
            if ($key !== 'email' || $email !== 'buyer@example.invalid') {
                throw new \LogicException('Unexpected contact lookup');
            }
            return new self('query');
        }

        public function first(): ?self { return self::$contact; }
        public function sendDoubleOptinEmail(): void { ++$this->invitations; }
    }

    final class FunnelSubscriber
    {
        public static function find($id): object
        {
            return (object) ['source_trigger_name' => 'woocommerce_order_status_completed', 'source_ref_id' => 81];
        }
    }
}

namespace FluentCrm\App\Services\Funnel {
    final class FunnelHelper
    {
        public static array $events = [];
        public static function getSubscriber($email) { return (object) ['id' => 7]; }
        public static function ifAlreadyInFunnel($funnel, $subscriber) { return (object) ['source_ref_id' => 81]; }
        public static function removeSubscribersFromFunnel($funnel, $ids) { self::$events[] = 'remove'; }
        public static function maybeExplodeFullName($data) { return $data; }

        public static function createOrUpdateContact($data)
        {
            if (\FluentCrm\App\Models\Subscriber::$contact) {
                throw new \LogicException('Unexpected existing contact update');
            }
            return \FluentCrm\App\Models\Subscriber::$contact = new \FluentCrm\App\Models\Subscriber($data['status']);
        }
    }
}

namespace {
    use FluentCampaign\App\Services\Integrations\WooCommerce\AutomationConditions;
    use FluentCampaign\App\Services\Integrations\WooCommerce\Helper;
    use FluentCampaign\App\Services\Integrations\WooCommerce\WooOrderCompletedTrigger;
    use FluentCrm\App\Models\Subscriber;
    use FluentCrm\App\Services\Funnel\FunnelProcessor;
    use FluentCrm\App\Services\Funnel\FunnelHelper;

    $plugins = realpath($argv[1] ?? '');
    if (!$plugins || $argc !== 2) {
        throw new InvalidArgumentException("Supply the local plugins directory.");
    }
    $crm = "$plugins/fluent-crm";
    $woo = "$plugins/fluentcampaign-pro/app/Services/Integrations/WooCommerce";
    foreach (['MacroableTrait', 'Helper', 'Arr', 'Str'] as $file) {
        require "$crm/vendor/wpfluent/framework/src/WPFluent/Support/$file.php";
    }
    require "$crm/app/Services/Libs/ConditionAssessor.php";
    require "$crm/app/Services/Funnel/BaseTrigger.php";
    require "$crm/app/Services/Funnel/FunnelProcessor.php";
    foreach (['Helper', 'WooDataHelper', 'AutomationConditions', 'WooOrderCompletedTrigger'] as $file) {
        require "$woo/$file.php";
    }

    function add_filter(...$args) {}
    function add_action(...$args) {}
    function is_email($email) { return $email === 'buyer@example.invalid'; }
    function apply_filters($name, $value)
    {
        if ($name === 'fluentcrm_funnel_will_process_woocommerce_order_status_completed') {
            FunnelHelper::$events[] = $value ? 'allowed' : 'skipped';
            return false;
        }
        return $value;
    }
    function wc_get_order($id) { return $id === 81 ? $GLOBALS['order'] : false; }
    function check(bool $ok, string $case): void
    {
        if (!$ok) {
            throw new RuntimeException($case);
        }
        echo "PASS $case\n";
    }

    $order = new class {
        public int $id = 81;
        public string $status = 'completed';
        public function get_id() { return $this->id; }
        public function get_customer_id() { return 0; }
        public function get_customer_ip_address() { return ''; }
        public function get_billing_first_name() { return 'Test'; }
        public function get_billing_last_name() { return 'Buyer'; }
        public function get_billing_email() { return 'buyer@example.invalid'; }
        public function get_billing_phone($context) { return ''; }
        public function get_address($type) { return []; }
        public function get_status($context) { return $this->status; }
        public function get_items(): array
        {
            return array_map(fn($product) => new class($product) {
                public function __construct(private int $product) {}
                public function get_product_id() { return $this->product; }
            }, [11, 22, 33, 33, 44]);
        }
    };
    $conditions = new AutomationConditions();
    foreach ([11 => 'membership', 22 => 'course', 33 => 'tickets', 44 => 'book', 55 => 'absent'] as $id => $label) {
        $expected = $id !== 55;
        check(Helper::isProductIdCategoryMatched($order, ['product_ids' => [$id]]) === $expected, "target $label");
        $rules = [
            ['data_key' => 'product_ids', 'operator' => 'in', 'data_value' => [$id]],
            ['data_key' => 'order_status', 'operator' => 'in', 'data_value' => ['wc-completed']],
        ];
        foreach (['completed', 'refunded'] as $status) {
            $order->status = $status;
            $result = $conditions->assessAutomationOrderConditions(true, $rules, null, true, 1);
            check($result === ($expected && $status === 'completed'), "current order $label / $status");
        }
    }

    // Stop at the native sequence boundary. Capture invitations without sending.
    $processor = new class extends FunnelProcessor {
        public string $entry;
        public function startSequences($subscriber, $funnel, $funnelSubArgs = [])
        {
            $this->entry = $funnelSubArgs['status'];
        }
    };
    $trigger = new WooOrderCompletedTrigger();
    $default = $trigger->getFunnelSettingsDefaults()['subscription_status'];
    $funnel = (object) ['conditions' => $trigger->getFunnelConditionDefaults(null)];
    $start = fn($status) => $processor->startFunnelSequence($funnel, ['email' => 'buyer@example.invalid', 'status' => $status]);
    $start($default);
    check(Subscriber::$contact->status === 'subscribed', 'new contact creation requests subscribed');
    foreach (['unsubscribed', 'pending', 'bounced', 'complained', 'transactional'] as $status) {
        $contact = Subscriber::$contact = new Subscriber($status);
        $start($default);
        check($contact->status === $status && !$contact->invitations, "existing $status preserved");
        $start('pending');
        check($contact->invitations === 1 && $processor->entry === 'pending', "pending requests invitation for $status");
    }

    // Existing participation references order 81. Reject every start at the late filter.
    $order->status = 'completed';
    $funnel->id = 5;
    $funnel->conditions['product_ids'] = [22];
    foreach ([
        [81, 'yes', ['skipped']],
        [82, 'no', ['skipped']],
        [82, 'yes', ['remove', 'allowed']],
    ] as [$id, $restart, $expected]) {
        $order->id = $id;
        $funnel->conditions['run_multiple'] = $restart;
        FunnelHelper::$events = [];
        $trigger->handle($funnel, [$id, $order]);
        check(FunnelHelper::$events === $expected, "order $id / restart $restart / late refusal");
    }
}
