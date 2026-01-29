<?php
/**
 * Plugin Name: Mobil Sepet Pro (Ödeme & Adres Yönetimi)
 * Description: Mobil sepet akışına sepet içeriği, üye girişi ve gelişmiş adres seçim adımları eklendi. Şehir dropdown ve telefon validation.
 * Version: 6.1
 * Author: Gemini
 */

if (!defined('ABSPATH'))
    exit;

class Mobil_Sepet_Plugin
{

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('template_redirect', [$this, 'render_mobile_pages_gate']);
        add_filter('woocommerce_is_checkout', [$this, 'force_is_checkout']);

        // AJAX İşlemleri
        add_action('wp_ajax_update_cart_qty', [$this, 'ajax_update_cart_qty']);
        add_action('wp_ajax_nopriv_update_cart_qty', [$this, 'ajax_update_cart_qty']);
        add_action('wp_ajax_remove_cart_item', [$this, 'ajax_remove_cart_item']);
        add_action('wp_ajax_nopriv_remove_cart_item', [$this, 'ajax_remove_cart_item']);
        add_action('wp_ajax_save_new_address', [$this, 'ajax_save_new_address']);
        add_action('wp_ajax_nopriv_save_new_address', [$this, 'ajax_save_new_address']);
        add_action('wp_ajax_select_address', [$this, 'ajax_select_address']);
        add_action('wp_ajax_nopriv_select_address', [$this, 'ajax_select_address']);
        add_action('wp_ajax_google_auth_login', [$this, 'ajax_google_auth_login']);
        add_action('wp_ajax_nopriv_google_auth_login', [$this, 'ajax_google_auth_login']);

        // FORCE FIELD VALUES - Ultimate fix for validation errors
        add_filter('woocommerce_checkout_get_value', [$this, 'force_checkout_field_values'], 99, 2);

        // My Account Entegrasyonu
        add_action('woocommerce_account_dashboard', [$this, 'render_my_account_addresses']);
    }

    public function add_admin_menu()
    {
        add_menu_page('Mobil Sepet Ayarları', 'Mobil Sepet', 'manage_options', 'mobil-sepet-settings', [$this, 'admin_page_contents'], 'dashicons-cart', 30);
    }

    public function register_settings()
    {
        register_setting('mobil_sepet_group', 'cakra_main_color');
        register_setting('mobil_sepet_group', 'cakra_custom_logo_url');
        register_setting('mobil_sepet_group', 'cakra_google_client_id');
        register_setting('mobil_sepet_group', 'cakra_google_client_secret');
    }

    public function admin_page_contents()
    {
        ?>
        <div class="wrap">
            <h1>Mobil Sepet Ayarları</h1>
            <form method="post" action="options.php">
                <?php settings_fields('mobil_sepet_group'); ?>
                <table class="form-table">
                    <tr>
                        <th>Özel Logo URL</th>
                        <td><input type="text" name="cakra_custom_logo_url"
                                value="<?php echo esc_attr(get_option('cakra_custom_logo_url', 'https://cakra.tr/wp-content/uploads/2024/11/2000x1000-logo.png')); ?>"
                                class="regular-text"></td>
                    </tr>
                    <tr>
                        <th>Kurumsal Renk Kodu</th>
                        <td><input type="text" name="cakra_main_color"
                                value="<?php echo esc_attr(get_option('cakra_main_color', '#4c5c51')); ?>" class="regular-text">
                        </td>
                    </tr>
                    <tr>
                        <th>Google Client ID</th>
                        <td><input type="text" name="cakra_google_client_id"
                                value="<?php echo esc_attr(get_option('cakra_google_client_id')); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th>Google Client Secret</th>
                        <td><input type="text" name="cakra_google_client_secret"
                                value="<?php echo esc_attr(get_option('cakra_google_client_secret')); ?>" class="regular-text">
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function force_checkout_field_values($value, $input)
    {
        if (wp_is_mobile()) {
            // Önce WC Customer session'dan çek (guest için)
            if (WC()->customer) {
                $getter = 'get_' . $input;
                if (method_exists(WC()->customer, $getter)) {
                    $session_val = WC()->customer->$getter();
                    if (!empty($session_val)) {
                        return $session_val;
                    }
                }
            }
            
            // Eğer giriş yapmışsa user meta'dan çek
            if (is_user_logged_in()) {
                $user_id = get_current_user_id();
                $meta_value = get_user_meta($user_id, $input, true);
                
                if (!empty($meta_value)) {
                    return $meta_value;
                }
            }
        }
        return $value;
    }

    public function render_mobile_pages_gate()
    {
        if (!wp_is_mobile() || isset($_GET['default_view']))
            return;

        if (is_cart()) {
            add_filter('woocommerce_is_checkout', '__return_true');
            if (WC()->cart) {
                WC()->cart->calculate_totals();
            }

            // Pre-populate ALL Checkout fields from User Meta before rendering
            if (WC()->customer && is_user_logged_in()) {
                $customer = WC()->customer;
                $user_id = get_current_user_id();
                
                error_log("=== PAGE LOAD - USER META ===");
                error_log("User ID: $user_id");
                error_log("Is Logged In: " . (is_user_logged_in() ? 'YES' : 'NO'));
                
                if ($user_id > 0) {
                    // Billing fields
                    $billing_first = get_user_meta($user_id, 'billing_first_name', true);
                    $billing_address = get_user_meta($user_id, 'billing_address_1', true);
                    $billing_city = get_user_meta($user_id, 'billing_city', true);
                    
                    error_log("billing_first_name from meta: $billing_first");
                    error_log("billing_address_1 from meta: $billing_address");
                    error_log("billing_city from meta: $billing_city");
                    
                    if (!empty($billing_first)) {
                        $customer->set_billing_first_name($billing_first);
                        $customer->set_billing_last_name(get_user_meta($user_id, 'billing_last_name', true));
                        $customer->set_billing_address_1($billing_address);
                        $customer->set_billing_address_2(get_user_meta($user_id, 'billing_address_2', true));
                        $customer->set_billing_city($billing_city);
                        $customer->set_billing_state(get_user_meta($user_id, 'billing_state', true));
                        $customer->set_billing_postcode(get_user_meta($user_id, 'billing_postcode', true));
                        $customer->set_billing_country(get_user_meta($user_id, 'billing_country', true) ?: 'TR');
                        $customer->set_billing_phone(get_user_meta($user_id, 'billing_phone', true));
                        $customer->set_billing_email(get_userdata($user_id)->user_email);
                        
                        // Shipping fields
                        $customer->set_shipping_first_name(get_user_meta($user_id, 'shipping_first_name', true));
                        $customer->set_shipping_last_name(get_user_meta($user_id, 'shipping_last_name', true));
                        $customer->set_shipping_address_1(get_user_meta($user_id, 'shipping_address_1', true));
                        $customer->set_shipping_address_2(get_user_meta($user_id, 'shipping_address_2', true));
                        $customer->set_shipping_city(get_user_meta($user_id, 'shipping_city', true));
                        $customer->set_shipping_state(get_user_meta($user_id, 'shipping_state', true));
                        $customer->set_shipping_postcode(get_user_meta($user_id, 'shipping_postcode', true));
                        $customer->set_shipping_country(get_user_meta($user_id, 'shipping_country', true) ?: 'TR');
                        
                        $customer->save();
                        error_log("User meta loaded to WC Session");
                    } else {
                        error_log("No billing data in user meta");
                    }
                } else {
                    error_log("User ID is 0 - guest mode");
                }
            } else {
                error_log("=== PAGE LOAD - GUEST MODE (No user meta) ===");
                if (WC()->customer) {
                    error_log("WC Session billing_first_name: " . WC()->customer->get_billing_first_name());
                    error_log("WC Session billing_city: " . WC()->customer->get_billing_city());
                }
            }

            $this->generate_mobile_cart_html();
            exit;
        }
    }

    private function generate_mobile_cart_html()
    {
        $cart = WC()->cart;
        $main_color = get_option('cakra_main_color', '#4c5c51');
        $site_logo = get_option('cakra_custom_logo_url', 'https://cakra.tr/wp-content/uploads/2024/11/2000x1000-logo.png');
        $is_user_logged_in = is_user_logged_in();
        $current_user_id = get_current_user_id();

        $google_client_id = get_option('cakra_google_client_id');

        // Determine initial step
        $init_step = 'cart';
        if (isset($_GET['step']) && $_GET['step'] == 'address') {
            $init_step = 'address';
        }


        // Toplam Hesaplamaları
        $total_inc_tax = (float) $cart->get_total('edit');
        $subtotal_inc_tax = (float) $cart->get_subtotal();
        $shipping_total = (float) $cart->get_shipping_total();
        $shipping_tax = (float) $cart->get_shipping_tax();
        $shipping_inc_tax = $shipping_total + $shipping_tax;

        // Sepet Ürünlerini Grupla (Mağaza bazlı)
        $grouped_items = [];
        foreach ($cart->get_cart() as $key => $val) {
            $_product = $val['data'];
            $vendor = get_the_author_meta('display_name', $_product->get_post()->post_author) ?: 'Çakra Aksesuar';
            $price_inc_tax = wc_get_price_including_tax($_product);
            $line_total_inc_tax = $price_inc_tax * $val['quantity'];
            $permalink = $_product->get_permalink();

            $grouped_items[$vendor][] = [
                'key' => $key,
                'name' => $_product->get_name(),
                'qty' => $val['quantity'],
                'img' => wp_get_attachment_image_src($_product->get_image_id(), 'thumbnail')[0],
                'price' => $this->format_price_tr($price_inc_tax),
                'line_total' => $this->format_price_tr($line_total_inc_tax),
                'permalink' => $permalink,
            ];
        }

        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>

        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
            <title>Sepet & Ödeme - <?php bloginfo('name'); ?></title>
            <script>
                // UNIVERSAL JS FAILSAFE - Proxy that is both an object and a function
                (function () {
                    const createNoOp = () => {
                        const noop = function () { return noop; };
                        const proxy = new Proxy(noop, {
                            get: (t, p) => {
                                // Iteration trap - Return an empty iterator
                                if (p === Symbol.iterator) {
                                    return () => [][Symbol.iterator]();
                                }
                                // Primitive conversion traps
                                if (p === Symbol.toPrimitive) return (hint) => (hint === 'number' ? 0 : '');
                                if (p === 'valueOf' || p === 'toString') return () => (typeof t === 'function' ? 'function' : '');

                                if (p === 'is_rtl' || p === 'isRTL') return false;
                                if (p === 'assets' || p === 'urls' || p === 'settings' || p === 'environmentMode') return proxy;

                                // Avoid returning proxy for other built-in symbols
                                if (typeof p === 'symbol') return undefined;

                                return proxy;
                            },
                            set: () => true,
                            apply: () => proxy,
                            construct: () => proxy
                        });
                        return proxy;
                    };

                    const universalMock = createNoOp();

                    // Apply to known problematic globals ONLY if they are undefined
                    if (typeof window.elementorFrontendConfig === 'undefined') window.elementorFrontendConfig = universalMock;
                    if (typeof window.elementorFrontend === 'undefined') window.elementorFrontend = universalMock;
                    if (typeof window.etTheme === 'undefined') window.etTheme = universalMock;

                    // Do NOT overwrite jQuery if it exists or might be loaded
                    if (typeof window.wp === 'undefined') window.wp = universalMock;

                    if (typeof window.Card !== 'function') {
                        window.Card = function () {
                            this.init = function () { return this; };
                            this.setPrice = function () { };
                        };
                    }
                })();
            </script>
            <script src="https://cdn.tailwindcss.com"></script>
            <?php if ($google_client_id): ?>
                <script src="https://accounts.google.com/gsi/client" async defer></script>
            <?php endif; ?>
            <style>
                @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap');

                body {
                    font-family: 'Inter', sans-serif;
                    background-color: #f9f9f9;
                    margin: 0;
                    overflow-x: hidden;
                }

                .bg-cakra {
                    background-color:
                        <?php echo $main_color; ?>
                    ;
                }

                .text-cakra {
                    color:
                        <?php echo $main_color; ?>
                    ;
                }

                .border-cakra {
                    border-color:
                        <?php echo $main_color; ?>
                    ;
                }

                .step-content {
                    display: none;
                }

                .step-content.active {
                    display: block;
                    animation: slideIn 0.3s ease-out;
                }

                @keyframes slideIn {
                    from {
                        opacity: 0;
                        transform: translateX(20px);
                    }

                    to {
                        opacity: 1;
                        transform: translateX(0);
                    }
                }

                .address-card.selected {
                    border-color:
                        <?php echo $main_color; ?>
                    ;
                    background-color:
                        <?php echo $main_color; ?>
                        08;
                }

                .bottom-drawer {
                    transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1);
                    transform: translateY(100%);
                }

                .bottom-drawer.open {
                    transform: translateY(0);
                }

                .overlay {
                    background: rgba(0, 0, 0, 0.6);
                    display: none;
                    opacity: 0;
                    transition: opacity 0.3s;
                }

                display: block;
                opacity: 1;
                }

                /* ========================================================
                                                                                                                                                                                                                                                                                                                   ULTRA-AGGRESSIVE CSS: Hide ALL WooCommerce Checkout Elements
                                                                                                                                                                                                                                                                                                                   Target by specific WC class names, not form structure
                                                                                                                                                                                                                                                                                                                   ======================================================== */

                /* HIDE: Login/Register Section */
                #step-address .woocommerce-form-login-toggle,
                #step-address .woocommerce-form-login,
                #step-address .login,
                #step-address .woocommerce-form-register,
                #step-address .u-column1,
                #step-address .u-column2,
                #step-address .col-1,
                #step-address .col-2 {
                    display: none !important;
                }

                /* HIDE: Billing & Shipping Details */
                #step-address .woocommerce-billing-fields,
                #step-address .woocommerce-shipping-fields,
                #step-address .woocommerce-additional-fields,
                #step-address #billing_first_name_field,
                #step-address #billing_last_name_field,
                #step-address #billing_company_field,
                #step-address #billing_country_field,
                #step-address #billing_address_1_field,
                #step-address #billing_address_2_field,
                #step-address #billing_city_field,
                #step-address #billing_state_field,
                #step-address #billing_postcode_field,
                #step-address #billing_phone_field,
                #step-address #billing_email_field,
                #step-address #ship-to-different-address,
                #step-address #customer_details,
                #step-address .col2-set,
                #step-address .woocommerce-account-fields {
                    display: none !important;
                }

                /* HIDE: Theme Shopping Cart Navigation & Header */
                #step-address .etheme-above-checkout-form,
                #step-address .cart-checkout-nav,
                #step-address .xoo-el-form-container,
                #step-address .woocommerce-form-login-toggle,
                #step-address .woocommerce-info,
                #step-address .woocommerce-form-coupon-toggle,
                #step-address .woocommerce-notices-wrapper+div,
                .etheme-above-checkout-form,
                .cart-checkout-nav {
                    display: none !important;
                }

                /* Note: Removed aggressive selectors that were hiding payment gateway form */

                /* HIDE: Order Review Table */
                #step-address .woocommerce-checkout-review-order-table,
                #step-address #order_review_heading,
                #step-address .shop_table,
                #step-address table.shop_table,
                #step-address .order-total,
                #step-address .cart-subtotal,
                #step-address .shipping,
                #step-address .woocommerce-shipping-totals {
                    display: none !important;
                }

                /* HIDE: Coupon & Messages */
                #step-address .woocommerce-form-coupon-toggle,
                #step-address .woocommerce-form-coupon,
                #step-address .woocommerce-message,
                #step-address .woocommerce-info,
                #step-address .woocommerce-error,
                #step-address .woocommerce-NoticeGroup {
                    display: none !important;
                }

                /* HIDE: Order Notes */
                #step-address #order_comments_field,
                #step-address .woocommerce-additional-fields__field-wrapper,
                #step-address .form-row.notes,
                #step-address textarea[name="order_comments"] {
                    display: none !important;
                }

                /* HIDE: Privacy Policy */
                #step-address .woocommerce-privacy-policy-text,
                #step-address .woocommerce-privacy-policy-link {
                    display: none !important;
                }

                /* HIDE: All H3 headings */
                #step-address .woocommerce h3,
                #step-address form h3,
                #step-address h3 {
                    display: none !important;
                }

                /* HIDE: Place Order Button (we use custom) - But keep .place-order visible for terms */
                #step-address #place_order {
                    display: none !important;
                }

                /* SHOW: Place-order container (has terms checkbox) but style it */
                #step-address .place-order {
                    display: block !important;
                    padding: 0 !important;
                    margin: 0 !important;
                }

                /* ==================== SHOW ONLY THESE ==================== */

                /* SHOW: Payment Section */
                #step-address #payment {
                    display: block !important;
                    background: transparent !important;
                    padding: 0 !important;
                    border: none !important;
                }

                #step-address #payment .payment_methods {
                    display: block !important;
                    border: none !important;
                    padding: 0 !important;
                    margin: 0 !important;
                    list-style: none !important;
                    background: #fff !important;
                    border-radius: 12px !important;
                    overflow: hidden !important;
                }

                #step-address #payment .payment_box {
                    display: block !important;
                    background: #fff !important;
                    padding: 16px !important;
                    border: none !important;
                }

                /* Hide payment method radio buttons (assume single method) */
                #step-address #payment .payment_methods>li>label,
                #step-address #payment .payment_methods>li>input[type="radio"] {
                    display: none !important;
                }

                /* SHOW: Terms Checkbox with styling */
                #step-address .woocommerce-terms-and-conditions-wrapper {
                    display: block !important;
                    margin-top: 16px !important;
                    padding: 16px !important;
                    background: #fff !important;
                    border-radius: 12px !important;
                }

                #step-address .form-row.terms {
                    display: flex !important;
                    align-items: flex-start !important;
                    gap: 12px !important;
                }

                #step-address input[name="terms"] {
                    display: block !important;
                    accent-color: #f97316 !important;
                    width: 22px !important;
                    height: 22px !important;
                    flex-shrink: 0 !important;
                }

                #step-address .woocommerce-terms-and-conditions-wrapper label {
                    font-size: 13px !important;
                    color: #374151 !important;
                    line-height: 1.5 !important;
                }

                /* Step 3 Background */
                #step-address {
                    background-color: #f3f4f6;
                    min-height: 100vh;
                    padding-bottom: 200px;
                }
            </style>
            <?php wp_head(); ?>
        </head>

        <body class="woocommerce woocommerce-checkout woocommerce-page">

            <!-- Header -->
            <div class="bg-white border-b sticky top-0 z-[120]">
                <div class="max-w-xl mx-auto px-4 h-16 flex items-center justify-between">
                    <button onclick="handleBack()" class="p-2 -ml-2 text-gray-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                        </svg>
                    </button>
                    <img src="<?php echo esc_url($site_logo); ?>" class="h-8 w-auto object-contain">
                    <div class="w-10 text-right">
                        <span id="step-indicator" class="text-[10px] font-black text-gray-300">1/3</span>
                    </div>
                </div>
            </div>

            <div class="max-w-xl mx-auto pb-40">

                <!-- STEP 1: SEPET -->
                <div id="step-cart" class="step-content <?php echo $init_step === 'cart' ? 'active' : ''; ?>">
                    <?php if ($cart->is_empty()): ?>
                        <div class="text-center py-20 px-6">
                            <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                <svg class="w-10 h-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" stroke-width="2" />
                                </svg>
                            </div>
                            <h2 class="text-xl font-bold text-gray-800">Sepetiniz Boş</h2>
                            <p class="text-gray-400 text-sm mt-2 mb-6">Henüz sepetinize ürün eklemediniz.</p>
                            <a href="<?php echo home_url(); ?>"
                                class="bg-cakra text-white px-8 py-3 rounded-xl font-bold inline-block">Alışverişe Başla</a>
                        </div>
                    <?php else: ?>
                        <div class="p-3 space-y-4">
                            <?php foreach ($grouped_items as $vendor => $items): ?>
                                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                                    <div class="px-4 py-3 bg-gray-50 flex items-center justify-between border-b">
                                        <span
                                            class="font-bold text-xs text-gray-600 tracking-wider uppercase"><?php echo $vendor; ?></span>
                                        <?php if ($shipping_inc_tax == 0): ?><span
                                                class="text-[10px] bg-green-100 text-green-700 px-2 py-0.5 rounded-full font-bold">Kargo
                                                Bedava</span><?php endif; ?>
                                    </div>
                                    <?php foreach ($items as $item): ?>
                                        <div class="p-4 flex gap-4 border-b last:border-0">
                                            <a href="<?php echo esc_url($item['permalink']); ?>"><img src="<?php echo $item['img']; ?>"
                                                    class="w-20 h-24 object-contain bg-gray-50 rounded-lg p-1 border border-gray-100"></a>
                                            <div class="flex-1 flex flex-col justify-between">
                                                <div class="flex justify-between items-start gap-2">
                                                    <a href="<?php echo esc_url($item['permalink']); ?>">
                                                        <p class="text-[13px] font-semibold text-gray-800 line-clamp-2">
                                                            <?php echo $item['name']; ?>
                                                        </p>
                                                    </a>
                                                    <button onclick="removeItem('<?php echo $item['key']; ?>')" class="text-gray-300"><svg
                                                            class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path
                                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                                                                stroke-width="2" />
                                                        </svg></button>
                                                </div>
                                                <div class="flex items-center justify-between mt-3">
                                                    <div class="flex items-center border rounded-lg h-8 bg-gray-50">
                                                        <button
                                                            onclick="updateQty('<?php echo $item['key']; ?>', <?php echo $item['qty'] - 1; ?>)"
                                                            class="w-8 h-full text-cakra font-bold">-</button>
                                                        <span class="w-8 text-center text-xs font-bold"><?php echo $item['qty']; ?></span>
                                                        <button
                                                            onclick="updateQty('<?php echo $item['key']; ?>', <?php echo $item['qty'] + 1; ?>)"
                                                            class="w-8 h-full text-cakra font-bold">+</button>
                                                    </div>
                                                    <div class="text-right">
                                                        <p class="text-cakra font-bold text-sm"><?php echo $item['line_total']; ?></p>
                                                        <p class="text-[10px] text-gray-400 font-medium">(Birim:
                                                            <?php echo $item['price']; ?>)
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- STEP 2: GİRİŞ / ÜYELİK -->
                <div id="step-auth" class="step-content">
                    <div class="p-8">
                        <div class="text-center mb-10">
                            <h2 class="text-2xl font-black text-gray-900 mb-2">Giriş Yap</h2>
                            <p class="text-gray-400 text-sm">Alışverişi tamamlamak için giriş yapın.</p>
                        </div>

                        <div class="space-y-4">
                            <!-- Kullanıcı Girişi -->
                            <form action="<?php echo esc_url(wp_login_url()); ?>" method="post">
                                <div>
                                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-widest ml-1">Kullanıcı
                                        Adı veya E-posta</label>
                                    <input type="text" name="log"
                                        class="w-full bg-white border border-gray-200 rounded-2xl p-4 mt-1 focus:ring-2 focus:ring-cakra outline-none transition-all"
                                        required>
                                </div>
                                <div>
                                    <label
                                        class="text-[10px] font-bold text-gray-400 uppercase tracking-widest ml-1">Şifre</label>
                                    <input type="password" name="pwd"
                                        class="w-full bg-white border border-gray-200 rounded-2xl p-4 mt-1 focus:ring-2 focus:ring-cakra outline-none transition-all"
                                        required>
                                </div>
                                <div class="flex items-center justify-between px-1">
                                    <label class="flex items-center gap-2 text-xs text-gray-500 font-medium">
                                        <input type="checkbox" name="rememberme" class="rounded text-cakra"> Beni Hatırla
                                    </label>
                                    <a href="<?php echo esc_url(wp_lostpassword_url()); ?>"
                                        class="text-xs font-bold text-cakra">Şifremi Unuttum</a>
                                </div>

                                <button type="submit"
                                    class="w-full bg-cakra text-white py-4 rounded-2xl font-black shadow-lg shadow-cakra/20 mt-4">GİRİŞ
                                    YAP</button>
                            </form>

                            <!-- Google Giriş -->
                            <?php if ($google_client_id): ?>
                                <div class="mt-4">
                                    <div id="g_id_onload" data-client_id="<?php echo esc_attr($google_client_id); ?>"
                                        data-context="signin" data-ux_mode="popup" data-callback="handleGoogleCredentialResponse"
                                        data-auto_prompt="false">
                                    </div>
                                    <div class="g_id_signin" data-type="standard" data-shape="rectangular" data-theme="outline"
                                        data-text="signin_with" data-size="large" data-logo_alignment="left" data-width="100%">
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Üye Ol -->
                            <a href="<?php echo esc_url(wp_registration_url()); ?>"
                                class="block w-full text-center text-sm font-bold text-gray-800 py-4 border border-gray-200 rounded-2xl bg-gray-50 mt-2">
                                Yeni Üyelik Oluştur
                            </a>

                            <!-- Misafir -->
                            <div class="pt-4 text-center">
                                <button onclick="goToStep('address')"
                                    class="text-xs font-bold text-gray-400 hover:text-cakra transition-colors pb-1 border-b border-transparent hover:border-cakra">
                                    Üye Olmadan Devam Et
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: ADRES SEÇİMİ -->
                <div id="step-address" class="step-content <?php echo $init_step === 'address' ? 'active' : ''; ?>">
                    <div class="p-6">
                        <?php
                        $customer_id = get_current_user_id();
                        $saved_addresses = ['shipping' => [], 'billing' => []];

                        if ($customer_id) {
                            // LOGGED IN USER: Get Address Book
                            $addr_book = get_user_meta($customer_id, 'cakra_addr_book', true) ?: [];

                            // Migration: Add phone and postcode to migration
                            if (empty($addr_book['shipping'])) {
                                $s_addr = get_user_meta($customer_id, 'shipping_address_1', true);
                                if ($s_addr) {
                                    $legacy_id = 'legacy_' . time();
                                    $addr_book['shipping'][$legacy_id] = [
                                        'id' => $legacy_id,
                                        'first_name' => get_user_meta($customer_id, 'shipping_first_name', true),
                                        'last_name' => get_user_meta($customer_id, 'shipping_last_name', true),
                                        'address_1' => get_user_meta($customer_id, 'shipping_address_1', true),
                                        'address_2' => get_user_meta($customer_id, 'shipping_address_2', true),
                                        'city' => get_user_meta($customer_id, 'shipping_city', true),
                                        'state' => get_user_meta($customer_id, 'shipping_state', true),
                                        'phone' => get_user_meta($customer_id, 'shipping_phone', true),
                                        'postcode' => get_user_meta($customer_id, 'shipping_postcode', true),
                                        'country' => 'TR'
                                    ];
                                    update_user_meta($customer_id, 'cakra_addr_book', $addr_book);
                                }
                            }

                            $current_s_addr = get_user_meta($customer_id, 'shipping_address_1', true);

                            if (!empty($addr_book['shipping'])) {
                                foreach ($addr_book['shipping'] as $id => $data) {
                                    $is_selected = ($data['address_1'] === $current_s_addr);
                                    $saved_addresses['shipping'][] = [
                                        'id' => $id,
                                        'name' => $data['first_name'] . ' ' . $data['last_name'],
                                        'detail' => $data['address_1'] . ' ' . $data['city'] . '/' . $data['state'],
                                        'selected' => $is_selected,
                                        'full_data' => $data // Pass everything (phone, postcode etc)
                                    ];
                                }
                            }
                        } else {
                            // GUEST USER: Check Session
                            if (WC()->customer) {
                                $s_first = WC()->customer->get_shipping_first_name();
                                $s_addr1 = WC()->customer->get_shipping_address_1();

                                if (!empty($s_first) && !empty($s_addr1)) {
                                    $saved_addresses['shipping'][] = [
                                        'id' => 'guest_session',
                                        'name' => $s_first . ' ' . WC()->customer->get_shipping_last_name(),
                                        'detail' => $s_addr1 . ' ' . WC()->customer->get_shipping_city() . '/' . WC()->customer->get_shipping_state(),
                                        'selected' => true // Always selected for guest single session
                                    ];
                                }
                            }
                        }
                        ?>

                        <!-- TESLİMAT ADRESİ CARD -->
                        <div class="bg-white rounded-xl p-4 border border-gray-200 shadow-sm mb-4">
                            <div class="flex items-center justify-between mb-4 border-b pb-2">
                                <h2 class="text-sm font-bold text-gray-900">Teslimat Adresi</h2>
                                <button onclick="toggleForm('shipping_new')"
                                    class="text-[10px] font-bold text-orange-500 hover:text-orange-600">Ekle/Düzenle</button>
                            </div>

                            <!-- Yeni Adres Formu (Gizli) -->
                            <div id="form-shipping_new" class="hidden bg-gray-50 border border-gray-100 rounded-lg p-3 mb-4">
                                <h4 class="font-bold text-gray-700 mb-2 text-xs">Yeni Teslimat Adresi</h4>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <input type="text" id="ship_first_name" placeholder="Ad"
                                        class="bg-white p-2 rounded border text-sm">
                                    <input type="text" id="ship_last_name" placeholder="Soyad"
                                        class="bg-white p-2 rounded border text-sm">
                                </div>
                                <input 
                                    type="<?php echo is_user_logged_in() ? 'text' : 'email'; ?>" 
                                    id="ship_address_1"
                                    name="<?php echo is_user_logged_in() ? 'address_title' : 'user_email'; ?>"
                                    autocomplete="<?php echo is_user_logged_in() ? 'off' : 'email'; ?>"
                                    placeholder="<?php echo is_user_logged_in() ? 'Adres Başlığı (Ev, İş)' : 'E-posta'; ?>"
                                    class="w-full bg-white p-2 rounded border text-sm mb-2">
                                <textarea id="ship_address_2" placeholder="Tam Adres"
                                    class="w-full bg-white p-2 rounded border text-sm h-16 mb-2"></textarea>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <select id="ship_state" class="bg-white p-2 rounded border text-sm">
                                        <option value="">Şehir Seçin</option>
                                        <option value="Adana">Adana</option>
                                        <option value="Adıyaman">Adıyaman</option>
                                        <option value="Afyonkarahisar">Afyonkarahisar</option>
                                        <option value="Ağrı">Ağrı</option>
                                        <option value="Aksaray">Aksaray</option>
                                        <option value="Amasya">Amasya</option>
                                        <option value="Ankara">Ankara</option>
                                        <option value="Antalya">Antalya</option>
                                        <option value="Ardahan">Ardahan</option>
                                        <option value="Artvin">Artvin</option>
                                        <option value="Aydın">Aydın</option>
                                        <option value="Balıkesir">Balıkesir</option>
                                        <option value="Bartın">Bartın</option>
                                        <option value="Batman">Batman</option>
                                        <option value="Bayburt">Bayburt</option>
                                        <option value="Bilecik">Bilecik</option>
                                        <option value="Bingöl">Bingöl</option>
                                        <option value="Bitlis">Bitlis</option>
                                        <option value="Bolu">Bolu</option>
                                        <option value="Burdur">Burdur</option>
                                        <option value="Bursa">Bursa</option>
                                        <option value="Çanakkale">Çanakkale</option>
                                        <option value="Çankırı">Çankırı</option>
                                        <option value="Çorum">Çorum</option>
                                        <option value="Denizli">Denizli</option>
                                        <option value="Diyarbakır">Diyarbakır</option>
                                        <option value="Düzce">Düzce</option>
                                        <option value="Edirne">Edirne</option>
                                        <option value="Elazığ">Elazığ</option>
                                        <option value="Erzincan">Erzincan</option>
                                        <option value="Erzurum">Erzurum</option>
                                        <option value="Eskişehir">Eskişehir</option>
                                        <option value="Gaziantep">Gaziantep</option>
                                        <option value="Giresun">Giresun</option>
                                        <option value="Gümüşhane">Gümüşhane</option>
                                        <option value="Hakkâri">Hakkâri</option>
                                        <option value="Hatay">Hatay</option>
                                        <option value="Iğdır">Iğdır</option>
                                        <option value="Isparta">Isparta</option>
                                        <option value="İstanbul">İstanbul</option>
                                        <option value="İzmir">İzmir</option>
                                        <option value="Kahramanmaraş">Kahramanmaraş</option>
                                        <option value="Karabük">Karabük</option>
                                        <option value="Karaman">Karaman</option>
                                        <option value="Kars">Kars</option>
                                        <option value="Kastamonu">Kastamonu</option>
                                        <option value="Kayseri">Kayseri</option>
                                        <option value="Kırıkkale">Kırıkkale</option>
                                        <option value="Kırklareli">Kırklareli</option>
                                        <option value="Kırşehir">Kırşehir</option>
                                        <option value="Kilis">Kilis</option>
                                        <option value="Kocaeli">Kocaeli</option>
                                        <option value="Konya">Konya</option>
                                        <option value="Kütahya">Kütahya</option>
                                        <option value="Malatya">Malatya</option>
                                        <option value="Manisa">Manisa</option>
                                        <option value="Mardin">Mardin</option>
                                        <option value="Mersin">Mersin</option>
                                        <option value="Muğla">Muğla</option>
                                        <option value="Muş">Muş</option>
                                        <option value="Nevşehir">Nevşehir</option>
                                        <option value="Niğde">Niğde</option>
                                        <option value="Ordu">Ordu</option>
                                        <option value="Osmaniye">Osmaniye</option>
                                        <option value="Rize">Rize</option>
                                        <option value="Sakarya">Sakarya</option>
                                        <option value="Samsun">Samsun</option>
                                        <option value="Siirt">Siirt</option>
                                        <option value="Sinop">Sinop</option>
                                        <option value="Sivas">Sivas</option>
                                        <option value="Şanlıurfa">Şanlıurfa</option>
                                        <option value="Şırnak">Şırnak</option>
                                        <option value="Tekirdağ">Tekirdağ</option>
                                        <option value="Tokat">Tokat</option>
                                        <option value="Trabzon">Trabzon</option>
                                        <option value="Tunceli">Tunceli</option>
                                        <option value="Uşak">Uşak</option>
                                        <option value="Van">Van</option>
                                        <option value="Yalova">Yalova</option>
                                        <option value="Yozgat">Yozgat</option>
                                        <option value="Zonguldak">Zonguldak</option>
                                    </select>
                                    <input type="text" id="ship_city" placeholder="İlçe"
                                        class="bg-white p-2 rounded border text-sm">
                                </div>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <input type="tel" id="ship_phone" placeholder="5XXXXXXXXX" 
                                        pattern="[0-9]{10}" 
                                        maxlength="10"
                                        title="10 haneli telefon numarası giriniz (örn: 5551234567)"
                                        class="bg-white p-2 rounded border text-sm">
                                    <input type="text" id="ship_postcode" placeholder="Posta Kodu"
                                        class="bg-white p-2 rounded border text-sm">
                                </div>
                                <button onclick="saveAddress('shipping')"
                                    class="w-full bg-orange-500 text-white py-2 rounded font-bold text-xs hover:bg-orange-600">Kaydet</button>
                            </div>

                            <?php if (empty($saved_addresses['shipping'])): ?>
                                <div class="text-center py-4 bg-gray-50 rounded-lg border border-dashed border-gray-300 mb-2">
                                    <p class="text-xs text-gray-500 mb-2">Kayıtlı adresiniz bulunmuyor.</p>
                                    <button onclick="toggleForm('shipping_new')" class="text-orange-500 text-xs font-bold">Adres
                                        Ekle</button>
                                </div>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <?php foreach ($saved_addresses['shipping'] as $addr): ?>
                                        <div onclick="selectAddress('<?php echo $addr['id']; ?>', 'shipping')"
                                            data-address='<?php echo json_encode($addr['full_data'] ?? []); ?>'
                                            class="address-card shipping-card flex items-start gap-3 p-3 border rounded-lg cursor-pointer transition-all <?php echo $addr['selected'] ? 'selected border-orange-500 ring-1 ring-orange-500 bg-orange-50/50' : 'border-gray-200 hover:border-orange-300'; ?>">
                                            <div class="mt-1">
                                                <div
                                                    class="w-4 h-4 rounded-full border border-gray-300 flex items-center justify-center <?php echo $addr['selected'] ? 'border-orange-500' : ''; ?>">
                                                    <div
                                                        class="w-2 h-2 rounded-full <?php echo $addr['selected'] ? 'bg-orange-500' : ''; ?>">
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="flex-1">
                                                <div class="flex justify-between">
                                                    <span
                                                        class="text-sm font-bold text-gray-800"><?php echo esc_html($addr['name']); ?></span>
                                                    <!-- <span class="text-[10px] text-gray-400">Düzenle</span> -->
                                                </div>
                                                <div class="text-xs text-gray-500 mt-0.5" style="line-height: 1.4;">
                                                    <?php echo esc_html($addr['detail']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- FATURA ADRESİ CARD -->
                        <div class="bg-white rounded-xl p-4 border border-gray-200 shadow-sm mb-4">
                            <!-- Header -->
                            <div class="flex items-center gap-3 cursor-pointer" onclick="toggleBillingAddress()">
                                <div class="text-orange-500" id="billing-checkbox-container">
                                    <!-- Checkbox icon simulation -->
                                    <div id="billing-checkbox-icon"
                                        class="w-5 h-5 rounded border border-orange-500 flex items-center justify-center bg-orange-500 text-white">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                                d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                </div>
                                <span class="text-sm font-medium text-gray-700">Faturamı Aynı Adrese Gönder</span>
                            </div>

                            <!-- Form will be toggleable -->
                            <div id="form-billing_new" class="hidden mt-4 pt-4 border-t">
                                <h4 class="font-bold text-gray-700 mb-2 text-xs">Fatura Adresi</h4>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <input type="text" id="bill_first_name" placeholder="Ad"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                    <input type="text" id="bill_last_name" placeholder="Soyad"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                </div>
                                <input 
                                    type="<?php echo is_user_logged_in() ? 'text' : 'email'; ?>" 
                                    id="bill_address_1"
                                    name="<?php echo is_user_logged_in() ? 'billing_address_title' : 'user_email'; ?>"
                                    autocomplete="<?php echo is_user_logged_in() ? 'off' : 'email'; ?>"
                                    placeholder="<?php echo is_user_logged_in() ? 'Fatura Adresi Başlığı' : 'E-posta'; ?>"
                                    class="w-full bg-gray-50 p-2 rounded border text-sm mb-2">
                                <textarea id="bill_address_2" placeholder="Tam Fatura Adresi"
                                    class="w-full bg-gray-50 p-2 rounded border text-sm h-16 mb-2"></textarea>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <select id="bill_state" class="bg-gray-50 p-2 rounded border text-sm">
                                        <option value="">Şehir Seçin</option>
                                        <option value="Adana">Adana</option>
                                        <option value="Adıyaman">Adıyaman</option>
                                        <option value="Afyonkarahisar">Afyonkarahisar</option>
                                        <option value="Ağrı">Ağrı</option>
                                        <option value="Aksaray">Aksaray</option>
                                        <option value="Amasya">Amasya</option>
                                        <option value="Ankara">Ankara</option>
                                        <option value="Antalya">Antalya</option>
                                        <option value="Ardahan">Ardahan</option>
                                        <option value="Artvin">Artvin</option>
                                        <option value="Aydın">Aydın</option>
                                        <option value="Balıkesir">Balıkesir</option>
                                        <option value="Bartın">Bartın</option>
                                        <option value="Batman">Batman</option>
                                        <option value="Bayburt">Bayburt</option>
                                        <option value="Bilecik">Bilecik</option>
                                        <option value="Bingöl">Bingöl</option>
                                        <option value="Bitlis">Bitlis</option>
                                        <option value="Bolu">Bolu</option>
                                        <option value="Burdur">Burdur</option>
                                        <option value="Bursa">Bursa</option>
                                        <option value="Çanakkale">Çanakkale</option>
                                        <option value="Çankırı">Çankırı</option>
                                        <option value="Çorum">Çorum</option>
                                        <option value="Denizli">Denizli</option>
                                        <option value="Diyarbakır">Diyarbakır</option>
                                        <option value="Düzce">Düzce</option>
                                        <option value="Edirne">Edirne</option>
                                        <option value="Elazığ">Elazığ</option>
                                        <option value="Erzincan">Erzincan</option>
                                        <option value="Erzurum">Erzurum</option>
                                        <option value="Eskişehir">Eskişehir</option>
                                        <option value="Gaziantep">Gaziantep</option>
                                        <option value="Giresun">Giresun</option>
                                        <option value="Gümüşhane">Gümüşhane</option>
                                        <option value="Hakkâri">Hakkâri</option>
                                        <option value="Hatay">Hatay</option>
                                        <option value="Iğdır">Iğdır</option>
                                        <option value="Isparta">Isparta</option>
                                        <option value="İstanbul">İstanbul</option>
                                        <option value="İzmir">İzmir</option>
                                        <option value="Kahramanmaraş">Kahramanmaraş</option>
                                        <option value="Karabük">Karabük</option>
                                        <option value="Karaman">Karaman</option>
                                        <option value="Kars">Kars</option>
                                        <option value="Kastamonu">Kastamonu</option>
                                        <option value="Kayseri">Kayseri</option>
                                        <option value="Kırıkkale">Kırıkkale</option>
                                        <option value="Kırklareli">Kırklareli</option>
                                        <option value="Kırşehir">Kırşehir</option>
                                        <option value="Kilis">Kilis</option>
                                        <option value="Kocaeli">Kocaeli</option>
                                        <option value="Konya">Konya</option>
                                        <option value="Kütahya">Kütahya</option>
                                        <option value="Malatya">Malatya</option>
                                        <option value="Manisa">Manisa</option>
                                        <option value="Mardin">Mardin</option>
                                        <option value="Mersin">Mersin</option>
                                        <option value="Muğla">Muğla</option>
                                        <option value="Muş">Muş</option>
                                        <option value="Nevşehir">Nevşehir</option>
                                        <option value="Niğde">Niğde</option>
                                        <option value="Ordu">Ordu</option>
                                        <option value="Osmaniye">Osmaniye</option>
                                        <option value="Rize">Rize</option>
                                        <option value="Sakarya">Sakarya</option>
                                        <option value="Samsun">Samsun</option>
                                        <option value="Siirt">Siirt</option>
                                        <option value="Sinop">Sinop</option>
                                        <option value="Sivas">Sivas</option>
                                        <option value="Şanlıurfa">Şanlıurfa</option>
                                        <option value="Şırnak">Şırnak</option>
                                        <option value="Tekirdağ">Tekirdağ</option>
                                        <option value="Tokat">Tokat</option>
                                        <option value="Trabzon">Trabzon</option>
                                        <option value="Tunceli">Tunceli</option>
                                        <option value="Uşak">Uşak</option>
                                        <option value="Van">Van</option>
                                        <option value="Yalova">Yalova</option>
                                        <option value="Yozgat">Yozgat</option>
                                        <option value="Zonguldak">Zonguldak</option>
                                    </select>
                                    <input type="text" id="bill_city" placeholder="İlçe"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                </div>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <input type="text" id="bill_tax_office" placeholder="Vergi Dairesi"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                    <input type="text" id="bill_tax_number" placeholder="Vergi No"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                </div>
                                <div class="grid grid-cols-2 gap-2 mb-2">
                                    <input type="tel" id="bill_phone" placeholder="5XXXXXXXXX"
                                        pattern="[0-9]{10}"
                                        maxlength="10"
                                        title="10 haneli telefon numarası giriniz (örn: 5551234567)"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                    <input type="text" id="bill_postcode" placeholder="Posta Kodu"
                                        class="bg-gray-50 p-2 rounded border text-sm">
                                </div>
                                <button onclick="saveAddress('billing')"
                                    class="w-full bg-gray-600 text-white py-2 rounded font-bold text-xs">Fatura Adresini
                                    Kaydet</button>
                            </div>
                            <?php
    // Fatura adreslerini de çekelim
    $saved_billing_addresses = [];
    if (!empty($addr_book['billing'])) {
        $current_b_addr = get_user_meta($user_id, 'billing_address_1', true);

        foreach ($addr_book['billing'] as $id => $data) {
            $is_selected = ($data['address_2'] === $current_b_addr);  // veya başka bir kriter
            $saved_billing_addresses[] = [
                'id'       => $id,
                'name'     => $data['first_name'] . ' ' . $data['last_name'],
                'detail'   => $data['address_2'] . ' ' . $data['city'] . '/' . $data['state'],
                'selected' => $is_selected,
                'full_data'=> $data
            ];
        }
    }
    ?>

    <?php if (empty($saved_billing_addresses)): ?>
        <div class="text-center py-4 bg-gray-50 rounded-lg border border-dashed border-gray-300 mb-2">
            <p class="text-xs text-gray-500 mb-2">Kayıtlı fatura adresiniz bulunmuyor.</p>
            <button onclick="toggleForm('billing_new')" class="text-orange-500 text-xs font-bold">Fatura Adresi Ekle</button>
        </div>
    <?php else: ?>
        <div class="space-y-2">
            <?php foreach ($saved_billing_addresses as $addr): ?>
                <div onclick="selectAddress('<?php echo $addr['id']; ?>', 'billing')"
                     data-address='<?php echo json_encode($addr['full_data']); ?>'
                     class="address-card billing-card flex items-start gap-3 p-3 border rounded-lg cursor-pointer transition-all <?php echo $addr['selected'] ? 'selected border-orange-500 ring-1 ring-orange-500 bg-orange-50/50' : 'border-gray-200 hover:border-orange-300'; ?>">
                    <!-- aynı kart yapısı, sadece class billing-card eklendi -->
                    <div class="mt-1">
                        <div class="w-4 h-4 rounded-full border border-gray-300 flex items-center justify-center <?php echo $addr['selected'] ? 'border-orange-500' : ''; ?>">
                            <div class="w-2 h-2 rounded-full <?php echo $addr['selected'] ? 'bg-orange-500' : ''; ?>"></div>
                        </div>
                    </div>
                    <div class="flex-1">
                        <div class="flex justify-between">
                            <span class="text-sm font-bold text-gray-800"><?php echo esc_html($addr['name']); ?></span>
                        </div>
                        <div class="text-xs text-gray-500 mt-0.5" style="line-height: 1.4;">
                            <?php echo esc_html($addr['detail']); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
                        </div>

                        <!-- Payment Form (Shortcode) - Address fields hidden by CSS -->
                        <div class="mt-4 bg-white rounded-xl p-4 border border-gray-200 shadow-sm">
                            <h2 class="text-sm font-bold text-gray-900 mb-4 border-b pb-2">Ödeme Seçenekleri</h2>
                            <p class="text-[11px] text-gray-400 mb-4">Lütfen ödeme yönteminizi seçin.</p>
                            <?php echo do_shortcode('[woocommerce_checkout]'); ?>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Detay Çekmecesi -->
            <div id="overlay" onclick="toggleDetails()" class="overlay fixed inset-0 z-[100]"></div>
            <div id="details-drawer"
                class="bottom-drawer fixed bottom-0 left-0 right-0 bg-white z-[105] rounded-t-[32px] p-8 pb-32 border-t shadow-2xl">
                <div class="w-12 h-1 bg-gray-100 rounded-full mx-auto mb-6"></div>
                <h3 class="font-bold text-lg mb-6 uppercase tracking-tighter">Sipariş Özeti</h3>
                <div class="space-y-4 text-sm">
                    <div class="flex justify-between"><span class="text-gray-400 font-medium">Ara Toplam (KDV
                            Dahil)</span><span class="font-bold"><?php
                            $products_total_inc_tax = $cart->get_subtotal() + $cart->get_subtotal_tax();
                            echo $this->format_price_tr($products_total_inc_tax);
                            ?></span></div>
                    <div class="flex justify-between"><span class="text-gray-400 font-medium">Kargo</span><span
                            class="font-bold text-green-600"><?php echo $shipping_inc_tax > 0 ? $this->format_price_tr($shipping_inc_tax) : 'Ücretsiz'; ?></span>
                    </div>
                    <div class="pt-6 border-t flex justify-between items-center mt-4">
                        <span class="font-black text-gray-900 text-lg uppercase">Ödenecek Tutar</span>
                        <span
                            class="text-2xl font-black text-cakra"><?php echo $this->format_price_tr($total_inc_tax); ?></span>
                    </div>
                </div>
            </div>

            <!-- Alt Aksiyon Barı (Trendyol Style) -->
            <div class="fixed bottom-0 left-0 right-0 bg-white border-t p-4 z-[110] shadow-[0_-10px_30px_rgba(0,0,0,0.05)]">
                <div class="max-w-xl mx-auto flex items-center justify-between gap-4">

                    <!-- Fiyat Alanı (Solda) -->
                    <div class="flex flex-col cursor-pointer" onclick="toggleDetails()">
                        <div class="flex items-center gap-1 text-green-600">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                            <span
                                class="text-lg font-black tracking-tighter"><?php echo $this->format_price_tr($total_inc_tax); ?></span>
                        </div>
                        <span class="text-[10px] font-bold text-gray-400 uppercase tracking-widest pl-5">TOPLAM</span>
                    </div>

                    <!-- Action Button -->
                    <button id="main-action-btn" onclick="handleMainAction()"
                        class="w-full bg-[#4c5c51] text-white py-4 rounded-xl font-bold flex items-center justify-center gap-2 shadow-lg transition-all active:scale-[0.98]">
                        <span>DEVAM ET</span>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                    </button>
                </div>
            </div>

            <script>
                const ajax_url = "<?php echo admin_url('admin-ajax.php'); ?>";
                let currentStep = '<?php echo $init_step; ?>';
                const isLoggedIn = <?php echo $is_user_logged_in ? 'true' : 'false'; ?>;
                let drawerOpen = false;

                // Google Callback
                function handleGoogleCredentialResponse(response) {
                    // Send token to backend
                    const p = new URLSearchParams();
                    p.append('action', 'google_auth_login');
                    p.append('credential', response.credential);

                    fetch(ajax_url, { method: 'POST', body: p })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success) {
                                window.location.reload();
                            } else {
                                alert('Google girişi başarısız: ' + res.data);
                            }
                        });
                }


                function updateQty(k, q) {
                    if (q < 1) return removeItem(k);
                    const p = new URLSearchParams(); p.append('action', 'update_cart_qty'); p.append('cart_key', k); p.append('qty', q);
                    fetch(ajax_url, { method: 'POST', body: p }).then(() => location.reload());
                }
                function removeItem(k) {
                    if (!confirm('Ürünü sepetten çıkarmak istiyor musunuz?')) return;
                    const p = new URLSearchParams(); p.append('action', 'remove_cart_item'); p.append('cart_key', k);
                    fetch(ajax_url, { method: 'POST', body: p }).then(() => location.reload());
                }

                function toggleDetails() {
                    drawerOpen = !drawerOpen;
                    document.getElementById('details-drawer').classList.toggle('open', drawerOpen);
                    document.getElementById('overlay').classList.toggle('active', drawerOpen);
                    document.getElementById('chevron').style.transform = drawerOpen ? 'rotate(180deg)' : 'rotate(0deg)';
                }

                function toggleForm(id) {
                    const form = document.getElementById('form-' + id);
                    if (form) {
                        form.classList.toggle('hidden');
                    }
                }

                function saveAddress(type) {
                    const prefix = (type === 'shipping') ? 'ship' : 'bill';
                    const data = new URLSearchParams();
                    data.append('action', 'save_new_address');
                    data.append('type', type);
                    
                    const firstName = document.getElementById(prefix + '_first_name').value;
                    const lastName = document.getElementById(prefix + '_last_name').value;
                    const address1 = document.getElementById(prefix + '_address_1').value;
                    const address2 = document.getElementById(prefix + '_address_2').value;
                    const city = document.getElementById(prefix + '_city').value;
                    const state = document.getElementById(prefix + '_state').value;
                    const phone = document.getElementById(prefix + '_phone').value;
                    const postcode = document.getElementById(prefix + '_postcode').value;
                    
                    data.append('first_name', firstName);
                    data.append('last_name', lastName);
                    data.append('address_1', address1);
                    data.append('address_2', address2);
                    data.append('city', city);
                    data.append('state', state);
                    data.append('phone', phone);
                    data.append('postcode', postcode);

                    let taxOffice = '', taxNumber = '';
                    if (type === 'billing') {
                        const to = document.getElementById(prefix + '_tax_office');
                        const tn = document.getElementById(prefix + '_tax_number');
                        if (to) {
                            taxOffice = to.value;
                            data.append('tax_office', taxOffice);
                        }
                        if (tn) {
                            taxNumber = tn.value;
                            data.append('tax_number', taxNumber);
                        }
                    }
                    
                    // BACKUP: localStorage'a kaydet (WC Session kaybolursa)
                    const addressData = {
                        firstName, lastName, address1, address2, city, state, phone, postcode, taxOffice, taxNumber
                    };
                    localStorage.setItem('cakra_checkout_address', JSON.stringify(addressData));
                    console.log('Address saved to localStorage');

                    fetch(ajax_url, {
                        method: 'POST',
                        body: data
                    })
                        .then(response => response.json())
                        .then(res => {
                            if (res.success) {
                                // HEM SHIPPING HEM BILLING FORMLARINI DOLDUR
                                jQuery('input[name="shipping_first_name"]').val(firstName);
                                jQuery('input[name="shipping_last_name"]').val(lastName);
                                jQuery('input[name="shipping_address_1"]').val(address2);
                                jQuery('input[name="shipping_address_2"]').val('');
                                jQuery('input[name="shipping_city"]').val(city);
                                jQuery('input[name="shipping_state"]').val(state);
                                jQuery('input[name="shipping_phone"]').val(phone);
                                jQuery('input[name="shipping_postcode"]').val(postcode);
                                jQuery('input[name="shipping_country"]').val('TR');
                                
                                jQuery('input[name="billing_first_name"]').val(firstName);
                                jQuery('input[name="billing_last_name"]').val(lastName);
                                jQuery('input[name="billing_address_1"]').val(address2);
                                jQuery('input[name="billing_address_2"]').val('');
                                jQuery('input[name="billing_city"]').val(city);
                                jQuery('input[name="billing_state"]').val(state);
                                jQuery('input[name="billing_phone"]').val(phone);
                                jQuery('input[name="billing_postcode"]').val(postcode);
                                jQuery('input[name="billing_country"]').val('TR');
                                
                                if (type === 'billing' && taxOffice) {
                                    jQuery('input[name="billing_tax_office"]').val(taxOffice);
                                }
                                if (type === 'billing' && taxNumber) {
                                    jQuery('input[name="billing_tax_number"]').val(taxNumber);
                                }
                                
                                // Direkt sayfa yenile - WC form alanları user meta'dan otomatik yüklenecek
                                const url = new URL(window.location.href);
                                url.searchParams.set('step', 'address');
                                window.location.href = url.toString();
                            } else {
                                alert('Bir hata oluştu: ' + (res.data || 'Bilinmeyen hata'));
                            }
                        })
                        .catch(err => alert('Bağlantı hatası.'));
                }

                function selectAddress(id, type) {
                    const p = new URLSearchParams();
                    p.append('action', 'select_address');
                    p.append('address_id', id);
                    p.append('type', type);

                    fetch(ajax_url, { method: 'POST', body: p })
                        .then(r => r.json())
                        .then(res => {
                            if (res.success) {
                                // Reload with step=address to stay on page
                                const url = new URL(window.location.href);
                                url.searchParams.set('step', 'address');
                                window.location.href = url.toString();
                            } else {
                                alert('Adres seçilemedi.');
                            }
                        });
                }

                function goToStep(step) {
                    document.querySelectorAll('.step-content').forEach(el => el.classList.remove('active'));
                    document.getElementById('step-' + step).classList.add('active');
                    currentStep = step;

                    const btnText = document.querySelector('#main-action-btn span');
                    const indicator = document.getElementById('step-indicator');
                    const bottomBar = document.querySelector('.fixed.bottom-0.bg-white.border-t');
                    const mainBtn = document.getElementById('main-action-btn');

                    if (step === 'address') {
                        // RE-SHOW bottom bar for payment
                        if (bottomBar) bottomBar.style.display = 'flex';
                        if (btnText) btnText.innerText = 'SİPARİŞİ ONAYLA';
                        if (indicator) indicator.innerText = '3/3';
                        if (mainBtn) {
                            // Don't force disable here, let logic decide
                            initPaymentButtonLogic(true);
                        }
                    } else if (step === 'auth') {
                        if (bottomBar) bottomBar.style.display = 'flex';
                        if (btnText) btnText.innerText = 'GİRİŞ YAPMADAN DEVAM';
                        if (indicator) indicator.innerText = '2/3';
                        if (mainBtn) mainBtn.classList.remove('opacity-50', 'pointer-events-none');
                    } else {
                        if (bottomBar) bottomBar.style.display = 'flex';
                        if (btnText) btnText.innerText = 'ONAYLA VE DEVAM ET';
                        if (indicator) indicator.innerText = '1/3';
                        if (mainBtn) mainBtn.classList.remove('opacity-50', 'pointer-events-none');
                    }
                    window.scrollTo(0, 0);
                }

                var paymentLogicInit = false;
                function initPaymentButtonLogic(force = false) {
                    if (paymentLogicInit && !force) return;

                    const updateState = () => {
                        const mainBtn = document.getElementById('main-action-btn');
                        if (!mainBtn) return;

                        if (currentStep !== 'address') {
                            mainBtn.classList.remove('opacity-50', 'pointer-events-none');
                            return;
                        }

                        // AGGRESSIVE SEARCH for any checked checkbox in the checkout form
                        const checkoutForm = document.querySelector('form.checkout');
                        let isApproved = false;

                        if (checkoutForm) {
                            const checkedCheckboxes = checkoutForm.querySelectorAll('input[type="checkbox"]:checked');
                            // If ANY checkbox is checked in the form, assume it's the terms
                            if (checkedCheckboxes.length > 0) isApproved = true;
                        }

                        if (isApproved) {
                            mainBtn.classList.remove('opacity-50', 'pointer-events-none');
                        } else {
                            mainBtn.classList.add('opacity-50', 'pointer-events-none');
                        }
                    };

                    const checkInterval = setInterval(() => {
                        const checkoutForm = document.querySelector('form.checkout');
                        if (checkoutForm) {
                            clearInterval(checkInterval);
                            paymentLogicInit = true;

                            jQuery(document.body).off('change.termsActivation').on('change.termsActivation', 'input[type="checkbox"]', updateState);
                            jQuery(document.body).on('click', '.place-order label, .terms label, [for*="terms"], [for*="sozlesme"]', () => setTimeout(updateState, 200));

                            updateState();
                        }
                    }, 1000);

                    setTimeout(() => clearInterval(checkInterval), 15000);
                    updateState();
                }

                function continueAsGuest() {
                    const email = document.getElementById('guest_email').value;
                    if (!email || !email.includes('@')) {
                        alert('Lütfen geçerli bir e-posta adresi girin.');
                        return;
                    }
                    // Populate email in WC form immediately
                    const emailField = document.querySelector('input[name="billing_email"]');
                    if (emailField) emailField.value = email;

                    goToStep('address');
                }

                // Initial trigger
                initPaymentButtonLogic();

                // Listen for WooCommerce AJAX updates
                jQuery(document.body).on('updated_checkout', function () {
                    initPaymentButtonLogic(true);
                });

                // Listen for WooCommerce Checkout Errors
                jQuery(document.body).on('checkout_error', function (e, error_message) {
                    console.error('Checkout Error:', error_message);
                    const $btn = jQuery('#main-action-btn');
                    $btn.removeClass('loading opacity-70 pointer-events-none');
                    $btn.find('span').text('TEKRAR DENE');

                    // Show error in a more visible way if possible
                    if (error_message) {
                        alert('Ödeme Hatası: ' + error_message.replace(/<[^>]+>/g, ''));
                    }
                });

                function handleMainAction() {
                    if (currentStep === 'cart') {
                        if (isLoggedIn) {
                            goToStep('address');
                        } else {
                            goToStep('auth');
                        }
                    } else if (currentStep === 'auth') {
                        goToStep('address');
                    } else if (currentStep === 'address') {
                        const $btn = jQuery('#main-action-btn');
                        if ($btn.hasClass('loading')) return;

                        $btn.addClass('loading opacity-70 pointer-events-none');
                        const textEl = $btn.find('span');
                        const originalText = textEl.text();
                        textEl.text('İŞLEM YAPILIYOR...');

                        // FINAL SYNC - Ensure hidden WC fields are filled from our custom UI
                        syncCheckoutFields();

                        // Trigger standard WC checkout submission using better trigger
                        jQuery(document.body).trigger('checkout_place_order');

                        // If trigger doesn't work (e.g. checkout.js failed), try direct submit
                        setTimeout(() => {
                            if ($btn.hasClass('loading')) {
                                jQuery('form.checkout').submit();
                            }
                        }, 500);

                        // Fallback if no redirect or error happens
                        setTimeout(() => {
                            if ($btn.hasClass('loading')) {
                                $btn.removeClass('loading opacity-70 pointer-events-none');
                                textEl.text(originalText);
                            }
                        }, 10000);
                    }
                }

                function syncCheckoutFields() {
                    console.log('Force Syncing Checkout Fields...');
                    const selectedCard = document.querySelector('.shipping-card.selected');
                    const isBillingSame = document.getElementById('form-billing_new').classList.contains('hidden');

                    // Email Sync - Guest email is in ship_address_1 field
                    let email = '';
                    if (isLoggedIn) {
                        email = "<?php echo is_user_logged_in() ? wp_get_current_user()->user_email : ''; ?>";
                    } else {
                        const guestMailInput = document.getElementById('ship_address_1');
                        if (guestMailInput && guestMailInput.value) {
                            email = guestMailInput.value;
                        }
                    }

                    if (email) {
                        jQuery('input[name="billing_email"]').val(email);
                        console.log('Synced email:', email);
                    }

                    if (selectedCard && selectedCard.dataset.address) {
                        try {
                            const addr = JSON.parse(selectedCard.dataset.address);
                            const keys = ['first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone'];

                            keys.forEach(k => {
                                jQuery('input[name="shipping_' + k + '"]').val(addr[k] || '');
                                if (isBillingSame) {
                                    jQuery('input[name="billing_' + k + '"]').val(addr[k] || '');
                                }
                            });

                            jQuery('input[name="shipping_country"], input[name="billing_country"]').val('TR');
                            if (isBillingSame) {
                                jQuery('input[name="ship_to_different_address"]').prop('checked', false);
                            } else {
                                jQuery('input[name="ship_to_different_address"]').prop('checked', true);
                            }
                        } catch (e) { console.error('Sync Error:', e); }
                    }
                    // REMOVED: jQuery('form.checkout input').trigger('change'); 
                    // Bu sonsuz döngüye neden oluyordu
                    // FORCE billing = shipping (WC bazen resetliyor)
jQuery('input[name="billing_first_name"]').val(
    jQuery('input[name="shipping_first_name"]').val()
);
jQuery('input[name="billing_last_name"]').val(
    jQuery('input[name="shipping_last_name"]').val()
);
jQuery('input[name="billing_address_1"]').val(
    jQuery('input[name="shipping_address_1"]').val()
);
jQuery('input[name="billing_city"]').val(
    jQuery('input[name="shipping_city"]').val()
);
jQuery('input[name="billing_postcode"]').val(
    jQuery('input[name="shipping_postcode"]').val()
);
jQuery('input[name="billing_phone"]').val(
    jQuery('input[name="shipping_phone"]').val()
);

                }

                // Auto-sync whenever WC refreshes the checkout fragments
                jQuery(document.body).on('updated_checkout', function () {
                    console.log('WC Checkout Updated - Re-syncing...');
                    syncCheckoutFields();
                });

                function handleBack() {
                    if (currentStep === 'address') {
                        isLoggedIn ? goToStep('cart') : goToStep('auth');
                    } else if (currentStep === 'auth') {
                        goToStep('cart');
                    } else {
                        window.history.back();
                    }
                }

                function toggleBillingAddress() {
                    const form = document.getElementById('form-billing_new');
                    const icon = document.getElementById('billing-checkbox-icon');

                    if (form.classList.contains('hidden')) {
                        // Show form -> Uncheck box
                        form.classList.remove('hidden');
                        icon.classList.remove('bg-orange-500', 'text-white', 'border-orange-500');
                        icon.classList.add('bg-white', 'text-transparent', 'border-gray-300');
                    } else {
                        // Hide form -> Check box
                        form.classList.add('hidden');
                        icon.classList.remove('bg-white', 'text-transparent', 'border-gray-300');
                        icon.classList.add('bg-orange-500', 'text-white', 'border-orange-500');
                    }
                }

                // Initialize UI state on load
                document.addEventListener('DOMContentLoaded', function () {
                    // Telefon alanlarına sadece rakam girişi
                    const phoneInputs = document.querySelectorAll('#ship_phone, #bill_phone');
                    phoneInputs.forEach(input => {
                        input.addEventListener('input', function(e) {
                            // Sadece rakamları tut
                            this.value = this.value.replace(/[^0-9]/g, '');
                            // 10 haneyi geçme
                            if (this.value.length > 10) {
                                this.value = this.value.slice(0, 10);
                            }
                        });
                        
                        // Paste event'i için
                        input.addEventListener('paste', function(e) {
                            setTimeout(() => {
                                this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
                            }, 10);
                        });
                    });
                    
                    // localStorage'dan adresi geri yükle ve WC formuna doldur
                    const savedAddress = localStorage.getItem('cakra_checkout_address');
                    if (savedAddress) {
                        try {
                            const addr = JSON.parse(savedAddress);
                            console.log('Restoring address from localStorage:', addr);
                            
                            // WooCommerce form alanlarını doldur
                            if (addr.firstName) {
                                jQuery('input[name="shipping_first_name"]').val(addr.firstName);
                                jQuery('input[name="billing_first_name"]').val(addr.firstName);
                            }
                            if (addr.lastName) {
                                jQuery('input[name="shipping_last_name"]').val(addr.lastName);
                                jQuery('input[name="billing_last_name"]').val(addr.lastName);
                            }
                            if (addr.address2) {
                                jQuery('input[name="shipping_address_1"]').val(addr.address2);
                                jQuery('input[name="billing_address_1"]').val(addr.address2);
                            }
                            if (addr.city) {
                                jQuery('input[name="shipping_city"]').val(addr.city);
                                jQuery('input[name="billing_city"]').val(addr.city);
                            }
                            if (addr.state) {
                                jQuery('input[name="shipping_state"]').val(addr.state);
                                jQuery('input[name="billing_state"]').val(addr.state);
                            }
                            if (addr.phone) {
                                jQuery('input[name="shipping_phone"]').val(addr.phone);
                                jQuery('input[name="billing_phone"]').val(addr.phone);
                            }
                            if (addr.postcode) {
                                jQuery('input[name="shipping_postcode"]').val(addr.postcode);
                                jQuery('input[name="billing_postcode"]').val(addr.postcode);
                            }
                            if (addr.address1) {
                                jQuery('input[name="billing_email"]').val(addr.address1);
                            }
                            jQuery('input[name="shipping_country"], input[name="billing_country"]').val('TR');
                            
                            console.log('Address restored to WC form from localStorage');
                        } catch (e) {
                            console.error('Error restoring address:', e);
                        }
                    }
                    
                    goToStep(currentStep);
                });
            </script>
            <?php wp_footer(); ?>
        </body>

        </html>
        <?php
    }

    public function force_is_checkout($is_checkout)
    {
        if (wp_is_mobile() && is_cart() && !isset($_GET['default_view'])) {
            return true;
        }
        return $is_checkout;
    }

    private function format_price_tr($amount)
    {
        return number_format($amount, 2, ',', '.') . ' TL';
    }

    public function ajax_update_cart_qty()
    {
        $k = $_POST['cart_key'];
        $q = (int) $_POST['qty'];
        if ($k && $q > 0) {
            WC()->cart->set_quantity($k, $q);
            wp_send_json_success();
        }
        wp_send_json_error();
    }

    public function ajax_remove_cart_item()
    {
        $k = $_POST['cart_key'];
        if ($k) {
            WC()->cart->remove_cart_item($k);
            wp_send_json_success();
        }
        wp_send_json_error();
    }

    public function ajax_save_new_address()
    {
        // Login check removed for guest support

        $user_id = get_current_user_id();
        $type = sanitize_text_field($_POST['type']);
        $prefix = ($type === 'shipping') ? 'shipping_' : 'billing_';

        $first_name = sanitize_text_field($_POST['first_name']);
        $last_name = sanitize_text_field($_POST['last_name']);
        $address_1 = sanitize_text_field($_POST['address_1']);
        $address_2 = sanitize_textarea_field($_POST['address_2']); // Detay
        $city = sanitize_text_field($_POST['city']);
        $state = sanitize_text_field($_POST['state']);
        $phone = sanitize_text_field($_POST['phone']);
        $postcode = sanitize_text_field($_POST['postcode']);
        
        error_log("=== SAVE ADDRESS DEBUG ===");
        error_log("User ID: $user_id");
        error_log("Type: $type");
        error_log("First Name: $first_name");
        error_log("Address 2: $address_2");
        error_log("City: $city");
        error_log("Is Logged In: " . (is_user_logged_in() ? 'YES' : 'NO'));

        if (empty($first_name) || empty($address_2) || empty($city)) {
        wp_send_json_error('Lütfen zorunlu alanları doldurun.');
    }

    $user_id = get_current_user_id();

    // WC Session'a her zaman hem shipping hem billing yaz (mevcut mantık korunuyor)
    if (WC()->customer) {
        $props = [
            'shipping_first_name'  => $first_name,
            'shipping_last_name'   => $last_name,
            'shipping_address_1'   => $address_2,
            'shipping_address_2'   => '',
            'shipping_city'        => $city,
            'shipping_state'       => $state,
            'shipping_phone'       => $phone,
            'shipping_postcode'    => $postcode,
            'shipping_country'     => 'TR',
            
            'billing_first_name'   => $first_name,
            'billing_last_name'    => $last_name,
            'billing_address_1'    => $address_2,
            'billing_address_2'    => '',
            'billing_city'         => $city,
            'billing_state'        => $state,
            'billing_phone'        => $phone,
            'billing_postcode'     => $postcode,
            'billing_country'      => 'TR'
        ];

        if ($user_id === 0 && is_email($address_1)) {
            $props['billing_email'] = $address_1;
        }

        WC()->customer->set_props($props);
        WC()->customer->save();
    }

    // Misafir ise burada bitir
    if ($user_id === 0 || !is_user_logged_in()) {
        wp_send_json_success();
    }

    // ────────────────────────────────────────────────
    // Giriş yapmış kullanıcı için adres defterine kaydet
    // ────────────────────────────────────────────────
    $addr_book = get_user_meta($user_id, 'cakra_addr_book', true) ?: [];

    $new_id = uniqid();

    $new_data = [
        'id'         => $new_id,
        'first_name' => $first_name,
        'last_name'  => $last_name,
        'address_1'  => $address_1,     // üye için başlık
        'address_2'  => $address_2,     // tam adres
        'city'       => $city,
        'state'      => $state,
        'phone'      => $phone,
        'postcode'   => $postcode,
        'country'    => 'TR'
    ];

    // Teslimat adresi kaydediliyorsa → aynı verilerle fatura adresini de kaydet
    if ($type === 'shipping') {
        $addr_book['shipping'][$new_id] = $new_data;
        $addr_book['billing'][$new_id]  = $new_data;   // ← BURASI EKLENDİ
    } else {
        // Fatura adresi kaydediliyorsa sadece billing'e ekle
        $addr_book['billing'][$new_id] = $new_data;
        
        // Opsiyonel: vergi dairesi & no
        if (isset($_POST['tax_office']))  $new_data['tax_office']  = sanitize_text_field($_POST['tax_office']);
        if (isset($_POST['tax_number']))  $new_data['tax_number']  = sanitize_text_field($_POST['tax_number']);
        $addr_book['billing'][$new_id] = $new_data;
    }

    update_user_meta($user_id, 'cakra_addr_book', $addr_book);

    // WC standart meta alanlarını güncelle (her iki tip için de)
    $meta_pairs = [
        'shipping' => 'shipping_',
        'billing'  => 'billing_'
    ];

    foreach ($meta_pairs as $meta_type => $prefix) {
        update_user_meta($user_id, $prefix.'first_name',  $first_name);
        update_user_meta($user_id, $prefix.'last_name',   $last_name);
        update_user_meta($user_id, $prefix.'address_1',   $address_2);
        update_user_meta($user_id, $prefix.'address_2',   '');
        update_user_meta($user_id, $prefix.'city',        $city);
        update_user_meta($user_id, $prefix.'state',       $state);
        update_user_meta($user_id, $prefix.'phone',       $phone);
        update_user_meta($user_id, $prefix.'postcode',    $postcode);
        update_user_meta($user_id, $prefix.'country',     'TR');
    }

    wp_send_json_success();
}
    public function ajax_select_address()
    {
        if (!is_user_logged_in())
            wp_send_json_error();

        $user_id = get_current_user_id();
        $addr_id = sanitize_text_field($_POST['address_id']);
        $type = sanitize_text_field($_POST['type']); // shipping or billing

        $addr_book = get_user_meta($user_id, 'cakra_addr_book', true);

        if (!$addr_book || empty($addr_book[$type][$addr_id])) {
            wp_send_json_error('Adres bulunamadı');
        }

        $data = $addr_book[$type][$addr_id];

        // HEM SHIPPING HEM BILLING İÇİN USER META GÜNCELLE
        update_user_meta($user_id, 'shipping_first_name', $data['first_name']);
        update_user_meta($user_id, 'shipping_last_name', $data['last_name']);
        update_user_meta($user_id, 'shipping_address_1', $data['address_2']);
        update_user_meta($user_id, 'shipping_address_2', '');
        update_user_meta($user_id, 'shipping_city', $data['city']);
        update_user_meta($user_id, 'shipping_state', $data['state']);
        if (isset($data['postcode']))
            update_user_meta($user_id, 'shipping_postcode', $data['postcode']);
        if (isset($data['phone']))
            update_user_meta($user_id, 'shipping_phone', $data['phone']);
        update_user_meta($user_id, 'shipping_country', 'TR');
        
        update_user_meta($user_id, 'billing_first_name', $data['first_name']);
        update_user_meta($user_id, 'billing_last_name', $data['last_name']);
        update_user_meta($user_id, 'billing_address_1', $data['address_2']);
        update_user_meta($user_id, 'billing_address_2', '');
        update_user_meta($user_id, 'billing_city', $data['city']);
        update_user_meta($user_id, 'billing_state', $data['state']);
        if (isset($data['postcode']))
            update_user_meta($user_id, 'billing_postcode', $data['postcode']);
        if (isset($data['phone']))
            update_user_meta($user_id, 'billing_phone', $data['phone']);
        update_user_meta($user_id, 'billing_country', 'TR');

        // 2. SYNC TO WC SESSION - HEM SHIPPING HEM BILLING
        if (WC()->customer) {
            $props = [
                'shipping_first_name' => $data['first_name'],
                'shipping_last_name' => $data['last_name'],
                'shipping_address_1' => $data['address_2'],
                'shipping_address_2' => '',
                'shipping_city' => $data['city'],
                'shipping_state' => $data['state'],
                'shipping_country' => 'TR',
                'billing_first_name' => $data['first_name'],
                'billing_last_name' => $data['last_name'],
                'billing_address_1' => $data['address_2'],
                'billing_address_2' => '',
                'billing_city' => $data['city'],
                'billing_state' => $data['state'],
                'billing_country' => 'TR'
            ];
            
            if (isset($data['postcode'])) {
                $props['shipping_postcode'] = $data['postcode'];
                $props['billing_postcode'] = $data['postcode'];
            }
            if (isset($data['phone'])) {
                $props['shipping_phone'] = $data['phone'];
                $props['billing_phone'] = $data['phone'];
            }

            WC()->customer->set_props($props);
            WC()->customer->save();
        }

        wp_send_json_success();
    }

    public function ajax_google_auth_login()
    {
        $credential = sanitize_text_field($_POST['credential']);
        if (empty($credential))
            wp_send_json_error('Token eksik');

        // Verify with Google
        $response = wp_remote_get('https://oauth2.googleapis.com/tokeninfo?id_token=' . $credential);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (empty($data['email']) || !empty($data['error'])) {
            wp_send_json_error('Google doğrulama hatası');
        }

        $email = $data['email'];
        $user = get_user_by('email', $email);

        if (!$user) {
            // Register new user
            $password = wp_generate_password();
            $user_id = wp_create_user($email, $password, $email);
            if (is_wp_error($user_id))
                wp_send_json_error($user_id->get_error_message());

            $user = get_user_by('id', $user_id);
            update_user_meta($user_id, 'first_name', $data['given_name']);
            update_user_meta($user_id, 'last_name', $data['family_name']);
        }

        // Login User
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID);

        wp_send_json_success();
    }

    public function render_my_account_addresses()
    {
        $user_id = get_current_user_id();
        $addr_book = get_user_meta($user_id, 'cakra_addr_book', true) ?: [];

        if (empty($addr_book))
            return;

        echo '<div class="my-account-address-book" style="margin-top:30px;">';
        echo '<h3 style="font-size:18px; font-weight:bold; margin-bottom:15px; border-bottom:1px solid #eee; padding-bottom:10px;">Kayıtlı Adres Defterim</h3>';

        foreach (['shipping' => 'Teslimat Adresleri', 'billing' => 'Fatura Adresleri'] as $type => $label) {
            if (empty($addr_book[$type]))
                continue;

            echo '<h4 style="font-size:15px; font-weight:bold; margin-top:20px; color:#555;">' . $label . '</h4>';
            echo '<div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap:15px; margin-top:10px;">';

            foreach ($addr_book[$type] as $addr) {
                echo '<div style="border:1px solid #ddd; padding:15px; border-radius:8px; background:#fff;">';
                echo '<strong>' . esc_html($addr['first_name'] . ' ' . $addr['last_name']) . '</strong><br>';
                echo '<span style="color:#777; font-size:13px;">' . esc_html($addr['address_1'] . ' ' . $addr['address_2']) . '</span><br>';
                echo '<span style="color:#777; font-size:13px;">' . esc_html($addr['city'] . ' / ' . $addr['state']) . '</span>';
                echo '</div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
}
new Mobil_Sepet_Plugin();