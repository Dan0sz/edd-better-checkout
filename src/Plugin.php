<?php
/**
 * @package Daan\EDDBetterCheckout
 * @author  Daan van den Bergh
 * @url https://daan.dev
 * @license MIT
 */

namespace Daan\EDD\BetterCheckout;

use Daan\Theme\LatestPosts;

class Plugin {
    /**
     * List of translateable texts that should be rewritten.
     * Format: Rewritten text => Text to be translated.
     */
    const DAAN_BETTER_CHECKOUT_REWRITE_TEXT_FIELDS = [
            'An account associated with this email address has already been registered. Please <a href="/account/">login</a> to complete your purchase. <a href="/wp-login.php?action=lostpassword">Lost your password</a>?'          => 'You must be logged in to purchase a subscription',
            'A pending order associated with this email address has been found. Please login to your account. If you don\'t have an account, please <a href="/wp-login.php?action=register">create an account</a> before proceeding.' => 'To complete this payment, please login to your account.',
            'The EU VAT Validation service seems to be down. Please try again in a few hours or deduct the calculated VAT from your next VAT declaration using the invoice you\'ll receive upon purchase.'                            => 'We\'re having trouble checking your VAT number. Please try again or contact our support team.',
            'The EU VAT Validation service seems to be overloaded at the moment. Please try again in a few seconds and keep trying. It\'ll work eventually.'                                                                          => 'We\'re having trouble checking your VAT number. The VIES service is unreachable.',
            'Enter a valid VAT number (starting with a 2 letter country code) to reverse charge EU VAT.'                                                                                                                              => 'Enter the VAT number of your company.',
            'Invalid username or password. Forgot your password? %1$sReset Password%2$s.'                                                                                                                                            => 'Invalid username or password. %1$sReset Password%2$s',
            'Name on Card'                                                                                                                                                                                                            => 'Name on the Card',
            'Payment'                                                                                                                                                                                                                 => 'Select Payment Method',
            'Street + house no.'                                                                                                                                                                                                      => 'Billing Address',
            'Suite, apt no., PO box, etc.'                                                                                                                                                                                            => 'Billing Address Line 2 (optional)',
            'Validate'                                                                                                                                                                                                                => 'Check',
            'City'                                                                                                                                                                                                                    => 'Billing City',
            'Zip/Postal code'                                                                                                                                                                                                         => 'Billing Postal / ZIP Code',
            'Country'                                                                                                                                                                                                                 => 'Billing Country',
            'State/Province'                                                                                                                                                                                                          => 'Billing State / Province',
    ];

    const DAAN_BETTER_CHECKOUT_EMPTY_TEXT_FIELDS = [
            'Payment Info',
            'Excluding %1$s&#37; tax',

    ];

    /**
     * @var string $plugin_text_domain
     */
    private $plugin_text_domain = 'edd-better-checkout';

    /**
     * Build class.
     */
    public function __construct() {
        $this->init();
    }

    /**
     * Action & Filter hooks.
     *
     * @return void
     */
    private function init() {
        // Stylesheet
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

        /**
         * Modify labels of checkout fields and error messages.
         */
        add_filter( 'gettext_easy-digital-downloads', [ $this, 'modify_text_fields' ], 1, 3 );
        add_filter( 'gettext_edd-eu-vat', [ $this, 'modify_text_fields' ], 1, 3 );
        add_filter( 'gettext_edds', [ $this, 'modify_text_fields' ], 1, 3 );
        add_filter( 'gettext_edd-recurring', [ $this, 'modify_text_fields' ], 1, 3 );

        /**
         * Remove VAT field label from Checkout page.
         */
        add_filter( 'edd_vat_checkout_vat_field_html', [ $this, 'remove_vat_field_label' ], 10, 3 );

        /**
         * When Taxes > 'Display Tax Rate' is enabled in EDD's settings, remove the mention for each
         * shopping cart item, because it seems excessive.
         */
        add_filter( 'edd_cart_item_tax_description', '__return_empty_string' );

        /**
         * Add "Your Details" to the top of the form.
         */
        add_filter( 'render_block', [ $this, 'add_your_details_header' ], 10, 2 );

        /**
         * Discount related changes.
         */
        add_filter( 'edd_fees_get_fees', [ $this, 'reword_negative_fee' ] );
        add_filter( 'edd_fees_get_fees', [ $this, 'remove_discount_for_existing_licenses' ] );

        // Modify required fields
        add_filter( 'edd_purchase_form_required_fields', [ $this, 'add_required_fields' ] );

        // Force available gateways
        add_filter( 'edd_mollie_payment_gateway_supports', [ $this, 'gateways_support_subscriptions' ], 11, 3 );

        // Make sure VAT ID is in the correct format, i.e. contains a country code.
        add_action( 'edds_buy_now_checkout_error_checks', [ $this, 'validate_vat_id_format' ], 10, 2 );
        add_action( 'edd_checkout_error_checks', [ $this, 'validate_vat_id_format' ], 10, 2 );

        // Restore the "Log in" button (and cart thumbnail width) EDD 3.7.1 dropped from the checkout block.
        add_filter( 'render_block_data', [ $this, 'restore_checkout_block_defaults' ] );

        // Clearer notices around logging in at checkout.
        new EmailUsedNotice();
        new CheckoutLogin();

        // The date of the first automatic renewal in EDD Recurring's notice for manual renewals.
        new RenewalNotice();

        // A loader while EDD creates the PayPal order, before PayPal's window shows the payment.
        new PayPalLoader();
    }

    /**
     * Enqueue scripts and styles.
     *
     * @return void
     */
    public function enqueue_scripts() {
        if ( ! edd_is_checkout() ) {
            return;
        }

        $suffix = $this->get_script_suffix();

        wp_enqueue_script(
                'daan-dev-better-checkout',
                EDD_BETTER_CHECKOUT_PLUGIN_URL . "assets/js/better-checkout$suffix.js",
                [
                        'jquery',
                        'edd-checkout-global',
                ],
                filemtime( EDD_BETTER_CHECKOUT_PLUGIN_DIR . "assets/js/better-checkout$suffix.js" ),
                true
        );

        wp_enqueue_style(
                'daan-dev-better-checkout',
                EDD_BETTER_CHECKOUT_PLUGIN_URL . "assets/css/better-checkout$suffix.css",
                [],
                filemtime( EDD_BETTER_CHECKOUT_PLUGIN_DIR . "assets/css/better-checkout$suffix.css" )
        );
    }

    /**
     * Checks if debugging is enabled for local machines.
     *
     * @return string .min | ''
     */
    public function get_script_suffix() {
        return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
    }

    /**
     * Return 'Your Details'.
     *
     * @return string|null
     */
    public function echo_your_details() {
        ?>
        <div id="edd_purchase_form_title">
            <h2>
                <?php echo __( 'Your details', $this->plugin_text_domain ); ?>
            </h2>
        </div>
        <?php
    }

    /**
     * Modifies lines for a few input fields.
     *
     * @param mixed $translation
     * @param mixed $text
     * @param mixed $domain
     *
     * @return mixed
     */
    public function modify_text_fields( $translation, $text, $domain ) {
        if ( in_array( $text, self::DAAN_BETTER_CHECKOUT_REWRITE_TEXT_FIELDS ) ) {
            return array_search( $text, self::DAAN_BETTER_CHECKOUT_REWRITE_TEXT_FIELDS );
        }

        if ( in_array( $text, self::DAAN_BETTER_CHECKOUT_EMPTY_TEXT_FIELDS ) ) {
            return '';
        }

        return $translation;
    }

    public function remove_vat_field_label( $html, $vat_details, $is_reverse_charged ) {
        $html = preg_replace( '/<label[^>]*>\s*VAT\s+Number\s*<\/label>/', '', $html );

        return $html;
    }

    /**
     * Modify the Latest Posts block to use our own callback. @param $settings
     *
     * @param $name
     *
     * @return mixed
     * @see LatestPosts::render()
     *
     */
    public function add_your_details_header( $block_content, $block ) {
        if ( $block['blockName'] === 'edd/checkout' ) {
            $block_content = preg_replace(
                    '/(<form[^>]*id=["\']edd_purchase_form["\'][^>]*>)/i',
                    '$1<div id="edd_purchase_form_title"><h2>' . __( 'Your details', 'edd-better-checkout' ) . '</h2></div>',
                    $block_content,
                    1
            );
        }

        return $block_content;
    }

    /**
     * EDD 3.7.1 no longer adds the show_register_form, layout and thumbnail_width defaults to the checkout block (when
     * it has no inner blocks), which removes the "Log in" button from the checkout and the 25px cart thumbnail width.
     * Restore the defaults EDD 3.6 used. Harmless on versions that still set them.
     *
     * @see \EDD\Blocks\Checkout\checkout()
     *
     * @param array $block
     *
     * @return array
     */
    public function restore_checkout_block_defaults( $block ) {
        if ( ( $block['blockName'] ?? '' ) !== 'edd/checkout' || ! empty( $block['innerBlocks'] ) || ! function_exists( 'edd_get_option' ) ) {
            return $block;
        }

        $block['attrs'] = wp_parse_args(
                $block['attrs'] ?? [],
                [
                        'show_register_form' => edd_get_option( 'show_register_form' ),
                        'layout'             => '',
                        'thumbnail_width'    => 25,
                ]
        );

        return $block;
    }

    /**
     * Don't speak of a 'fee' if it's a negative fee, i.e. a discount.
     *
     * @param mixed $fees
     *
     * @return mixed
     */
    public function reword_negative_fee( $fees ) {
        if ( empty( $fees ) ) {
            return $fees;
        }

        foreach ( $fees as &$fee ) {
            if ( (float) $fee['amount'] >= 0 ) {
                continue;
            }

            $fee['label'] = __( 'One-time Discount', $this->plugin_text_domain );
        }

        return $fees;
    }

    /**
     * Discounts (i.e. negative fees) aren't allowed for renewals and/or upgrades.
     * For some reason EDD Recurring and EDD Software Licensing don't play along
     * nicely when it comes to do this, so this is the fix.
     */
    public function remove_discount_for_existing_licenses( $fees ) {
        if ( empty( $fees ) ) {
            return $fees;
        }

        $cart         = EDD()->session->get( 'edd_cart' );
        $renewal_fees = [];

        foreach ( $cart as $item ) {
            $is_renewal = $item['options']['is_renewal'] ?? false;
            $is_upgrade = $item['options']['is_upgrade'] ?? false;

            if ( ! $is_renewal && ! $is_upgrade ) {
                continue;
            }

            $renewal_fees[ $item['id'] ] = $item['options']['recurring']['signup_fee'];
        }

        foreach ( $fees as $key => &$fee ) {
            /**
             * This isn't a discount, so move on...
             */
            if ( (float) $fee['amount'] >= 0 && $key != 'signup_fee' ) {
                continue;
            }

            foreach ( $renewal_fees as $renewal_fee ) {
                (float) $fee['amount'] -= (float) $renewal_fee;
            }

            if ( $fee['amount'] == 0 ) {
                unset( $fees[ $key ] );
            }
        }

        return $fees;
    }

    /**
     * Add Last Name and Street + House No. as required field, because it's dumb not to ask that.
     *
     * @param mixed $required_fields
     *
     * @return mixed
     */
    public function add_required_fields( $required_fields ) {
        if ( edd_cart_needs_tax_address_fields() && edd_get_cart_total() ) {
            $required_fields['edd_last']     = [
                    'error_id'      => 'invalid_last_name',
                    'error_message' => 'Please enter your last name',
            ];
            $required_fields['card_address'] = [
                    'error_id'      => 'invalid_card_address',
                    'error_message' => 'Please enter your Street + House no.',
            ];
        }

        return $required_fields;
    }

    /**
     * Mollie Pro doesn't properly register its payment as supporting EDD Recurring, this hacky approach makes sure it does support it.
     *
     * @param bool $supported Current value
     * @param string $gateway Currently requested gateway type
     * @param \EDD_Recurring_Mollie_PayPal|\EDD_Recurring_Mollie_Abstract
     *
     * @return mixed
     */
    public function gateways_support_subscriptions( $supported, $gateway, $class ) {
        if ( ( $class->id === 'mollie_paypal' || $class->id = 'mollie_creditcard' ) && $gateway === 'subscriptions' ) {
            return true;
        }

        return $supported;
    }

    /**
     * In the future these should throw exceptions, existing `edd_set_error()` usage will be caught below.
     *
     * @param mixed $valid_data
     * @param mixed $post
     *
     * @return void
     */
    public function validate_vat_id_format( $valid_data, $post ) {
        $entered_vat_id = $post['vat_number'] ?? '';

        if ( ! $entered_vat_id ) {
            return;
        }

        $valid = (bool) preg_match( '/^[A-Z]{2}/', $entered_vat_id );

        if ( $valid ) {
            return;
        }

        edd_set_error(
                'invalid_vat_number',
                __(
                        'The entered VAT ID isn\'t formatted correctly. Please add the country code at the beginning of the VAT ID, e.g. DE1234567890. If you used auto-complete to fill in the form, reload the page and enter your details manually.',
                        $this->plugin_text_domain
                )
        );
    }
}
