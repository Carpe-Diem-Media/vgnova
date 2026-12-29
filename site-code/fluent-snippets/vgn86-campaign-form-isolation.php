<?php
(static function () {
    $pages = [] /* campaign page IDs */;
    if (!$pages) {
        return;
    }

    $classes = static fn($attrs) => preg_split('/\s+/', $attrs['className'] ?? '');
    $slotOf = static function ($attrs) use ($classes) {
        $names = $classes($attrs);
        $slots = array_intersect($names, ['c-purchase-panel__form--a', 'c-purchase-panel__form--b']);
        return count($slots) === 1 && in_array('c-purchase-panel__form', $names, true)
            ? substr(reset($slots), -1) : null;
    };

    // Read the editor's current product choices, never the swapped global post.
    $bindings = static function ($page) use ($classes, $slotOf) {
        $map = [];
        $variables = 0;
        $walk = static function ($blocks, $parent = null) use (&$walk, &$map, &$variables, $classes, $slotOf) {
            foreach ($blocks as $item) {
                $attrs = $item['attrs'] ?? [];
                $children = $item['innerBlocks'] ?? [];
                switch ($item['blockName']) {
                    case 'core/group':
                    case 'core/columns':
                    case 'core/column':
                        if (!$walk($children, $parent)) {
                            return false;
                        }
                        break;
                    case 'woocommerce/single-product':
                        $id = $attrs['productId'] ?? null;
                        if ($parent !== null || !is_int($id) || $id <= 0
                            || !in_array('c-purchase-panel', $classes($attrs), true)
                            || in_array($id, $map, true)) {
                            return false;
                        }
                        $product = wc_get_product($id);
                        if (!$product || $product->is_virtual() || $product->is_downloadable()
                            || !in_array($product->get_type(), ['simple', 'variable'], true)) {
                            return false;
                        }
                        $variables += (int) ($product->get_type() === 'variable');
                        $before = count($map);
                        if ($variables > 1 || !$walk($children, $id) || count($map) !== $before + 1) {
                            return false;
                        }
                        break;
                    case 'woocommerce/add-to-cart-form':
                        $slot = $slotOf($attrs);
                        if (!$parent || !$slot || isset($map[$slot])) {
                            return false;
                        }
                        $map[$slot] = $parent;
                        break;
                    default:
                        if ($children || in_array($item['blockName'], ['core/block', 'core/shortcode'], true)) {
                            return false;
                        }
                }
            }
            return true;
        };
        return $walk(parse_blocks(get_post_field('post_content', $page, 'raw'))) ? $map : [];
    };

    add_filter('register_block_type_args', static function ($args, $name) use ($pages, $bindings, $slotOf) {
        if ($name !== 'woocommerce/add-to-cart-form' || !is_callable($args['render_callback'] ?? null)) {
            return $args;
        }
        $native = $args['render_callback'];
        $args['render_callback'] = static function ($attrs, $content, $block = null) use ($native, $pages, $bindings, $slotOf) {
            $slot = $slotOf($attrs);
            if (!$slot || is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
                || !is_singular('page') || is_feed() || is_preview() || !doing_filter('the_content')
                || isset($block->context['queryId']) || !in_array($page = get_queried_object_id(), $pages, true)) {
                return $native(...func_get_args());
            }
            $map = $bindings($page);
            $id = $map[$slot] ?? null;
            if (!$id || ($block->context['postId'] ?? null) !== $id) {
                return $native(...func_get_args());
            }

            // Bricks 2.5 binds AJAX on DOMContentLoaded. Leave marked submits to Woo
            // so its form validation, native notices and focus handling stay together.
            static $queued = false;
            if (!$queued) {
                $queued = wp_add_inline_script('bricks-woocommerce', <<<'JS'
                    (() => {
                        if (typeof bricksWooAjaxAddToCartFn === 'undefined') return;
                        const settings = bricksWooAjaxAddToCartFn._settings;
                        if (typeof settings?.selector === 'string') {
                            settings.selector = `:is(${settings.selector}):not(form:has(input[data-vgn86-native]) button)`;
                        }
                    })();
                    JS, 'after');
            }

            $active = static function () use ($block, $id) {
                global $product;
                return WP_Block_Supports::$block_to_render === $block->parsed_block
                    && $product instanceof WC_Product && $product->get_id() === $id;
            };
            $marker = static function () use ($active, $page, $slot, $id) {
                if ($active()) {
                    echo '<input type="hidden" data-vgn86-native name="vgn86_panel" value="' . esc_attr("$page:$slot:$id") . '">';
                }
            };
            $other = $slot === 'a' ? 'b' : 'a';
            $origin = $map[$other] ?? null;
            $siblingPost = $origin && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                && is_string($_POST['quantity'] ?? null)
                && ($_POST['vgn86_panel'] ?? null) === "$page:$other:$origin"
                && ($_POST['add-to-cart'] ?? null) === (string) $origin
                && (!array_key_exists('product_id', $_POST) || $_POST['product_id'] === (string) $origin);
            $seed = static function ($input, $item) use ($active) {
                global $product;
                if ($active() && $product === $item && ($input['input_name'] ?? null) === 'quantity') {
                    // Match both native templates before extensions apply their own defaults.
                    $input['input_value'] = $item->get_min_purchase_quantity();
                }
                return $input;
            };
            add_action('woocommerce_before_add_to_cart_button', $marker);
            if ($siblingPost) {
                add_filter('woocommerce_quantity_input_args', $seed, PHP_INT_MIN, 2);
            }
            try {
                return $native(...func_get_args());
            } finally {
                remove_action('woocommerce_before_add_to_cart_button', $marker);
                if ($siblingPost) {
                    remove_filter('woocommerce_quantity_input_args', $seed, PHP_INT_MIN);
                }
            }
        };
        return $args;
    }, 10, 2);
})();
