<?php
declare(strict_types=1);

namespace {
    use Voelgoed\PlatformCore\Commerce\CourseLessonAccess;
    require __DIR__ . '/course-lesson-fixture.php';

    function check(string $name, bool $expected): void {
        $actual = CourseLessonAccess::prove(10, 20, 30);
        if ($actual !== $expected || $GLOBALS['fixture_user'] !== 0) throw new \RuntimeException("failed: $name");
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
    setup(); $GLOBALS['fixture_user'] = 99; if (CourseLessonAccess::prove(10,20,30) || $GLOBALS['fixture_user'] !== 99) throw new \RuntimeException('non-anonymous');
    echo "course lesson access tests passed\n";
}
