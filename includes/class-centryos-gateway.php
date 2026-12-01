<?php
/**
 * CentryOS Payment Gateway Class
 *
 * @package CentryOS_Gateway
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class CentryOS_Gateway extends WC_Payment_Gateway {

    /**
     * Publishable key (pk_live_… / pk_test_…) for the Poket pop-up. Public by design.
     *
     * @var string
     */
    public $publishable_key = '';

    /**
     * Constructor
     */
    public function __construct() {
        $this->id = 'centryos_gateway';
        $this->method_title = __('CentryOS Payment Gateway', 'centryos-payment-gateway-for-woocommerce');
        $this->method_description = __('Accept payments via CentryOS hosted payment links.', 'centryos-payment-gateway-for-woocommerce');
        $this->has_fields = false;
        $this->supports = [ 'products', 'refunds' ];
        
        $this->init_form_fields();
        $this->init_settings();
        
        $this->title = $this->get_option('title', __('Pay with CentryOS', 'centryos-payment-gateway-for-woocommerce'));
        $this->description = $this->get_option('description', '');
        $this->client_id = $this->get_credential('client_id', 'CENTRYOS_CLIENT_ID');
        $this->secret = $this->get_credential('secret', 'CENTRYOS_API_SECRET');
        $this->webhook_secret = $this->get_credential('webhook_secret', 'CENTRYOS_WEBHOOK_SECRET');
        $this->api_url = $this->get_option('api_url', 'staging');
        $this->customer_pays = $this->get_option('customer_pays', 'yes');
        $payment_options = $this->get_option('payment_options', ['card', 'google_pay', 'apple_pay']);
        $this->payment_options = is_array($payment_options) ? $payment_options : (array) $payment_options;
        $this->hide_centry_tag = $this->get_option('hide_centry_tag', 'no');
        $this->color_default = $this->get_option('color_default', '#9333EA');
        $this->color_subdued = $this->get_option('color_subdued', '#A855F7');
        $this->color_disabled = $this->get_option('color_disabled', '#E9D5FF');
        $this->color_pale = $this->get_option('color_pale', '#F3E8FF');
        $this->checkout_mode = $this->get_option('checkout_mode', 'redirect');
        $this->publishable_key = trim((string) $this->get_option('publishable_key', ''));

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_popup_scripts']);
        // Classic checkout: set the "Place order" text just before the payment methods render,
        // so the labels are fetched on checkout pages only.
        add_action('woocommerce_review_order_before_payment', [$this, 'apply_entry_button_label']);
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankyou_page']);
        add_action('woocommerce_receipt_' . $this->id, [$this, 'receipt_page']);
        add_action('wp_ajax_centryos_check_order_status', [$this, 'ajax_check_order_status']);
        add_action('wp_ajax_nopriv_centryos_check_order_status', [$this, 'ajax_check_order_status']);
    }
    
    /**
     * Get credential from wp-config.php or settings
     */
    private function get_credential($setting_key, $constant_name) {
        if (defined($constant_name)) {
            return constant($constant_name);
        }
        return $this->get_option($setting_key, '');
    }
    
    /**
     * Initialize form fields
     */
    public function init_form_fields() {
      $this->form_fields = [
          'enabled' => [
              'title' => 'Enable/Disable',
              'type'  => 'checkbox',
              'label' => 'Enable CentryOS Payment Gateway',
              'default' => 'yes'
          ],
          'title' => [
              'title' => 'Title',
              'type'  => 'text',
              'default' => 'Pay with CentryOS'
          ],
          'description' => [
              'title' => 'Description',
              'type'  => 'textarea',
              'default' => ''
          ],
          'client_id' => [
              'title' => 'Client ID',
              'type'  => 'text',
              'default' => ''
          ],
          'publishable_key' => [
              'title' => 'Publishable Key',
              'type'  => 'text',
              'default' => '',
              'placeholder' => 'pk_live_… or pk_test_…',
              'description' => 'From your CentryOS dashboard (Developer → API Key). Safe to show in your store\'s pages. With Checkout Mode "Embedded", it opens checkout in a pop-up right on your checkout page. Add your store\'s domain under Developer → Whitelist.',
          ],
          'api_url' => [
              'title' => 'API Environment',
              'type'  => 'select',
              'options' => [
                  'staging' => 'Staging',
                  'production' => 'Production'
              ],
              'default' => 'staging',
              'description' => 'Select the API environment to use'
          ],
          'checkout_mode' => [
              'title' => 'Checkout Mode',
              'type'  => 'select',
              'options' => [
                  'redirect' => 'Redirect to CentryOS (default)',
                  'embedded' => 'Embedded (keep the buyer on your site)',
              ],
              'default' => 'redirect',
              'description' => 'Embedded keeps the buyer on your site. With a Publishable Key, checkout opens in a pop-up when they place the order; without one, it shows on the order page. Subscription orders always use the redirect.',
          ],
          'customer_pays' => [
              'title' => 'Customer Pays',
              'type'  => 'checkbox',
              'label' => 'Customer pays for processing fees',
              'default' => 'yes'
          ],
          'payment_options' => [
              'title' => 'Payment Options',
              'type'  => 'multi_checkbox',
              'description' => 'Select which payment methods customers can use at the CentryOS checkout.',
              'options' => [
                  'apple_pay'       => 'Apple Pay',
                  'card'            => 'Card',
                  'cashapp'         => 'Cash App',
                  'google_pay'      => 'Google Pay',
                  'us_bank_account' => 'Pay by Bank'
              ],
              'default' => ['card', 'google_pay', 'apple_pay']
          ],
          'hide_centry_tag' => [
              'title' => 'Hide Centry Tag',
              'type'  => 'checkbox',
              'label' => 'Hide CentryOS tag on payment page',
              'default' => 'no'
          ],
          'color_default' => [
              'title' => 'Default Color',
              'type'  => 'color',
              'default' => '#00B2A9',
              'description' => 'Default color for payment elements'
          ],
          'color_subdued' => [
              'title' => 'Subdued Color',
              'type'  => 'color',
              'default' => '#4084B5',
              'description' => 'Subdued color for payment elements'
          ],
          'color_disabled' => [
              'title' => 'Disabled Color',
              'type'  => 'color',
              'default' => '#E2F1FC',
              'description' => 'Disabled color for payment elements'
          ],
          'color_pale' => [
              'title' => 'Pale Color',
              'type'  => 'color',
              'default' => '#E4EFFA',
              'description' => 'Pale color for payment elements'
          ],
      ];
    }

    /**
     * Render a group of checkboxes for an array-valued setting.
     *
     * Custom WC_Settings_API field type `multi_checkbox`: WooCommerce calls this
     * automatically for any field whose `type` is `multi_checkbox`. Selected
     * values are stored as an array of option keys (same shape the previous
     * multiselect produced), so consumers need no changes.
     *
     * @param string $key  Field key.
     * @param array  $data Field definition.
     * @return string
     */
    public function generate_multi_checkbox_html($key, $data) {
        $field_key = $this->get_field_key($key);
        $defaults  = [
            'title'             => '',
            'description'       => '',
            'desc_tip'          => false,
            'options'           => [],
            'default'           => [],
            'disabled'          => false,
            'custom_attributes' => [],
        ];
        $data = wp_parse_args($data, $defaults);

        $selected = array_map('strval', (array) $this->get_option($key, $data['default']));

        ob_start();
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo wp_kses_post($data['title']); ?> <?php echo $this->get_tooltip_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
            </th>
            <td class="forminp">
                <fieldset>
                    <legend class="screen-reader-text"><span><?php echo wp_kses_post($data['title']); ?></span></legend>
                    <?php foreach ((array) $data['options'] as $option_key => $option_label) : ?>
                        <label style="display:block;margin-bottom:6px;">
                            <input
                                type="checkbox"
                                name="<?php echo esc_attr($field_key); ?>[]"
                                value="<?php echo esc_attr($option_key); ?>"
                                <?php checked(in_array((string) $option_key, $selected, true), true); ?>
                                <?php disabled($data['disabled'], true); ?>
                                <?php echo $this->get_custom_attribute_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                            <?php echo wp_kses_post($option_label); ?>
                        </label>
                    <?php endforeach; ?>
                    <?php echo $this->get_description_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </fieldset>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    /**
     * Sanitize a submitted `multi_checkbox` value to an array of valid option keys.
     * Unchecked groups submit nothing (WooCommerce passes null), which becomes an
     * empty array.
     *
     * @param string     $key   Field key.
     * @param array|null $value Posted value.
     * @return array
     */
    public function validate_multi_checkbox_field($key, $value) {
        $options = isset($this->form_fields[$key]['options'])
            ? array_keys($this->form_fields[$key]['options'])
            : [];

        $raw   = is_array($value) ? $value : [];
        $clean = array_map('wc_clean', $raw);

        return array_values(array_intersect($clean, $options));
    }

    
    /**
     * Process payment
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);

        $api_client = new CentryOS_API_Client($this->client_id, $this->secret, $this->api_url);
        $payload = $this->build_payload($order);

        // Poket pop-up: a short-lived, single-use session opened on the checkout page itself.
        // Subscriptions keep the hosted page: embed sessions are one-time payments only.
        $use_popup = $this->popup_enabled() && empty($payload['recurringCharge']);
        if ($use_popup) {
            $payload['embed'] = true;
        }

        $payment_url = $api_client->create_payment_link($payload);
        
        if (is_wp_error($payment_url)) {
            wc_add_notice(
                __('Payment error: ', 'centryos-payment-gateway-for-woocommerce') . $payment_url->get_error_message(),
                'error'
            );
            return ['result' => 'failure'];
        }
         
        // Add customer information as query strings
        $payment_url = $this->add_customer_query_strings($payment_url, $order);

        $session_token = $use_popup ? $api_client->get_last_payment_link_token() : '';
        if ($use_popup && $session_token !== '') {
            // Stay on the checkout page: WooCommerce (classic and Blocks) follows a `#…` redirect
            // without leaving it, and assets/js/centryos-poket-checkout.js opens the pop-up. The
            // webhook handler completes the order, as in every other mode.
            $order->update_status('pending', __('Awaiting payment via the CentryOS pop-up checkout', 'centryos-payment-gateway-for-woocommerce'));
            $order->update_meta_data('_centryos_payment_url', $payment_url);
            $order->save();

            return [
                'result'   => 'success',
                'redirect' => '#centryos-poket=' . $this->encode_popup_handoff([
                    's' => $session_token,
                    'o' => $order->get_id(),
                    'n' => wp_create_nonce('centryos_check_order_status_' . $order->get_id()),
                    'r' => $this->get_return_url($order),
                    // If the pop-up can't load, the buyer pays on the hosted page instead.
                    'p' => $payment_url,
                ]),
            ];
        }

        if ($this->checkout_mode === 'embedded') {
            // Force 'pending' so WC_Order::needs_payment() stays true and the
            // woocommerce_receipt_{$id} hook fires on the order-pay page. The
            // webhook handler progresses the order to processing/completed.
            $order->update_status('pending', __('Awaiting payment via embedded CentryOS checkout', 'centryos-payment-gateway-for-woocommerce'));
            $order->update_meta_data('_centryos_payment_url', $payment_url);
            $order->save();

            return [
                'result'   => 'success',
                'redirect' => $order->get_checkout_payment_url(true),
            ];
        }

        $order->update_status('pending', __('Awaiting payment via CentryOS', 'centryos-payment-gateway-for-woocommerce'));

        return [
            'result' => 'success',
            'redirect' => $payment_url
        ];
    }
    
    /**
     * Whether "Place order" opens the Poket pop-up: Embedded mode plus a valid publishable key.
     *
     * @return bool
     */
    /**
     * The "Place order" text in pop-up mode: the entry-button label set on the CentryOS
     * dashboard, in the store's language, else the merchant's English label. Null when none is
     * set (WooCommerce's own text stays). Cached for ten minutes.
     *
     * @return string|null
     */
    public function entry_button_label() {
        if ( ! $this->popup_enabled() ) {
            return null;
        }
        $cache_key = 'centryos_btn_labels_' . md5( $this->publishable_key . '|' . $this->api_url );
        $labels = get_transient( $cache_key );
        if ( ! is_array( $labels ) ) {
            $labels = CentryOS_API_Client::get_button_labels( $this->publishable_key, $this->api_url );
            // An empty answer is cached briefly, so a store without labels doesn't ask every time.
            set_transient( $cache_key, $labels, $labels ? 10 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
        }
        $locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
        return self::pick_button_label( $labels, [ str_replace( '_', '-', (string) $locale ) ] );
    }

    /**
     * Pick a label for the given languages, most preferred first: the exact tag (fr-CA), then
     * the plain language (fr for fr-FR), then a regional label in that language, then English.
     * Same rule as the JavaScript SDK's pickButtonLabel().
     *
     * @param array<string,string> $labels
     * @param string[]             $languages
     * @return string|null
     */
    public static function pick_button_label( $labels, $languages ) {
        $by_tag = [];
        foreach ( (array) $labels as $tag => $text ) {
            if ( is_string( $text ) && '' !== trim( $text ) ) {
                $by_tag[ strtolower( (string) $tag ) ] = trim( $text );
            }
        }
        if ( ! $by_tag ) {
            return null;
        }
        foreach ( $languages as $language ) {
            $tag = strtolower( (string) $language );
            if ( '' === $tag ) {
                continue;
            }
            $base = explode( '-', $tag )[0];
            if ( isset( $by_tag[ $tag ] ) ) {
                return $by_tag[ $tag ];
            }
            if ( isset( $by_tag[ $base ] ) ) {
                return $by_tag[ $base ];
            }
            foreach ( $by_tag as $t => $text ) {
                if ( explode( '-', $t )[0] === $base ) {
                    return $text;
                }
            }
        }
        return isset( $by_tag['en'] ) ? $by_tag['en'] : null;
    }

    /**
     * woocommerce_review_order_before_payment: use the dashboard label for "Place order" when
     * CentryOS is the chosen method (WooCommerce swaps the button text per method).
     */
    public function apply_entry_button_label() {
        $label = $this->entry_button_label();
        if ( null !== $label ) {
            $this->order_button_text = $label;
        }
    }

    public function popup_enabled() {
        return $this->checkout_mode === 'embedded'
            && (bool) preg_match('/^pk_(live|test)_[0-9A-Za-z]{32}$/', $this->publishable_key);
    }

    /**
     * The pop-up hand-off carried in the `#centryos-poket=` redirect: base64url-encoded JSON.
     *
     * @param array $data
     * @return string
     */
    private function encode_popup_handoff(array $data) {
        return rtrim(strtr(base64_encode(wp_json_encode($data)), '+/', '-_'), '=');
    }

    /**
     * Load the Poket SDK and the pop-up script on the checkout page, so Poket is ready before the
     * buyer places the order. Nothing loads anywhere else, or when the pop-up is off.
     */
    public function enqueue_popup_scripts() {
        if (!$this->popup_enabled() || 'yes' !== $this->enabled) {
            return;
        }
        if (!function_exists('is_checkout') || !is_checkout() || is_wc_endpoint_url('order-received')) {
            return;
        }

        // The SDK ships with the plugin (assets/js/poket.js, @centryos/poket-js) so stores don't
        // depend on a third-party script host.
        wp_enqueue_script(
            'centryos-poket-sdk',
            CENTRYOS_GATEWAY_PLUGIN_URL . 'assets/js/poket.js',
            [],
            CENTRYOS_GATEWAY_VERSION,
            true
        );
        wp_enqueue_script(
            'centryos-poket-checkout',
            CENTRYOS_GATEWAY_PLUGIN_URL . 'assets/js/centryos-poket-checkout.js',
            ['centryos-poket-sdk'],
            CENTRYOS_GATEWAY_VERSION,
            true
        );
        wp_localize_script('centryos-poket-checkout', 'CentryOSPoket', [
            'publishableKey' => $this->publishable_key,
            'statusEndpoint' => admin_url('admin-ajax.php'),
            'pollIntervalMs' => 1500,
            'maxWaitMs'      => 15000,
            'confirmingText' => __('Confirming your payment…', 'centryos-payment-gateway-for-woocommerce'),
        ]);
    }

    /**
     * Build payment payload
     * Do not change the payload structure
     */
    private function build_payload($order) {
        $currency = get_woocommerce_currency();

        $payload = [
            'currency' => $currency,
            'expiredAt' => gmdate('Y-m-d\TH:i:s\Z', strtotime('+1 day')),
            // translators: %s: Order number
            'name' => sprintf(__('Order #%s', 'centryos-payment-gateway-for-woocommerce'), $order->get_order_number()),
            'amount' => floatval($order->get_total()),
            'amountLocked' => true,
            'redirectTo' => $this->get_return_url($order),
            'isOpenLink' => false,
            'orderId' => (string)$order->get_id(),
            'customerPays' => ($this->customer_pays === 'yes'),
            'acceptedPaymentOptions' => $this->payment_options,
            'dataCollections' => ['Email', 'First name', 'Last name', 'Phone number'],
            'itemDeliveryAddress' => $this->build_item_delivery_address($order),
            'cartItems' => $this->build_cart_items($order, $currency),
            'brandingConfig' => [
                'hideCentryTag' => ($this->hide_centry_tag === 'yes'),
                'colors' => [
                    'default' => $this->color_default,
                    'subdued' => $this->color_subdued,
                    'disabled' => $this->color_disabled,
                    'pale' => $this->color_pale
                ]
            ]

        ];

        // When the order contains a subscription product, switch to a recurring
        // checkout. The top-level `amount` stays the full cart total (charged once
        // up front); `recurringCharge.amount` carries only the per-cycle rate so
        // renewals charge that rate and the one-time remainder is folded into the
        // first invoice by the liquidity-service.
        $subscription = $this->get_subscription_config_from_order($order);
        if ($subscription) {
            $payload['checkoutType'] = 'recurring';
            $payload['recurringCharge'] = [
                'type'            => 'subscription',
                'amount'          => $subscription['rate'],
                'startDate'       => gmdate('Y-m-d\TH:i:s\Z'),
                'interval'        => [
                    'type'  => $subscription['period'],
                    'count' => $subscription['interval'],
                ],
                'trialPeriodDays' => $subscription['trial_days'],
            ];
        }

        return $payload;
    }

    /**
     * Resolve the subscription configuration for an order, if it contains a
     * subscription product. Cart guardrails ensure at most one subscription
     * product per order, so the first match is authoritative.
     *
     * @param WC_Order $order
     * @return array|null { rate:float, period:string, interval:int, trial_days:int, product_id:int }
     */
    private function get_subscription_config_from_order($order) {
        if (!class_exists('CentryOS_Product_Subscription')) {
            return null;
        }

        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $config  = $product ? CentryOS_Product_Subscription::get_config($product) : null;
            if ($config) {
                $qty = max(1, (int) $item->get_quantity());
                return [
                    'rate'       => round($config['price'] * $qty, 2),
                    'period'     => $config['period'],
                    'interval'   => $config['interval'],
                    'trial_days' => $config['trial_days'],
                    'product_id' => $product->get_id(),
                ];
            }
        }

        return null;
    }

    /**
     * Build a comma-separated delivery address from the order's shipping address,
     * falling back to the billing address when shipping is empty.
     */
    private function build_item_delivery_address($order) {
        $type = $order->get_shipping_address_1() || $order->get_shipping_city() ? 'shipping' : 'billing';

        $parts = array_filter([
            $type === 'shipping' ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
            $type === 'shipping' ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
            $type === 'shipping' ? $order->get_shipping_city()      : $order->get_billing_city(),
            $type === 'shipping' ? $order->get_shipping_state()     : $order->get_billing_state(),
            $type === 'shipping' ? $order->get_shipping_postcode()  : $order->get_billing_postcode(),
            $type === 'shipping' ? $order->get_shipping_country()   : $order->get_billing_country(),
        ]);

        return implode(', ', $parts);
    }

    /**
     * Build cart items array from the order.
     *
     * `amount` is the full order total, so the rows sent here must add up to it: product
     * lines (with quantity), then shipping, fees and tax, and finally a rounding row if
     * per-unit rounding left the sum a cent or more off. Without these rows the checkout
     * summary shows a total larger than the items listed above it.
     */
    private function build_cart_items($order, $currency) {
        $items = [];

        foreach ($order->get_items() as $item) {
            $product     = $item->get_product();
            $quantity    = max(1, (int) $item->get_quantity());
            $line_total  = floatval($item->get_total());
            $unit_price  = $line_total / $quantity;
            $description = '';
            if ($product) {
                $description = wp_strip_all_tags($product->get_short_description());
                if ($description === '') {
                    $description = wp_strip_all_tags($product->get_description());
                }
            }
            if ($description === '') {
                $description = $item->get_name();
            }

            $items[] = [
                'name'        => $item->get_name(),
                'description' => $description,
                'qty'         => $quantity,
                'price'       => round($unit_price, 2),
                'currency'    => $currency,
            ];
        }

        // Shipping (excluding its tax, which is counted in the tax row below).
        $shipping_total = round(floatval($order->get_shipping_total()), 2);
        if ($shipping_total > 0) {
            $shipping_method = wp_strip_all_tags((string) $order->get_shipping_method());
            $items[] = $this->build_charge_row(
                __('Shipping', 'centryos-payment-gateway-for-woocommerce'),
                $shipping_method,
                $shipping_total,
                $currency
            );
        }

        // Fee lines (surcharges, or negative fees used as discounts), excluding their tax.
        foreach ($order->get_items('fee') as $fee) {
            $fee_total = round(floatval($fee->get_total()), 2);
            if ($fee_total != 0) {
                $items[] = $this->build_charge_row($fee->get_name(), '', $fee_total, $currency);
            }
        }

        // All tax on the order: products, shipping and fees.
        $tax_total = round(floatval($order->get_total_tax()), 2);
        if ($tax_total > 0) {
            $items[] = $this->build_charge_row(
                __('Tax', 'centryos-payment-gateway-for-woocommerce'),
                '',
                $tax_total,
                $currency
            );
        }

        // Unit prices are rounded to cents, so qty x unit price can drift from the order
        // total by a cent or so. Close any remaining gap so the rows always match `amount`.
        $rows_total = 0.0;
        foreach ($items as $row) {
            $rows_total += $row['qty'] * $row['price'];
        }
        $difference = round(floatval($order->get_total()) - $rows_total, 2);
        if (abs($difference) >= 0.01) {
            $items[] = $this->build_charge_row(
                __('Rounding', 'centryos-payment-gateway-for-woocommerce'),
                '',
                $difference,
                $currency
            );
        }

        return $items;
    }

    /**
     * A non-product row (shipping, fee, tax, rounding). The API requires a non-empty
     * description, so fall back to the name. Kept short: the cart is also passed to the
     * payment processor as metadata, which has a size limit.
     */
    private function build_charge_row($name, $description, $amount, $currency) {
        $description = trim((string) $description);
        return [
            'name'        => $name,
            'description' => $description !== '' ? $description : $name,
            'qty'         => 1,
            'price'       => round($amount, 2),
            'currency'    => $currency,
        ];
    }
    
    /**
     * Add customer information as query strings to payment URL
     */
    private function add_customer_query_strings($payment_url, $order) {
        // Get customer information from order
        $first_name = $order->get_billing_first_name();
        $last_name = $order->get_billing_last_name();
        $email = $order->get_billing_email();
        $phone = $order->get_billing_phone();
        $shipping_country = $order->get_shipping_country(); // ISO2 country code
        
        // Build query parameters array
        $query_params = [];
        
        if (!empty($first_name)) {
            $query_params['firstName'] = urlencode($first_name);
        }
        if (!empty($last_name)) {
            $query_params['lastName'] = urlencode($last_name);
        }
        if (!empty($email)) {
            $query_params['email'] = urlencode($email);
        }
        if (!empty($phone)) {
            $query_params['phone'] = urlencode($phone);
        }
        if (!empty($shipping_country)) {
            $query_params['shippingCountry'] = urlencode($shipping_country);
        }
        
        // Add query strings to URL
        if (!empty($query_params)) {
            $payment_url = add_query_arg($query_params, $payment_url);
        }
        
        return $payment_url;
    }
    
    /**
     * Process refund
     *
     * @param int    $order_id Order ID
     * @param float  $amount   Refund amount
     * @param string $reason   Refund reason
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function process_refund( $order_id, $amount = null, $reason = '' ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return new WP_Error( 'invalid_order', __( 'Order not found.', 'centryos-payment-gateway-for-woocommerce' ) );
        }

        // Block duplicate requests while a refund is already awaiting approval on
        // CentryOS. Authoritative guard — covers the REST API and any bypass of the
        // admin UI button-disable in CentryOS_Refund_Status.
        if ( class_exists( 'CentryOS_Refund_Status' ) && $order->get_status() === CentryOS_Refund_Status::STATUS ) {
            return new WP_Error( 'refund_pending', __( 'A refund for this order is already awaiting approval on CentryOS.', 'centryos-payment-gateway-for-woocommerce' ) );
        }

        $transaction_id = $order->get_meta( '_centryos_transaction_id' );

        if ( empty( $transaction_id ) ) {
            return new WP_Error( 'no_transaction_id', __( 'No CentryOS transaction ID found for this order.', 'centryos-payment-gateway-for-woocommerce' ) );
        }

        // CentryOS refunds the full original charge unless the request is flagged
        // partial, so tell it whenever we're refunding less than the order total.
        $order_total   = (float) $order->get_total();
        $refund_amount = (float) $amount;
        $is_partial    = $refund_amount > 0 && round( $refund_amount, 2 ) < round( $order_total, 2 );

        $api_client = new CentryOS_API_Client( $this->client_id, $this->secret, $this->api_url );
        $result     = $api_client->create_refund( $transaction_id, $amount, $reason, $is_partial );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $note = sprintf(
            // translators: 1: refund amount with currency, 2: original transaction ID
            __( 'Refund of %1$s submitted to CentryOS for transaction %2$s, pending approval.', 'centryos-payment-gateway-for-woocommerce' ),
            wc_price( $amount ),
            $transaction_id
        );

        if ( ! empty( $result['refundId'] ) ) {
            $order->add_meta_data( '_centryos_refund_id', $result['refundId'], false );
            $order->save();
            // translators: refund transaction ID returned by CentryOS
            $note .= ' ' . sprintf( __( 'Refund ID: %s', 'centryos-payment-gateway-for-woocommerce' ), $result['refundId'] );
        }

        $order->add_order_note( $note );

        return true;
    }

    /**
     * Render the embedded CentryOS checkout on the WooCommerce order-pay page.
     * Hooked into woocommerce_receipt_{$gateway_id}; only fires when checkout_mode = embedded.
     */
    public function receipt_page($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        $payment_url = $order->get_meta('_centryos_payment_url');
        if (!$payment_url) {
            echo '<p>' . esc_html__('Payment session is missing. Please return to checkout and try again.', 'centryos-payment-gateway-for-woocommerce') . '</p>';
            echo '<p><a class="button" href="' . esc_url(wc_get_checkout_url()) . '">' . esc_html__('Return to checkout', 'centryos-payment-gateway-for-woocommerce') . '</a></p>';
            return;
        }

        $scheme = wp_parse_url($payment_url, PHP_URL_SCHEME);
        $host   = wp_parse_url($payment_url, PHP_URL_HOST);
        $centryos_origin = ($scheme && $host) ? $scheme . '://' . $host : '';

        wp_enqueue_script(
            'centryos-embed',
            CENTRYOS_GATEWAY_PLUGIN_URL . 'assets/js/centryos-embed.js',
            [],
            CENTRYOS_GATEWAY_VERSION,
            true
        );

        wp_localize_script('centryos-embed', 'CentryOSEmbed', [
            'orderId'        => $order->get_id(),
            'returnUrl'      => $this->get_return_url($order),
            'statusEndpoint' => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('centryos_check_order_status_' . $order->get_id()),
            'centryosOrigin' => $centryos_origin,
            'pollIntervalMs' => 2500,
            'maxPollAttempts' => 240,
        ]);

        ?>
        <style>
            #centryos-embed-wrapper {
                width: 100%;
                max-width: 100%;
                margin: 1em 0;
                /* Clip the iframe's native scrollbar gutter (see iframe width below). */
                overflow: hidden;
            }
            #centryos-embed-frame {
                display: block;
                /* Overshoot the wrapper so the cross-origin scrollbar falls into the
                   clipped region and is hidden; content still scrolls via wheel/touch. */
                width: calc(100% + 20px);
                height: 100vh;
                /* Floor for very short viewports; vh keeps it responsive otherwise. */
                min-height: 520px;
                border: 0;
            }
        </style>
        <div id="centryos-embed-wrapper">
            <iframe id="centryos-embed-frame"
                    src="<?php echo esc_url($payment_url); ?>"
                    allow="payment *; camera *; microphone *"
                    scrolling="auto"></iframe>
        </div>
        <?php
    }

    /**
     * AJAX handler the embedded iframe polls to detect webhook-driven payment completion.
     * Returns minimal JSON: { status, paid }. No PII.
     */
    public function ajax_check_order_status() {
        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $nonce    = isset($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : '';

        if (!$order_id || !wp_verify_nonce($nonce, 'centryos_check_order_status_' . $order_id)) {
            wp_send_json_error(['message' => 'invalid_request'], 400);
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            wp_send_json_error(['message' => 'order_not_found'], 404);
        }

        wp_send_json_success([
            'status' => $order->get_status(),
            'paid'   => $order->is_paid(),
        ]);
    }

    /**
     * Thank you page
     */
    public function thankyou_page($order_id) {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        if ($order->has_status('failed')) {
            echo '<p>' . esc_html__('Your payment was not completed. Please try again or contact support.', 'centryos-payment-gateway-for-woocommerce') . '</p>';
            $this->render_pay_now_link($order);
            return;
        }

        if ($order->needs_payment()) {
            echo '<p>' . esc_html__('We have not received your payment yet. If you completed payment, you will get a confirmation email shortly. If not, you can complete it now.', 'centryos-payment-gateway-for-woocommerce') . '</p>';
            $this->render_pay_now_link($order);
            return;
        }

        echo '<p>' . esc_html__('Thank you! Your payment has been received.', 'centryos-payment-gateway-for-woocommerce') . '</p>';
    }

    private function render_pay_now_link($order) {
        echo '<p><a class="button" href="' . esc_url($order->get_checkout_payment_url()) . '">' . esc_html__('Pay now', 'centryos-payment-gateway-for-woocommerce') . '</a></p>';
    }
    
/**
     * Display payment fields
     */
    public function payment_fields() {
        if ($this->description) {
            echo wp_kses_post(wpautop(wptexturize($this->description)));
        }
    }
}