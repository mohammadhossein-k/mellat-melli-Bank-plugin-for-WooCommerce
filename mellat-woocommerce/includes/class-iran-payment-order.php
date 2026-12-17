<?php

defined( 'ABSPATH' ) || exit;

final class PL_WC_Iran_Payment_Order {
	public static function to_rials( $amount, $currency ) {
		$currency = strtoupper( str_replace( array( '-', '_' ), ' ', trim( $currency ) ) );
		$scales = array(
			'IRR' => 0, 'RIAL' => 0, 'IRAN RIAL' => 0, 'IRANIAN RIAL' => 0, 'ریال' => 0, 'ریال ایران' => 0,
			'IRT' => 1, 'TOMAN' => 1, 'TOMAAN' => 1, 'IRAN TOMAN' => 1, 'IRANIAN TOMAN' => 1,
			'تومان' => 1, 'تومان ایران' => 1, 'IRHR' => 3, 'IRHT' => 4,
		);
		if ( ! isset( $scales[ $currency ] ) || ! is_numeric( $amount )
			|| ! preg_match( '/\A([0-9]+)(?:\.([0-9]+))?\z/', (string) $amount, $parts ) ) {
			return null;
		}
		$fraction = rtrim( $parts[2] ?? '', '0' );
		$scale = $scales[ $currency ];
		return strlen( $fraction ) <= $scale ? ltrim( $parts[1] . str_pad( $fraction, $scale, '0' ), '0' ) : null;
	}

	public static function locked( $order_id, callable $work ) {
		global $wpdb;
		// Keep the existing Mellat lock name for requests spanning an upgrade.
		$key = 'wc_mellat_' . md5( DB_NAME . '|' . $wpdb->prefix . '|' . $order_id );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $key ) ) ) {
			return null;
		}
		try {
			return $work();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}
}
