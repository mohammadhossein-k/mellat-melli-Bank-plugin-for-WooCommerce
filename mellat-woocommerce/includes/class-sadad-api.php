<?php

defined( 'ABSPATH' ) || exit;

final class PL_WC_Sadad_API {
	private const HOST = 'https://sadad.shaparak.ir';
	private const PREFIXES = array( 'vpg' => '/VPG', 'root' => '' );
	private $key;
	private $profile;

	public function __construct( $profile, $key ) {
		$this->profile = $profile;
		$this->key = base64_decode( $key, true );
	}

	public function ready() {
		return isset( self::PREFIXES[ $this->profile ] ) && is_string( $this->key ) && 24 === strlen( $this->key )
			&& function_exists( 'openssl_get_cipher_methods' )
			&& in_array( 'des-ede3-ecb', openssl_get_cipher_methods(), true );
	}

	public static function token_is_valid( $token ) {
		return is_string( $token ) && preg_match( '~\A[A-Za-z0-9_+./=-]{1,512}\z~', $token );
	}

	public function purchase( array $request, $identity ) {
		$data = $request['TerminalId'] . ';' . $request['OrderId'] . ';' . $request['Amount'];
		$path = self::PREFIXES[ $this->profile ] . '/api/v0/Request/PaymentRequest';
		if ( '' !== $identity ) {
			$path = '/api/v0/PaymentByIdentity/PaymentRequest';
			$request['PaymentIdentity'] = $identity;
		}
		return $this->post( $path, $request, $data );
	}

	public function payment_url( $token ) {
		return self::HOST . self::PREFIXES[ $this->profile ] . '/Purchase?Token=' . rawurlencode( $token );
	}

	public function verify( $token ) {
		return $this->post( self::PREFIXES[ $this->profile ] . '/api/v0/Advice/Verify', array( 'Token' => $token ), $token );
	}

	private function post( $path, array $request, $data ) {
		// The provider's public protocol expects 3DES ECB with standard PKCS#7 padding.
		$signature = openssl_encrypt( $data, 'des-ede3-ecb', $this->key, OPENSSL_RAW_DATA );
		if ( false === $signature ) {
			return array();
		}
		$request['SignData'] = base64_encode( $signature );
		$response = wp_safe_remote_post( self::HOST . $path, array(
			'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
			'body' => wp_json_encode( $request ),
			'timeout' => 10,
			'redirection' => 0,
			'sslverify' => true,
			'limit_response_size' => 32768,
		) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true, 12, JSON_BIGINT_AS_STRING );
		return is_array( $data ) ? $data : array();
	}

	public static function code( array $response ) {
		$value = $response['ResCode'] ?? null;
		return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/\A-?[0-9]{1,6}\z/', (string) $value )
			? (string) $value : '';
	}
}
