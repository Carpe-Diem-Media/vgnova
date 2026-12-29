import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';

const run = (...ids) => spawnSync(process.execPath, [fileURLToPath(new URL('prepare.mjs',import.meta.url)), ...ids], {encoding:'utf8'});
const bindings = [811,812,101,202,303];
for (const bad of [bindings, [811,811,101,202,303,101], [...bindings,101,101], [...bindings,0]]) {
    assert.notEqual(run(...bad).status, 0);
}
// A manifest is reviewed against inventoried WP IDs. Reject alternate spellings
// before binding any of the page, purchase or discovery identifiers.
for (const [index, alias] of [[0,'8.11e2'],[1,'0x32c'],[2,'+101'],[3,'0202'],
    [4,'303.0'],[5,' 101'],[6,'202\n'],[0,'9007199254740993']]) {
    const args = [...bindings,'101','202'];
    args[index] = alias;
    const rejected = run(...args);
    assert.notEqual(rejected.status,0,`accepted non-canonical ID: ${JSON.stringify(alias)}`);
    assert.strictEqual(rejected.stdout,'','invalid input must not emit review material');
}
const result = run(...bindings,303,101);
assert.equal(result.status,0,result.stderr);
const {pages,template,snippet} = JSON.parse(result.stdout);
assert.deepEqual(template.settings.templateConditions,[{id:'vgpair',main:'ids',ids:[811,812]}]);
assert.ok(snippet.includes('$pages = [811,812];'));
for (const [i,page] of pages.entries()) {
    assert.equal(page.status,'draft');
    assert.equal(page.requiredVisibility,'password');
    assert.equal(page.id,bindings[i]);
    const blocks = [...page.post_content.matchAll(/<!-- wp:woocommerce\/(single-product|add-to-cart-form) (\{.*?\})/g)]
        .map(match => JSON.parse(match[2]));
    assert.deepEqual(blocks.map(b => b.productId ?? b.className.split('--')[1]),[bindings[i+2],'a',bindings[i+3],'b']);
    assert.equal(page.post_content.match(/wp:woocommerce\/store-notices/g).length,1);
}
const nodes = template.content;
assert.equal(new Set(nodes.map(node=>node.id)).size,nodes.length);
for (const node of nodes) {
    assert.deepEqual(node.children,nodes.filter(child=>child.parent===node.id).map(child=>child.id));
}
assert.deepEqual(nodes.filter(n=>n.name==='post-content').map(n=>n.settings.dataSource),['editor']);
assert.equal(nodes.find(n=>n.id==='vgdisc').settings._conditions[0][0].value,'811');
assert.deepEqual(nodes.filter(n=>n.settings.hasLoop).map(n=>n.settings.query.post__in),[[303,101]]);
assert.equal(nodes.filter(n=>n.name==='product-add-to-cart').length,0);
assert.equal(nodes.find(n=>n.name==='button').settings.link.useDynamicData,'{post_url}');
console.log('Campaign package passed');
