// Offline only. Emit review material, never write to WordPress.
import {readFileSync} from 'node:fs';
const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');
const rawIds = process.argv.slice(2);
const ids = rawIds.map(Number);
const [a, b, simple, variable, second, ...cards] = ids;
if (!cards.length || cards.length > 4 || ids.some((id, i) => !Number.isSafeInteger(id) || id <= 0 || String(id) !== rawIds[i])
    || new Set(ids.slice(0, 5)).size !== 5 || new Set(cards).size !== cards.length
    || cards.includes(a) || cards.includes(b)) {
    throw Error('Expected two distinct page IDs, three distinct product IDs (S1 V1 S2) and 1–4 discovery IDs, each written in canonical positive decimal notation');
}

function panel(productId, slot) {
    const guidance = productId === variable ? `<!-- wp:paragraph {"className":"c-purchase-panel__prompt"} -->
<p class="c-purchase-panel__prompt">Kies ’n opsie om voorraad te sien</p>
<!-- /wp:paragraph -->

` : '';
    return `<!-- wp:woocommerce/single-product {"productId":${productId},"className":"c-purchase-panel"} -->
<div class="wp-block-woocommerce-single-product woocommerce c-purchase-panel"><!-- wp:woocommerce/product-image {"showProductLink":false,"scale":"contain"} /-->

<!-- wp:group {"className":"c-purchase-panel__body"} -->
<div class="wp-block-group c-purchase-panel__body"><!-- wp:post-title {"level":2,"isLink":true} /-->

<!-- wp:woocommerce/product-summary /-->

<!-- wp:woocommerce/product-price /-->

${guidance}<!-- wp:woocommerce/add-to-cart-form {"quantitySelectorStyle":"stepper","className":"c-purchase-panel__form c-purchase-panel__form\\u002d\\u002d${slot}"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:woocommerce/single-product -->`;
}

function page(id, title, first, last) {
    return {id, title, status:'draft', requiredVisibility:'password', post_content:
`<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">${title}</h1>
<!-- /wp:heading -->

<!-- wp:woocommerce/store-notices /-->

<!-- wp:group {"className":"c-purchase-panels"} -->
<div class="wp-block-group c-purchase-panels">${panel(first,'a')}

${panel(last,'b')}</div>
<!-- /wp:group -->`};
}

const content = [];
function element(id, name, parent, classes, settings = {}) {
    if (parent) content.find(node => node.id === parent).children.push(id);
    content.push({id, name, parent, children:[], settings:{_cssClasses:classes, ...settings}});
}
const condition = (id, key, value) => [[{id, key, compare:'==', value:String(value)}]];
element('vgcamp','section',0,'c-campaign',{_cssCustom:read('campaign.css')});
element('vgbody','container','vgcamp','c-campaign__content');
element('vgpost','post-content','vgbody','c-campaign__editor',{dataSource:'editor'});
element('vgdisc','block','vgbody','c-discovery',{_conditions:condition('vgshow','post_id',a)});
element('vghead','heading','vgdisc','c-discovery__heading',{tag:'h2',text:'Ontdek meer produkte'});
element('vggrid','block','vgdisc','c-discovery__grid');
element('vgcard','block','vggrid','product-card c-discovery__card',{
    tag:'article', hasLoop:true, query:{objectType:'post',post_type:['product'],post_status:['publish'],
        post__in:cards, posts_per_page:cards.length, orderby:['post__in'], no_found_rows:true}
});
element('vgimag','image','vgcard','product-card__image',{image:{useDynamicData:'{featured_image}',size:'medium'}});
element('vginfo','block','vgcard','product-card__info');
element('vgtype','text-basic','vginfo','product-card__type',{text:'Keuse van opsies',_conditions:condition('vgvari','woo_product_type','variable')});
element('vgitem','text-basic','vginfo','product-card__type',{text:'Produk',_conditions:condition('vgsimp','woo_product_type','simple')});
element('vgtitl','heading','vginfo','product-card__title',{tag:'h3',text:'{post_title}'});
element('vgcost','block','vginfo','product-card__price-row');
element('vgpric','text-basic','vgcost','product-card__price',{text:'{woo_product_price}'});
element('vgsale','text-basic','vgcost','product-card__sale',{text:'Afslag',_conditions:condition('vgdeal','woo_product_sale',1)});
element('vgstok','text-basic','vginfo','product-card__stock',{text:'Uit voorraad',_conditions:condition('vgzero','woo_product_stock_status','outofstock')});
element('vglink','button','vginfo','product-card__btn',{text:'Bekyk produk',link:{type:'meta',useDynamicData:'{post_url}'},
    _attributes:[{id:'vgname',name:'aria-label',value:'Bekyk produk – {post_title}'}]});

const snippet = read('../fluent-snippets/vgn86-campaign-form-isolation.php')
    .replace('[] /* campaign page IDs */',JSON.stringify([a,b]));
const template = {title:'VGN-86 Campaign',type:'single',status:'draft',
    settings:{templateConditions:[{id:'vgpair',main:'ids',ids:[a,b]}]}, content};
console.log(JSON.stringify({pages:[page(a,'VGN-86 · Veldtog A',simple,variable),
    page(b,'VGN-86 · Veldtog B',variable,second)],template,snippet},null,2));
