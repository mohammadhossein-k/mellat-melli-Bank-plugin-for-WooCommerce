<?php
/**
 * Plugin Name: درگاه‌های پرداخت بانک ملت و سداد ووکامرس
 * Plugin URI: https://woosupport.ir
 * Description: درگاه‌های پرداخت به‌پرداخت ملت و بانک ملی (سداد) برای ووکامرس
 * Version: 4.5.1
 * Author: ووکامرس فارسی
 * Author URI: https://woosupport.ir
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.3
 * WC tested up to: 11.4.0
 */

defined( 'ABSPATH' ) || exit;

define( 'WC_BANKMELLAT_VERSION', '4.5.1' );

add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WC_Payment_Gateway' ) || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '8.3', '<' ) ) {
		return;
	}

	require_once __DIR__ . '/includes/class-iran-payment-order.php';
	$load_mellat = ! class_exists( 'WC_Gateway_Bankmellat' );
	if ( $load_mellat ) {
		require_once __DIR__ . '/class-wc-gateway-bankmellat.php';
	}
	require_once __DIR__ . '/includes/class-sadad-gateway.php';

	add_action( 'template_redirect', static function () {
		if ( is_checkout_pay_page() ) {
			nocache_headers();
			// Behpardakht requires the merchant domain in Referer. Omit the order URL and key.
			header( 'Referrer-Policy: origin' );
			wp_enqueue_script( 'wc-bankmellat-handoff', plugins_url( 'assets/handoff.js', __FILE__ ), array(), WC_BANKMELLAT_VERSION, true );
		}
	} );

	add_filter( 'woocommerce_payment_gateways', static function ( $gateways ) use ( $load_mellat ) {
		if ( $load_mellat ) {
			$gateways[] = 'WC_Gateway_Bankmellat';
		}
		$gateways[] = PL_WC_Sadad_Gateway::class;
		return $gateways;
	} );

	add_filter( 'woocommerce_rest_prepare_payment_gateway', static function ( $response, $gateway ) {
		if ( $gateway instanceof WC_Gateway_Bankmellat && $response instanceof WP_REST_Response ) {
			$data = $response->get_data();
			unset( $data['settings']['username'], $data['settings']['password'] );
			$response->set_data( $data );
		} elseif ( $gateway instanceof PL_WC_Sadad_Gateway && $response instanceof WP_REST_Response ) {
			$data = $response->get_data();
			unset( $data['settings']['terminal_key'] );
			$response->set_data( $data );
		}
		return $response;
	}, 100, 2 );

	// Background requests may run before WooCommerce has instantiated its gateways.
	add_action( 'wc_bankmellat_reconcile', static function ( $order_id, $sale_id, $try ) {
		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( isset( $gateways['bankmellat'] ) && $gateways['bankmellat'] instanceof WC_Gateway_Bankmellat ) {
			$gateways['bankmellat']->reconcile( $order_id, $sale_id, $try );
		}
	}, 10, 3 );

	add_action( PL_WC_Sadad_Gateway::RETRY, static function ( $order_id, $request_id, $attempt_index ) {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$gateway = $gateways[ PL_WC_Sadad_Gateway::ID ] ?? null;
		if ( $gateway instanceof PL_WC_Sadad_Gateway ) {
			$gateway->retry( $order_id, $request_id, $attempt_index );
		}
	}, 10, 3 );

	add_action( 'woocommerce_blocks_payment_method_type_registration', static function ( $registry ) use ( $load_mellat ) {
		require_once __DIR__ . '/includes/class-mellat-blocks.php';
		if ( $load_mellat ) {
			$registry->register( new WC_Bankmellat_Blocks() );
		}
		$registry->register( new WC_Bankmellat_Blocks( PL_WC_Sadad_Gateway::ID ) );
	} );
} );
