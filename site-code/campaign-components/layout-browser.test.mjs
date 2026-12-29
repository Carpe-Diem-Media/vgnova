// Offline Chromium check of the generated editor markup and scoped Bricks CSS.
// No WordPress bootstrap, network, products, payment, or changes to a site.
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {mkdtempSync, readFileSync, rmSync, writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const here = name => fileURLToPath(new URL(name, import.meta.url));
const renderer = process.env.CHROME_BIN || 'google-chrome';
const run = (exe, args) => {
    const proc = spawnSync(exe, args, {encoding: 'utf8', maxBuffer: 4 * 1024 * 1024, timeout: 40000});
    if (proc.error) throw proc.error;
    assert.equal(proc.status, 0, proc.stderr);
    return proc.stdout;
};

const {pages, template, snippet} = JSON.parse(run(process.execPath, [here('prepare.mjs'), 811, 812, 101, 202, 303, 101]));
const nativeSubmit = snippet.match(/<<<'JS'\n([\s\S]*?)\n +JS, 'after'/)[1];
const sourceCss = readFileSync(here('campaign.css'), 'utf8');
assert.equal(template.content.find(x => x.id === 'vgcamp').settings._cssCustom, sourceCss);
const css = sourceCss.replaceAll('%root%', '.qualification-campaign');

// Preserve the generator's real group/panel/body wrappers. Only the server-rendered
// children need stand-ins for this geometry check; the Woo editor and cart are not simulated.
function sample(page) {
    let title = 0;
    return page.post_content
        .replace(/<!-- wp:woocommerce\/product-image [^\n]+?\/-->/g,
            '<figure data-media style="height:94px;margin:0"></figure>')
        .replace(/<!-- wp:post-title [^\n]+?\/-->/g, () =>
            '<h2>Voorbeeldproduk ' + (++title) + ' met ’n langer Afrikaanse naam</h2>')
        .replace(/<!-- wp:woocommerce\/product-price \/-->/g, '<p>R100</p>')
        .replace(/<!-- wp:woocommerce\/add-to-cart-form [^\n]+?\/-->/g,
            '<div class="c-purchase-panel__form"><form class="cart"><input type="hidden" data-vgn86-native><div class="quantity">' +
            '<button class="wc-block-components-quantity-selector__button">−</button><input type="number" value="1">' +
            '<button class="wc-block-components-quantity-selector__button wc-block-components-quantity-selector__button--plus">+</button>' +
            '<span class="action plus">+</span></div><button type="button" class="single_add_to_cart_button">Voeg by mandjie</button></form></div>');
}
const escapeScript = data => JSON.stringify(data).replaceAll('<', '\\u003c');
const frames = [
    {name:'A', page:pages[0]}, {name:'B', page:pages[1]},
    {name:'wordpress', page:pages[0], wrapped:true},
    {name:'one', page:pages[0], single:true},
    {name:'narrow', page:pages[0], frame:280},
];
const fixture = '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\'; style-src \'unsafe-inline\';">' +
    '<style>*{box-sizing:border-box}body{margin:0;font:16px/1.35 sans-serif;max-width:WIDTH_PX;--space-m:16px;--space-s:12px;--space-xs:8px;--radius-m:10px;--base-light:#ddd}' +
    'form.cart{display:grid;grid-template-columns:repeat(3,1fr)}.quantity{display:flex}.quantity input{width:44px;order:1}' +
    '.single_add_to_cart_button{min-width:200px;white-space:nowrap}' +
    'h1,h2{font-size:1.1rem}figure{background:#ddd}' + css + '</style><main>' +
    frames.map(f => '<section data-case="' + f.name + '" class="qualification-campaign" style="width:' +
        (f.frame ? f.frame + 'px' : '100%') + '"><div class="c-campaign__content">' + sample(f.page) + '</div></section>').join('') +
    '</main><aside hidden><form><button class="single_add_to_cart_button"></button></form><a class="brx_ajax_add_to_cart"></a></aside>' +
    '<pre id="receipts"></pre><script>' +
    'const bricksWooAjaxAddToCartFn={_settings:{selector:".single_add_to_cart_button, .brx_ajax_add_to_cart"}};' +
    nativeSubmit +
    'const ajax=[...document.querySelectorAll(bricksWooAjaxAddToCartFn._settings.selector)];' +
    'if(ajax.length!==2 || ajax.some(el=>!el.closest("aside")))throw Error("campaign AJAX scope");' +
    'const rows=[];for(const spec of ' + escapeScript(frames.map(({name,single,wrapped})=>({name,single,wrapped}))) + '){' +
    'const root=document.querySelector("[data-case="+spec.name+"]");const set=root.querySelector(".c-purchase-panels");' +
    // WordPress adds a group inner container when the active theme lacks layout support.
    'if(spec.wrapped){const inner=document.createElement("div");inner.className="wp-block-group__inner-container";inner.append(...set.childNodes);set.append(inner);}' +
    'if(spec.single)set.querySelectorAll(".c-purchase-panel")[1].remove();' +
    'const rect=e=>{let {x,y,width,height}=e.getBoundingClientRect();return{x,y,width,height}};' +
    'const cards=[...set.querySelectorAll(".c-purchase-panel")].map(p=>({panel:rect(p),media:rect(p.querySelector("[data-media]")),body:rect(p.querySelector(".c-purchase-panel__body"))}));' +
    'const steppers=[...set.querySelectorAll(".quantity")].every(q=>q.querySelector(".action").offsetWidth===0 && rect(q.querySelector("input")).x<rect(q.querySelector("button:last-of-type")).x);' +
    'rows.push({name:spec.name,steppers,container:rect(set),overflow:set.scrollWidth-set.clientWidth,cards})}' +
    'document.getElementById("receipts").textContent=JSON.stringify(rows);</script>';

const matches = (v, w) => Math.abs(v - w) <= 2;
const failures = [];
const dir = mkdtempSync(join(tmpdir(), 'vg-campaign-layout-'));
try {
    const html = join(dir, 'fixture.html');
    for (const width of [1440, 768, 390]) {
        // Some desktop Chromium builds impose a 500px minimum window. Pin the tested content width.
        writeFileSync(html, fixture.replace('WIDTH_PX', width + 'px'), {mode: 0o600});
        const dom = run(renderer, ['--headless', '--disable-gpu','--disable-background-networking',
            '--disable-sync','--disable-extensions','--no-first-run','--no-default-browser-check',
            '--hide-scrollbars','--host-resolver-rules=MAP * ~NOTFOUND',
            '--user-data-dir=' + join(dir, 'profile-' + width), '--window-size=' + width + ',1000',
            '--dump-dom', pathToFileURL(html).href]);
        const receipt = dom.match(/<pre id="receipts">([^<]+)<\/pre>/);
        assert.ok(receipt, 'Chromium did not execute the detached fixture');
        const rows = JSON.parse(receipt[1]);
        assert.deepEqual(rows.map(({name}) => name).sort(), ['A', 'B', 'narrow', 'one', 'wordpress'],
            width + 'px: missing, duplicate or unexpected browser scenario');
        for (const row of rows) {
            const {cards, container:c, name} = row;
            const check = (ok, reason) => { if (!ok) failures.push(width + 'px ' + name + ': ' + reason); };
            const cWidth = (name === 'narrow' ? 280 : width);
            check(matches(c.width, cWidth), 'unexpected available width: '+c.width);
            check(row.steppers, 'duplicate controls or incorrect stepper order');
            check(row.overflow <= 1, 'horizontal overflow: '+row.overflow);
            const isWide = cWidth >= 768;
            if (name === 'one') {
                check(cards.length === 1, 'one card expected');
                const {media,body}=cards[0];
                check(isWide ? media.x+media.width <= body.x+1 && matches(media.y,body.y)
                             : media.y+media.height <= body.y+1, 'single panel media/form geometry');
            } else {
                check(cards.length === 2, 'two cards expected');
                const [a,b]=cards.map(x=>x.panel);
                check(isWide ? a.x+a.width <= b.x+1 && matches(a.y,b.y) && matches(a.width,b.width)
                             : matches(a.x,b.x) && a.y+a.height <= b.y+1, 'pair must be '+(isWide?'side by side':'stacked'));
                for(const {media,body} of cards) {
                    check(media.y+media.height <= body.y+1, 'paired media should precede the form vertically');
                }
            }
        }
    }
} finally {
    rmSync(dir, {recursive:true,force:true});
}
assert.deepEqual(failures, [], 'detached campaign layout regression');
console.log('Campaign layout passed: both generated page orders, WordPress group wrapper, single control, and narrow container at 1440/768/390.');
