<?php
declare(strict_types=1);

final class WP_Post
{
    public function __construct(
        public int $ID,
        public string $post_type = 'vennoot',
        public string $post_status = 'publish',
        public string $post_password = '',
    ) {}
}

final class WP_Query
{
    public array $posts = [8, 9];

    public function __construct(array $query)
    {
        verify($query['meta_query'][1]['compare'] === 'NOT EXISTS', 'legacy unset status');
    }
}

function verify(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_type($id) { return get_post($id)?->post_type; }
function get_field($name, $id, $format) {
    return match ($name) {
        'manual_vennoot' => $GLOBALS['manual'],
        'hide_vennoot_blok' => $GLOBALS['hidden'],
        'vennoot_url' => "https://example.invalid/$id",
        'vennoot_short_description' => "Description $id",
        default => null,
    };
}
function wp_get_object_terms(...$args) { return [17]; }
function is_wp_error($value) { return false; }
function get_the_title($id) { return "Partner $id"; }
function add_shortcode(...$args) {}
function wp_style_is(...$args) { return true; }
function wp_enqueue_style(...$args) {}
function wp_add_inline_style(...$args) {}
function esc_html($value) { return $value; }
function esc_html__($value, $domain) { return $value; }
function esc_attr($value) { return $value; }
function esc_url($value) { return $value; }

require dirname(__DIR__) . '/3-shortcode-voelgoed-vennoot-block.php';

$posts = [1 => new WP_Post(1, 'post'), 8 => new WP_Post(8), 9 => new WP_Post(9)];
$manual = 8;
$hidden = false;
$render = static fn() => vg_render_vennoot_block(vg_resolve_vennoot_ids(1));
verify(str_contains($render(), 'https://example.invalid/8'), 'public manual link');
$hidden = true;
verify($render() === '', 'hide overrides manual');
$hidden = false;
foreach ([new WP_Post(8, 'vennoot', 'private'), new WP_Post(8, 'vennoot', 'draft'),
          new WP_Post(8, 'vennoot', 'publish', 'protected'), new WP_Post(8, 'page'), null] as $invalid) {
    $posts[8] = $invalid;
    verify($render() === '', 'withdrawn override must not fall back to partner 9');
    $manual = null;
    $html = $render();
    verify(!str_contains($html, 'Partner 8') && !str_contains($html, 'Description 8')
        && !str_contains($html, 'example.invalid/8') && str_contains($html, 'Partner 9'), 'category isolation');
    $manual = 8;
}
$posts[8] = new WP_Post(8);
verify(str_contains($render(), 'Partner 8'), 'republished identity');
echo "PASS legacy Vennoot identity privacy\n";
