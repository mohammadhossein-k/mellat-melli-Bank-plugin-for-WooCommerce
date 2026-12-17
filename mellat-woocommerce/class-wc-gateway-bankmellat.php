<?php

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-mellat-bank.php';

class WC_Gateway_Bankmellat extends WC_Payment_Gateway {
	private const ATTEMPT = '_wc_bankmellat_attempt';
	private const START_FAILURE = '_wc_bankmellat_start_failure';
	private const GROUP = 'wc-bankmellat';
	private const RETRY_DELAYS = array( 30, 120, 300, 600, 1800 );
	private $terminal;
	private $username;
	private $password;

	public function __construct() {
		$this->id = 'bankmellat';
		$this->method_title = 'بانک ملت';
		$this->method_description = 'پرداخت اینترنتی از طریق درگاه به‌پرداخت ملت. دامنه بازگشت و آی‌پی خروجی میزبان باید نزد پذیرنده ثبت شده باشند.';
		$this->icon = apply_filters( 'WC_BankMellat_logo', plugins_url( 'assets/images/logo.png', __FILE__ ) );
		$this->has_fields = false;
		$this->supports = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();
		$this->title = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->terminal = ltrim( trim( $this->get_option( 'terminal' ) ), '0' );
		$this->username = $this->get_option( 'username' );
		$this->password = $this->get_option( 'password' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'Send_to_BankMellat_Gateway_By_HANNANStd' ) );
		add_action( 'woocommerce_api_wc_gateway_bankmellat', array( $this, 'Return_from_BankMellat_Gateway_By_HANNANStd' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'payment_notice' ) );
	}

	public function admin_options() {
		do_action( 'WC_Gateway_Payment_Actions', 'Woocommerce.ir' );
		if ( ! class_exists( 'DOMDocument' ) ) {
			echo '<div class="notice notice-error"><p>برای ارتباط با بانک ملت، افزونه DOM/XML در PHP میزبان باید فعال باشد.</p></div>';
		}
		parent::admin_options();
	}

	public function init_form_fields() {
		$this->form_fields = apply_filters( 'WC_BankMellat_Config', array(
			'enabled' => array(
				'title'   => 'فعالسازی',
				'type'    => 'checkbox',
				'label'   => 'فعالسازی درگاه بانک ملت',
				'default' => 'no',
			),
			'title' => array(
				'title'   => 'عنوان درگاه',
				'type'    => 'text',
				'default' => 'بانک ملت',
			),
			'description' => array(
				'title'   => 'توضیحات درگاه',
				'type'    => 'text',
				'default' => 'پرداخت با کارت‌های عضو شتاب از طریق درگاه بانک ملت',
			),
			'terminal' => array(
				'title'   => 'شماره ترمینال',
				'type'    => 'text',
				'default' => '',
			),
			'username' => array(
				'title'   => 'نام کاربری',
				'type'    => 'text',
				'default' => '',
			),
			'password' => array(
				'title'             => 'رمز عبور',
				'type'              => 'password',
				'default'           => '',
				'description'       => 'برای حفظ رمز ذخیره‌شده، کادر را خالی بگذارید.',
				'custom_attributes' => array( 'autocomplete' => 'new-password' ),
			),
			'redirect_mode' => array(
				'title'   => 'روش انتقال به بانک',
				'type'    => 'select',
				'default' => 'confirm',
				'options' => array(
					'direct'  => 'مستقیم بعد از ثبت سفارش',
					'confirm' => 'با تأیید مشتری در صفحه پرداخت سفارش',
				),
			),
			'show_tracking' => array(
				'title'   => 'نمایش کد رهگیری',
				'type'    => 'checkbox',
				'label'   => 'کد رهگیری بانک در صفحه بازگشت از پرداخت موفق نمایش داده شود.',
				'default' => 'yes',
			),
			'customer_error_notes' => array(
				'title'   => 'یادداشت خطا برای مشتری',
				'type'    => 'checkbox',
				'label'   => 'دلیل قابل نمایش خطا در یادداشت مشتری ثبت شود.',
				'default' => 'yes',
			),
			'success_massage' => array(
				'title'       => 'پیام پرداخت موفق',
				'type'        => 'textarea',
				'description' => 'برای کد رهگیری از {transaction_id} و برای شماره درخواست از {SaleOrderId} استفاده کنید.',
				'default'     => 'سفارش شما با موفقیت پرداخت شد.',
			),
			'failed_massage' => array(
				'title'       => 'پیام پرداخت ناموفق',
				'type'        => 'textarea',
				'description' => 'برای درج دلیل خطا در متن از {fault} استفاده کنید. اگر درج نشود، دلیل به انتهای پیام اضافه می‌شود.',
				'default'     => 'پرداخت ناموفق بود. لطفاً دوباره تلاش کنید.',
			),
			'cancelled_massage' => array(
				'title'   => 'پیام انصراف از پرداخت',
				'type'    => 'textarea',
				'default' => 'پرداخت به دلیل انصراف ناتمام ماند.',
			),
		) );
	}

	public function generate_password_html( $key, $data ) {
		if ( 'password' !== $key ) {
			return parent::generate_password_html( $key, $data );
		}
		$stored = $this->get_option( $key );
		$this->settings[ $key ] = '';
		try {
			return parent::generate_password_html( $key, $data );
		} finally {
			$this->settings[ $key ] = $stored;
		}
	}

	public function validate_password_field( $key, $value ) {
		if ( 'password' === $key && ( ! is_string( $value ) || '' === trim( $value ) ) ) {
			return $this->get_option( $key );
		}
		return parent::validate_password_field( $key, $value );
	}

	private function bank_ready() {
		return class_exists( 'DOMDocument' ) && WC_Bankmellat_Bank::is_long( $this->terminal )
			&& '' !== $this->username && '' !== $this->password;
	}

	public function is_available() {
		return parent::is_available() && $this->bank_ready();
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! $order->needs_payment() || $this->id !== $order->get_payment_method() || ! $this->is_available() ) {
			return $this->checkout_error( 'درگاه بانک ملت برای این سفارش در دسترس نیست.' );
		}
		if ( null === $this->amount_in_rials( $order ) ) {
			return $this->checkout_error( $this->failure_message( '25' ) );
		}

		if ( 'direct' === $this->get_option( 'redirect_mode' ) ) {
			$result = $this->prepare_handoff( $order_id );
			if ( ! isset( $result['ref'] ) ) {
				return $this->checkout_error( $this->failure_message( $result['error'] ?? 'busy' ) );
			}
		}
		return array( 'result' => 'success', 'redirect' => $order->get_checkout_payment_url( true ) );
	}

	private function checkout_error( $message ) {
		wc_add_notice( $message, 'error' );
		return array( 'result' => 'failure', 'message' => wp_strip_all_tags( $message ) );
	}

	private function amount_in_rials( WC_Order $order ) {
		$currency = (string) apply_filters( 'WC_BankMellat_Currency', $order->get_currency(), $order->get_id() );
		$code = strtoupper( str_replace( array( '-', '_' ), ' ', trim( $currency ) ) );
		$scales = array(
			'IRR' => 0, 'RIAL' => 0, 'IRAN RIAL' => 0, 'IRANIAN RIAL' => 0, 'ریال' => 0, 'ریال ایران' => 0,
			'IRT' => 1, 'TOMAN' => 1, 'TOMAAN' => 1,
			'IRAN TOMAN' => 1, 'IRANIAN TOMAN' => 1, 'تومان' => 1, 'تومان ایران' => 1,
			'IRHR' => 3, 'IRHT' => 4,
		);
		if ( ! isset( $scales[ $code ] ) ) {
			return null;
		}

		$amount = apply_filters( 'woocommerce_order_amount_total_IRANIAN_gateways_before_check_currency', $order->get_total(), $currency );
		if ( ! is_numeric( $amount ) || ! preg_match( '/\A([0-9]+)(?:\.([0-9]+))?\z/', (string) $amount, $parts ) ) {
			return null;
		}

		$scale = $scales[ $code ];
		$fraction = rtrim( $parts[2] ?? '', '0' );
		if ( strlen( $fraction ) > $scale ) {
			return null;
		}
		$amount = ltrim( $parts[1] . str_pad( $fraction, $scale, '0' ), '0' );
		$amount = apply_filters( 'woocommerce_order_amount_total_IRANIAN_gateways_after_check_currency', $amount, $currency );
		$amount = apply_filters( 'woocommerce_order_amount_total_IRANIAN_gateways_irr', $amount, $currency );
		$amount = apply_filters( 'woocommerce_order_amount_total_Mellat_gateway', $amount, $currency );
		$amount = is_numeric( $amount ) ? (string) $amount : '';
		return WC_Bankmellat_Bank::is_long( $amount ) ? $amount : null;
	}

	public function Send_to_BankMellat_Gateway_By_HANNANStd( $order_id ) {
		$order = wc_get_order( $order_id );
		// WooCommerce protects the receipt with this order key. Validate it again before rendering.
		$key = $this->request_value( $_GET, 'key' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $order instanceof WC_Order || ! hash_equals( $order->get_order_key(), $key ) || $this->id !== $order->get_payment_method() || ! $order->needs_payment() ) {
			return;
		}

		do_action( 'WC_Gateway_Payment_Actions', 'Woocommerce.ir' );
		$method = $this->request_method();
		if ( 'get' === $method ) {
			$this->payment_notice( $order_id );
			$attempt = $order->get_meta( self::ATTEMPT );
			if ( 'direct' === $this->get_option( 'redirect_mode' ) && $this->is_available()
				&& ! empty( $attempt['ref'] ) && empty( $attempt['closed'] ) && empty( $attempt['reference'] )
				&& $this->matches_order( $order, $attempt, $this->amount_in_rials( $order ) ) ) {
				$this->bank_form( $order, $attempt['ref'] );
				return;
			}
		}
		if ( 'post' === $method && isset( $_POST['bankmellat_submit'] ) ) {
			$nonce = $this->request_value( $_POST, '_bankmellat_nonce' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified before processing below.
			if ( ! wp_verify_nonce( $nonce, 'bankmellat_pay_' . $order_id ) ) {
				wc_print_notice( 'اعتبار فرم پرداخت تمام شده است. صفحه را دوباره باز کنید.', 'error' );
			} elseif ( ! $this->is_available() ) {
				wc_print_notice( 'درگاه بانک ملت در دسترس نیست.', 'error' );
			} else {
				$result = $this->prepare_handoff( $order_id );
				if ( isset( $result['ref'] ) ) {
					$this->bank_form( $order, $result['ref'] );
					return;
				}

				$fault = $result['error'] ?? 'busy';
				$notice = apply_filters( 'WC_BankMellat_Send_to_Gateway_Failed_Notice', $this->failure_message( $fault ), $order_id, $fault );
				if ( $notice ) {
					wc_print_notice( $notice, 'error' );
				}
			}
		}

		$form = '<form method="post" class="bankmellat-checkout-form" id="bankmellat-checkout-form">'
			. wp_nonce_field( 'bankmellat_pay_' . $order_id, '_bankmellat_nonce', false, false )
			. '<input type="submit" class="button alt" id="bankmellat-payment-button" name="bankmellat_submit" value="پرداخت با بانک ملت"> '
			. '<a class="button cancel" href="' . esc_url( wc_get_checkout_url() ) . '">بازگشت</a></form>';
		$form = apply_filters( 'WC_BankMellat_Form', $form, $order_id, WC() );
		do_action( 'WC_BankMellat_Gateway_Before_Form', $order_id, WC() );
		echo wp_kses( $form, array(
			'form' => array( 'action' => true, 'method' => true, 'class' => true, 'id' => true ),
			'input' => array( 'type' => true, 'name' => true, 'class' => true, 'id' => true, 'value' => true ),
			'a' => array( 'class' => true, 'href' => true ),
			'br' => array(),
		) );
		do_action( 'WC_BankMellat_Gateway_After_Form', $order_id, WC() );
	}

	private function prepare_handoff( $order_id ) {
		return $this->locked( $order_id, function () use ( $order_id ) {
			$order = wc_get_order( $order_id );
			$result = $this->start_payment( $order );
			if ( ! $order instanceof WC_Order ) {
				return $result;
			}
			$fault = $result['error'] ?? '';
			$previous_fault = $order->get_meta( self::START_FAILURE );
			if ( '' === $fault && '' !== $previous_fault ) {
				$order->delete_meta_data( self::START_FAILURE );
				$order->save_meta_data();
			} elseif ( '' !== $fault && $fault !== $previous_fault && ! in_array( $fault, array( 'busy', 'pending', 'order' ), true ) ) {
				$order->update_meta_data( self::START_FAILURE, $fault );
				$order->save_meta_data();
				$note = apply_filters( 'WC_BankMellat_Send_to_Gateway_Failed_Note', 'خطا در اتصال به درگاه ملت (' . $fault . ') ـ ' . $this->fault( $fault ), $order_id, $fault );
				if ( $note ) {
					$order->add_order_note( $note );
				}
				$this->add_customer_error_note( $order, $fault );
				do_action( 'WC_BankMellat_Send_to_Gateway_Failed', $order_id, $fault );
			}
			return $result;
		} );
	}

	private function start_payment( $order ) {
		if ( ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() || ! $order->needs_payment() ) {
			return array( 'error' => 'order' );
		}
		$amount = $this->amount_in_rials( $order );
		if ( null === $amount ) {
			return array( 'error' => '25' );
		}

		$attempt = $order->get_meta( self::ATTEMPT );
		if ( ! empty( $attempt['ref'] ) && empty( $attempt['closed'] ) ) {
			// A second reference could let the customer pay twice. Reuse an open payment link.
			if ( ! empty( $attempt['reference'] ) || ! $this->matches_order( $order, $attempt, $amount ) ) {
				return array( 'error' => 'pending' );
			}
			return array( 'ref' => $attempt['ref'] );
		}

		$sale_id = (string) random_int( 100000000, 999999999 ) . (string) random_int( 100000000, 999999999 );
		$token = bin2hex( random_bytes( 24 ) );
		$callback = add_query_arg( array( 'wc_order' => $order->get_id(), 'mellat_token' => $token ), WC()->api_request_url( 'WC_Gateway_Bankmellat' ) );
		$target = wp_parse_url( $callback );
		if ( 'https' !== ( $target['scheme'] ?? '' ) || empty( $target['host'] )
			|| 0 !== strcasecmp( $target['host'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) )
			|| isset( $target['user'] ) || isset( $target['pass'] ) || isset( $target['fragment'] ) ) {
			return array( 'error' => 'https' );
		}

		do_action( 'WC_BankMellat_Gateway_Payment', $order->get_id() );
		$local = new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) );
		$result = $this->bank()->call( 'bpPayRequest', array(
			'orderId'        => $sale_id,
			'amount'         => $amount,
			'localDate'      => $local->format( 'Ymd' ),
			'localTime'      => $local->format( 'His' ),
			'additionalData' => 'Order_Number : ' . $order->get_id(),
			'callBackUrl'    => $callback,
			'payerId'        => '0',
		) );
		$parts = explode( ',', (string) $result, 2 );
		if ( '0' !== $parts[0] || ! $this->valid_ref( $parts[1] ?? '' ) ) {
			return array( 'error' => preg_match( '/\A[1-9][0-9]{0,3}\z/', $parts[0] ) ? $parts[0] : 'connection' );
		}

		$attempt = array(
			'sale_id'     => $sale_id,
			'ref'         => $parts[1],
			'token_hash'  => hash( 'sha256', $token ),
			'terminal'    => $this->terminal,
			'total'       => $order->get_total( 'edit' ),
			'currency'    => $order->get_currency( 'edit' ),
			'amount'      => $amount,
		);
		$this->save_attempt( $order, $attempt );
		$order->read_meta_data( true );
		if ( $attempt !== $order->get_meta( self::ATTEMPT ) ) {
			return array( 'error' => 'storage' );
		}
		return array( 'ref' => $parts[1] );
	}

	private function bank_form( WC_Order $order, $ref ) {
		$notice = apply_filters( 'WC_BankMellat_Before_Send_to_Gateway_Notice', 'برای ادامه به درگاه بانک ملت بروید.', $order->get_id() );
		if ( $notice ) {
			wc_print_notice( $notice, 'notice' );
		}
		do_action( 'WC_BankMellat_Before_Send_to_Gateway', $order->get_id() );
		printf(
			'<form id="redirect_to_mellat" method="post" action="%s" data-mellat-autosubmit><input type="hidden" name="RefId" value="%s"><button type="submit" class="button alt">ورود به درگاه بانک ملت</button></form>',
			esc_url( WC_Bankmellat_Bank::PAYMENT_URL ),
			esc_attr( $ref )
		);
	}

	private function matches_order( WC_Order $order, array $attempt, $amount ) {
		return $attempt['terminal'] === $this->terminal && $attempt['amount'] === $amount
			&& $attempt['currency'] === $order->get_currency( 'edit' ) && $attempt['total'] === $order->get_total( 'edit' );
	}

	private function bank() {
		return new WC_Bankmellat_Bank( $this->terminal, $this->username, $this->password );
	}

	private function request_value( array $source, $key ) {
		return isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? wp_unslash( $source[ $key ] ) : '';
	}

	private function request_method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
	}

	private function valid_ref( $ref ) {
		return (bool) preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/', $ref );
	}

	private function locked( $order_id, callable $work ) {
		return PL_WC_Iran_Payment_Order::locked( $order_id, $work );
	}

	public function Return_from_BankMellat_Gateway_By_HANNANStd() {
		header( 'Referrer-Policy: no-referrer' );
		// The bank POST has no WordPress session. Validate the per-attempt token and bank identifiers before any changes.
		// phpcs:disable WordPress.Security.NonceVerification
		$order_id = $this->request_value( $_GET, 'wc_order' );
		$token = $this->request_value( $_GET, 'mellat_token' );
		$ref = $this->request_value( $_POST, 'RefId' );
		$sale_id = $this->request_value( $_POST, 'SaleOrderId' );
		$reference = $this->request_value( $_POST, 'SaleReferenceId' );
		$code = $this->request_value( $_POST, 'ResCode' );
		// phpcs:enable WordPress.Security.NonceVerification

		if ( 'post' !== $this->request_method() || ! WC_Bankmellat_Bank::is_long( $order_id )
			|| (string) (int) $order_id !== $order_id || ! preg_match( '/\A[a-f0-9]{48}\z/', $token )
			|| ! WC_Bankmellat_Bank::is_long( $sale_id ) || ! $this->valid_ref( $ref )
			|| ! preg_match( '/\A(?:0|[1-9][0-9]{0,3})\z/', $code )
			|| ( '0' === $code && ! WC_Bankmellat_Bank::is_long( $reference ) ) ) {
			$this->invalid_callback();
		}

		$result = $this->locked( $order_id, function () use ( $order_id, $token, $ref, $sale_id, $reference, $code ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				return 'invalid';
			}
			$attempt = $order->get_meta( self::ATTEMPT );
			$has_reference = WC_Bankmellat_Bank::is_long( $reference );
			if ( empty( $attempt['token_hash'] ) || ! hash_equals( $attempt['token_hash'], hash( 'sha256', $token ) )
				|| $attempt['sale_id'] !== $sale_id || ! hash_equals( $attempt['ref'], $ref )
				|| ( $has_reference && ! empty( $attempt['reference'] ) && $attempt['reference'] !== $reference ) ) {
				return 'invalid';
			}

			do_action( 'WC_Gateway_Payment_Actions', 'Woocommerce.ir' );
			if ( $this->is_recorded_payment( $order, $attempt ) ) {
				do_action( 'WC_BankMellat_Return_from_Gateway_ReSuccess', $order->get_id(), $attempt['reference'], $sale_id );
				return array( 'order' => $order, 'result' => 'repeat' );
			}
			if ( '0' !== $code && empty( $attempt['reference'] ) ) {
				if ( in_array( $code, array( '30', '43', '45', '51' ), true ) ) {
					$attempt['pending_reason'] = 'Callback/' . $code;
					$this->save_attempt( $order, $attempt );
					return array( 'order' => $order, 'result' => 'pending' );
				}
				if ( $this->id === $order->get_payment_method() && empty( $attempt['closed'] ) && $order->needs_payment() ) {
					return array( 'order' => $order, 'result' => $this->record_failure( $order, $attempt, $code ) );
				}
				return array( 'order' => $order, 'result' => $attempt['closed'] ?? 'pending' );
			}
			if ( ! empty( $attempt['closed'] ) ) {
				// A later successful bank response for the same attempt still needs verification.
				if ( '0' !== $code || '48' === ( $attempt['fault'] ?? '' ) ) {
					return array( 'order' => $order, 'result' => $attempt['closed'] );
				}
				unset( $attempt['closed'], $attempt['fault'] );
			}
			if ( empty( $attempt['reference'] ) ) {
				$attempt['reference'] = $reference;
				$this->save_attempt( $order, $attempt );
				$order->read_meta_data( true );
				if ( $attempt !== $order->get_meta( self::ATTEMPT ) ) {
					return null;
				}
			}
			$this->schedule_reconciliation( $order->get_id(), $sale_id, 0 );
			return array( 'order' => $order, 'result' => $this->finish_payment( $order, $attempt ) );
		} );

		if ( null === $result ) {
			wp_die( esc_html( $this->fault( 'busy' ) ), 'درگاه بانک ملت', array( 'response' => 503 ) );
		}
		if ( 'invalid' === $result ) {
			$this->invalid_callback();
		}

		$order = $result['order'];
		$url = in_array( $result['result'], array( 'success', 'repeat', 'pending' ), true ) || ! $order->needs_payment()
			? $this->get_return_url( $order )
			: $order->get_checkout_payment_url( true );
		wp_safe_redirect( add_query_arg( 'wc_status', $result['result'], $url ), 303 );
		exit;
	}

	private function invalid_callback() {
		wp_die( 'اطلاعات بازگشت از بانک برای این درخواست معتبر نیست. در صورت کسر وجه، با فروشگاه تماس بگیرید.', 'درگاه بانک ملت', array( 'response' => 400 ) );
	}

	private function is_recorded_payment( WC_Order $order, array $attempt ) {
		return ! empty( $attempt['reference'] ) && $order->get_date_paid()
			&& $attempt['reference'] === $order->get_transaction_id();
	}

	private function save_attempt( WC_Order $order, array $attempt ) {
		$order->update_meta_data( self::ATTEMPT, $attempt );
		$order->save_meta_data();
	}

	private function can_finish( WC_Order $order, array $attempt ) {
		return $this->id === $order->get_payment_method() && ! $order->get_date_paid()
			&& $order->has_status( array( 'pending', 'failed', 'on-hold' ) )
			&& WC_Bankmellat_Bank::is_long( $attempt['amount'] )
			&& $this->matches_order( $order, $attempt, $attempt['amount'] );
	}

	private function finish_payment( WC_Order $order, array $attempt ) {
		$order_id = $order->get_id();
		$sale_id = $attempt['sale_id'];
		$reference = $attempt['reference'];
		if ( $this->is_recorded_payment( $order, $attempt ) ) {
			return 'success';
		}

		if ( ! $this->bank_ready() || ! $this->can_finish( $order, $attempt ) ) {
			return $this->record_pending( $order, $attempt, 'order_changed' );
		}

		$parameters = array( 'orderId' => $sale_id, 'saleOrderId' => $sale_id, 'saleReferenceId' => $reference );
		if ( empty( $attempt['settled'] ) ) {
			$bank = $this->bank();
			$payment = $bank->call( 'bpVerifyRequest', $parameters );
			$stage = 'Verify';
			if ( ! in_array( $payment, array( '0', '43', '45', '48' ), true ) ) {
				$inquiry = $bank->call( 'bpInquiryRequest', $parameters );
				if ( in_array( $inquiry, array( '0', '43', '45', '48' ), true ) ) {
					$payment = $inquiry;
					$stage = 'Inquiry';
				}
			}
			if ( in_array( $payment, array( '0', '43' ), true ) ) {
				$order = new WC_Order( $order_id );
				if ( ! $this->can_finish( $order, $attempt ) ) {
					return $this->record_pending( $order, $attempt, 'order_changed_after_verify' );
				}
				$payment = $bank->call( 'bpSettleRequest', $parameters );
				$stage = 'Settle';
			}
			if ( '48' === $payment ) {
				return $this->record_failure( $order, $attempt, $payment );
			}
			if ( '45' !== $payment && ( 'Settle' !== $stage || '0' !== $payment ) ) {
				$bank_code = preg_match( '/\A[0-9]{1,4}\z/', (string) $payment ) ? $payment : 'connection';
				return $this->record_pending( $order, $attempt, $stage . '/' . $bank_code );
			}

			$attempt['settled'] = true;
			$this->save_attempt( $order, $attempt );
		}

		// The order could have been edited in WooCommerce while the bank was responding.
		$order = new WC_Order( $order_id );
		if ( ! $this->can_finish( $order, $attempt ) ) {
			return $this->record_pending( $order, $attempt, 'order_changed_after_settle' );
		}
		$order->update_meta_data( 'WC_BankMellat_settleSaleOrderId', $sale_id );
		$order->update_meta_data( 'WC_BankMellat_settleSaleReferenceId', $reference );
		$order->payment_complete( $reference );
		$order = wc_get_order( $order_id );
		if ( ! $this->is_recorded_payment( $order, $attempt ) ) {
			return $this->record_pending( $order, $attempt, 'woocommerce' );
		}

		$note = sprintf( 'پرداخت بانک ملت ثبت شد. کد رهگیری %s، شماره درخواست %s', $reference, $sale_id );
		$note = apply_filters( 'WC_BankMellat_Return_from_Gateway_Success_Note', $note, $order_id, $reference, $sale_id );
		if ( $note ) {
			$order->add_order_note( $note, true );
		}
		do_action( 'WC_BankMellat_Return_from_Gateway_Success', $order_id, $reference, $sale_id );

		return 'success';
	}

	private function record_pending( WC_Order $order, array $attempt, $reason ) {
		if ( ( $attempt['pending_reason'] ?? '' ) !== $reason ) {
			$attempt['pending_reason'] = $reason;
			$this->save_attempt( $order, $attempt );
			$order->add_order_note( sprintf( 'نتیجه پرداخت ملت نیازمند پیگیری است (%s). شماره درخواست %s، کد رهگیری %s.', $reason, $attempt['sale_id'], $attempt['reference'] ) );
		}
		return 'pending';
	}

	private function record_failure( WC_Order $order, array $attempt, $code ) {
		$attempt['closed'] = '17' === $code ? 'cancelled' : 'failed';
		$attempt['fault'] = $code;
		$this->save_attempt( $order, $attempt );

		$prefix = 'WC_BankMellat_Return_from_Gateway_';
		$state = ucfirst( $attempt['closed'] );
		$args = array( $order->get_id(), $attempt['reference'] ?? '', $attempt['sale_id'] );
		if ( 'Failed' === $state ) {
			$args[] = $code;
		}
		$note = sprintf( 'پاسخ درگاه بانک ملت (%s) برای شماره درخواست %s. %s', $code, $attempt['sale_id'], $this->fault( $code ) );
		$note = apply_filters( $prefix . $state . '_Note', $note, ...$args );
		if ( $note ) {
			$order->add_order_note( $note );
		}
		$this->add_customer_error_note( $order, $code );
		do_action( $prefix . $state, ...$args );
		return $attempt['closed'];
	}

	private function add_customer_error_note( WC_Order $order, $code ) {
		if ( 'yes' === $this->get_option( 'customer_error_notes' ) ) {
			$order->add_order_note( 'بانک ملت ـ ' . $this->customer_fault( $code ), true );
		}
	}

	private function customer_fault( $code ) {
		if ( in_array( (string) $code, array( '21', '23', '24', '32', '33', '35', '62', '421', 'https' ), true ) ) {
			return 'درگاه در حال حاضر در دسترس نیست. لطفاً با فروشگاه تماس بگیرید.';
		}
		return $this->fault( $code );
	}

	private function failure_message( $code, $reference = '', $sale_id = '' ) {
		if ( in_array( $code, array( 'pending', 'busy' ), true ) ) {
			return $this->customer_fault( $code );
		}
		$template = trim( $this->get_option( 'failed_massage' ) );
		$reason = $this->customer_fault( $code );
		if ( '' === $template ) {
			return $reason;
		}
		$message = strtr( $template, array(
			'{transaction_id}' => $reference,
			'{SaleOrderId}'    => $sale_id,
			'{fault}'          => esc_html( $reason ),
		) );
		if ( false === strpos( $template, '{fault}' ) ) {
			$message .= '<br>' . esc_html( $reason );
		}
		return wp_kses_post( $message );
	}

	private function schedule_reconciliation( $order_id, $sale_id, $try ) {
		$args = array( $order_id, $sale_id, $try );
		if ( isset( self::RETRY_DELAYS[ $try ] ) && function_exists( 'as_has_scheduled_action' )
			&& ! as_has_scheduled_action( 'wc_bankmellat_reconcile', $args, self::GROUP ) ) {
			// Older Action Scheduler versions enforce unique actions by hook and group only.
			as_schedule_single_action( time() + self::RETRY_DELAYS[ $try ], 'wc_bankmellat_reconcile', $args, self::GROUP );
		}
	}

	public function reconcile( $order_id, $sale_id, $try ) {
		$result = $this->locked( $order_id, function () use ( $order_id, $sale_id, $try ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				return 'ignored';
			}
			$attempt = $order->get_meta( self::ATTEMPT );
			if ( empty( $attempt['reference'] ) || $attempt['sale_id'] !== $sale_id || ! empty( $attempt['closed'] )
				|| $this->is_recorded_payment( $order, $attempt ) ) {
				return 'ignored';
			}

			$this->schedule_reconciliation( $order_id, $sale_id, $try + 1 );
			$result = $this->finish_payment( $order, $attempt );
			if ( 'pending' === $result && ! isset( self::RETRY_DELAYS[ $try + 1 ] ) ) {
				$order->add_order_note( 'تلاش‌های خودکار پیگیری پرداخت ملت پایان یافت. وضعیت تراکنش در پنل به‌پرداخت بررسی شود.' );
			}
			return $result;
		} );

		if ( null === $result ) {
			$this->schedule_reconciliation( $order_id, $sale_id, $try + 1 );
		}
	}

	public function payment_notice( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
			return;
		}
		$attempt = $order->get_meta( self::ATTEMPT );
		if ( empty( $attempt['sale_id'] ) ) {
			return;
		}
		$reference = $attempt['reference'] ?? '';
		$sale_id = $attempt['sale_id'];
		$code = $attempt['fault'] ?? '';
		$paid = $this->is_recorded_payment( $order, $attempt );
		$state = $paid ? 'success' : ( $attempt['closed'] ?? '' );
		if ( '' === $state ) {
			if ( $reference || ! empty( $attempt['pending_reason'] ) ) {
				wc_print_notice( $this->fault( 'pending' ), 'notice' );
			}
			return;
		}

		$filter = ucfirst( $state );
		// The query only selects a display filter after confirming the payment from order data.
		if ( $paid && 'repeat' === $this->request_value( $_GET, 'wc_status' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$filter = 'ReSuccess';
		}
		$show_tracking = $paid && 'yes' === $this->get_option( 'show_tracking' );
		$template = $this->get_option( $state . '_massage' );
		$message = 'failed' === $state
			? $this->failure_message( $code, $reference, $sale_id )
			: strtr( $template, array(
				'{transaction_id}' => $show_tracking ? $reference : '',
				'{SaleOrderId}'    => $sale_id,
				'{fault}'          => $this->customer_fault( $code ),
			) );
		$args = array( $order_id, $reference, $sale_id );
		if ( 'failed' === $state ) {
			$args[] = $code;
		}
		$message = apply_filters( 'WC_BankMellat_Return_from_Gateway_' . $filter . '_Notice', wpautop( wptexturize( $message ) ), ...$args );
		if ( $message ) {
			wc_print_notice( $message, $paid ? 'success' : 'error' );
		}
		if ( $show_tracking && ( ! is_string( $message ) || false === strpos( $message, $reference ) ) ) {
			wc_print_notice( 'کد رهگیری پرداخت بانک ملت <bdi>' . esc_html( $reference ) . '</bdi>', 'success' );
		}
	}

	private function fault( $code ) {
		$messages = array(
			'11' => 'شماره کارت معتبر نیست.',
			'12' => 'موجودی کافی نیست.',
			'13' => 'رمز کارت صحیح نیست.',
			'14' => 'تعداد دفعات ورود رمز بیش از حد مجاز است.',
			'15' => 'کارت معتبر نیست.',
			'16' => 'تعداد دفعات برداشت بیش از حد مجاز است.',
			'17' => 'پرداخت‌کننده از انجام تراکنش منصرف شد.',
			'18' => 'تاریخ انقضای کارت گذشته است.',
			'19' => 'مبلغ برداشت بیش از حد مجاز است.',
			'21' => 'پذیرنده معتبر نیست.',
			'23' => 'بانک خطای امنیتی گزارش کرد.',
			'24' => 'اطلاعات کاربری پذیرنده معتبر نیست.',
			'25' => 'مبلغ یا واحد پول سفارش برای درگاه بانک ملت معتبر نیست.',
			'26' => 'بانک امکان ارسال درخواست را ندارد.',
			'27' => 'انجام این تراکنش در حال حاضر ممکن نیست.',
			'28' => 'درگاه در حال حاضر پاسخ‌گو نیست.',
			'29' => 'فروشگاه مجاز به انجام این تراکنش نیست.',
			'30' => 'بانک هنوز درخواست قبلی را پردازش می‌کند.',
			'31' => 'پاسخ بانک معتبر نیست.',
			'32' => 'قالب اطلاعات ارسالی صحیح نیست.',
			'33' => 'حساب نامعتبر است.',
			'34' => 'بانک خطای سیستمی گزارش کرد.',
			'35' => 'تاریخ نامعتبر است.',
			'36' => 'سامانه مقصد در حال حاضر در دسترس نیست.',
			'37' => 'سامانه پرداخت در حال حاضر در دسترس نیست.',
			'38' => 'سامانه بانکی در حال به‌روزرسانی است.',
			'39' => 'سامانه شاپرک پاسخ نداد.',
			'41' => 'شماره درخواست تکراری است. دوباره تلاش کنید.',
			'42' => 'تراکنش خرید یافت نشد.',
			'43' => 'تراکنش قبلاً تأیید شده است.',
			'44' => 'درخواست تأیید یافت نشد.',
			'45' => 'تراکنش قبلاً تسویه شده است.',
			'46' => 'تراکنش تسویه نشده است.',
			'47' => 'درخواست تسویه یافت نشد.',
			'48' => 'بانک برگشت تراکنش را تأیید کرد.',
			'49' => 'تراکنش استرداد یافت نشد.',
			'51' => 'تراکنش تکراری است.',
			'54' => 'تراکنش مرجع یافت نشد.',
			'55' => 'تراکنش نامعتبر است.',
			'56' => 'تأیید مالک کارت انجام نشد.',
			'57' => 'استعلام هویت دارنده کارت ناموفق بود.',
			'61' => 'در تسویه خطایی رخ داده است.',
			'62' => 'دامنه آدرس بازگشت با دامنه ثبت‌شده پذیرنده یکی نیست.',
			'98' => 'سقف استفاده از رمز ایستا به پایان رسیده است.',
			'111' => 'صادرکننده کارت نامعتبر است.',
			'112' => 'در سامانه بانک صادرکننده خطایی رخ داده است.',
			'113' => 'صادرکننده کارت پاسخ نداد.',
			'114' => 'دارنده کارت مجاز به انجام این تراکنش نیست.',
			'115' => 'امکان انجام این تراکنش وجود ندارد.',
			'116' => 'صادرکننده کارت پاسخ‌گو نیست.',
			'117' => 'بانک امکان انجام این تراکنش را ندارد.',
			'211' => 'در حال حاضر انجام تراکنش ممکن نیست. کمی بعد دوباره تلاش کنید.',
			'412' => 'شناسه قبض معتبر نیست.',
			'413' => 'شناسه پرداخت معتبر نیست.',
			'414' => 'سازمان صادرکننده قبض معتبر نیست.',
			'415' => 'زمان مجاز جلسه پرداخت به پایان رسیده است.',
			'416' => 'بانک در ثبت اطلاعات خطا گزارش کرد.',
			'417' => 'شناسه پرداخت‌کننده نامعتبر است.',
			'418' => 'در تعریف اطلاعات مشتری اشکالی وجود دارد.',
			'419' => 'تعداد دفعات ورود اطلاعات از حد مجاز گذشته است.',
			'421' => 'آی‌پی سرور نزد به‌پرداخت مجاز نیست.',
			'995' => 'تعلق کارت به پرداخت‌کننده احراز نشد.',
			'997' => 'سامانه مقصد در حال حاضر غیرفعال است.',
			'connection' => 'پاسخ قابل‌استفاده‌ای از بانک دریافت نشد.',
			'https'      => 'آدرس بازگشت بانک باید HTTPS باشد.',
			'order'      => 'این سفارش در حال حاضر قابل پرداخت نیست.',
			'storage'    => 'ثبت درخواست پرداخت در فروشگاه انجام نشد.',
			'busy'       => 'درخواست دیگری برای این سفارش در حال پردازش است. کمی بعد دوباره تلاش کنید.',
			'pending'    => 'نتیجه پرداخت در حال بررسی است. اگر وجه کسر شده، دوباره پرداخت نکنید و وضعیت سفارش را پیگیری کنید.',
		);
		return $messages[ $code ] ?? 'در پردازش تراکنش خطایی رخ داد.';
	}
}
