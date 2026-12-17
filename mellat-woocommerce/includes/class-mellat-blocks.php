<?php

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

final class WC_Bankmellat_Blocks extends AbstractPaymentMethodType {
	protected $name = 'bankmellat';
	private $gateway;

	public function __construct( $name = 'bankmellat' ) {
		$this->name = $name;
	}

	public function initialize() {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$this->gateway = $gateways[ $this->name ] ?? null;
	}

	public function is_active() {
		return $this->gateway && $this->gateway->is_available();
	}

	public function get_payment_method_script_handles() {
		wp_register_script(
			'wc-bankmellat-blocks',
			plugins_url( 'assets/blocks.js', dirname( __DIR__ ) . '/index.php' ),
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			WC_BANKMELLAT_VERSION,
			true
		);
		return array( 'wc-bankmellat-blocks' );
	}

	public function get_payment_method_data() {
		if ( ! $this->gateway ) {
			return array();
		}

		return array(
			'title'       => wp_strip_all_tags( $this->gateway->get_title() ),
			'description' => wp_strip_all_tags( $this->gateway->get_description() ),
			'supports'    => $this->get_supported_features(),
		);
	}

	public function get_supported_features() {
		return $this->gateway ? array_values( array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) ) : array();
	}
}
