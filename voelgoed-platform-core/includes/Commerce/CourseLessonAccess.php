<?php

declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce;

use Masteriyo\Query\UserCourseQuery;
use Masteriyo\RestApi\Controllers\Version1\LessonsController;
use WP_REST_Request;
use WP_REST_Response;

/** Inactive read-only proof for a single protected text lesson. */
final class CourseLessonAccess
{
    /**
     * Call only in a fresh, anonymous, isolated job. IDs must come from the
     * frozen beneficiary and course record and a proposed curriculum lesson.
     * The returned boolean contains no lesson content.
     */
    public static function prove(int $beneficiaryId, int $courseId, int $lessonId): bool
    {
        if ($beneficiaryId <= 0 || $courseId <= 0 || $lessonId <= 0 || get_current_user_id() !== 0 || !empty($_COOKIE)) {
            return false;
        }

        $originalUserId = get_current_user_id();
        try {
            wp_set_current_user($beneficiaryId);
            if (get_current_user_id() !== $beneficiaryId || masteriyo_is_current_user_admin()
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

            $query = new UserCourseQuery(['course_id' => $courseId, 'user_id' => $beneficiaryId, 'per_page' => 2]);
            $rows = $query->get_user_courses();
            if (!is_array($rows) || count($rows) !== 1) {
                return false;
            }
            $row = reset($rows);
            $start = $row->get_date_start();
            if ((int) $row->get_user_id() !== $beneficiaryId || (int) $row->get_course_id() !== $courseId
                || $row->get_status() !== 'active' || !$start instanceof \DateTimeInterface
                || $start->getTimestamp() > time() || masteriyo_can_start_course($course, $beneficiaryId) !== true) {
                return false;
            }

            // Check the unfiltered source before Masteriyo renders any shortcodes.
            $expected = self::staticText($lesson->get_description('edit'));
            if ($expected === '') {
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
        } finally {
            wp_set_current_user($originalUserId);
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
