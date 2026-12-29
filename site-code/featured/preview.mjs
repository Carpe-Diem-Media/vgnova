// Offline previews against the reviewed snapshots. No WordPress writes.
import { readFileSync } from 'node:fs';
import { strict as assert } from 'node:assert';

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');
const heading = 'Jy stel dalk ook hierin belang…';

function product() {
    const tree = JSON.parse(read('../foundation/product.json'));
    const node = JSON.parse(read('product-124-upsells.json'));
    const anchors = tree.filter(item => item.id === 'v86bos' && item.parent === 0 && item.name === 'section');
    assert.equal(anchors.length, 1);
    assert.ok(!tree.some(item => item.id === node.id || item.name === 'product-upsells'));
    assert.equal(node.name, 'product-upsells');
    assert.equal(node.parent, 0);
    assert.equal(node.settings.type, 'upsells');
    assert.equal(node.settings.headingText, heading);
    // Keep the placement independent of the information section's visibility conditions.
    tree.splice(tree.indexOf(anchors[0]) + 1, 0, node);
    return JSON.stringify(tree, null, 2);
}

function cart() {
    const page = read('../checkout-afrikaans/cart-72.html');
    const replacement = read('cart-72-cross-sells.html').trim();
    const slot = /<!-- wp:woocommerce\/product-collection (.*?) -->(.*?)<!-- \/wp:woocommerce\/product-collection -->/gs;
    const matches = [...page.matchAll(slot)];
    assert.equal(matches.length, 1);
    const [original, attrs, contents] = matches[0];
    assert.equal(JSON.parse(attrs).collection, 'woocommerce/product-collection/cross-sells');
    const items = page.split('<!-- wp:woocommerce/cart-items-block -->')[1].split('<!-- /wp:woocommerce/cart-items-block -->')[0];
    assert.ok(items.includes(original));
    assert.ok(contents.includes(heading) && replacement.includes(heading));
    assert.match(replacement, /^<!-- wp:woocommerce\/cart-cross-sells-block -->/);
    assert.match(replacement, /<!-- wp:woocommerce\/cart-cross-sells-products-block {"columns":3} -->/);
    assert.ok(replacement.endsWith('<!-- /wp:woocommerce/cart-cross-sells-block -->'));
    return page.replace(original, replacement);
}

switch (process.argv[2]) {
    case '124': console.log(product()); break;
    case '72': process.stdout.write(cart()); break;
    case 'check':
        product();
        cart();
        console.log('Product 124 and Cart 72 placement previews passed.');
        break;
    default: throw new Error('Choose 124, 72 or check');
}
