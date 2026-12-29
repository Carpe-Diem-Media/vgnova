const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { createHash } = require('node:crypto');
const fs = require('node:fs');
const vm = require('node:vm');

const catalogs = __dirname + '/../../checkout-afrikaans/catalogs/';
for (const page of ['cart', 'checkout']) {
    const source = 'assets/client/blocks/' + page + '-frontend.js';
    const hash = createHash('md5').update(source).digest('hex');
    const catalog = JSON.parse(fs.readFileSync(catalogs + 'woocommerce-en_US-' + hash + '.json'));
    assert.equal(catalog.source, source);
    assert.equal(catalog.domain, 'woocommerce');
    const entries = catalog.locale_data.woocommerce;
    assert.equal(entries['']['plural-forms'], 'nplurals=2; plural=(n != 1);');
    assert.deepEqual(entries['%d item'], ['%d item', '%d items']);
    const tokens = text => text.match(/%(?:\d+\$)?[ds]|<\w+\/>/g) || [];
    for (const [original, forms] of Object.entries(entries)) {
        if (original) for (const form of forms) assert.deepEqual(tokens(form), tokens(original));
    }
    if (page === 'checkout') {
        assert.deepEqual(entries['Select a %s'], ['Kies ’n %s']);
        assert.deepEqual(entries['+ Add %s'], ['+ Voeg %s by']);
        assert.equal(entries['Please enter a valid %s'][0].replace('%s', 'e-posadres'),
            'Vul asseblief ’n geldige e-posadres in');
    }
}

const names = [
    { field_name: 'first_name', field_title: 'First Name', required: true, value: 'Test' },
    { field_name: 'last_name', field_title: 'Last Name', required: false },
    { field_name: 'custom', field_title: 'First Name' },
    { field_name: 'first_name', field_title: 'Custom' },
];
const data = { owner_fields: { 41: names }, buyer_fields: names };
const settings = {
    defaultFields: {
        country: { label: 'Country/Region', required: true }, address_1: { label: 'Address' },
        address_2: { label: 'Apartment, suite, etc.', required: false },
        city: { label: 'City' }, postcode: { label: 'Postal code', validate: ['postcode'] },
        phone: { label: 'Telefoon', optionalLabel: 'Phone (optional)' }, custom: { label: 'City' },
    },
    countries: { ZA: 'South Africa', US: 'United States' },
    countryData: { ZA: { locale: { state: { label: 'Province' } }, allowShipping: true,
        states: { EC: 'Eastern Cape', FS: 'Free State', GP: 'Gauteng', NC: 'Northern Cape', NW: 'North West', WC: 'Western Cape' } } },
    billing: { country: 'ZA', state: 'WC' }, registrationRequired: false,
};
for (const mode of ['checkout', 'cart', 'other', 'endpoint', 'admin', 'ajax', 'rest', 'other-host']) {
    const [scripts, result] = JSON.parse(execFileSync('php', [__dirname + '/checkout-labels-fixture.php', mode],
        { input: JSON.stringify(data) }));
    const checkout = mode === 'checkout';
    const expected = structuredClone(settings);
    const owners = structuredClone(names);
    if (checkout) {
        owners[0].field_title = 'Naam';
        owners[1].field_title = 'Van';
        const fields = expected.defaultFields;
        fields.country.label = 'Land / Streek';
        fields.address_1.label = 'Adres';
        fields.address_2.label = 'Woonstel, suite, ens.';
        fields.city.label = 'Dorp / Stad';
        fields.postcode.label = 'Poskode';
        fields.phone.optionalLabel = 'Telefoon (opsioneel)';
        expected.countries.ZA = 'Suid-Afrika';
        expected.countryData.ZA.locale.state.label = 'Provinsie';
        expected.countryData.ZA.states = { EC: 'Oos-Kaap', FS: 'Vrystaat', GP: 'Gauteng', NC: 'Noord-Kaap', NW: 'Noordwes', WC: 'Wes-Kaap' };
    }
    assert.deepEqual(result, { owner_fields: { 41: owners }, buyer_fields: names });
    const dictionaries = {};
    const context = { fixture: structuredClone(settings), tc_woobridge_block: { attendee_info: 'Attendee Info' },
        wp: { i18n: { setLocaleData(entries, domain) { dictionaries[domain] = JSON.parse(JSON.stringify(entries)); } } } };
    context.window = context;
    for (const [handle, position, script] of scripts) {
        assert.ok(['wp-i18n', 'wc-settings', 'tc_woobridge-block-frontend'].includes(handle));
        assert.equal(position, handle === 'wp-i18n' ? 'after' : 'before');
        vm.runInNewContext(script, context);
    }
    assert.deepEqual(context.wcSettings, expected, mode);
    assert.equal(context.tc_woobridge_block.attendee_info, checkout ? 'Deelnemerbesonderhede' : 'Attendee Info');
    assert.deepEqual(dictionaries.default, checkout || mode === 'cart' ? { Notifications: ['Kennisgewings'] } : undefined);
}
console.log('Checkout labels and native field invariants passed');
