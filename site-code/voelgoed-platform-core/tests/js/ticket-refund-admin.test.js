'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const php = fs.readFileSync(path.join(__dirname, '../../../../voelgoed-platform-core/includes/Commerce/TicketRefundAdmin.php'), 'utf8');
const script = php.split("<<<'JS'\n")[1].split('\nJS);')[0];
const handlers = {};
let options = [], entered, changed;
const box = {
    on(event, ...args) { handlers[event] = args.at(-1); },
    triggerHandler(event, args) { return handlers[event]({}, ...args); },
    find(selector) {
        assert.equal(selector, '.vgpc-ticket option:selected');
        return { filter(fn) {
            const chosen = options.filter(o => fn.call(o));
            return { length: chosen.length, val: () => chosen[0]?.value };
        } };
    },
};
function jQuery(target) {
    if (typeof target === 'function') return target(jQuery);
    if (target === '#woocommerce-order-items') return box;
    return { closest(row) {
        assert.equal(row, 'tr.item');
        return { find(field) {
            assert.equal(field, 'input.refund_line_total');
            return { val(value) { entered = value; return { trigger(event) { changed = event; } }; } };
        } };
    } };
}
vm.runInNewContext(script, { jQuery, woocommerce_admin: { mon_decimal_point: ',' } });
for (const [values, token] of [
    [[], ''], [['', 'cancel:102:abc'], 'cancel:102:abc'], [['credit:101:def'], 'credit:101:def'],
    [['cancel:102:abc', 'credit:101:def'], 'multiple'],
]) {
    options = values.map(value => ({ value }));
    const data = { action: 'woocommerce_refund_line_items', line_item_qtys: '{"11":0}' };
    const result = box.triggerHandler('woocommerce_order_meta_box_do_refund_ajax_data', [data]);
    assert.deepEqual(result, { action: data.action, line_item_qtys: '{"11":0}', vgpc_ticket: token });
}
for (const [amount, expected] of [['400.00', '400,00'], ['', '']]) {
    handlers.change.call({ selectedOptions: [{ dataset: { amount } }] });
    assert.equal(entered, expected);
    assert.equal(changed, 'change');
}
console.log('Woo refund selection and amount checks passed.');
