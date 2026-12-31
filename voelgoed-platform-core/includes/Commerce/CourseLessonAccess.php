<?php

declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Masteriyo\Query\UserCourseQuery;
use Masteriyo\RestApi\Controllers\Version1\LessonsController;
use WP_REST_Request;
use WP_REST_Response;

/** Read-only proof for a single protected text lesson. */
final class CourseLessonAccess
{
    private static ?string $proving = null;

    /** Only narrow a positive native decision for an enrolment marked by this writer. */
    public static function withinTerm($allowed, $course, $user): bool
    {
        global $wpdb;
        if (!$allowed || !$course || !$user || $course->get_access_mode() !== 'one_time') {
            return (bool) $allowed;
        }
        try {
            $learner = (int) $user->get_id();
            $courseId = (int) $course->get_id();
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.id, u.date_start, m.meta_key, m.meta_value
                 FROM {$wpdb->prefix}masteriyo_user_items u
                 JOIN {$wpdb->prefix}masteriyo_user_itemmeta m ON m.user_item_id = u.id
                 WHERE u.user_id = %d AND u.item_id = %d AND u.item_type = 'user_course'
                   AND LOCATE('_vgpc_activation_', m.meta_key) = 1 LIMIT 2",
                $learner, $courseId
            ));
            PaystackAttempt::require(!$wpdb->last_error && is_array($rows));
            if (!$rows) {
                return true;
            }
            $row = $rows[0];
            PaystackAttempt::require(count($rows) === 1
                && preg_match('/^_vgpc_activation_([1-9][0-9]*)_([1-9][0-9]*)$/D', $row->meta_key, $ids) === 1);
            $order = wc_get_order((int) $ids[1]);
            $line = (int) $ids[2];
            $record = PaystackAttempt::read($order);
            $activation = $record['course_activations'][$line] ?? null;
            PaystackAttempt::require($activation && $activation['beneficiary'] === $learner
                && $activation['course'] === $courseId && $activation['intent'] === $row->meta_value
                && ($activation['verified'] ? $activation['enrolment'] === (int) $row->id : self::$proving === $activation['intent']));
            $start = $activation['proposed_start'];
            $elapsed = time() - $start;
            return gmdate('Y-m-d H:i:s', $start) === $row->date_start && $elapsed >= 0
                && $elapsed < $record['course_lines'][$line]['duration_seconds'];
        } catch (\Throwable) {
            return false;
        }
    }

    /** Only the activation proof may inspect its own pending enrolment. */
    public static function provePending(int $learner, int $course, int $lesson, string $intent): bool
    {
        PaystackAttempt::require(self::$proving === null);
        self::$proving = $intent;
        try {
            return self::prove($learner, $course, $lesson);
        } finally {
            self::$proving = null;
        }
    }

    /**
     * Call only in a fresh, anonymous, isolated job. IDs must come from the
     * frozen beneficiary and course record and a proposed curriculum lesson.
     * The returned boolean contains no lesson content.
     */
    public static function prove(int $beneficiaryId, int $courseId, int $lessonId, ?int $enrolment = null): bool
    {
        return self::inspect($beneficiaryId, $courseId, $lessonId, true, $enrolment);
    }

    /** Eligibility alone never proves current lesson access. */
    public static function eligibleTarget(int $beneficiaryId, int $courseId, int $lessonId): bool
    {
        return self::inspect($beneficiaryId, $courseId, $lessonId, false);
    }

    /** Checkout checks the signed-in buyer. The anonymous worker must reselect before writing. */
    public static function firstEligibleLesson(int $learner, int $courseId, bool $checkout): ?int
    {
        try {
            // Native expiry can deactivate a purchased enrolment before its frozen term ends.
            $course = masteriyo_get_course($courseId);
            if (!$course || $course->get_enrollment_expiration_enabled()) {
                return null;
            }
            foreach (masteriyo_get_course_contents($courseId) as $item) {
                if ($item->get_post_type() !== 'mto-lesson') {
                    continue;
                }
                $lessonId = (int) $item->get_id();
                if ($checkout
                    ? self::inspectCurrentUser($learner, $courseId, $lessonId, false)
                    : self::eligibleTarget($learner, $courseId, $lessonId)) {
                    return $lessonId;
                }
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    private static function inspect(int $beneficiaryId, int $courseId, int $lessonId, bool $verifyAccess, ?int $enrolment = null): bool
    {
        if ($beneficiaryId <= 0 || $courseId <= 0 || $lessonId <= 0 || get_current_user_id() !== 0 || !empty($_COOKIE)) {
            return false;
        }

        $originalUserId = get_current_user_id();
        try {
            wp_set_current_user($beneficiaryId);
            return self::inspectCurrentUser($beneficiaryId, $courseId, $lessonId, $verifyAccess, $enrolment);
        } catch (\Throwable) {
            return false;
        } finally {
            wp_set_current_user($originalUserId);
        }
    }

    private static function inspectCurrentUser(int $beneficiaryId, int $courseId, int $lessonId, bool $verifyAccess, ?int $enrolment = null): bool
    {
        try {
            if ($lessonId <= 0 || get_current_user_id() !== $beneficiaryId || masteriyo_is_current_user_admin()
                || masteriyo_is_current_user_manager() || masteriyo_is_current_user_instructor()
                || user_can($beneficiaryId, 'edit_course', $courseId)) {
                return false;
            }

            $course = masteriyo_get_course($courseId);
            $lesson = masteriyo_get_lesson($lessonId);
            if (!$course || !$lesson || (int) $course->get_id() !== $courseId
                || $course->get_status() !== 'publish' || $course->get_access_mode() !== 'one_time'
                || (int) $lesson->get_id() !== $lessonId || (int) $lesson->get_course_id() !== $courseId
                || $lesson->get_status() !== 'publish' || $lesson->get_enable_preview()
                || $lesson->get_lesson_type() !== 'text-lesson') {
                return false;
            }

            $section = masteriyo_get_section($lesson->get_parent_id());
            if (!$section || (int) $section->get_id() !== (int) $lesson->get_parent_id()
                || (int) $section->get_course_id() !== $courseId || (int) $section->get_parent_id() !== $courseId
                || $section->get_status() !== 'publish') {
                return false;
            }

            // Check the unfiltered source before Masteriyo renders any shortcodes.
            $expected = self::staticText($lesson->get_description('edit'));
            if ($expected === '') {
                return false;
            }

            if (!$verifyAccess) {
                return true;
            }

            $query = new UserCourseQuery(['course_id' => $courseId, 'user_id' => $beneficiaryId, 'per_page' => 2]);
            $rows = $query->get_user_courses();
            if (!is_array($rows) || count($rows) !== 1) {
                return false;
            }
            $row = reset($rows);
            $start = $row->get_date_start();
            if (($enrolment !== null && (int) $row->get_id() !== $enrolment)
                || (int) $row->get_user_id() !== $beneficiaryId || (int) $row->get_course_id() !== $courseId
                || $row->get_status() !== 'active' || !$start instanceof \DateTimeInterface
                || $start->getTimestamp() > time() || masteriyo_can_start_course($course, $beneficiaryId) !== true) {
                return false;
            }

            $request = new WP_REST_Request('GET', '/masteriyo/v1/lessons/' . $lessonId);
            $request->set_param('id', $lessonId);
            $request->set_param('context', 'view');
            $controller = masteriyo('lesson.rest');
            if (!$controller instanceof LessonsController || $controller->get_item_permissions_check($request) !== true) {
                return false;
            }
            $response = $controller->get_item($request);
            if (!$response instanceof WP_REST_Response || $response->get_status() !== 200) {
                return false;
            }
            $data = $response->get_data();
            return is_array($data) && (int) ($data['id'] ?? 0) === $lessonId
                && (int) ($data['course_id'] ?? 0) === $courseId
                && (int) ($data['parent_id'] ?? 0) === (int) $section->get_id()
                && ($data['status'] ?? null) === 'publish' && ($data['lesson_type'] ?? null) === 'text-lesson'
                && is_string($data['description'] ?? null)
                && self::staticText($data['description']) === $expected;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Only static text and plain paragraphs or breaks can prove the full body. */
    private static function staticText(string $body): string
    {
        $text = preg_replace('~</?p>|<br\s*/?>~i', ' ', $body);
        if ($text === null || strpbrk($text, '<[') !== false) {
            return '';
        }
        $text = \WP_HTML_Decoder::decode_text_node($text);
        return trim(preg_replace('/[\s\p{Z}\p{Cf}]+/u', ' ', $text) ?? '');
    }
}
