<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// DgePay Payment Gateway class for WooCommerce
class DgePay_Payment_Gateway extends WC_Payment_Gateway {
    public function __construct() {
        $this->id = 'dgepay';
        $this->method_title = esc_html__('DgePay', 'dgepay');
        $this->method_description = esc_html__(
            'DgePay Payment Gateway for WooCommerce (Classic + Blocks checkout supported).',
            'dgepay'
        );
        $this->supports = array('products');
        $this->icon = plugins_url( 'assets/logo/dgepay-logo.png', dirname( __FILE__ ) );
        $this->has_fields = false;

        // Load settings
        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');

        // Save settings
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));

        // Handle DgePay callback
        add_action( 'woocommerce_api_dgepay_callback', array( $this, 'handle_callback' ) );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title' => esc_html__('Enable/Disable', 'dgepay'),
                'type' => 'checkbox',
                'label' => esc_html__('Enable DgePay Payment Gateway', 'dgepay'),
                'default' => 'no'
            ),
            'title' => array(
                'title' => esc_html__('Title', 'dgepay'),
                'type' => 'text',
                'default' => esc_html__('DgePay', 'dgepay')
            ),
            'description' => array(
                'title' => esc_html__('Description', 'dgepay'),
                'type' => 'textarea',
                'default' => esc_html__('Pay securely using DgePay.', 'dgepay')
            ),
            'client_id' => array(
                'title' => esc_html__('Client ID', 'dgepay'),
                'type' => 'text',
                'default' => ''
            ),
            'client_secret' => array(
                'title' => esc_html__('Client Secret', 'dgepay'),
                'type' => 'password',
                'default' => ''
            ),
            'client_api_key' => array(
                'title' => esc_html__('Client API Key', 'dgepay'),
                'type' => 'password',
                'default' => ''
            ),
            'base_url' => array(
                'title' => esc_html__('Base API URL', 'dgepay'),
                'type' => 'text',
                'description' => esc_html__('Must start with https:// — credentials are sent to this URL.', 'dgepay'),
                'default' => 'https://apiv2.dgepay.net/dipon/v3',
            ),
            'payment_method' => array(
                'title' => esc_html__('Default Payment Method', 'dgepay'),
                'type' => 'text',
                'description' => esc_html__('Optional. Example: bKash, Nagad. Leave blank to allow user choice.', 'dgepay'),
                'default' => ''
            ),
            'debug' => array(
                'title' => esc_html__('Debug Log', 'dgepay'),
                'type' => 'checkbox',
                'label' => esc_html__('Enable logging', 'dgepay'),
                'default' => 'no'
            ),
        );
    }

    /**
     * WooCommerce settings validation for the base_url field.
     */
    public function validate_base_url_field( $key, $value ) {
        $value = trim( (string) $value );
        if ( $value === '' ) {
            return 'https://apiv2.dgepay.net/dipon/v3';
        }
        if ( stripos( $value, 'https://' ) !== 0 || ! wp_http_validate_url( $value ) ) {
            if ( class_exists( 'WC_Admin_Settings' ) ) {
                WC_Admin_Settings::add_error( esc_html__( 'DgePay Base API URL must be a valid https:// URL; keeping the previous value.', 'dgepay' ) );
            }
            return $this->get_option( 'base_url', 'https://apiv2.dgepay.net/dipon/v3' );
        }
        return esc_url_raw( $value );
    }

    public function payment_fields() {
        if ($this->description) {
            echo wpautop(wp_kses_post($this->description));
        }
    }

    public function is_available() {
        if ( $this->get_option( 'enabled' ) !== 'yes' ) {
            return false;
        }

        $client_id      = $this->get_option( 'client_id' );
        $client_secret  = $this->get_option( 'client_secret' );
        $client_api_key = $this->get_option( 'client_api_key' );

        if ( empty( $client_id ) || empty( $client_secret ) || empty( $client_api_key ) ) {
            return false;
        }

        return parent::is_available();
    }

    private function get_api(): DgePay_API {
        return new DgePay_API(
            array(
                'client_id'      => $this->get_option( 'client_id' ),
                'client_secret'  => $this->get_option( 'client_secret' ),
                'client_api_key' => $this->get_option( 'client_api_key' ),
                'base_url'       => $this->get_option( 'base_url' ),
            ),
            $this->get_option( 'debug' ) === 'yes'
        );
    }

    public function process_payment($order_id) {
        $order = wc_get_order($order_id);

        if ( ! $order ) {
            return array('result' => 'fail');
        }

        if ( ! $order->needs_payment() || (float) $order->get_total() <= 0 ) {
            wc_add_notice( esc_html__( 'This order does not need payment.', 'dgepay' ), 'error' );
            return array('result' => 'fail');
        }

        // No order identifier in the redirect URL: the callback locates the
        // order only via the stored unique_txn_id, and proves nothing by
        // itself (see handle_callback()).
        $redirect_url = WC()->api_request_url( 'dgepay_callback' );

        $response = $this->get_api()->initiate_payment(
            $order,
            $redirect_url,
            sanitize_text_field( $this->get_option( 'payment_method' ) )
        );

        if (!empty($response['success'])) {
            $order->update_status( 'pending', esc_html__( 'Redirected to DgePay for payment.', 'dgepay' ) );
            return array(
                'result' => 'success',
                'redirect' => esc_url_raw( $response['payment_url'] )
            );
        }

        $message = isset( $response['message'] ) && is_scalar( $response['message'] )
            ? (string) $response['message']
            : esc_html__( 'Failed to initiate DgePay payment.', 'dgepay' );
        wc_add_notice(esc_html__('Payment error:', 'dgepay') . ' ' . esc_html($message), 'error');
        return array('result' => 'fail');
    }

    public function admin_options() {
        echo '<h2>' . esc_html($this->get_method_title()) . '</h2>';
        echo wpautop(esc_html($this->get_method_description()));
        parent::admin_options();
    }

    /**
     * Add an order note at most once per 10 minutes per order, so forged
     * callbacks cannot flood the order timeline.
     */
    private function add_throttled_note( WC_Order $order, string $note ) {
        $last = (int) $order->get_meta( '_dgepay_last_callback_note_at', true );
        if ( $last > 0 && ( time() - $last ) < 600 ) {
            return;
        }
        $order->add_order_note( $note );
        $order->update_meta_data( '_dgepay_last_callback_note_at', time() );
        $order->save();
    }

    private function redirect_to_checkout( string $notice = '' ) {
        if ( $notice !== '' && function_exists( 'wc_add_notice' ) ) {
            wc_add_notice( $notice, 'notice' );
        }
        wp_safe_redirect( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ) );
        exit;
    }

    /**
     * Browser callback from DgePay.
     *
     * SECURITY: the callback parameters arrive through the customer's
     * browser and are NOT authenticated (a plain query-param callback is
     * unsigned; the encrypted ?data= payload has no MAC). They are used
     * only to locate the transaction. An order is credited, cancelled or
     * failed ONLY after server-to-server verification via
     * getTransactionStatus() confirms success/cancellation, the
     * unique_txn_id matches the value stored on the order, and the
     * verified amount equals the order amount in minor units (paisa).
     * Anything else leaves the order untouched (pending) for review.
     */
    public function handle_callback() {
        $api = $this->get_api();

        // Locate the transaction ID; trust nothing else in the request.
        $unique_txn_id = '';
        $raw_data = isset( $_GET['data'] ) && is_scalar( $_GET['data'] )
            ? str_replace( ' ', '+', (string) wp_unslash( $_GET['data'] ) )
            : '';
        if ( $raw_data !== '' ) {
            $decoded = $api->parse_callback( $raw_data );
            if ( is_array( $decoded ) && isset( $decoded['unique_txn_id'] ) && is_scalar( $decoded['unique_txn_id'] ) ) {
                $unique_txn_id = sanitize_text_field( (string) $decoded['unique_txn_id'] );
            }
        }
        if ( $unique_txn_id === '' && isset( $_GET['unique_txn_id'] ) && is_scalar( $_GET['unique_txn_id'] ) ) {
            $unique_txn_id = sanitize_text_field( (string) wp_unslash( $_GET['unique_txn_id'] ) );
        }

        if ( $unique_txn_id === '' ) {
            $this->redirect_to_checkout( esc_html__( 'We could not identify your DgePay payment. If you were charged, please contact support.', 'dgepay' ) );
        }

        // Resolve the order ONLY via the unique_txn_id stored at initiation.
        // Never via a caller-supplied order ID (sequential and guessable).
        $orders = wc_get_orders( array(
            'limit'      => 2,
            'meta_key'   => '_dgepay_unique_txn_id',
            'meta_value' => $unique_txn_id,
            'status'     => array_keys( wc_get_order_statuses() ),
        ) );

        if ( ! is_array( $orders ) || count( $orders ) !== 1 ) {
            // Unknown or ambiguous transaction: fail closed, reveal nothing.
            $this->redirect_to_checkout( esc_html__( 'We could not identify your DgePay payment. If you were charged, please contact support.', 'dgepay' ) );
        }

        $order = $orders[0];

        if ( $order->get_payment_method() !== $this->id ) {
            $this->redirect_to_checkout( esc_html__( 'We could not identify your DgePay payment. If you were charged, please contact support.', 'dgepay' ) );
        }

        // Expected amount: the snapshot taken at initiation, which must
        // still equal the current order total (an admin edit after
        // initiation must not be creditable at the old amount, or vice versa).
        $snapshot_minor = DgePay_API::amount_to_minor( $order->get_meta( '_dgepay_amount', true ) );
        $total_minor    = DgePay_API::amount_to_minor( $order->get_total() );
        $expected_minor = $snapshot_minor ?? $total_minor;
        $currency       = (string) ( $order->get_meta( '_dgepay_currency', true ) ?: $order->get_currency() );

        if ( $expected_minor === null || $expected_minor <= 0
            || ( $snapshot_minor !== null && $total_minor !== null && $snapshot_minor !== $total_minor ) ) {
            $this->add_throttled_note( $order, esc_html__( 'DgePay callback received but the order amount does not match the amount recorded at payment initiation. Left unpaid for manual review.', 'dgepay' ) );
            $this->redirect_to_checkout( esc_html__( 'Your payment could not be confirmed automatically. Please contact support with your order number.', 'dgepay' ) );
        }

        // Server-to-server verification: the only trusted source.
        $status_result = $api->verify_transaction( $unique_txn_id );
        $decision      = DgePay_API::evaluate_verification( $status_result, $unique_txn_id, $expected_minor, $currency );

        // A logged-in user who does not own the order never gets the
        // order-received URL (which contains the order key).
        $current_user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
        $owns_order      = $current_user_id === 0
            || (int) $order->get_user_id() === 0
            || (int) $order->get_user_id() === $current_user_id;

        if ( $decision['decision'] === 'complete' ) {
            if ( $order->is_paid() ) {
                // Idempotent replay of a verified payment: no state change.
                if ( $owns_order ) {
                    wp_safe_redirect( $this->get_return_url( $order ) );
                    exit;
                }
                $this->redirect_to_checkout( esc_html__( 'Payment already confirmed for this order.', 'dgepay' ) );
            }

            if ( ! $order->needs_payment() ) {
                // Verified payment for a cancelled/refunded/failed order:
                // money may have been taken — flag for manual handling,
                // never resurrect the order automatically.
                $this->add_throttled_note( $order, sprintf(
                    /* translators: %s: verified gateway transaction number */
                    esc_html__( 'DgePay verified a successful payment (txn %s) but the order is not awaiting payment. Manual review required (fulfil or refund).', 'dgepay' ),
                    esc_html( $decision['txn_number'] )
                ) );
                $this->redirect_to_checkout( esc_html__( 'Your payment was received but needs manual confirmation. Please contact support with your order number.', 'dgepay' ) );
            }

            // Record only verified data.
            if ( $decision['txn_number'] !== '' ) {
                $order->update_meta_data( '_dgepay_transaction_id', sanitize_text_field( $decision['txn_number'] ) );
            }
            if ( $decision['payment_method'] !== '' ) {
                $order->update_meta_data( '_dgepay_payment_method', sanitize_text_field( $decision['payment_method'] ) );
            }
            $order->payment_complete( $decision['txn_number'] );
            $order->add_order_note( sprintf(
                /* translators: 1: verified amount, 2: currency, 3: payment method */
                esc_html__( 'DgePay payment verified server-to-server: %1$s %2$s via %3$s.', 'dgepay' ),
                esc_html( number_format( $decision['amount_minor'] / 100, 2, '.', '' ) ),
                esc_html( $currency ),
                esc_html( $decision['payment_method'] !== '' ? $decision['payment_method'] : 'DgePay' )
            ) );
            $order->save();

            if ( $owns_order ) {
                wp_safe_redirect( $this->get_return_url( $order ) );
                exit;
            }
            $this->redirect_to_checkout( esc_html__( 'Payment confirmed. Thank you.', 'dgepay' ) );
        }

        if ( $decision['decision'] === 'cancelled' ) {
            if ( $order->needs_payment() && ! $order->is_paid() ) {
                $order->update_status( 'cancelled', esc_html__( 'DgePay payment cancelled (verified server-to-server).', 'dgepay' ) );
            }
            // Paid/refunded orders are never cancelled via callback.
            $this->redirect_to_checkout( esc_html__( 'DgePay payment was cancelled. You can try again.', 'dgepay' ) );
        }

        // Hold: verification failed, mismatched, or status unknown. Leave
        // the order exactly as it is — never completed, cancelled or failed
        // on an unverified callback.
        $this->add_throttled_note( $order, sprintf(
            /* translators: %s: internal reason code */
            esc_html__( 'DgePay callback received but payment could not be verified (%s). Order left unpaid; verify manually in DgePay before fulfilling.', 'dgepay' ),
            esc_html( $decision['reason'] )
        ) );
        $this->redirect_to_checkout( esc_html__( 'Your payment could not be confirmed yet. If you were charged, please contact support with your order number before paying again.', 'dgepay' ) );
    }
}
