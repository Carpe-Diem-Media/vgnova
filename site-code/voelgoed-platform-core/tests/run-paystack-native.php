<?php
declare(strict_types=1);

use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Voelgoed\PlatformCore\Commerce\PaystackAttempt as Attempt;
use Voelgoed\PlatformCore\Commerce\DuplicateConfirmation;
use Voelgoed\PlatformCore\Commerce\PaystackGateway;
use Voelgoed\PlatformCore\Plugin;

// Run only in a private, newly installed offline WordPress fixture. Never bootstrap a project site.
$root = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || !$root || !preg_match('~^/tmp/vg134\.[a-zA-Z0-9]+/wp$~D', $root)) {
    exit(2);
}
function ensure(bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
require dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Plugin.php';
require dirname(__DIR__, 3) . '/voelgoed-platform-core/includes/Commerce/PaystackAttempt.php';
$_SERVER['HTTP_HOST'] = 'vg134.invalid';
$_SERVER['REQUEST_URI'] = '/';
require $root . '/wp-load.php';
ensure(DB_NAME === 'vg134_test' && DB_HOST === 'localhost:' . dirname($root) . '/test.sock'
    && WP_HTTP_BLOCK_EXTERNAL && DISABLE_WP_CRON && home_url() === 'http://vg134.invalid'
    && has_filter('pre_wp_mail', '__return_true') !== false && has_filter('pre_http_request')
    && OrderUtil::custom_orders_table_usage_is_enabled(), 'Disposable offline HPOS fixture required');
ensure(WC_VERSION === '11.3.1' && WC_PAYSTACK_VERSION === '5.9.0' && class_exists('WC_Subscriptions_Order')
    && get_file_data(WP_PLUGIN_DIR . '/woocommerce-subscriptions/woocommerce-subscriptions.php', ['v' => 'Version'])['v'] === '9.4.1',
    'Unqualified native versions');
foreach ([
    'woo-paystack.php' => 'ec283589ef2a477d0d28d4532cdc5e10797ec734aee2bb4e2892976695b4007d',
    'includes/class-wc-gateway-paystack.php' => 'e297b49b403d97b7bc16f98c46d8a3a989c4e529630106bee9594adddf8bcfac',
    'includes/class-wc-gateway-paystack-subscriptions.php' => 'd61225932de6b12cae820238b0b33bb23f59bf724c263d996eeb3e46beeb7591',
    'includes/class-wc-gateway-paystack-blocks-support.php' => 'dc6ebee1ddc8d3bc2ffa504599ff1eac7888692f040f6c26141626e7a3eb9295',
] as $file => $digest) {
    ensure(hash_file('sha256', WP_PLUGIN_DIR . '/woo-paystack/' . $file) === $digest, 'Paystack source drift');
}
ensure(in_array('WC_Gateway_Paystack_Subscriptions', tbz_wc_add_paystack_gateway([]), true), 'Vendor registration');
add_filter('woocommerce_payment_gateways', [Plugin::class, 'guard_paystack'], 100);
Attempt::register();
$gateways = WC()->payment_gateways()->payment_gateways();
$gateway = $gateways['paystack'];
ensure($gateway instanceof PaystackGateway && $gateway->supports === ['products', 'refunds']
    && !$gateway->saved_cards && !$gateway->supports('subscriptions') && !$gateway->supports('tokenization')
    && !has_action('woocommerce_scheduled_subscription_payment_paystack')
    && !has_action('woocommerce_receipt_paystack', [$gateway, 'receipt_page'])
    && has_action('woocommerce_api_wc_gateway_paystack', [$gateway, 'verify_paystack_transaction']) === 10
    && has_action('woocommerce_api_tbz_wc_paystack_webhook', [$gateway, 'process_webhooks']) === 10, 'Gateway isolation');
$block = new WC_Gateway_Paystack_Blocks_Support();
$block->initialize();
$settings = $block->get_payment_method_data();
ensure(!$settings['allow_saved_cards'] && $settings['supports'] === ['products', 'refunds'], 'Checkout Block scope');
final class StoppedWriter extends Error {}
add_filter('wp_die_handler', static fn() => static function () { throw new StoppedWriter(); });
function blocked(callable $write): void {
    try {
        $write();
    } catch (StoppedWriter) {
        return;
    }
    throw new RuntimeException('Writer advanced');
}
function evidence(int $id): array {
    return ['id' => 71, 'domain' => 'test', 'status' => 'success', 'reference' => $id . '_123', 'amount' => 5000, 'currency' => 'ZAR'];
}
function claim(int $id): void {
    Attempt::confirm($id . '_123', 'fixture', 'test', evidence($id));
}
function fixture(): int {
    $product = new WC_Product_Simple();
    $product->set_regular_price('25');
    $product->set_manage_stock(true);
    $product->set_stock_quantity(10);
    $product->save();
    $order = wc_create_order();
    $order->set_payment_method('paystack');
    $order->add_product($product, 2);
    $order->calculate_totals(false);
    $id = $order->get_id();
    Attempt::canIssue(Attempt::locked($id), 'fixture', 'test');
    $order->update_meta_data('_paystack_txn_ref', $id . '_123');
    $order->save();
    $stale = Attempt::locked($id);
    Attempt::issue(Attempt::locked($id), 'fixture', 'test', evidence($id));
    blocked(fn() => Attempt::issue($stale, 'fixture', 'test', evidence($id)));
    return $id;
}
function worker(string $mode, int $id = 0): array {
    $proc = proc_open([PHP_BINARY, __FILE__, $GLOBALS['root'], $mode, (string) $id],
        [['pipe','r'], ['pipe','w'], STDERR], $pipes);
    ensure(is_resource($proc), 'Worker start');
    return [$proc, $pipes];
}
function finish(array $worker): string {
    [$proc, $pipes] = $worker;
    fclose($pipes[0]);
    $result = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    ensure(proc_close($proc) === 0, 'Worker failed');
    return trim($result);
}
function historyDigest(WC_Order $order): string {
    $order->read_meta_data(true);
    $rows = $order->get_meta('_vgpc_paystack_v1', false, 'edit');
    ensure(count($rows) === 1, 'Expected one attempt history');
    $row = reset($rows);
    return hash('sha256', serialize([$row->id, $row->value, $order->get_meta('_paystack_txn_ref')]));
}

function verifyHistory(int $id, string $state): void {
    $key = '_vgpc_paystack_v1';
    $order = wc_get_order($id);
    $digest = historyDigest($order);
    $record = $order->get_meta($key);
    $latest = array_key_last($record['attempts']);
    ensure($record['attempts'][$latest]['state'] === $state, 'Unexpected lifecycle state');
    $record['attempts'][array_key_first($record['attempts'])]['state'] = 'rewritten';
    $rows = $order->get_meta($key, false, 'edit');
    $rowId = reset($rows)->id;

    // No secondary full save can rescue a metadata-only write in these checks.
    add_filter('woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false');
    foreach (['update', 'delete', 'duplicate', 'rename', 'delete by id', 'full save'] as $operation) {
        $target = wc_get_order($id);
        blocked(static function () use ($operation, $target, $key, $record, $rowId) {
            if ($operation === 'delete by id') {
                $target->get_data_store()->delete_meta($target, (object) ['id' => $rowId]);
                return;
            }
            match ($operation) {
                'duplicate' => $target->add_meta_data($key, $record),
                'delete' => $target->delete_meta_data($key),
                'rename' => $target->update_meta_data('_other_key', $record, $rowId),
                default => $target->update_meta_data($key, $record),
            };
            $operation === 'full save' ? $target->save() : $target->save_meta_data();
        });
    }
    remove_filter('woocommerce_orders_table_datastore_should_save_after_meta_change', '__return_false');
    $order->update_meta_data('_fixture_unrelated', 'initial');
    $order->add_meta_data('_fixture_temporary', 'remove');
    $order->save_meta_data();
    $order->delete_meta_data('_fixture_temporary');
    $order->update_meta_data('_fixture_unrelated', $state);
    $order->save_meta_data();
    ensure(finish(worker('read', $id)) === $digest . ':' . $state, 'Fresh HPOS readback failed for ' . $state);
}

function verifyDeletion(int $id, bool $deferred = false, bool $suppress = false): void {
    global $wpdb;
    $order = wc_get_order($id);
    $note = $order->add_order_note('Deletion fixture');
    ensure($note > 0, 'Deletion fixture note');
    $events = [];
    $before = static function ($deleted, $subject) use ($id, $order, $note, &$events) {
        if ($deleted === $id) {
            ensure($subject === $order && get_comment($note) && get_post($id), 'Before-delete state');
            $events[] = 'before';
        }
    };
    $check = static function () use ($wpdb, $id, $deferred) {
        $count = static fn($table, $column) => (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE %i = %d", $table, $column, $id)
        );
        ensure(!$count($wpdb->prefix . 'wc_orders', 'id') && !$count($wpdb->prefix . 'woocommerce_order_items', 'order_id'),
            'HPOS order or items survived');
        ensure(!$count($wpdb->comments, 'comment_post_ID'), 'Order notes survived permanent deletion');
        ensure(get_post_type($id) === ($deferred ? 'shop_order' : false), 'Unexpected backup post');
        $meta = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_key, meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d", $id
        ), ARRAY_A);
        ensure($meta === ($deferred ? [['meta_key' => '_deleted_from', 'meta_value' => 'orders_table']] : []),
            'Unexpected residual metadata or deferred deletion marker');
    };
    $after = static function ($deleted) use ($id, $check, &$events) {
        if ($deleted === $id) {
            $check();
            $events[] = 'after';
        }
    };
    add_action('woocommerce_before_delete_order', $before, 10, 2);
    add_action('woocommerce_delete_order', $after, PHP_INT_MIN);
    try {
        if ($suppress) {
            $order->get_data_store()->delete($order, ['force_delete' => true, 'suppress_filters' => true]);
        } else {
            $order->delete(true);
        }
        ensure($order->get_id() === 0 && $events === ($suppress ? [] : ['before', 'after']), 'Deletion callbacks');
        $check();
    } finally {
        remove_action('woocommerce_before_delete_order', $before);
        remove_action('woocommerce_delete_order', $after, PHP_INT_MIN);
    }
}

function verifyNativeDeletion(int $paidId): void {
    $option = 'woocommerce_custom_orders_table_data_sync_enabled';
    $original = get_option($option);
    try {
        update_option($option, 'no');
        $ordinary = wc_create_order();
        $id = $ordinary->get_id();
        $note = $ordinary->add_order_note('Keep through trash');
        $stop = static function () { throw new StoppedWriter(); };
        add_action('woocommerce_before_delete_order', $stop);
        try {
            blocked(fn() => $ordinary->delete(true));
        } finally {
            remove_action('woocommerce_before_delete_order', $stop);
        }
        ensure(wc_get_order($id) && get_comment($note) && get_post($id), 'Interrupted delete removed data');
        $ordinary->delete(false);
        ensure(wc_get_order($id)->has_status('trash') && get_comment($note)
            && get_post_type($id) === 'shop_order_placehold', 'Trash must preserve note and placeholder');
        verifyDeletion($id);
        verifyDeletion($paidId);

        update_option($option, 'yes');
        $parent = wc_create_order();
        $refund = new WC_Order_Refund();
        $refund->set_parent_id($parent->get_id());
        $refundId = $refund->save();
        ensure(get_post_type($parent->get_id()) === 'shop_order' && get_post_type($refundId) === 'shop_order_refund',
            'Expected synchronized parent and refund');
        verifyDeletion($parent->get_id());
        ensure(!wc_get_order($refundId) && !get_post($refundId), 'Native child refund deletion');

        $backup = wc_create_order()->get_id();
        ensure(get_post_type($backup) === 'shop_order', 'Expected full backup');
        update_option($option, 'no');
        verifyDeletion($backup, true, true);
    } finally {
        update_option($option, $original);
    }
    echo "HPOS trash, permanent deletion, callbacks, refund and deferred backup passed.\n";
}

$mode = $argv[2] ?? 'suite';
$id = (int) ($argv[3] ?? 0);
if ($mode === 'read') {
    $order = wc_get_order($id);
    $digest = historyDigest($order);
    ensure(!$order->meta_exists('_fixture_temporary'), 'Independent metadata delete');
    echo $digest . ':' . $order->get_meta('_fixture_unrelated');
} elseif ($mode === 'issue') {
    echo fixture();
} elseif ($mode === 'takeover') {
    ensure(OrderController::lock_order($id, 0), 'Expired lease takeover');
    try {
        claim($id);
        throw new RuntimeException('Replayed applying');
    } catch (DomainException) {
        echo 'isolated';
    }
} elseif ($mode === 'race') {
    echo "ready\n";
    flush();
    fgets(STDIN);
    try {
        claim($id);
    } catch (DomainException) {
        exit('blocked');
    }
    add_action('woocommerce_payment_complete', [Attempt::class, 'paid'], PHP_INT_MAX, 2);
    ensure(wc_get_order($id)->payment_complete($id . '_123'), 'Native completion');
    echo 'paid';
} elseif ($mode === 'suite') {
    $id = (int) finish(worker('issue'));
    verifyHistory($id, 'issued');
    $ref = $id . '_123';
    add_filter('woocommerce_is_subscription', '__return_true');
    try {
        claim($id);
        throw new RuntimeException('Subscription line accepted');
    } catch (DomainException) {
        remove_filter('woocommerce_is_subscription', '__return_true');
    }
    Attempt::rejected($ref, 'invalid_email');
    verifyHistory($id, 'rejected');
    $retry = Attempt::locked($id);
    $history = $retry->get_meta('_vgpc_paystack_v1')['attempts'];
    ensure($history[$ref]['state'] === 'rejected' && $history[$ref]['code'] === 'invalid_email', 'Rejected evidence');
    Attempt::canIssue($retry, 'fixture', 'test');
    $retry->set_billing_email('corrected@example.invalid');
    $retry->update_meta_data('_paystack_txn_ref', $id . '_124');
    $retry->save();
    $second = ['reference' => $id . '_124'] + evidence($id);
    Attempt::issue(Attempt::locked($id), 'fixture', 'test', $second);
    try {
        Attempt::confirm($second['reference'], 'fixture', 'test', ['status' => 'failed'] + $second);
        throw new RuntimeException('Decline advanced');
    } catch (DomainException) {
        $attempts = Attempt::locked($id)->get_meta('_vgpc_paystack_v1')['attempts'];
        ensure(count($attempts) === 2 && $attempts[$ref] === $history[$ref]
            && $attempts[$second['reference']] === ['state' => 'declined', 'transaction' => 71], 'Retry history');
    }
    verifyHistory($id, 'declined');
    $id = (int) finish(worker('issue'));
    try {
        Attempt::confirm($id . '_123', 'fixture', 'test', ['amount' => 4999] + evidence($id));
        throw new RuntimeException('Conflict advanced');
    } catch (DomainException) {
        verifyHistory($id, 'conflict');
    }
    $id = (int) finish(worker('issue'));
    $order = wc_get_order($id);
    $item = current($order->get_items());
    $product = $item->get_product_id();
    $item->set_quantity(3);
    blocked(fn() => $item->save());
    blocked(fn() => $order->remove_order_items());
    blocked(fn() => $item->delete());
    $order->set_payment_method('other');
    blocked(fn() => $order->save());
    blocked(fn() => wc_get_order($id)->payment_complete($id . '_123'));
    $other = wc_create_order();
    $other->set_payment_method('bacs');
    $other->save();
    ensure(wc_get_order($other->get_id())->get_payment_method() === 'bacs', 'Unrelated writer');
    claim($id);
    // Advance only this disposable fixture's lease, then let a separate Woo request take ownership.
    update_option(OrderController::ORDER_LOCK_OPTION_PREFIX . $id, '1.000000');
    ensure(finish(worker('takeover', $id)) === 'isolated', 'Takeover failed');
    blocked(fn() => wc_get_order($id)->payment_complete($id . '_123'));
    ensure(!wc_get_order($id)->is_paid() && wc_get_product($product)->get_stock_quantity() === 10, 'Stale owner effects');
    Attempt::releaseClaim();
    $id = (int) finish(worker('issue'));
    claim($id);
    $interrupt = static function ($saved) use ($id) {
        if ($saved->get_id() === $id && $saved->is_paid()) {
            throw new StoppedWriter();
        }
    };
    add_action('woocommerce_after_order_object_save', $interrupt);
    blocked(fn() => wc_get_order($id)->payment_complete($id . '_123'));
    remove_action('woocommerce_after_order_object_save', $interrupt);
    Attempt::releaseClaim();
    verifyHistory($id, 'applying');
    $partial = wc_get_order($id);
    ensure($partial->is_paid() && $partial->get_meta('_vgpc_paystack_v1')['attempts'][$id . '_123']['state'] === 'applying',
        'Interrupted paid order must retain the unresolved claim');
    try {
        claim($id);
        throw new RuntimeException('Interrupted order replayed');
    } catch (DomainException) {
        ensure(wc_get_product(current($partial->get_items())->get_product_id())->get_stock_quantity() === 10, 'Interrupted stock');
    }
    $id = (int) finish(worker('issue'));
    $workers = [worker('race', $id), worker('race', $id)];
    foreach ($workers as [, $pipes]) {
        ensure(trim(fgets($pipes[1])) === 'ready', 'Race barrier');
    }
    foreach ($workers as [, $pipes]) {
        fwrite($pipes[0], "go\n");
    }
    $results = array_map('finish', $workers);
    sort($results);
    ensure($results === ['blocked', 'paid'], 'Expected one winning worker');
    $order = wc_get_order($id);
    $item = current($order->get_items());
    ensure($order->is_paid() && $order->get_transaction_id() === $id . '_123'
        && wc_get_product($item->get_product_id())->get_stock_quantity() === 8
        && (int) $item->get_meta('_reduced_stock') === 2, 'Paid/stock readback');
    try {
        claim($id);
        throw new RuntimeException('Duplicate advanced');
    } catch (DuplicateConfirmation) {
        verifyHistory($id, 'paid');
        $digest = historyDigest($order);
        ensure($order->add_order_note('Offline fulfilment') > 0, 'Ordinary order note');
        $order->update_status('completed');
        ensure(wc_get_order($id)->has_status('completed') && finish(worker('read', $id)) === $digest . ':paid'
            && wc_get_product($item->get_product_id())->get_stock_quantity() === 8, 'Ordinary fulfilment');
        verifyNativeDeletion($id);
        echo "HPOS history preserved across issued, rejected, declined, conflict, interrupted applying and paid states.\n";
        echo "Native registration, HPOS writes, lease takeover, concurrent completion and stock passed.\n";
    }
}
