<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Automattic\WooCommerce\StoreApi\Utilities\OrderController;
use Masteriyo\Addons\WcIntegration\WcIntegrationAddon;
use Throwable;
use WC_Order;
use Masteriyo\Providers\JobServiceProvider;

require_once __DIR__ . '/CourseEnrollmentGuard.php';
require_once __DIR__ . '/CourseFirstActivation.php';
require_once __DIR__ . '/CourseReceiptRelease.php';
require_once __DIR__ . '/CourseRefundLock.php';

/** Only the order ID enters cron. All authority comes from the protected paid attempt. */
final class CourseFulfilment
{
    private const JOB = 'vgpc_fulfil_paid_courses';
    private static bool $ready = false;

    public static function register(): void
    {
        CourseReceiptGuard::register();
        CourseRefundLock::register();
        add_filter('masteriyo_can_start_course', [CourseLessonAccess::class, 'withinTerm'], PHP_INT_MAX, 3);
        add_action('wp_loaded', [self::class, 'install'], -100);
        add_action('vgpc_paystack_order_paid', [self::class, 'queue']);
        add_action(self::JOB, [self::class, 'run'], 10, 2);
        add_filter('woocommerce_order_actions', [self::class, 'actions'], 10, 2);
        add_action('woocommerce_order_action_vgpc_check_course', static function (WC_Order $order): void {
            self::queue($order->get_id());
        });
    }

    public static function install(): void
    {
        if (class_exists(WcIntegrationAddon::class)) {
            try {
                CourseEnrollmentGuard::install(WcIntegrationAddon::instance());
                self::$ready = true;
            } catch (\DomainException) {
                // Preserve other Woo activity. Managed checkout and grant both require readiness.
                self::$ready = false;
            }
        }
    }

    public static function requireReady(): void
    {
        PaystackAttempt::require(self::$ready);
    }

    public static function actions(array $actions, $order): array
    {
        if ($order instanceof WC_Order && $order->is_paid() && $order->get_payment_method() === 'paystack'
            && isset(PaystackAttempt::read($order)['course_lines'])) {
            $actions['vgpc_check_course'] = 'Check paid course fulfilment';
        }
        return $actions;
    }

    public static function queue(int $id, int $retry = 0): void
    {
        try {
            $order = wc_get_order($id);
            if (!$order instanceof WC_Order || !isset(PaystackAttempt::read($order)['course_lines'])) {
                return;
            }
            // WP-Cron starts without the checkout user's cookies. No inline grant on scheduling failure.
            $args = [$id, $retry];
            if (!wp_next_scheduled(self::JOB, $args)
                && wp_schedule_single_event(time() + 30, self::JOB, $args, true) !== true) {
                self::review($id);
            }
        } catch (Throwable) {
            self::review($id);
        }
    }

    private static function review(int $id): void
    {
        wc_get_logger()->error('Paid course fulfilment requires review.', ['source' => 'vgpc-course', 'order_id' => $id]);
    }

    public static function run(int $id, int $retry = 0): void
    {
        try {
            self::requireReady();
            PaystackAttempt::require($id > 0 && !get_current_user_id() && empty($_COOKIE));
            if (!OrderController::lock_order($id, 0) || !CourseRefundLock::enter($id)) {
                if ($retry === 0) {
                    self::queue($id, 1);
                    return;
                }
                self::review($id);
                return;
            }
            try {
                self::fulfil($id);
            } finally {
                CourseRefundLock::leave($id);
            }
        } catch (Throwable) {
            self::review($id);
        }
    }

    private static function fulfil(int $id): void
    {
        $order = PaystackAttempt::locked($id);
        $record = PaystackAttempt::read($order);
        $learner = $record['snapshot']['customer'];
        $ref = array_key_last($record['attempts']);
        $courses = CoursePaidEvidence::qualify($id, $learner, $ref)['course_lines'];
        if (isset($record['course_receipt'])) {
            PaystackAttempt::require($record['course_receipt']['state'] === 'accepted');
            return;
        }
        // Preflight the entire curriculum before the first write. Never trust a lesson ID from a request.
        $lessons = [];
        foreach ($courses as $line => $course) {
            $courseId = $course['course_id'];
            // Native expiry uses mutable catalogue days and can deactivate the row early.
            PaystackAttempt::require(!masteriyo_get_course($courseId)->get_enrollment_expiration_enabled());
            foreach (masteriyo_get_course_contents($courseId) as $item) {
                if ($item->get_post_type() === 'mto-lesson'
                    && CourseLessonAccess::eligibleTarget($learner, $courseId, (int) $item->get_id())) {
                    $lessons[$line] = (int) $item->get_id();
                    break;
                }
            }
            PaystackAttempt::require(isset($lessons[$line]));
        }
        foreach ($courses as $line => $course) {
            CourseRefundLock::check($id);
            if (empty($record['course_activations'][$line]['verified'])) {
                PaystackAttempt::require(self::activate($id, $line, $learner, $ref, $lessons[$line]));
            }
            $current = PaystackAttempt::read(PaystackAttempt::locked($id));
            $activation = $current['course_activations'][$line] ?? null;
            PaystackAttempt::require(!empty($activation['verified'])
                && CourseLessonAccess::prove($learner, $course['course_id'], $lessons[$line], $activation['enrolment']));
        }
        // Mixed orders keep Woo's original receipt.
        if (!array_diff_key($record['snapshot']['lines'], $courses)) {
            CourseRefundLock::check($id);
            PaystackAttempt::require(CourseReceiptRelease::send($id, $learner, $ref));
        }
    }

    private static function activate(int $id, int $line, int $learner, string $ref, int $lesson): bool
    {
        global $wp_filter;
        $removed = [];
        try {
            foreach (['masteriyo_new_user_course', 'masteriyo_update_user_course'] as $hook) {
                foreach ($wp_filter[$hook]->callbacks ?? [] as $priority => $callbacks) {
                    foreach ($callbacks as $entry) {
                        $fn = $entry['function'];
                        // Masteriyo's reminder closure returns immediately for anonymous workers.
                        if ($fn instanceof \Closure && (new \ReflectionFunction($fn))->getClosureScopeClass()?->name === JobServiceProvider::class) {
                            continue;
                        }
                        PaystackAttempt::require(is_array($fn) && is_object($fn[0]));
                        $method = get_class($fn[0]) . '::' . $fn[1];
                        if ($method === 'Masteriyo\Providers\NotificationServiceProvider::schedule_course_start_notification_to_student') {
                            PaystackAttempt::require(remove_action($hook, $fn, $priority));
                            $removed[] = [$hook, $fn, $priority, $entry['accepted_args']];
                        } else {
                            // Unreviewed add-ons can grant other rights or send notifications during insert.
                            PaystackAttempt::require(in_array($method, [
                                'Masteriyo\Providers\AnalyticsCacheServiceProvider::invalidate_user_courses',
                                'Masteriyo\Jobs\CheckEnrollmentExpirationJob::schedule_enrollment_expiration',
                                'Masteriyo\Jobs\CheckEnrollmentExpirationJob::maybe_reschedule_on_update',
                            ], true));
                        }
                    }
                }
            }
            return CourseFirstActivation::activate($id, $line, $learner, $ref, $lesson);
        } finally {
            foreach ($removed as $args) {
                add_action(...$args);
            }
        }
    }
}
