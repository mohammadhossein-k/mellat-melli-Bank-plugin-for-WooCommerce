<?php

defined( 'ABSPATH' ) || exit;

final class WC_Bankmellat_Bank {
	const PAYMENT_URL = 'https://bpm.shaparak.ir/pgwchannel/startpay.mellat';
	private const SERVICE_URL = 'https://bpm.shaparak.ir/pgwchannel/services/pgw';
	private const SOAP_NS = 'http://schemas.xmlsoap.org/soap/envelope/';
	private const BANK_NS = 'http://interfaces.core.sw.bps.com/';

	private $credentials;

	public function __construct( $terminal, $username, $password ) {
		$this->credentials = array(
			'terminalId'   => $terminal,
			'userName'     => $username,
			'userPassword' => $password,
		);
	}

	public static function is_long( $value ) {
		return is_string( $value ) && preg_match( '/\A[1-9][0-9]{0,18}\z/', $value )
			&& ( strlen( $value ) < 19 || strcmp( $value, '9223372036854775807' ) <= 0 );
	}

	public function call( $method, array $parameters ) {
		if ( ! in_array( $method, array( 'bpPayRequest', 'bpVerifyRequest', 'bpSettleRequest', 'bpInquiryRequest' ), true ) ) {
			return null;
		}
		$xml = new DOMDocument( '1.0', 'UTF-8' );
		$envelope = $xml->appendChild( $xml->createElementNS( self::SOAP_NS, 'soap:Envelope' ) );
		$body = $envelope->appendChild( $xml->createElementNS( self::SOAP_NS, 'soap:Body' ) );
		$request = $body->appendChild( $xml->createElementNS( self::BANK_NS, 'm:' . $method ) );
		foreach ( $this->credentials + $parameters as $name => $value ) {
			$request->appendChild( $xml->createElement( $name ) )->appendChild( $xml->createTextNode( $value ) );
		}

		$response = wp_safe_remote_post( self::SERVICE_URL, array(
			'headers'             => array( 'Content-Type' => 'text/xml; charset=utf-8', 'SOAPAction' => '""' ),
			'body'                => $xml->saveXML(),
			'timeout'             => 12,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => 65536,
		) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$content = wp_remote_retrieve_body( $response );
		$xml = new DOMDocument();
		if ( '' === $content || ! $xml->loadXML( $content, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) || $xml->doctype ) {
			return null;
		}
		$path = new DOMXPath( $xml );
		$path->registerNamespace( 'soap', self::SOAP_NS );
		$path->registerNamespace( 'm', self::BANK_NS );
		$result = $path->query( '/soap:Envelope/soap:Body/m:' . $method . 'Response/return' );
		if ( 1 !== $result->length || 0 !== $path->query( './*', $result->item( 0 ) )->length ) {
			return null;
		}

		return trim( $result->item( 0 )->textContent );
	}
}
