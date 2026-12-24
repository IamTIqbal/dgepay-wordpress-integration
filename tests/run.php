<?php
/**
 * Standalone tests for the callback verification decision logic.
 * No WordPress install required: php tests/run.php
 * Exits non-zero on any failure.
 */

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/../includes/class-dgepay-sdk.php';
require_once __DIR__ . '/../includes/class-api.php';

$failures = 0;
$checks   = 0;

function check( string $name, $actual, $expected ) {
    global $failures, $checks;
    $checks++;
    if ( $actual !== $expected ) {
        $failures++;
        fwrite( STDERR, "FAIL: {$name} — expected " . var_export( $expected, true )
            . ", got " . var_export( $actual, true ) . PHP_EOL );
    } else {
        echo "ok: {$name}" . PHP_EOL;
    }
}

$txn    = 'DG20261224120000123';
$amount = 10050; // 100.50 in paisa

$verified = static function ( array $data ): array {
    return array( 'success' => true, 'data' => $data );
};

// --- amount_to_minor ---
check( 'minor: float', DgePay_API::amount_to_minor( 100.50 ), 10050 );
check( 'minor: numeric string', DgePay_API::amount_to_minor( '100.50' ), 10050 );
check( 'minor: integer', DgePay_API::amount_to_minor( 100 ), 10000 );
check( 'minor: paisa precision', DgePay_API::amount_to_minor( '0.01' ), 1 );
check( 'minor: non-numeric', DgePay_API::amount_to_minor( 'abc' ), null );
check( 'minor: null', DgePay_API::amount_to_minor( null ), null );
check( 'minor: negative', DgePay_API::amount_to_minor( -5 ), null );
check( 'minor: bool', DgePay_API::amount_to_minor( true ), null );

// --- evaluate_verification: the only path to "complete" ---
$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => $txn, 'amount' => '100.50', 'txn_number' => 'TXN1', 'payment_method' => 'bKash' ) ),
    $txn, $amount, 'BDT'
);
check( 'verified success completes', $d['decision'], 'complete' );
check( 'verified txn recorded', $d['txn_number'], 'TXN1' );
check( 'verified amount minor', $d['amount_minor'], 10050 );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => 3, 'unique_txn_id' => $txn, 'amount' => 100.5 ) ),
    $txn, $amount
);
check( 'int status_code + float amount completes', $d['decision'], 'complete' );

// Forged/unverified results must never complete.
$d = DgePay_API::evaluate_verification( array( 'success' => false, 'message' => 'nope' ), $txn, $amount );
check( 'verification failure holds', $d['decision'], 'hold' );

$d = DgePay_API::evaluate_verification( array( 'success' => true ), $txn, $amount );
check( 'missing data holds', $d['decision'], 'hold' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => 'DG-OTHER', 'amount' => '100.50' ) ),
    $txn, $amount
);
check( 'txn id mismatch holds', $d['decision'] . '/' . $d['reason'], 'hold/txn_id_mismatch' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => $txn, 'amount' => '1.00' ) ),
    $txn, $amount
);
check( 'amount mismatch holds (small payment, big order)', $d['decision'] . '/' . $d['reason'], 'hold/amount_mismatch' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => $txn, 'amount' => '100.51' ) ),
    $txn, $amount
);
check( 'one-paisa mismatch holds', $d['decision'], 'hold' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => $txn ) ),
    $txn, $amount
);
check( 'missing amount holds', $d['decision'] . '/' . $d['reason'], 'hold/amount_missing' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '3', 'unique_txn_id' => $txn, 'amount' => '100.50', 'currency' => 'USD' ) ),
    $txn, $amount, 'BDT'
);
check( 'currency mismatch holds', $d['decision'] . '/' . $d['reason'], 'hold/currency_mismatch' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '8', 'unique_txn_id' => $txn, 'amount' => '100.50' ) ),
    $txn, $amount
);
check( 'verified cancellation cancels', $d['decision'], 'cancelled' );

$d = DgePay_API::evaluate_verification(
    $verified( array( 'status_code' => '8', 'unique_txn_id' => 'DG-OTHER' ) ),
    $txn, $amount
);
check( 'cancellation for other txn holds', $d['decision'], 'hold' );

foreach ( array( '', '0', '1', '2', 'pending', 'failed' ) as $code ) {
    $d = DgePay_API::evaluate_verification(
        $verified( array( 'status_code' => $code, 'unique_txn_id' => $txn, 'amount' => '100.50' ) ),
        $txn, $amount
    );
    check( "unknown status '{$code}' holds", $d['decision'], 'hold' );
}

// --- base_url must be https (credentials are sent there) ---
$api = new DgePay_API( array(
    'client_id' => 'x', 'client_secret' => 'y', 'client_api_key' => 'z',
    'base_url' => 'http://example.invalid',
) );
$result = $api->verify_transaction( $txn );
check( 'http base_url rejected before any request', $result['success'], false );
check( 'http base_url message', strpos( $result['message'], 'https://' ) !== false, true );

echo PHP_EOL . "{$checks} checks, {$failures} failures" . PHP_EOL;
exit( $failures === 0 ? 0 : 1 );
