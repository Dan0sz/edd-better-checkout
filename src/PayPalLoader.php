<?php
/**
 * @package Daan\EDDBetterCheckout
 * @author  Daan van den Bergh
 * @url https://daan.dev
 * @license MIT
 */

namespace Daan\EDD\BetterCheckout;

/**
 * After a click on the PayPal button, EDD first submits the checkout and creates the order at PayPal before PayPal's
 * window shows anything, which takes a few seconds. All EDD shows meanwhile is a small spinner below the buttons, so
 * customers think the click didn't work. A script shows a loader over the PayPal button during that time.
 */
class PayPalLoader {
    /**
     * Build class.
     */
    public function __construct() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_script' ] );
    }

    /**
     * Load the script on the checkout.
     *
     * @return void
     */
    public function enqueue_script() {
        if ( ! function_exists( 'edd_is_checkout' ) || ! edd_is_checkout() ) {
            return;
        }

        $suffix = daan_load_better_checkout()->get_script_suffix();

        wp_enqueue_script(
                'daan-dev-better-checkout-paypal-loader',
                EDD_BETTER_CHECKOUT_PLUGIN_URL . "assets/js/paypal-loader$suffix.js",
                [],
                filemtime( EDD_BETTER_CHECKOUT_PLUGIN_DIR . "assets/js/paypal-loader$suffix.js" ),
                true
        );
        wp_localize_script(
                'daan-dev-better-checkout-paypal-loader',
                'daanPayPalLoader',
                [
                        'message' => __( 'Opening PayPal…', 'edd-better-checkout' ),
                ]
        );
    }
}
