<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// DgePay API integration class
class DgePay_API {
    private array $config;
    private bool $debug;

    public function __construct(array $config, bool $debug = false) {
        $this->config = $config;
        $this->debug  = $debug;
    }

    private function get_client(): \DgePay\DgePay {
        $base_url = trim( (string) ( $this->config['base_url'] ?? '' ) );
        if ( $base_url !== '' && stripos( $base_url, 'https://' ) !== 0 ) {
            // Credentials and the client secret are sent to this URL; never
            // allow cleartext or non-HTTP schemes.
            throw new \InvalidArgumentException( 'DgePay base URL must start with https://' );
        }

        $client = new \DgePay\DgePay([
            'client_id'      => trim( (string) ( $this->config['client_id'] ?? '' ) ),
            'client_secret'  => trim( (string) ( $this->config['client_secret'] ?? '' ) ),
            'client_api_key' => trim( (string) ( $this->config['client_api_key'] ?? '' ) ),
            'base_url'       => $base_url,
        ]);

        if ( $this->debug && function_exists( 'wc_get_logger' ) ) {
            $logger = wc_get_logger();
            $client->setLogger( function( $level, $message, $context ) use ( $logger ) {
                $logger->log( $level, $message, array( 'source' => 'dgepay' ) + (array) $context );
            } );
        }

        return $client;
    }

    public function initiate_payment( WC_Order $order, string $redirect_url, string $payment_method = '' ): array {
        try {
            $client = $this->get_client();
        } catch ( \Throwable $e ) {
            return array(
                'success' => false,
                'message' => $e->getMessage(),
            );
        }

        $amount = (float) $order->get_total();

        // A fresh unique_txn_id per payment attempt: reusing one forever
        // means a status verified for an earlier attempt (possibly at a
        // different amount) can be replayed against the current order.
        $unique_txn_id = \DgePay\DgePay::generateTransactionId( 'DG' );
        $order->update_meta_data( '_dgepay_unique_txn_id', $unique_txn_id );
        // Amount/currency snapshot the callback verification is bound to.
        $order->update_meta_data( '_dgepay_amount', number_format( $amount, 2, '.', '' ) );
        $order->update_meta_data( '_dgepay_currency', (string) $order->get_currency() );
        $order->save();

        $customer_id    = (string) $order->get_user_id();
        $billing_email  = (string) $order->get_billing_email();
        $order_number   = (string) $order->get_order_number();

        // Guests have user ID 0; they must not all share the reference "0".
        if ( $customer_id !== '' && $customer_id !== '0' ) {
            $user_reference = $customer_id;
        } elseif ( $billing_email !== '' ) {
            $user_reference = $billing_email;
        } else {
            $user_reference = 'guest-order-' . $order->get_id();
        }

        $payment_data = array(
            'amount'               => $amount,
            'redirectUrl'          => $redirect_url,
            'orderId'              => $unique_txn_id,
            'description'          => sprintf( 'Order #%s', $order_number ),
            'unique_user_reference'=> $user_reference,
            'meta_data'            => array(
                'custom_field_1' => $order_number,
                'custom_field_2' => $billing_email,
                'custom_field_3' => $customer_id,
            ),
        );

        if ( ! empty( $payment_method ) ) {
            $payment_data['payment_method'] = $payment_method;
        }

        $result = $client->initiatePayment( $payment_data );

        if ( empty( $result['success'] ) ) {
            $message = $result['message'] ?? 'Failed to initiate DgePay payment.';
            return array(
                'success' => false,
                'message' => is_scalar( $message ) ? (string) $message : 'Failed to initiate DgePay payment.',
            );
        }

        return array(
            'success'        => true,
            'payment_url'    => $result['payment_url'] ?? '',
            'unique_txn_id'  => $unique_txn_id,
            // Kept for backward compatibility; this is our unique_txn_id,
            // not a gateway transaction number.
            'transaction_id' => $unique_txn_id,
        );
    }

    public function parse_callback( string $raw_data = '' ): ?array {
        try {
            $client = $this->get_client();
        } catch ( \Throwable $e ) {
            return null;
        }

        if ( $raw_data === '' ) {
            return null;
        }

        return $client->decryptCallbackData( $raw_data );
    }

    public function normalize_callback_result( array $params ): array {
        try {
            $client = $this->get_client();
        } catch ( \Throwable $e ) {
            return array(
                'is_success'    => false,
                'is_cancelled'  => false,
                'unique_txn_id' => '',
                'message'       => $e->getMessage(),
            );
        }

        return $client->parseCallbackResult( $params );
    }

    /**
     * Server-to-server verification of a transaction. This — never the
     * browser callback parameters — is what may credit an order.
     */
    public function verify_transaction( string $unique_txn_id ): array {
        try {
            $client = $this->get_client();
        } catch ( \Throwable $e ) {
            return array( 'success' => false, 'message' => $e->getMessage() );
        }

        return $client->getTransactionStatus( $unique_txn_id );
    }

    /**
     * Convert an amount (major units, e.g. BDT) to minor units (paisa).
     * Returns null for non-numeric or negative input.
     */
    public static function amount_to_minor( $amount ): ?int {
        if ( is_bool( $amount ) || ! is_numeric( $amount ) ) {
            return null;
        }
        $value = (float) $amount;
        if ( $value < 0 ) {
            return null;
        }
        return (int) round( $value * 100 );
    }

    /**
     * Pure decision function for a verification result. Kept free of
     * WordPress calls so it can be unit-tested without a WP install.
     *
     * @param array  $status_result     Raw getTransactionStatus() result.
     * @param string $expected_txn_id   The unique_txn_id stored on the order.
     * @param int    $expected_minor    Expected amount in minor units (paisa).
     * @param string $expected_currency Expected currency; checked only when
     *                                  the gateway response carries one.
     * @return array{decision:string,reason:string,txn_number:string,payment_method:string,amount_minor:?int}
     *         decision: 'complete' | 'cancelled' | 'hold'
     */
    public static function evaluate_verification( array $status_result, string $expected_txn_id, int $expected_minor, string $expected_currency = '' ): array {
        $hold = static function ( string $reason ): array {
            return array(
                'decision'       => 'hold',
                'reason'         => $reason,
                'txn_number'     => '',
                'payment_method' => '',
                'amount_minor'   => null,
            );
        };

        if ( empty( $status_result['success'] ) || ! isset( $status_result['data'] ) || ! is_array( $status_result['data'] ) ) {
            return $hold( 'verification_failed' );
        }

        $data = $status_result['data'];

        $verified_txn_id = isset( $data['unique_txn_id'] ) && is_scalar( $data['unique_txn_id'] )
            ? (string) $data['unique_txn_id']
            : '';
        if ( $verified_txn_id === '' || ! hash_equals( $expected_txn_id, $verified_txn_id ) ) {
            return $hold( 'txn_id_mismatch' );
        }

        $status_code = isset( $data['status_code'] ) && is_scalar( $data['status_code'] )
            ? (string) $data['status_code']
            : '';

        if ( $status_code === '8' ) {
            return array(
                'decision'       => 'cancelled',
                'reason'         => 'verified_cancelled',
                'txn_number'     => isset( $data['txn_number'] ) && is_scalar( $data['txn_number'] ) ? (string) $data['txn_number'] : '',
                'payment_method' => isset( $data['payment_method'] ) && is_scalar( $data['payment_method'] ) ? (string) $data['payment_method'] : '',
                'amount_minor'   => self::amount_to_minor( $data['amount'] ?? null ),
            );
        }

        if ( $status_code !== '3' ) {
            // Unknown/pending status: never credit, never fail the order on
            // a status we do not understand.
            return $hold( 'status_not_success' );
        }

        if ( $expected_currency !== '' && isset( $data['currency'] ) && is_scalar( $data['currency'] )
            && strcasecmp( (string) $data['currency'], $expected_currency ) !== 0 ) {
            return $hold( 'currency_mismatch' );
        }

        $amount_minor = self::amount_to_minor( $data['amount'] ?? null );
        if ( $amount_minor === null ) {
            return $hold( 'amount_missing' );
        }
        if ( $amount_minor !== $expected_minor ) {
            return $hold( 'amount_mismatch' );
        }

        return array(
            'decision'       => 'complete',
            'reason'         => 'verified_success',
            'txn_number'     => isset( $data['txn_number'] ) && is_scalar( $data['txn_number'] ) ? (string) $data['txn_number'] : '',
            'payment_method' => isset( $data['payment_method'] ) && is_scalar( $data['payment_method'] ) ? (string) $data['payment_method'] : '',
            'amount_minor'   => $amount_minor,
        );
    }
}
