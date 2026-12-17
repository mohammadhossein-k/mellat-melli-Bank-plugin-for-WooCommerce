<?php

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sadad-api.php';

final class PL_WC_Sadad_Gateway extends WC_Payment_Gateway {
	const ID = 'pl_wc_sadad';
	const CALLBACK = 'pl_wc_sadad';
	const RETRY = 'pl_wc_sadad_verify';
	private const META = '_pl_wc_sadad_attempt';
	private const DELAYS = array( 30, 90, 180, 300 );

	public function __construct() {
		$this->id = self::ID;
		$this->method_title = 'بانک ملی ایران (سداد)';
		$this->method_description = 'پرداخت اینترنتی سداد با تأیید مبلغ و شماره درخواست در پاسخ بانک.';
		$this->supports = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_' . self::CALLBACK, array( $this, 'callback' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'display_result' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array( 'title' => 'فعال‌سازی', 'type' => 'checkbox', 'label' => 'فعال‌سازی درگاه سداد', 'default' => 'no' ),
			'title' => array( 'title' => 'عنوان', 'type' => 'text', 'default' => 'بانک ملی ایران (سداد)' ),
			'description' => array( 'title' => 'توضیحات', 'type' => 'textarea', 'default' => 'پرداخت با کارت‌های عضو شتاب از طریق درگاه سداد' ),
			'profile' => array(
				'title' => 'مسیر سرویس اعلام‌شده برای ترمینال', 'type' => 'select', 'default' => 'vpg',
				'options' => array( 'vpg' => 'مسیر VPG', 'root' => 'مسیر مستقیم /api' ),
			),
			'merchant' => array( 'title' => 'شماره پذیرنده', 'type' => 'text', 'default' => '' ),
			'terminal' => array( 'title' => 'شماره ترمینال', 'type' => 'text', 'default' => '' ),
			'terminal_key' => array(
				'title' => 'کلید تراکنش', 'type' => 'password', 'default' => '',
				'description' => 'کادر خالی کلید ذخیره‌شده را حفظ می‌کند.',
				'custom_attributes' => array( 'autocomplete' => 'new-password' ),
			),
			'identity' => array(
				'title' => 'شناسه پرداخت سازمانی ۳۰ رقمی', 'type' => 'text', 'default' => '',
				'description' => 'برای پذیرنده سازمانی که سداد سرویس پرداخت با شناسه را فعال کرده است.',
			),
			'send_mobile' => array(
				'title' => 'ارسال شماره همراه', 'type' => 'checkbox', 'default' => 'no',
				'label' => 'شماره همراه صورتحساب برای قابلیت نمایش کارت‌های ذخیره‌شده به سداد فرستاده شود.',
			),
			'success_message' => array( 'title' => 'پیام موفق', 'type' => 'textarea', 'default' => 'پرداخت موفق بود. کد رهگیری {trace}' ),
			'cancel_message' => array( 'title' => 'پیام انصراف', 'type' => 'textarea', 'default' => 'پرداخت به درخواست شما متوقف شد.' ),
			'failed_message' => array( 'title' => 'پیام ناموفق', 'type' => 'textarea', 'default' => 'پرداخت ناموفق بود. {fault}' ),
		);
	}

	public function generate_password_html( $key, $data ) {
		$stored = $this->get_option( $key );
		$this->settings[ $key ] = '';
		try {
			return parent::generate_password_html( $key, $data );
		} finally {
			$this->settings[ $key ] = $stored;
		}
	}

	public function validate_password_field( $key, $value ) {
		return is_string( $value ) && '' !== trim( $value )
			? parent::validate_password_field( $key, $value ) : $this->get_option( $key );
	}

	public function validate_identity_field( $key, $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' !== $value && ! preg_match( '/\A[0-9]{30}\z/', $value ) ) {
			throw new Exception( 'شناسه پرداخت سازمانی باید دقیقاً ۳۰ رقم انگلیسی باشد.' );
		}
		return $value;
	}

	private function api( $profile ) {
		return new PL_WC_Sadad_API( $profile, $this->get_option( 'terminal_key' ) );
	}

	public function is_available() {
		$identity = $this->get_option( 'identity' );
		return PHP_INT_SIZE >= 8 && parent::is_available() && $this->api( $this->get_option( 'profile' ) )->ready()
			&& preg_match( '/\A[0-9]{1,24}\z/', $this->get_option( 'merchant' ) )
			&& preg_match( '/\A[0-9]{1,24}\z/', $this->get_option( 'terminal' ) )
			&& ( '' === $identity || preg_match( '/\A[0-9]{30}\z/', $identity ) );
	}

	public function process_payment( $order_id ) {
		$url = PL_WC_Iran_Payment_Order::locked( $order_id, function () use ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order || self::ID !== $order->get_payment_method()
				|| $order->get_date_paid() || ! $order->needs_payment() || ! $this->is_available() ) {
				return null;
			}
			return $this->start_payment( $order );
		} );
		if ( $url ) {
			return array( 'result' => 'success', 'redirect' => $url );
		}
		$message = $this->message( 'failed', 'در حال حاضر شروع پرداخت سداد برای این سفارش ممکن نیست.' );
		wc_add_notice( $message, 'error' );
		return array( 'result' => 'failure', 'message' => wp_strip_all_tags( $message ) );
	}

	private function start_payment( WC_Order $order ) {
		$amount = PL_WC_Iran_Payment_Order::to_rials( $order->get_total( 'edit' ), $order->get_currency( 'edit' ) );
		if ( null === $amount || (int) $amount < 1 || (string) (int) $amount !== $amount ) {
			return null;
		}
		$old = $order->get_meta( self::META );
		if ( ! empty( $old['token'] ) && empty( $old['outcome'] ) ) {
			if ( ! $this->matches_order( $order, $old ) || ! empty( $old['checking'] ) ) {
				return null;
			}
			return $this->api( $old['profile'] )->payment_url( $old['token'] );
		}
		if ( ! empty( $old['outcome'] ) && 'review' === $old['outcome'] ) {
			return null;
		}

		$secret = bin2hex( random_bytes( 24 ) );
		$callback = add_query_arg( array( 'order' => $order->get_id(), 'sadad_state' => $secret ), WC()->api_request_url( self::CALLBACK ) );
		$url = wp_parse_url( $callback );
		if ( 'https' !== ( $url['scheme'] ?? '' ) || empty( $url['host'] )
			|| 0 !== strcasecmp( $url['host'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) )
			|| isset( $url['user'] ) || isset( $url['pass'] ) || isset( $url['fragment'] ) ) {
			return null;
		}
		// 16 decimal digits, within both the gateway's signed long and PHP's exact integer range.
		$request_id = random_int( 1000000000000000, 9007199254740991 );
		$profile = $this->get_option( 'profile' );
		$request = array(
			'MerchantId' => $this->get_option( 'merchant' ),
			'TerminalId' => $this->get_option( 'terminal' ),
			'Amount' => (int) $amount,
			'OrderId' => $request_id,
			'LocalDateTime' => ( new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) ) )->format( 'm/d/Y h:i:s A' ),
			'ReturnUrl' => $callback,
		);
		if ( 'yes' === $this->get_option( 'send_mobile' ) ) {
			$mobile = preg_replace( '/[\s()\-]+/u', '', strtr( $order->get_billing_phone(), array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) ) );
			$mobile = preg_replace( '/\A(?:\+98|0098|98)(?=9[0-9]{9}\z)/', '0', $mobile );
			if ( preg_match( '/\A09[0-9]{9}\z/', $mobile ) ) {
				$request['UserId'] = $mobile;
			}
		}
		$api = $this->api( $profile );
		$response = $api->purchase( $request, $this->get_option( 'identity' ) );
		$code = PL_WC_Sadad_API::code( $response );
		if ( '0' !== $code || ! PL_WC_Sadad_API::token_is_valid( $response['Token'] ?? null ) ) {
			$order->add_order_note( 'سداد ـ ایجاد درخواست موفق نبود. کد پاسخ ' . ( $code ?: 'نامشخص' ) );
			return null;
		}
		$attempt = array(
			'token' => $response['Token'], 'state' => hash( 'sha256', $secret ), 'request' => (string) $request_id,
			'profile' => $profile, 'terminal' => $request['TerminalId'], 'merchant' => $request['MerchantId'],
			'amount' => $amount, 'currency' => $order->get_currency( 'edit' ), 'total' => $order->get_total( 'edit' ),
		);
		$this->save( $order, $attempt );
		$order->read_meta_data( true );
		return $attempt === $order->get_meta( self::META ) ? $api->payment_url( $attempt['token'] ) : null;
	}

	private function matches_order( WC_Order $order, array $attempt ) {
		return self::ID === $order->get_payment_method() && ! $order->get_date_paid()
			&& $order->has_status( array( 'pending', 'failed', 'on-hold' ) )
			&& $this->get_option( 'terminal' ) === $attempt['terminal'] && $this->get_option( 'merchant' ) === $attempt['merchant']
			&& $order->get_currency( 'edit' ) === $attempt['currency'] && $order->get_total( 'edit' ) === $attempt['total'];
	}

	public function callback() {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		// phpcs:disable WordPress.Security.NonceVerification -- The provider uses the per-attempt state instead of a WP session.
		$id = $this->input( $_GET, 'order' );
		$state = $this->input( $_GET, 'sadad_state' );
		$token = $this->input( $_POST, 'token' );
		$request_id = $this->input( $_POST, 'OrderId' );
		$code = $this->input( $_POST, 'ResCode' );
		// phpcs:enable WordPress.Security.NonceVerification
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
			|| (int) $id < 1 || (string) (int) $id !== $id || ! preg_match( '/\A[a-f0-9]{48}\z/', $state )
			|| ! PL_WC_Sadad_API::token_is_valid( $token ) || ! preg_match( '/\A-?[0-9]{1,6}\z/', $code ) ) {
			$this->invalid_callback();
		}
		$order = PL_WC_Iran_Payment_Order::locked( $id, function () use ( $id, $state, $token, $request_id, $code ) {
			$order = wc_get_order( $id );
			$attempt = $order instanceof WC_Order ? $order->get_meta( self::META ) : null;
			if ( empty( $attempt['state'] ) || ! hash_equals( $attempt['state'], hash( 'sha256', $state ) )
				|| ! hash_equals( $attempt['token'], $token ) || $attempt['request'] !== $request_id ) {
				return false;
			}
			if ( $order->get_date_paid() || ! empty( $attempt['outcome'] ) ) {
				return $order;
			}
			if ( '0' !== $code && empty( $attempt['checking'] ) ) {
				$this->record( $order, $attempt, in_array( $code, array( '1', '17' ), true ) ? 'cancel' : 'failed', $code );
				return $order;
			}
			$attempt['checking'] = true;
			$this->save( $order, $attempt );
			$order->read_meta_data( true );
			if ( $attempt !== $order->get_meta( self::META ) ) {
				return null;
			}
			$this->schedule( $order->get_id(), $attempt['request'], 0 );
			$this->verify( $order, $attempt );
			return $order;
		} );
		if ( null === $order ) {
			wp_die( 'پرداخت در حال بررسی است. کمی بعد دوباره تلاش کنید.', 'سداد', array( 'response' => 503 ) );
		}
		if ( false === $order ) {
			$this->invalid_callback();
		}
		wp_safe_redirect( $this->get_return_url( $order ), 303 );
		exit;
	}

	private function input( array $source, $key ) {
		return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? wp_unslash( $source[ $key ] ) : '';
	}

	private function invalid_callback() {
		wp_die( 'اطلاعات بازگشت از سداد معتبر نیست.', 'سداد', array( 'response' => 400 ) );
	}

	private function save( WC_Order $order, array $attempt ) {
		$order->update_meta_data( self::META, $attempt );
		$order->save_meta_data();
	}

	private function record( WC_Order $order, array $attempt, $outcome, $reason ) {
		$attempt['outcome'] = $outcome;
		$attempt['reason'] = $reason;
		$this->save( $order, $attempt );
		$order->add_order_note( sprintf( 'سداد ـ درخواست %s، وضعیت %s، نتیجه %s', $attempt['request'], $outcome, $reason ) );
	}

	private function verify( WC_Order $order, array $attempt ) {
		if ( ! $this->matches_order( $order, $attempt ) ) {
			$this->record( $order, $attempt, 'review', 'order_or_terminal_changed' );
			return;
		}
		// A prior Verify may have succeeded before WooCommerce saved the paid status.
		if ( ! empty( $attempt['trace'] ) && ! empty( $attempt['reference'] ) ) {
			$this->complete( $order, $attempt );
			return;
		}
		$api = $this->api( $attempt['profile'] );
		if ( ! $api->ready() ) {
			$this->record( $order, $attempt, 'review', 'order_or_terminal_changed' );
			return;
		}
		$response = $api->verify( $attempt['token'] );
		$code = PL_WC_Sadad_API::code( $response );
		if ( in_array( $code, array( '-1', '101' ), true ) ) {
			$this->record( $order, $attempt, 'review', 'verify_' . $code );
			return;
		}
		if ( ! in_array( $code, array( '0', '100' ), true ) ) {
			return;
		}
		$trace = $this->number_field( $response, 'SystemTraceNo' );
		$reference = $this->number_field( $response, 'RetrivalRefNo' ) ?: $this->number_field( $response, 'RetrievalRefNo' );
		$fresh = new WC_Order( $order->get_id() );
		if ( ! $this->matches_order( $fresh, $attempt ) || $attempt['request'] !== $this->number_field( $response, 'OrderId' )
			|| $attempt['amount'] !== $this->number_field( $response, 'Amount' ) || '' === $trace || '' === $reference ) {
			$this->record( $fresh, $attempt, 'review', 'receipt_mismatch' );
			return;
		}
		$attempt['trace'] = $trace;
		$attempt['reference'] = $reference;
		$this->save( $fresh, $attempt );
		$fresh->read_meta_data( true );
		if ( $attempt === $fresh->get_meta( self::META ) ) {
			$this->complete( $fresh, $attempt );
		}
	}

	private function complete( WC_Order $order, array $attempt ) {
		$reference = $attempt['reference'];
		$order->payment_complete( $reference );
		$fresh = new WC_Order( $order->get_id() );
		if ( $fresh->get_date_paid() && $reference === $fresh->get_transaction_id() ) {
			$this->record( $fresh, $attempt, 'success', $reference );
		}
	}

	private function number_field( array $response, $name ) {
		$value = $response[ $name ] ?? null;
		return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/\A[0-9]{1,24}\z/', (string) $value )
			? (string) $value : '';
	}

	private function schedule( $order_id, $request_id, $attempt_index ) {
		$args = array( $order_id, $request_id, $attempt_index );
		if ( isset( self::DELAYS[ $attempt_index ] ) && function_exists( 'as_has_scheduled_action' )
			&& ! as_has_scheduled_action( self::RETRY, $args, 'pl-wc-sadad' ) ) {
			as_schedule_single_action( time() + self::DELAYS[ $attempt_index ], self::RETRY, $args, 'pl-wc-sadad' );
		}
	}

	public function retry( $order_id, $request_id, $attempt_index ) {
		$result = PL_WC_Iran_Payment_Order::locked( $order_id, function () use ( $order_id, $request_id, $attempt_index ) {
			$order = wc_get_order( $order_id );
			$attempt = $order instanceof WC_Order ? $order->get_meta( self::META ) : null;
			if ( ! empty( $attempt['checking'] ) && empty( $attempt['outcome'] )
				&& $attempt['request'] === $request_id && ! $order->get_date_paid() ) {
				$this->schedule( $order_id, $request_id, $attempt_index + 1 );
				$this->verify( $order, $attempt );
				if ( ! isset( self::DELAYS[ $attempt_index + 1 ] ) ) {
					$order->read_meta_data( true );
					$latest = $order->get_meta( self::META );
					if ( empty( $latest['outcome'] ) ) {
						$this->record( $order, $latest, 'review', 'verify_timeout' );
					}
				}
			}
			return true;
		} );
		if ( null === $result ) {
			$this->schedule( $order_id, $request_id, $attempt_index + 1 );
		}
	}

	private function message( $status, $fault = '', array $attempt = array() ) {
		$template = $this->get_option( $status . '_message' );
		$message = strtr( $template, array(
			'{fault}' => $fault, '{trace}' => $attempt['trace'] ?? '', '{reference}' => $attempt['reference'] ?? '',
		) );
		if ( 'failed' === $status && '' !== $fault && false === strpos( $template, '{fault}' ) ) {
			$message .= '<br>' . esc_html( $fault );
		}
		return wp_kses_post( $message );
	}

	public function display_result( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || self::ID !== $order->get_payment_method() ) {
			return;
		}
		$attempt = $order->get_meta( self::META );
		$outcome = $attempt['outcome'] ?? '';
		if ( $order->get_date_paid() && ! empty( $attempt['trace'] ) && $order->get_transaction_id() === $attempt['reference'] ) {
			$message = $this->message( 'success', '', $attempt );
			if ( false === strpos( $message, $attempt['trace'] ) ) {
				$message .= '<br>کد رهگیری سداد ' . esc_html( $attempt['trace'] );
			}
			wc_print_notice( $message, 'success' );
		} elseif ( in_array( $outcome, array( 'failed', 'cancel' ), true ) ) {
			wc_print_notice( $this->message( $outcome, 'کد پاسخ سداد ' . $attempt['reason'] ), 'error' );
		} elseif ( 'review' === $outcome || ! empty( $attempt['checking'] ) ) {
			wc_print_notice( 'نتیجه پرداخت سداد در حال بررسی است. در صورت کسر وجه، پرداخت را تکرار نکنید.', 'notice' );
		}
	}
}
