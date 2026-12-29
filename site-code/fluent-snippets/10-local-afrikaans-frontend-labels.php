<?php
if (home_url() !== 'http://localhost:10039' || (defined('REST_REQUEST') && REST_REQUEST)) return;
$course_results = wp_doing_ajax() && ($_REQUEST['action'] ?? '') === 'masteriyo_course_filter_and_sorting';
if (!$course_results && (is_admin() || wp_doing_ajax())) return;
// Local staging: translate selected server-rendered interface strings during page output.
// This does not translate JavaScript, saved content, email, or plugin configuration.
$register_labels = static function () {
    $labels_filter = static function ($translated, $text, $domain) {
    static $labels = [
        'default' => [
            'Your email address will not be published.' => 'Jou e-posadres bly privaat.',
            'Required fields are marked %s' => 'Verpligte velde word met %s aangedui',
            'Save my name, email, and website in this browser for the next time I comment.' => 'Onthou my naam, e-posadres en webwerf in hierdie blaaier vir my volgende kommentaar.',
            'Log In' => 'Teken aan', 'Password' => 'Wagwoord', 'Remember Me' => 'Onthou my', 'Username or Email Address' => 'Gebruikersnaam of e-posadres', 'Get New Password' => 'Kry nuwe wagwoord', 'Reset Password' => 'Stel wagwoord terug'],
        'woocommerce' => [
            'No products were found matching your selection.' => 'Geen produkte pas by jou keuse nie.',
            'Required' => 'Verpligtend', 'Description' => 'Beskrywing', 'Reviews (%d)' => 'Resensies (%d)',
            'Related products' => 'Verwante produkte', 'Reviews' => 'Resensies', 'Your review' => 'Jou resensie',
            'Your rating' => 'Jou gradering', 'Name' => 'Naam', 'Email' => 'E-posadres', 'Submit' => 'Dien in',
            'There are no reviews yet.' => 'Daar is nog geen resensies nie.', 'Be the first to review &ldquo;%s&rdquo;' => 'Skryf die eerste resensie oor &ldquo;%s&rdquo;',
            'Lost password' => 'Wagwoord vergeet', 'Username or email' => 'Gebruikersnaam of e-posadres',
            'Reset password' => 'Stel wagwoord terug', 'Lost your password? Please enter your username or email address. You will receive a link to create a new password via email.' => 'Wagwoord vergeet? Vul jou gebruikersnaam of e-posadres in. Jy sal ’n e-pos met ’n skakel kry om ’n nuwe wagwoord te kies.',
            'In stock' => 'In voorraad', 'Out of stock' => 'Uit voorraad', '%s quantity' => 'Hoeveelheid vir %s',
            'Rate&hellip;' => 'Gee ’n gradering&hellip;', 'Very poor' => 'Baie swak', 'Not that bad' => 'Redelik', 'Average' => 'Gemiddeld', 'Good' => 'Goed', 'Perfect' => 'Uitstekend',
            'Shop' => 'Winkel', 'Cart' => 'Mandjie', 'Checkout' => 'Betaal',
            'My account' => 'My rekening', 'Login' => 'Teken aan', 'Log in' => 'Teken aan',
            'Username or email address' => 'Gebruikersnaam of e-posadres', 'Password' => 'Wagwoord',
            'Remember me' => 'Onthou my', 'Lost your password?' => 'Wagwoord vergeet?',
            'Add to cart' => 'Voeg by mandjie', 'View cart' => 'Bekyk mandjie',
            'Product' => 'Produk', 'Price' => 'Prys', 'Quantity' => 'Hoeveelheid',
            'Subtotal' => 'Subtotaal', 'Total' => 'Totaal', 'Remove this item' => 'Verwyder hierdie item',
            'Update cart' => 'Werk mandjie by', 'Proceed to checkout' => 'Gaan voort na betaling',
            'Coupon code' => 'Koeponkode', 'Apply coupon' => 'Pas koepon toe',
            'Billing details' => 'Faktuurinligting', 'First name' => 'Naam', 'Last name' => 'Van',
            'Country / Region' => 'Land / Streek', 'Street address' => 'Straatadres',
            'Town / City' => 'Dorp / Stad', 'Phone' => 'Telefoon', 'Email address' => 'E-posadres',
            'Your order' => 'Jou bestelling', 'Place order' => 'Plaas bestelling',
            'Default sorting' => 'Verstek sortering', 'Sort by popularity' => 'Sorteer volgens gewildheid',
            'Sort by average rating' => 'Sorteer volgens gemiddelde gradering', 'Sort by latest' => 'Sorteer volgens nuutste',
            'Sort by price: low to high' => 'Sorteer volgens prys: laag na hoog',
            'Sort by price: high to low' => 'Sorteer volgens prys: hoog na laag',
            'New in store' => 'Nuut in die winkel', 'Sale' => 'Afslag', 'Product on sale' => 'Produk op uitverkoping', 'Sale!' => 'Uitverkoping!',
            'Your cart is currently empty.' => 'Jou mandjie is tans leeg.',
            'Original price was: %s.' => 'Oorspronklike prys was: %s.',
            'Current price is: %s.' => 'Huidige prys is: %s.',
        ],
        'learning-management-system' => [
            'Search for:' => 'Soek na:', 'Search' => 'Soek', 'Search courses&hellip;' => 'Soek kursusse&hellip;',
            'No courses found.' => 'Geen kursusse gevind nie.', 'Search results: &ldquo;%s&rdquo;' => 'Soekresultate vir &ldquo;%s&rdquo;',
            'Start Course' => 'Begin kursus', 'Continue Course' => 'Gaan voort', 'Resume Course' => 'Hervat kursus',
            'Select View:' => 'Kies aansig:', 'Course Catalog' => 'Kursuskatalogus',
            'Overview' => 'Oorsig', 'Buy Now' => 'Koop nou', 'Free' => 'Gratis',
            'Curriculum' => 'Kursusinhoud', 'Instructor' => 'Aanbieder',
            'Courses' => 'Kursusse', 'Course' => 'Kursus', 'Lessons' => 'Lesse', 'Lesson' => 'Les',
            'Students' => 'Studente', 'Student' => 'Student', 'Last Updated: %s' => 'Laas opgedateer: %s', 'Last Updated:' => 'Laas opgedateer:',
            'No lessons have been added yet. Check back soon.' => 'Daar is nog geen lesse bygevoeg nie. Kom kyk binnekort weer.',
        ],
        'paid-memberships-pro' => [
            'Log In' => 'Teken aan', 'Username or Email Address' => 'Gebruikersnaam of e-posadres',
            'Password' => 'Wagwoord', 'Show Password' => 'Wys wagwoord',
            'Remember Me' => 'Onthou my', 'Lost Password?' => 'Wagwoord vergeet?',
            'Please enter your username or email address. You will receive a link to create a new password via email.' => 'Vul jou gebruikersnaam of e-posadres in. Jy sal ’n e-pos met ’n skakel kry om ’n nuwe wagwoord te kies.',
            'Membership Levels' => 'Lidmaatskapvlakke', 'Lost Password' => 'Wagwoord vergeet',
            'Reset Password' => 'Stel wagwoord terug', 'Password Reset' => 'Wagwoordterugstelling',
            'Get New Password' => 'Kry nuwe wagwoord', 'New Password' => 'Nuwe wagwoord',
            'Confirm New Password' => 'Bevestig nuwe wagwoord', 'Hide Password' => 'Versteek wagwoord',
            'Check your email for a link to reset your password.' => 'Kyk in jou e-pos vir die skakel om jou wagwoord terug te stel.',
            'Unknown email address. Check again or try your username.' => 'Onbekende e-posadres. Kontroleer dit of probeer jou gebruikersnaam.',
        ],
        'bricks' => [
            'Search' => 'Soek', 'Search for:' => 'Soek vir:',
            'Skip to main content' => 'Gaan na hoofinhoud', 'Skip to footer' => 'Gaan na bladvoetskrif',
        ],
    ];
    return $labels[$domain][$text] ?? $translated;
    };
    add_filter('gettext', $labels_filter, 20, 3);
    add_action('wp_footer', static function () use ($labels_filter) {
        remove_filter('gettext', $labels_filter, 20);
    }, PHP_INT_MAX);
};
if ($course_results) {
    $register_labels();
    return;
}
add_action('wp_head', $register_labels, 0);

// WooCommerce blocks use WordPress i18n in the browser, not PHP gettext.
add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_cart') || (!is_cart() && !is_checkout())) {
        return;
    }
    wp_enqueue_script('wp-i18n');
    $translations = [
        'Your cart is currently empty!' => ['Jou mandjie is tans leeg!'],
        'Proceed to Checkout' => ['Gaan voort na betaling'],
        'Proceed to checkout' => ['Gaan voort na betaling'],
        'Cart totals' => ['Mandjietotale'],
        'Order summary' => ['Bestellingsoorsig'],
        'Shipping' => ['Aflewering'], 'Subtotal' => ['Subtotaal'], 'Total' => ['Totaal'],
        'Coupon code' => ['Koeponkode'], 'Apply' => ['Pas toe'],
        'Contact information' => ['Kontakbesonderhede'], 'Email address' => ['E-posadres'],
        'Billing address' => ['Faktuuradres'], 'Payment options' => ['Betaalopsies'],
        'Place Order' => ['Plaas bestelling'],
    ];
    wp_add_inline_script('wp-i18n', 'wp.i18n.setLocaleData(' . wp_json_encode($translations) . ', "woocommerce");', 'after');
}, 20);

// Restrict the extra labels to the two configured pages, never order endpoints.
add_action('wp', static function () {
    if (!function_exists('wc_get_page_id') || is_wc_endpoint_url() || is_admin() || wp_doing_ajax()
        || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    $page = get_queried_object_id();
    $checkout = $page === wc_get_page_id('checkout');
    if (!$page || !is_page() || (!$checkout && $page !== wc_get_page_id('cart'))) {
        return;
    }

    // WordPress creates the live-region label on DOM ready in the default JS domain.
    add_action('wp_enqueue_scripts', static function () {
        wp_add_inline_script('wp-i18n', 'wp.i18n.setLocaleData({"Notifications":["Kennisgewings"]}, "default");', 'after');
    }, 21);

    if (!$checkout) {
        return;
    }

    // The Bridge renders Tickera's owner field titles, not its localized first_name/last_name strings.
    add_filter('tcwb_checkout_fields_script_data', static function ($data) {
        foreach ($data['owner_fields'] ?? [] as $product => $fields) {
            foreach ($fields as $index => $field) {
                $label = match ([$field['field_name'] ?? '', $field['field_title'] ?? '']) {
                    ['first_name', 'First Name'] => 'Naam',
                    ['last_name', 'Last Name'] => 'Van',
                    default => null,
                };
                if ($label !== null) {
                    $data['owner_fields'][$product][$index]['field_title'] = $label;
                }
            }
        }
        return $data;
    }, 20);

    // Woo 11.3.1 queues wcSettings at priority 1. Append before the bundle reads it.
    add_action('wp_print_footer_scripts', static function () {
        wp_add_inline_script('wc-settings', <<<'JS'
(() => {
    const settings = window.wcSettings;
    if (!settings) return;
    const labels = {
        country: ['Country/Region', 'Land / Streek'],
        address_1: ['Address', 'Adres'],
        address_2: ['Apartment, suite, etc.', 'Woonstel, suite, ens.'],
        city: ['City', 'Dorp / Stad'],
        postcode: ['Postal code', 'Poskode'],
        phone: ['Phone', 'Telefoon'],
    };
    for (const [key, [original, label]] of Object.entries(labels)) {
        const field = settings.defaultFields?.[key];
        if (field?.label === original) field.label = label;
        if (field?.optionalLabel === original + ' (optional)') field.optionalLabel = label + ' (opsioneel)';
    }

    if (settings.countries?.ZA === 'South Africa') settings.countries.ZA = 'Suid-Afrika';
    const za = settings.countryData?.ZA;
    if (za?.locale?.state?.label === 'Province') za.locale.state.label = 'Provinsie';
    const provinces = {
        EC: ['Eastern Cape', 'Oos-Kaap'], FS: ['Free State', 'Vrystaat'],
        NC: ['Northern Cape', 'Noord-Kaap'], NW: ['North West', 'Noordwes'], WC: ['Western Cape', 'Wes-Kaap'],
    };
    for (const [code, [original, name]] of Object.entries(provinces)) {
        if (za?.states?.[code] === original) za.states[code] = name;
    }
})();
JS, 'before');

        // wp_localize_script prints the Bridge dictionary before its frontend script.
        wp_add_inline_script('tc_woobridge-block-frontend', <<<'JS'
if (window.tc_woobridge_block?.attendee_info === 'Attendee Info') {
    window.tc_woobridge_block.attendee_info = 'Deelnemerbesonderhede';
}
JS, 'before');
    }, 2);
});

add_filter('fluentform/rendering_field_data_input_email', function ($field, $form) {
    if (is_front_page() && (int) $form->id === 2) $field['attributes']['placeholder'] = 'Jou e-posadres';
    return $field;
}, 10, 2);
add_filter('fluentform/rendering_field_data_custom_submit_button', function ($field, $form) {
    if (is_front_page() && (int) $form->id === 2) $field['settings']['button_ui']['text'] = 'Skryf in';
    return $field;
}, 10, 2);
add_filter('render_block_woocommerce/empty-cart-block', function ($html) {
    return strtr($html, ['Your cart is currently empty!' => 'Jou mandjie is tans leeg!', 'New in store' => 'Nuut in die winkel']);
});
add_filter('the_title', function ($title, $id) {
    if (!in_the_loop() || !is_page() || (int) $id !== get_queried_object_id()) return $title;
    return ['Log In' => 'Teken aan', 'Cart' => 'Mandjie', 'Checkout' => 'Betaal', 'My account' => 'My rekening'][$title] ?? $title;
}, 10, 2);
add_filter('ngettext_woocommerce', function ($translation, $single, $plural, $count) {
    if ($plural === 'Showing all %1$d results') return $count === 1 ? 'Een resultaat' : 'Al %1$d resultate';
    return $translation;
}, 10, 4);
add_filter('language_attributes', function ($attributes) {
    return str_replace('lang="en-US"', 'lang="af-ZA"', $attributes);
});

add_filter('masteriyo_page_title', static function ($title) {
    return $title === 'Course Catalog' ? 'Kursusse' : $title;
});
add_filter('masteriyo_price_free_text', static function ($label) {
    return $label === 'Free' ? 'Gratis' : $label;
});
add_filter('document_title_parts', static function ($parts) {
    $names = ['Course Catalog' => 'Kursusse', 'Cart' => 'Mandjie', 'Checkout' => 'Betaal', 'Log In' => 'Teken aan', 'My account' => 'My rekening'];
    if (isset($parts['title'])) $parts['title'] = $names[$parts['title']] ?? $parts['title'];
    return $parts;
});
add_filter('gettext_with_context_learning-management-system', static function ($translation, $text, $context) {
    return $text === 'Search' && $context === 'submit button' ? 'Soek' : $translation;
}, 10, 3);
