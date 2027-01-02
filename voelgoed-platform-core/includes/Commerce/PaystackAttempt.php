<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore;
use Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStoreMeta;
use Automattic\WooCommerce\Internal\Utilities\DatabaseUtil;
use Automattic\WooCommerce\Proxies\LegacyProxy;
use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use DomainException;
use WC_Order;

require_once __DIR__ . '/CoursePurchaseProvenance.php';
require_once __DIR__ . '/PaystackMembership.php';

/** One immutable checkout snapshot, with an append-only sequence of issued references. */
final class PaystackAttempt
{
    private const META = '_vgpc_paystack_v1';

    // Request-local authority. An applying record alone never authorizes another worker.
    private static ?string $claim = null;
    private static ?WC_Order $writing = null;
    private static ?array $pending = null;

    /** Woo selects its HPOS instance at priority 999. Leave other stores untouched. */
    public static function orderStore($store)
    {
        if (!is_object($store) || get_class($store) !== OrdersTableDataStore::class) {
            return $store;
        }
        static $guarded;
        if (!$guarded) {
            require_once __DIR__ . '/PaystackOrderStore.php';
            $container = wc_get_container();
            $guarded = new PaystackOrderStore();
            $guarded->init(
                $container->get(OrdersTableDataStoreMeta::class),
                $container->get(DatabaseUtil::class),
                $container->get(LegacyProxy::class)
            );
        }
        return $guarded;
    }

    /** Check both keys because update_meta_data() can rename an existing row by ID. */
    public static function guardMeta(WC_Order $order, object $meta, object|false|null $stored, bool $delete = false): void
    {
        $key = $meta->key ?? null;
        if ($stored !== false && $key !== self::META && ($stored->meta_key ?? null) !== self::META) {
            return;
        }
        // Null means insert. A failed row lookup cannot authorize a change by ID.
        $previous = $stored === null ? [] : ($stored->meta_value ?? null);
        if ($delete || $key !== self::META || self::$writing !== $order || self::$pending === null
            || ($stored !== null && ($stored->meta_key ?? null) !== self::META)
            || $previous !== self::$pending['previous'] || $meta->value !== self::$pending['next']
            || !OrderController::lock_order($order->get_id(), 0)) {
            wp_die('Protected payment history.', '', ['response' => 409]);
        }
        // An insert has no row ID to compare. Recheck under the lease in case this order predates issuance.
        if ($stored === null && self::read(self::locked($order->get_id())) !== []) {
            wp_die('Protected payment history.', '', ['response' => 409]);
        }
        self::$pending = null;
    }

    public static function register(): void
    {
        add_action('wp', [PaystackMembership::class, 'orderPay'], 19);
        // Rebuilding the cart would replace the protected lines and pending agreement.
        add_filter('wcs_setup_cart_for_subscription_initial_payment', static function ($rebuild, $order) {
            return isset(self::read($order)['snapshot']['membership']) ? false : $rebuild;
        }, PHP_INT_MAX, 2);
        add_filter('wc_subscriptions_object_data', static function (array $data): array {
            if (isset($data[self::META])) {
                unset($data[self::META], $data['_paystack_txn_ref'], $data['_paystack_txn_refs'],
                    $data['_paystack_token'], $data['_wc_paystack_save_card']);
            }
            return $data;
        }, PHP_INT_MAX);
        add_filter('woocommerce_order_data_store', [self::class, 'orderStore'], 1000);
        add_action('woocommerce_before_order_object_save', static function ($order) {
            if ($order instanceof WC_Order) {
                self::guardWriter($order->get_id(), $order);
            }
        }, PHP_INT_MAX);
        foreach (['woocommerce_order_status_processing', 'woocommerce_order_status_completed', 'woocommerce_payment_complete'] as $hook) {
            add_action($hook, [self::class, 'beforeEffects'], PHP_INT_MIN);
        }
        add_action('woocommerce_remove_order_items', static fn($order) => self::guardWriter($order->get_id()));
        add_action('woocommerce_before_order_item_object_save', static function ($item) {
            if ($item instanceof \WC_Order_Item_Product && (!$item->get_id() || $item->get_changes())) {
                if ($item->get_id() && isset($item->get_changes()['order_id'])) {
                    self::guardWriter(wc_get_order_id_by_order_item_id($item->get_id()));
                }
                self::guardWriter($item->get_order_id());
            }
        }, PHP_INT_MAX);
        add_action('woocommerce_before_delete_order_item', static fn($id) => self::guardWriter(wc_get_order_id_by_order_item_id($id)));
        add_action('woocommerce_pre_payment_complete', static fn($id, $ref) => self::guardWriter($id, null, $ref), PHP_INT_MAX, 2);
    }

    /** Woo catches Exception in save() and may continue into status hooks. Stop the request before that point. */
    private static function guardWriter(int $id, ?WC_Order $candidate = null, ?string $payment = null): void
    {
        if (!$id) {
            return;
        }
        try {
            // HPOS after_meta_change() may re-enter save() to persist only date_modified.
            if ($candidate && $candidate === self::$writing) {
                self::require(!array_diff(array_keys($candidate->get_changes()), ['date_modified'])
                    && OrderController::lock_order($id, 0));
                return;
            }
            $stored = wc_get_order($id);
            // Refund lines belong to a separate Woo refund object with no payment attempt.
            if ($stored instanceof \WC_Order_Refund) {
                return;
            }
            if (!$stored || ($stored->get_payment_method('edit') !== 'paystack' && !$stored->meta_exists(self::META))) {
                return;
            }
            $stored->read_meta_data(true);
            if (!$stored->meta_exists(self::META)) {
                return;
            }
            $order = self::locked($id);
            $record = self::read($order);
            self::require($record !== []);
            $ref = array_key_last($record['attempts']);
            $state = $record['attempts'][$ref]['state'];
            if ($state === 'paid') {
                // The vendor may retain a clean pre-completion object. Never persist a changed history.
                if ($candidate) {
                    $rows = $candidate->get_meta(self::META, false, 'edit');
                    self::require(count($rows) === 1 && !reset($rows)->get_changes());
                }
                self::require($payment === null && (!$candidate || !$candidate->has_status(['pending', 'failed'])));
                return;
            }
            $snapshot = $record['snapshot'];
            self::require($snapshot === self::snapshot($order, $snapshot['merchant'], $snapshot['domain'], isset($snapshot['membership'])));
            if ($payment !== null) {
                self::require($state === 'applying' && $ref === self::$claim && $payment === $ref
                    && $order->has_status(['pending', 'failed']) && !$order->get_date_paid() && !$order->get_transaction_id());
                return;
            }
            self::require($candidate && $candidate->get_payment_method('edit') === 'paystack'
                && $snapshot === self::snapshot($candidate, $snapshot['merchant'], $snapshot['domain'], isset($snapshot['membership']))
                && self::read($candidate) === $record);
            if (array_keys($candidate->get_changes()) === ['date_modified']) {
                return;
            }
            if ($state === 'applying') {
                self::require(self::$claim === $ref && $candidate->get_transaction_id('edit') === $ref
                    && $candidate->is_paid() && $candidate->get_meta('_paystack_txn_ref') === $ref);
            } else {
                self::require(in_array($state, ['declined', 'rejected'], true)
                    && $candidate->has_status(['pending', 'failed']) && !$candidate->get_date_paid()
                    && !$candidate->get_transaction_id());
            }
        } catch (DomainException) {
            wp_die('Payment requires reconciliation.', '', ['response' => 409]);
        }
    }

    /** Woo can dispatch status actions even if the underlying save reported an error. */
    public static function beforeEffects(int $id): void
    {
        if (self::$claim === null || (int) self::$claim !== $id) {
            return;
        }
        try {
            self::completedOrder($id, self::$claim);
        } catch (DomainException) {
            wp_die('Payment requires reconciliation.', '', ['response' => 409]);
        }
    }

    public static function releaseClaim(): void
    {
        self::$claim = null;
    }

    public static function require(bool $condition): void
    {
        if (!$condition) {
            throw new DomainException('Payment requires reconciliation.');
        }
    }

    public static function locked(int $id): WC_Order
    {
        self::require($id > 0 && OrderController::lock_order($id, 0));
        $order = wc_get_order($id);
        self::require($order instanceof WC_Order && $order->get_payment_method('edit') === 'paystack');
        self::require($order->get_data_store()->get_current_class_name() === PaystackOrderStore::class);
        $order->read_meta_data(true);
        return $order;
    }

    /** ZAR has two minor digits. Never round an inexact order into an acceptable payment. */
    public static function cents(string $decimal): int
    {
        self::require(preg_match('/^([0-9]{1,15})(?:\.([0-9]{1,2})0*)?$/D', $decimal, $m) === 1);
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function snapshot(WC_Order $order, string $merchant, string $domain, bool $membership = false): array
    {
        $snapshot = self::persistedSnapshot($order, $merchant, $domain);
        if ($membership) {
            $snapshot['membership'] = PaystackMembership::binding($order, $snapshot);
            return $snapshot;
        }
        if (class_exists('WC_Subscriptions_Product')) {
            foreach ($snapshot['lines'] as [$productId, $variationId]) {
                self::require(!\WC_Subscriptions_Product::is_subscription($variationId ?: $productId));
            }
        }
        return $snapshot;
    }

    /** Compare a paid purchase without reclassifying products in today's catalogue. */
    public static function persistedSnapshot(WC_Order $order, string $merchant, string $domain): array
    {
        self::require(!$order instanceof \WC_Subscription);
        $amount = self::cents((string) $order->get_total('edit'));
        $currency = $order->get_currency('edit');
        self::require($currency === 'ZAR' && $amount > 0);
        $lines = [];
        foreach ($order->get_items() as $item) {
            $id = $item->get_id();
            self::require($id > 0 && !isset($lines[$id]) && $item->get_product_id() > 0 && $item->get_quantity() > 0);
            $lines[$id] = [
                $item->get_product_id('edit'), $item->get_variation_id('edit'), $item->get_quantity('edit'),
                (string) $item->get_total('edit'), (string) $item->get_total_tax('edit'),
            ];
        }
        self::require($lines !== []);
        ksort($lines);
        return [
            'order' => $order->get_id(), 'customer' => $order->get_customer_id('edit'),
            'merchant' => $merchant, 'domain' => $domain, 'currency' => $currency,
            'amount' => $amount, 'lines' => $lines,
        ];
    }

    public static function read(WC_Order $order): array
    {
        $rows = $order->get_meta(self::META, false, 'edit');
        if (!$rows) {
            return [];
        }
        $record = reset($rows)->value;
        self::require(count($rows) === 1 && is_array($record['snapshot'] ?? null)
            && is_array($record['attempts'] ?? null) && $record['attempts'] !== []);
        if (array_key_exists('course_lines', $record)) {
            self::validateCourseLines($record['snapshot'], $record['course_lines']);
        }
        if (array_key_exists('course_activations', $record)) {
            self::require(is_array($record['course_activations']) && $record['course_activations'] !== []
                && ($record['snapshot']['order'] ?? null) === $order->get_id());
            foreach ($record['course_activations'] as $line => $entry) {
                self::require(is_int($line) && is_array($entry));
                $identity = self::activationIdentity($record, $line);
                self::require(array_intersect_key($entry, $identity) === $identity
                    && is_string($entry['intent'] ?? null) && preg_match('/^[0-9a-f]{32}$/D', $entry['intent']) === 1
                    && is_int($entry['proposed_start'] ?? null) && $entry['proposed_start'] > 0
                    && is_bool($entry['verified'] ?? null));
                if ($entry['verified']) {
                    self::require(is_int($entry['enrolment'] ?? null) && $entry['enrolment'] > 0
                        && is_string($entry['started_at'] ?? null));
                    $start = strtotime($entry['started_at']);
                    self::require($start !== false && gmdate('Y-m-d\TH:i:s\Z', $start) === $entry['started_at']
                        && $start === $entry['proposed_start'] && $start <= time());
                } else {
                    self::require(!array_key_exists('started_at', $entry) && !array_key_exists('enrolment', $entry));
                }
            }
        }
        if (array_key_exists('course_receipt', $record)) {
            $receipt = $record['course_receipt'];
            self::require(is_array($receipt) && array_keys($receipt) === ['reference', 'claim', 'state']
                && is_string($receipt['reference']) && $receipt['reference'] !== ''
                && is_string($receipt['claim']) && preg_match('/^[0-9a-f]{32}$/D', $receipt['claim']) === 1
                && in_array($receipt['state'], ['claimed', 'accepted'], true));
        }
        return $record;
    }

    public static function validateCourseLines(array $snapshot, mixed $courseLines): void
    {
        self::require(is_array($courseLines) && $courseLines !== [] && is_array($snapshot['lines'] ?? null)
            && is_int($snapshot['customer'] ?? null) && $snapshot['customer'] > 0);
        foreach ($courseLines as $id => $value) {
            self::require((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/D', (string) $id) === 1
                && (string) (int) $id === (string) $id && isset($snapshot['lines'][$id]) && is_array($value));
            $line = $snapshot['lines'][$id];
            self::require(is_array($line) && is_int($line[0] ?? null) && is_int($line[1] ?? null));
            CoursePurchaseProvenance::replay($value, $line[0], $line[1], $snapshot['customer']);
        }
    }

    private static function write(WC_Order $order, array $record): void
    {
        self::require($order->get_data_store()->get_current_class_name() === PaystackOrderStore::class
            && OrderController::lock_order($order->get_id(), 0));
        $previous = self::read($order);
        $order->update_meta_data(self::META, $record);
        self::$pending = ['previous' => $previous, 'next' => $record];
        self::$writing = $order;
        try {
            $order->save_meta_data();
        } finally {
            self::$pending = null;
            self::$writing = null;
        }
        self::require(OrderController::lock_order($order->get_id(), 0));
        $order->read_meta_data(true);
        self::require(self::read($order) === $record);
    }

    private static function activationIdentity(array $record, int $line): array
    {
        $reference = array_key_last($record['attempts']);
        $paid = $record['attempts'][$reference];
        $course = $record['course_lines'][$line] ?? null;
        self::require(is_array($course) && is_string($reference) && $reference !== ''
            && ($paid['state'] ?? null) === 'paid' && is_int($paid['transaction'] ?? null) && $paid['transaction'] > 0);
        return [
            'order' => $record['snapshot']['order'], 'line' => $line,
            'beneficiary' => $course['beneficiary_user_id'], 'course' => $course['course_id'],
            'reference' => $reference, 'transaction' => $paid['transaction'],
        ];
    }

    private static function activationOrder(int $id, int $line, string $reference): array
    {
        require_once __DIR__ . '/CoursePaidEvidence.php';
        $order = self::locked($id);
        $record = self::read($order);
        self::require(isset($record['course_lines'][$line]));
        $identity = self::activationIdentity($record, $line);
        $paid = CoursePaidEvidence::qualify($id, $identity['beneficiary'], $reference);
        self::require($identity['order'] === $id && $identity['reference'] === $reference
            && $identity['transaction'] === $paid['transaction_id'] && $record['course_lines'] === $paid['course_lines']
            && self::read($order) === $record);
        return [$order, $record, $identity];
    }

    /** Inactive. A pending correlation alone cannot be used as a grant. */
    public static function beginCourseActivation(int $id, int $line, string $reference): string
    {
        [$order, $record, $identity] = self::activationOrder($id, $line, $reference);
        if (!isset($record['course_activations'][$line])) {
            $now = time();
            self::require($now >= $order->get_date_paid('edit')->getTimestamp());
            $record['course_activations'][$line] = $identity + [
                'intent' => bin2hex(random_bytes(16)), 'proposed_start' => $now, 'verified' => false,
            ];
            self::write($order, $record);
        }
        $entry = $record['course_activations'][$line];
        self::require(!$entry['verified']);
        return $entry['intent'];
    }

    /** Read the exact native insert before promotion and again before confirmation. */
    public static function activationRow(int $id, int $line, array $entry, string $status): object
    {
        global $wpdb;
        // Masteriyo caches both query IDs and model reads. Observe the row and marker together.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT u.id, u.status, u.date_start, m.meta_value AS marker
             FROM {$wpdb->prefix}masteriyo_user_items u
             LEFT JOIN {$wpdb->prefix}masteriyo_user_itemmeta m ON m.user_item_id = u.id AND m.meta_key = %s
             WHERE u.user_id = %d AND u.item_id = %d AND u.item_type = 'user_course' LIMIT 2",
            "_vgpc_activation_{$id}_{$line}", $entry['beneficiary'], $entry['course']
        ));
        self::require(!$wpdb->last_error && is_array($rows) && count($rows) === 1);
        $row = $rows[0];
        self::require((int) $row->id > 0 && $row->status === $status && $row->marker === $entry['intent'] && is_string($row->date_start));
        self::require($row->date_start === gmdate('Y-m-d H:i:s', $entry['proposed_start']));
        return $row;
    }

    /** Caller must serialize the learner/course pair. No provider write or access decision. */
    public static function confirmCourseActivation(int $id, int $line, string $reference, string $intent): array
    {
        [$order, $record] = self::activationOrder($id, $line, $reference);
        $entry = $record['course_activations'][$line] ?? null;
        self::require(is_array($entry) && hash_equals($entry['intent'], $intent));
        if ($entry['verified']) {
            return $entry;
        }

        $row = self::activationRow($id, $line, $entry, 'active');
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $row->date_start, new \DateTimeZone('UTC'));
        self::require($start && $start->format('Y-m-d H:i:s') === $row->date_start
            && $start->getTimestamp() === $entry['proposed_start'] && $start->getTimestamp() <= time()
            && $start->getTimestamp() >= $order->get_date_paid('edit')->getTimestamp());
        $entry['verified'] = true;
        $entry['enrolment'] = (int) $row->id;
        $entry['started_at'] = $start->format('Y-m-d\TH:i:s\Z');
        $record['course_activations'][$line] = $entry;
        self::write($order, $record);
        return $entry;
    }

    /** Claiming is durable and deliberately has no automatic retry or sender. */
    public static function claimCourseReceipt(int $id, int $beneficiaryId, string $reference): string
    {
        require_once __DIR__ . '/CoursePaidEvidence.php';
        $order = self::locked($id);
        $evidence = CoursePaidEvidence::qualify($id, $beneficiaryId, $reference);
        $record = self::read($order);
        self::require(!array_key_exists('course_receipt', $record)
            && count($record['snapshot']['lines']) === count($evidence['course_lines'])
            && !array_diff_key($record['snapshot']['lines'], $evidence['course_lines']));
        $claim = bin2hex(random_bytes(16));
        $record['course_receipt'] = ['reference' => $reference, 'claim' => $claim, 'state' => 'claimed'];
        self::write($order, $record);
        return $claim;
    }

    /** Acceptance records a transport handoff, not delivery. */
    public static function acceptCourseReceipt(int $id, int $beneficiaryId, string $reference, string $claim): void
    {
        require_once __DIR__ . '/CoursePaidEvidence.php';
        $order = self::locked($id);
        $evidence = CoursePaidEvidence::qualify($id, $beneficiaryId, $reference);
        $record = self::read($order);
        self::require(count($record['snapshot']['lines']) === count($evidence['course_lines'])
            && !array_diff_key($record['snapshot']['lines'], $evidence['course_lines'])
            && ($record['course_receipt'] ?? null) === ['reference' => $reference, 'claim' => $claim, 'state' => 'claimed']);
        $record['course_receipt']['state'] = 'accepted';
        self::write($order, $record);
    }

    /** Called before the vendor can overwrite its current reference. */
    public static function canIssue(WC_Order $order, string $merchant, string $domain, bool $membership = false): void
    {
        self::require($order->has_status(['pending', 'failed']) && !$order->get_date_paid()
            && !$order->get_transaction_id() && $order->needs_payment());
        $snapshot = self::snapshot($order, $merchant, $domain, $membership);
        if ($membership) {
            PaystackMembership::payable($snapshot['membership']);
        }
        $record = self::read($order);
        $current = $order->get_meta('_paystack_txn_ref', true, 'edit');
        if (!$record) {
            self::require(!$current && !$order->meta_exists('_paystack_txn_refs'));
            return;
        }
        self::require($snapshot === $record['snapshot'] && $current === array_key_last($record['attempts'])
            && in_array($record['attempts'][$current]['state'], ['declined', 'rejected'], true));
    }

    /** Verify the persisted vendor reference and outgoing payload before transport. */
    public static function issue(WC_Order $order, string $merchant, string $domain, array $body, ?array $context = null, bool $membership = false, bool $recovery = false): void
    {
        self::require($order->has_status(['pending', 'failed']) && !$order->get_date_paid()
            && !$order->get_transaction_id() && $order->needs_payment());
        $snapshot = self::snapshot($order, $merchant, $domain, $membership);
        if ($membership) {
            PaystackMembership::payable($snapshot['membership']);
        }
        $previous = self::read($order);
        if ($context !== null) {
            self::require(($context['snapshot'] ?? null) === $snapshot
                && ($context['previous'] ?? null) === $previous);
            self::validateCourseLines($snapshot, $context['course_lines'] ?? null);
            if ($previous !== []) {
                self::require(($previous['course_lines'] ?? null) === $context['course_lines']);
            }
        } else {
            self::require(!array_key_exists('course_lines', $previous));
        }
        $record = $previous ?: ['snapshot' => $snapshot, 'attempts' => []];
        if ($context !== null && $previous === []) {
            $record['course_lines'] = $context['course_lines'];
        }
        $ref = $order->get_meta('_paystack_txn_ref', true, 'edit');
        self::require(is_string($ref) && preg_match('/^' . $order->get_id() . '_[0-9]+$/D', $ref) === 1
            && !isset($record['attempts'][$ref]) && $record['snapshot'] === $snapshot
            && ($body['reference'] ?? null) === $ref && ($body['amount'] ?? null) === $snapshot['amount']
            && ($body['currency'] ?? null) === $snapshot['currency'] && !isset($body['subaccount']));
        if ($record['attempts']) {
            $last = $record['attempts'][array_key_last($record['attempts'])];
            self::require(in_array($last['state'], ['declined', 'rejected'], true));
        }
        $record['attempts'][$ref] = ['state' => 'issued', 'transaction' => null];
        if ($recovery) {
            self::require($membership && $snapshot['membership']['renewal']);
            PaystackMembership::requireConsent($order);
            $record['attempts'][$ref]['replacement_consent'] = get_current_user_id();
        }
        if ($membership && (!$snapshot['membership']['renewal'] || $recovery)) {
            self::require($context === null && ($body['channels'] ?? null) === ['card']
                && ($body['email'] ?? null) === $order->get_billing_email() && is_email($body['email']));
            $record['attempts'][$ref]['email_hash'] = hash_hmac('sha256', $body['email'], wp_salt('auth'));
        }
        self::write($order, $record);
    }

    /** Only the response to this exact initialization can close it as rejected. */
    public static function rejected(string $ref, string $code): void
    {
        $order = self::locked((int) $ref);
        $record = self::read($order);
        self::require($record && array_key_last($record['attempts']) === $ref
            && $order->get_meta('_paystack_txn_ref') === $ref
            && $record['attempts'][$ref]['state'] === 'issued' && $record['attempts'][$ref]['transaction'] === null);
        $record['attempts'][$ref] = ['state' => 'rejected', 'transaction' => null, 'code' => $code];
        self::write($order, $record);
    }

    /** Runs on the native Verify response, before either vendor handler sees it. */
    public static function confirm(string $ref, string $merchant, string $domain, array $data): void
    {
        $order = self::locked((int) $ref);
        $record = self::read($order);
        self::require($record && $ref === array_key_last($record['attempts'])
            && $ref === $order->get_meta('_paystack_txn_ref', true, 'edit'));
        $attempt = &$record['attempts'][$ref];
        $snapshot = $record['snapshot'];
        $id = $data['id'] ?? null;
        $status = $data['status'] ?? null;
        $binding = $snapshot['membership'] ?? null;
        $matches = ($data['reference'] ?? null) === $ref && ($data['domain'] ?? null) === $domain
            && ($data['amount'] ?? null) === $snapshot['amount'] && ($data['currency'] ?? null) === $snapshot['currency']
            && is_int($id) && $id > 0 && ($attempt['transaction'] === null || $attempt['transaction'] === $id);
        try {
            $matches = $matches && $snapshot === self::snapshot($order, $merchant, $domain, $binding !== null);
            if ($binding && $matches) {
                if ($attempt['state'] !== 'paid') {
                    PaystackMembership::payable($binding);
                }
                if ((!$binding['renewal'] || isset($attempt['replacement_consent'])) && $status === 'success') {
                    $fingerprint = PaystackMembership::fingerprint($data);
                    self::require($attempt['email_hash'] === hash_hmac('sha256', $data['customer']['email'], wp_salt('auth')));
                    if ($attempt['state'] === 'paid') {
                        self::require($attempt['authorization_hash'] === $fingerprint);
                    } else {
                        $attempt['authorization_hash'] = $fingerprint;
                    }
                }
            }
        } catch (DomainException $error) {
            if (!$binding || $attempt['state'] !== 'issued') {
                throw $error;
            }
            // Captured after cancellation, or without a usable mandate. Preserve for reconciliation.
            $attempt['transaction'] = $id;
            $matches = false;
        }
        if ($attempt['state'] === 'paid') {
            self::require($matches && $status === 'success' && $order->is_paid() && $order->get_transaction_id() === $ref);
            throw new DuplicateConfirmation($order);
        }
        self::require($attempt['state'] === 'issued');
        if (!$matches || !$order->has_status(['pending', 'failed']) || $order->get_date_paid() || $order->get_transaction_id()) {
            $attempt['state'] = 'conflict';
        } else {
            $attempt['transaction'] = $id;
            $attempt['state'] = match ($status) {
                'success' => 'applying',
                'failed' => 'declined',
                default => 'issued',
            };
        }
        self::write($order, $record);
        if (($binding['renewal'] ?? false) && $attempt['state'] === 'declined') {
            $order->update_status('failed', 'Paystack verified a declined renewal payment.');
        }
        self::require($attempt['state'] === 'applying');
        self::$claim = $ref;
    }

    private static function completedOrder(int $id, string $ref): WC_Order
    {
        $order = self::locked($id);
        $record = self::read($order);
        self::require(self::$claim === $ref && ($record['attempts'][$ref]['state'] ?? null) === 'applying'
            && $order->get_meta('_paystack_txn_ref') === $ref
            && self::snapshot($order, $record['snapshot']['merchant'], $record['snapshot']['domain'], isset($record['snapshot']['membership'])) === $record['snapshot']
            && $order->is_paid() && $order->get_transaction_id() === $ref);
        return $order;
    }

    /** A crash before this point leaves a durable claim for manual reconciliation. */
    public static function paid(int $id, string $ref): void
    {
        $order = self::completedOrder($id, $ref);
        $record = self::read($order);
        $record['attempts'][$ref]['state'] = 'paid';
        self::write($order, $record);
        self::releaseClaim();
        do_action('vgpc_paystack_order_paid', $id);
    }
}

final class DuplicateConfirmation extends DomainException
{
    public function __construct(public readonly WC_Order $order) { parent::__construct(); }
}
