<?php

// Standalone protocol simulation. The WordPress HTTP functions below never open a socket.
define( 'ABSPATH', __DIR__ );

require __DIR__ . '/../mellat-woocommerce/includes/class-iran-payment-order.php';
require __DIR__ . '/../mellat-woocommerce/includes/class-mellat-bank.php';
require __DIR__ . '/../mellat-woocommerce/includes/class-sadad-api.php';

$next_response = null;
$history = array();

function wp_safe_remote_post( $url, $arguments ) {
	global $next_response, $history;
	same( true, $arguments['sslverify'], 'TLS verification' );
	same( 0, $arguments['redirection'], 'No HTTP redirects' );
	$history[] = array( $url, $arguments );
	return $next_response;
}

function is_wp_error( $response ) {
	return $response instanceof RuntimeException;
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['status'];
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

function wp_json_encode( $data ) {
	return json_encode( $data, JSON_THROW_ON_ERROR );
}

function same( $expected, $actual, $scenario ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $scenario . ' failed' );
	}
}

function response( $body, $status = 200 ) {
	global $next_response;
	$next_response = array( 'status' => $status, 'body' => $body );
}

function soap( $method, $value ) {
	return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
		. '<m:' . $method . 'Response xmlns:m="http://interfaces.core.sw.bps.com/"><return>'
		. $value . '</return></m:' . $method . 'Response></s:Body></s:Envelope>';
}

foreach ( array(
	array( '5000', 'IRR', '5000' ), array( '12.3', 'IRT', '123' ), array( '12.345', 'IRHR', '12345' ),
	array( '12.3456', 'IRHT', '123456' ), array( '1.001', 'IRT', null ), array( '2', 'USD', null ),
) as list( $amount, $currency, $expected ) ) {
	same( $expected, PL_WC_Iran_Payment_Order::to_rials( $amount, $currency ), 'Rial conversion for ' . $currency );
}

$sadad = new PL_WC_Sadad_API( 'vpg', base64_encode( '123456789012345678901234' ) );
same( true, $sadad->ready(), 'Configured Sadad client' );
same( false, ( new PL_WC_Sadad_API( 'vpg', 'bad' ) )->ready(), 'Reject malformed key' );
response( '{"ResCode":0,"Token":"some+token/"}' );
$request = array( 'TerminalId' => '1234', 'OrderId' => 5678, 'Amount' => 9000 );
same( 'some+token/', $sadad->purchase( $request, '' )['Token'], 'Sadad token response' );
list( $url, $arguments ) = end( $history );
same( 'https://sadad.shaparak.ir/VPG/api/v0/Request/PaymentRequest', $url, 'Sadad VPG endpoint' );
$body = json_decode( $arguments['body'], true, 12, JSON_THROW_ON_ERROR );
same( 'k5ATubL91oPnPprLPSM/JA==', $body['SignData'], '3DES test vector' );
same( 'https://sadad.shaparak.ir/VPG/Purchase?Token=some%2Btoken%2F', $sadad->payment_url( 'some+token/' ), 'Encoding hosted payment token' );

$root = new PL_WC_Sadad_API( 'root', base64_encode( '123456789012345678901234' ) );
$identity = '001234567890123456789012345678';
$root->purchase( $request, $identity );
list( $url, $arguments ) = end( $history );
same( 'https://sadad.shaparak.ir/api/v0/PaymentByIdentity/PaymentRequest', $url, 'Sadad identity endpoint' );
same( $identity, json_decode( $arguments['body'], true )['PaymentIdentity'], 'Preserve leading zeroes' );
response( '{"ResCode":100,"OrderId":5678,"Amount":9000}' );
same( '100', PL_WC_Sadad_API::code( $root->verify( 'some+token/' ) ), 'Previously verified Sadad response' );
same( 'https://sadad.shaparak.ir/api/v0/Advice/Verify', end( $history )[0], 'Sadad root Verify endpoint' );
response( '<html>Service unavailable</html>', 503 );
same( array(), $root->verify( 'some+token/' ), 'Sadad non-200 response' );

$mellat = new WC_Bankmellat_Bank( '1234', 'test&user', 'test<password>' );
response( soap( 'bpPayRequest', '0,REF123' ) );
same( '0,REF123', $mellat->call( 'bpPayRequest', array( 'amount' => '9000' ) ), 'Mellat PayRequest response' );
list( $url, $arguments ) = end( $history );
same( 'https://bpm.shaparak.ir/pgwchannel/services/pgw', $url, 'Mellat SOAP endpoint' );
$document = new DOMDocument();
same( true, $document->loadXML( $arguments['body'] ), 'Mellat XML encoding' );
same( 'test&user', $document->getElementsByTagName( 'userName' )[0]->textContent, 'Escaping SOAP credentials' );
response( soap( 'bpSettleRequest', '45' ) );
same( '45', $mellat->call( 'bpSettleRequest', array() ), 'Previously settled Mellat response' );
same( null, $mellat->call( 'bpVerifyRequest', array() ), 'Reject a response for a different operation' );
response( soap( 'bpVerifyRequest', '<o>0</o>' ) );
same( null, $mellat->call( 'bpVerifyRequest', array() ), 'Reject structured return values' );
$next_response = new RuntimeException( 'Simulation timeout' );
same( null, $mellat->call( 'bpInquiryRequest', array() ), 'Mellat transport timeout' );

echo "Protocol simulations passed for Mellat and Sadad.\n";
