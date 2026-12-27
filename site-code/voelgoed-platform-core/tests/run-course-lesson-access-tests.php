<?php

declare(strict_types=1);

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
    function get_current_user_id(): int { return $GLOBALS['user']; }
    function wp_set_current_user(int $id): void { $GLOBALS['user'] = $id; }
    function masteriyo_is_current_user_admin(): bool { return $GLOBALS['admin']; }
    function masteriyo_is_current_user_manager(): bool { return $GLOBALS['manager']; }
    function masteriyo_is_current_user_instructor(): bool { return $GLOBALS['instructor']; }
    function user_can(...$args): bool { return $GLOBALS['edit']; }
    function masteriyo_get_course($id): mixed { return $GLOBALS['course']; }
    function masteriyo_get_lesson($id): mixed { return $GLOBALS['lesson']; }
    function masteriyo_get_section($id): mixed { return $GLOBALS['section']; }
    function masteriyo_can_start_course($course, $user): bool { return $GLOBALS['can']; }
    function masteriyo($key): Controller { if ($key !== 'lesson.rest') throw new \RuntimeException('controller'); return new Controller(); }
    require __DIR__ . '/../../../voelgoed-platform-core/includes/Commerce/CourseLessonAccess.php';
    use Voelgoed\PlatformCore\Commerce\CourseLessonAccess;

    function setup(): void {
        $_COOKIE = [];
        $GLOBALS['user'] = 0;
        $GLOBALS['admin'] = $GLOBALS['manager'] = $GLOBALS['instructor'] = $GLOBALS['edit'] = false;
        $GLOBALS['throw'] = $GLOBALS['throw_permission'] = false;
        $GLOBALS['can'] = $GLOBALS['permission'] = true;
        $GLOBALS['course'] = new Model(['id'=>20, 'status'=>'publish', 'access_mode'=>'one_time']);
        $GLOBALS['lesson'] = new Model(['description'=>'Protected text', 'id'=>30, 'course_id'=>20, 'parent_id'=>40, 'status'=>'publish', 'enable_preview'=>false, 'lesson_type'=>'text-lesson']);
        $GLOBALS['section'] = new Model(['id'=>40, 'course_id'=>20, 'parent_id'=>20, 'status'=>'publish']);
        $GLOBALS['rows'] = [new Model(['user_id'=>10, 'course_id'=>20, 'status'=>'active', 'date_start'=>new \DateTimeImmutable('-1 day')])];
        $GLOBALS['response'] = new WP_REST_Response(['id'=>30, 'course_id'=>20, 'parent_id'=>40, 'status'=>'publish', 'lesson_type'=>'text-lesson', 'description'=>'<p>Protected text</p>']);
    }
    function check(string $name, bool $expected): void {
        $actual = CourseLessonAccess::prove(10, 20, 30);
        if ($actual !== $expected || $GLOBALS['user'] !== 0) throw new \RuntimeException("failed: $name");
    }
    setup(); check('success', true);
    foreach (['Protected', 'Members only', '&nbsp;', '<figure><figcaption>Protected text</figcaption></figure>'] as $body) {
        setup();
        $data = $GLOBALS['response']->get_data();
        $data['description'] = $body;
        $GLOBALS['response'] = new WP_REST_Response($data);
        check('substituted lesson body', false);
    }
    foreach (['&#013;', '&#xD;', '&nbsp;'] as $blank) {
        setup();
        $GLOBALS['lesson']->v['description'] = $blank;
        $data = $GLOBALS['response']->get_data();
        $data['description'] = '<p>' . $blank . '</p>';
        $GLOBALS['response'] = new WP_REST_Response($data);
        check('blank encoded source and response', false);
    }
    foreach (['<p>&nbsp;</p>', '[membership]Protected text[/membership]', '<p hidden>Protected text</p>'] as $body) {
        setup();
        $GLOBALS['lesson']->v['description'] = $body;
        check('unsupported source', false);
    }
    setup();
    $GLOBALS['lesson']->v['description'] = '<p>Protected&nbsp;text</p>';
    check('static paragraph with entity', true);
    foreach (['admin', 'manager', 'instructor', 'edit'] as $flag) { setup(); $GLOBALS[$flag] = true; check($flag, false); }
    foreach ([['course','status','draft'], ['course','access_mode','open'], ['lesson','course_id',21], ['lesson','status','draft'], ['lesson','enable_preview',true], ['lesson','lesson_type','video-lesson'], ['section','course_id',21], ['section','parent_id',21], ['section','status','draft']] as [$obj,$field,$value]) {
        setup(); $GLOBALS[$obj]->v[$field] = $value; check("$obj.$field", false);
    }
    foreach ([['user_id',11], ['course_id',21], ['status','inactive'], ['date_start',null], ['date_start',new \DateTimeImmutable('+1 day')]] as [$field,$value]) {
        setup(); $GLOBALS['rows'][0]->v[$field] = $value; check("row.$field", false);
    }
    setup(); $GLOBALS['rows'] = []; check('missing row', false);
    setup(); $GLOBALS['rows'][] = $GLOBALS['rows'][0]; check('ambiguous rows', false);
    setup(); $GLOBALS['can'] = false; check('eligibility denied', false);
    setup(); $GLOBALS['permission'] = new \stdClass(); check('permission error', false);
    setup(); $GLOBALS['throw_permission'] = true; check('exception restores context', false);
    setup(); $GLOBALS['throw'] = 'get_status'; check('model exception restores context', false);
    foreach ([['id',31], ['course_id',21], ['parent_id',41], ['description','<p> </p>'], ['lesson_type','audio-lesson']] as [$field,$value]) {
        setup(); $data = $GLOBALS['response']->get_data(); $data[$field] = $value; $GLOBALS['response'] = new WP_REST_Response($data); check("response.$field", false);
    }
    setup(); $GLOBALS['response'] = new WP_REST_Response([], 403); check('response status', false);
    setup(); $_COOKIE['auth'] = 'fixture'; check('cookie context', false);
    setup(); $GLOBALS['user'] = 99; if (CourseLessonAccess::prove(10,20,30) || $GLOBALS['user'] !== 99) throw new \RuntimeException('non-anonymous');
    echo "course lesson access tests passed\n";
}
