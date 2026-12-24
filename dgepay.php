<?php
/*
Plugin Name: DgePay Payment Gateway (Unofficial)
Plugin URI: https://github.com/IamTIqbal/dgepay-wordpress-integration
Description: Unofficial DgePay payment gateway for WordPress/WooCommerce (Classic + Blocks checkout).
Version: 1.1.0
Author: Tamim Iqbal
Author URI: https://tamimiqbal.com
License: MIT
Text Domain: dgepay
Requires at least: 6.0
Requires PHP: 8.0
WC requires at least: 7.0
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

define( 'DGEPAY_VERSION', '1.1.0' );

// Declare WooCommerce feature compatibility (HPOS + Checkout Blocks).
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    }
} );

// Enqueue assets on checkout only.
add_action( 'wp_enqueue_scripts', function() {
    if ( function_exists( 'is_checkout' ) && ! is_checkout() ) {
        return;
    }
    wp_enqueue_style( 'dgepay-css', plugin_dir_url( __FILE__ ) . 'assets/css/dgepay.css', array(), DGEPAY_VERSION );
    wp_enqueue_script( 'dgepay-js', plugin_dir_url( __FILE__ ) . 'assets/js/dgepay.js', array(), DGEPAY_VERSION, true );
});

// No custom admin submenu needed; configure via WooCommerce > Settings > Payments.

function dgepay_register_gateway() {
    static $registered = false;
    if ( $registered || ! class_exists( 'WC_Payment_Gateway' ) ) {
        return;
    }
    $registered = true;

    // Include core files. The Blocks integration class is loaded only from
    // the woocommerce_blocks_loaded hook below, where its parent class is
    // guaranteed to exist.
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-dgepay-sdk.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-api.php';
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-payment.php';

    // Register payment gateway (for WooCommerce)
    add_filter( 'woocommerce_payment_gateways', function( $gateways ) {
        $gateways[] = 'DgePay_Payment_Gateway';
        return $gateways;
    } );
}

// Ensure WooCommerce is fully loaded before registering the gateway.
add_action( 'woocommerce_loaded', 'dgepay_register_gateway' );

// Fallback if WooCommerce is already loaded when this plugin runs.
// dgepay_register_gateway() is guarded so it registers exactly once.
add_action( 'plugins_loaded', 'dgepay_register_gateway', 20 );

// Ensure the gateway remains available at checkout if enabled.
add_filter( 'woocommerce_available_payment_gateways', function( $gateways ) {
    if ( is_admin() ) {
        return $gateways;
    }

    if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
        return $gateways;
    }

    $all_gateways = WC()->payment_gateways()->payment_gateways();
    if ( isset( $all_gateways['dgepay'] ) ) {
        $instance = $all_gateways['dgepay'];
        if ( $instance instanceof WC_Payment_Gateway && $instance->is_available() ) {
            $gateways['dgepay'] = $instance;
        }
    }

    return $gateways;
}, 50 );

// Register WooCommerce Blocks integration if available.
function dgepay_load_blocks_integration() {
    if ( class_exists( 'Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' )
        && ! class_exists( 'DgePay_Blocks_Payment_Method' ) ) {
        require_once plugin_dir_path( __FILE__ ) . 'includes/class-blocks.php';
    }
}
add_action( 'woocommerce_blocks_loaded', 'dgepay_load_blocks_integration' );

add_action( 'woocommerce_blocks_payment_method_type_registration', function( $payment_method_registry ) {
    dgepay_load_blocks_integration();
    if ( class_exists( 'DgePay_Blocks_Payment_Method' ) ) {
        $payment_method_registry->register( new DgePay_Blocks_Payment_Method() );
    }
} );
