<?php

declare(strict_types=1);

namespace Voelgoed\PlatformCore\Commerce {
    function time(): int { return $GLOBALS['accessTime'] ?? \time(); }
}
namespace Masteriyo\Query {
    class UserCourseQuery {
        public function __construct(array $args) {}
        public function get_user_courses(): array { return $GLOBALS['rows']; }
    }
}
namespace Masteriyo\RestApi\Controllers\Version1 { class LessonsController {} }
namespace {
    if (!class_exists('WP_HTML_Decoder')) {
        class WP_HTML_Decoder {
            public static function decode_text_node(string $text): string {
                return html_entity_decode(str_replace(['&#013;', '&#xD;'], "\r", $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
    }
    class Model {
        public function __construct(public array $v) {}
        public function __call(string $name, array $args): mixed {
            if (!empty($GLOBALS['throw']) && $name === $GLOBALS['throw']) throw new \RuntimeException('fixture');
            return $this->v[substr($name, 4)] ?? null;
        }
    }
    class WP_REST_Request {
        public array $params = [];
        public function __construct(public string $method, public string $route) {}
        public function set_param(string $key, mixed $value): void { $this->params[$key] = $value; }
    }
    class WP_REST_Response {
        public function __construct(private array $data, private int $status = 200) {}
        public function get_status(): int { return $this->status; }
        public function get_data(): array { return $this->data; }
    }
    class Controller extends \Masteriyo\RestApi\Controllers\Version1\LessonsController {
        public function get_item_permissions_check($request): mixed {
            if (!empty($GLOBALS['throw_permission'])) throw new \RuntimeException('fixture');
            if ($request->method !== 'GET' || $request->route !== '/masteriyo/v1/lessons/30' || $request->params !== ['id' => 30, 'context' => 'view']) throw new \RuntimeException('request');
            return $GLOBALS['permission'];
        }
        public function get_item($request): mixed { return $GLOBALS['response']; }
    }
    if (!function_exists("get_current_user_id")) { function get_current_user_id(): int { return $GLOBALS['fixture_user']; } }
    function wp_set_current_user(int $id): void { $GLOBALS['fixture_user'] = $id; }
    function masteriyo_is_current_user_admin(): bool { return $GLOBALS['admin']; }
    function masteriyo_is_current_user_manager(): bool { return $GLOBALS['manager']; }
    function masteriyo_is_current_user_instructor(): bool { return $GLOBALS['instructor']; }
    function user_can(...$args): bool { return $GLOBALS['edit']; }
    function masteriyo_get_course($id): mixed { return $GLOBALS['course']; }
    function masteriyo_get_lesson($id): mixed { return $GLOBALS['lesson']; }
    function masteriyo_get_section($id): mixed { return $GLOBALS['section']; }
    function masteriyo_can_start_course($course, $user): bool {
        return function_exists('apply_filters')
            ? apply_filters('masteriyo_can_start_course', $GLOBALS['can'], $course, new Model(['id'=>$user]))
            : $GLOBALS['can'];
    }
    function masteriyo($key): object {
        if ($key === 'user-course') return new GrantModel();
        if ($key !== 'lesson.rest') throw new \RuntimeException('controller');
        return new Controller();
    }
    require __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CourseLessonAccess.php';

    function setup(): void {
        $_COOKIE = [];
        $GLOBALS['fixture_user'] = 0;
        $GLOBALS['admin'] = $GLOBALS['manager'] = $GLOBALS['instructor'] = $GLOBALS['edit'] = false;
        $GLOBALS['throw'] = $GLOBALS['throw_permission'] = false;
        $GLOBALS['can'] = $GLOBALS['permission'] = true;
        $GLOBALS['course'] = new Model(['id'=>20, 'status'=>'publish', 'access_mode'=>'one_time']);
        $GLOBALS['lesson'] = new Model(['description'=>'Protected text', 'id'=>30, 'course_id'=>20, 'parent_id'=>40, 'status'=>'publish', 'enable_preview'=>false, 'lesson_type'=>'text-lesson']);
        $GLOBALS['section'] = new Model(['id'=>40, 'course_id'=>20, 'parent_id'=>20, 'status'=>'publish']);
        $GLOBALS['rows'] = [new Model(['user_id'=>10, 'course_id'=>20, 'status'=>'active', 'date_start'=>new \DateTimeImmutable('-1 day')])];
        $GLOBALS['response'] = new WP_REST_Response(['id'=>30, 'course_id'=>20, 'parent_id'=>40, 'status'=>'publish', 'lesson_type'=>'text-lesson', 'description'=>'<p>Protected text</p>']);
    }
}
