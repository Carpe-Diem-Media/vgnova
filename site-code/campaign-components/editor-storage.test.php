<?php
declare(strict_types=1);

// Qualify the saved block format, not authenticated UI, revisions or publishing.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
function check(bool $value, string $message): void {
    if (!$value) {
        throw new RuntimeException($message);
    }
}

$root = $argv[1] ?? '';
check(is_dir($root . '/wp-includes'), 'Pass the trusted local WordPress installation root.');
define('ABSPATH', realpath($root) . '/');
define('WPINC', 'wp-includes');
// Only core parser, serializer and their libraries. No wp-load, plugin execution,
// DB, HTTP, or site configuration. Use the installed 7.2 source, not a mock codec.
foreach (['plugin.php', 'functions.php', 'html-api/class-wp-html-span.php',
    'class-wp-block-processor.php', 'class-wp-block-parser.php', 'blocks.php'] as $file) {
    require ABSPATH . WPINC . '/' . $file;
}

function panels(array $blocks): array {
    $result = [];
    $walk = static function (array $list, ?int $parent = null) use (&$walk, &$result): void {
        foreach ($list as $block) {
            $name = $block['blockName'];
            $id = $parent;
            if ($name === 'woocommerce/single-product') {
                $id = $block['attrs']['productId'] ?? null;
                check(is_int($id) && $id > 0 && $parent === null, 'Invalid or nested product block.');
            } elseif ($name === 'woocommerce/add-to-cart-form') {
                $classes = preg_split('/\s+/', $block['attrs']['className'] ?? '');
                $slots = array_values(array_intersect(['c-purchase-panel__form--a', 'c-purchase-panel__form--b'], $classes));
                check($id !== null && count($slots) === 1, 'Untethered native form or invalid slot.');
                $slot = substr($slots[0], -1);
                check(!isset($result[$slot]), 'Duplicate slot.');
                $result[$slot] = $id;
            } elseif ($name === 'core/block') {
                throw new RuntimeException('A synced block reference cannot be an independent selection.');
            }
            $walk($block['innerBlocks'], $id);
        }
    };
    $walk($blocks);
    return $result;
}

function changeSelection(string $document, int $old, int $new): string {
    $blocks = parse_blocks($document);
    $changes = 0;
    $walk = static function (array &$list) use (&$walk, &$changes, $old, $new): void {
        foreach ($list as &$block) {
            if ($block['blockName'] === 'woocommerce/single-product' && $block['attrs']['productId'] === $old) {
                $block['attrs']['productId'] = $new;
                ++$changes;
            }
            $walk($block['innerBlocks']);
        }
    };
    $walk($blocks);
    check($changes === 1, 'Expected one source selection.');
    $stored = serialize_blocks($blocks);
    // Round-trip the full tree, not just IDs, so prose, slots and sibling blocks are checked.
    check(parse_blocks($stored) === $blocks, 'Serialized content diverged from its intended parsed tree.');
    return $stored;
}

$manifest = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
check(array_column($manifest['pages'], 'id') === [811, 812], 'Expected the documented fictional A/B fixture.');
$original = [];
foreach ($manifest['pages'] as $i => $page) {
    // Demonstrate preservation of unrelated content as well as the generator's own markup.
    $document = "<!-- wp:paragraph -->\n<p>Unieke redaksionele teks " . ($i + 1) . ".</p>\n<!-- /wp:paragraph -->\n\n" . $page['post_content'];
    $original[$i] = serialize_blocks(parse_blocks($document));
    check($original[$i] === $document, 'The generator did not round-trip through installed WordPress exactly.');
}
check(panels(parse_blocks($original[0])) === ['a'=>101, 'b'=>202], 'Initial A bindings.');
check(panels(parse_blocks($original[1])) === ['a'=>202, 'b'=>303], 'Initial B bindings.');
$documents = $original;
$documents[0] = changeSelection($documents[0], 101, 404);
check(panels(parse_blocks($documents[0])) === ['a'=>404, 'b'=>202], 'Reopened A bindings.');
check($documents[1] === $original[1], 'Changed A unexpectedly rewrote B.');
$changedA = $documents[0];
$documents[1] = changeSelection($documents[1], 303, 505);
check(panels(parse_blocks($documents[1])) === ['a'=>202, 'b'=>505], 'Reopened B bindings.');
check($documents[0] === $changedA, 'Changed B unexpectedly rewrote A.');
$documents[0] = changeSelection($documents[0], 404, 101);
$documents[1] = changeSelection($documents[1], 505, 303);
check($documents === $original, 'Restoring both selections did not restore both original documents.');
printf("WordPress block storage PASS: two exact input round-trips, two independent edits, two byte-identical restorations.\n");
