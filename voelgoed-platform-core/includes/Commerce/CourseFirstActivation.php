<?php
declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Masteriyo\Models\UserCourse;
use Throwable;

require_once __DIR__ . '/CoursePaidEvidence.php';
require_once __DIR__ . '/CourseEnrollmentGuard.php';
require_once __DIR__ . '/CourseLessonAccess.php';

/**
 * Unregistered. A trusted anonymous worker must exclude concurrent refunds and
 * control native enrolment listeners before calling. False requires review,
 * never a second insert, a compensating delete or release of a receipt.
 */
final class CourseFirstActivation
{
    public static function activate(int $orderId, int $lineId, int $learner, string $reference, int $lesson): bool
    {
        global $wpdb;
        $held = false;
        try {
            PaystackAttempt::locked($orderId);
            $paid = CoursePaidEvidence::qualify($orderId, $learner, $reference);
            $course = $paid['course_lines'][$lineId]['course_id'] ?? 0;
            PaystackAttempt::require($course > 0 && get_userdata($learner)
                && count(array_keys(array_column($paid['course_lines'], 'course_id'), $course, true)) === 1
                && CourseLessonAccess::eligibleTarget($learner, $course, $lesson));

            // Different Woo orders can name the same native enrolment.
            $key = CourseEnrollmentGuard::pairKey($learner, $course);
            $held = (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $key)) === '1';
            PaystackAttempt::require($held && self::hasUniqueKey());
            $record = PaystackAttempt::read(PaystackAttempt::locked($orderId));
            PaystackAttempt::require(($record['course_lines'] ?? null) === $paid['course_lines']);
            $entry = $record['course_activations'][$lineId] ?? null;
            if ($entry === null) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}masteriyo_user_items
                     WHERE user_id = %d AND item_id = %d AND item_type = 'user_course' LIMIT 1",
                    $learner, $course
                ));
                PaystackAttempt::require(!$wpdb->last_error && $rows === []);
                $model = masteriyo('user-course');
                PaystackAttempt::require($model instanceof UserCourse && !$model->get_id());
                $intent = PaystackAttempt::beginCourseActivation($orderId, $lineId, $reference);
                $record = PaystackAttempt::read(PaystackAttempt::locked($orderId));
                $entry = $record['course_activations'][$lineId];
                PaystackAttempt::require($entry['intent'] === $intent && !$entry['verified']);
                $model->set_user_id($learner);
                $model->set_course_id($course);
                $model->set_type('user_course');
                // The native insert precedes metadata persistence. A crash must leave no access.
                $model->set_status('inactive');
                PaystackAttempt::require($model->get_status('edit') === 'inactive');
                $model->set_date_start($entry['proposed_start']);
                $model->add_meta_data("_vgpc_activation_{$orderId}_{$lineId}", $intent, true);
                self::checkWrite($orderId, $learner, $reference, $paid, $key);
                $model->save();
                $row = PaystackAttempt::activationRow($orderId, $lineId, $entry, 'inactive');
                PaystackAttempt::require((int) $row->id === (int) $model->get_id());
                // A newly created model must track changes for UserCourseRepository::update().
                $model->set_object_read(true);
                $model->set_status('active');
                self::checkWrite($orderId, $learner, $reference, $paid, $key);
                $model->save();
                PaystackAttempt::require((int) $model->get_id() > 0);
            }

            // A duplicate insert can return someone else's row ID. Only the
            // persisted marker and UTC start can also recover an interrupted save.
            PaystackAttempt::require(!$entry['verified'] && CourseLessonAccess::provePending($learner, $course, $lesson, $entry['intent']));
            $confirmed = PaystackAttempt::confirmCourseActivation($orderId, $lineId, $reference, $entry['intent']);
            return $confirmed['verified'] && (!isset($model) || $confirmed['enrolment'] === (int) $model->get_id());
        } catch (Throwable) {
            return false;
        } finally {
            if ($held) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
            }
        }
    }

    private static function checkWrite(int $orderId, int $learner, string $reference, array $paid, string $key): void
    {
        global $wpdb;
        PaystackAttempt::locked($orderId);
        PaystackAttempt::require(CoursePaidEvidence::qualify($orderId, $learner, $reference) === $paid
            && (string) $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $key)) === '1');
        if (defined('VGPC_PAID_COURSE_FULFILMENT') && VGPC_PAID_COURSE_FULFILMENT === true) {
            CourseRefundLock::check($orderId);
        }
    }

    private static function hasUniqueKey(): bool
    {
        global $wpdb;
        $indexes = [];
        $rows = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}masteriyo_user_items");
        if ($wpdb->last_error || !is_array($rows)) {
            return false;
        }
        foreach ($rows as $row) {
            if ((int) $row->Non_unique === 0) {
                $indexes[$row->Key_name][] = $row->Column_name;
            }
        }
        return in_array(['user_id', 'item_id', 'item_type'], $indexes, true);
    }
}
