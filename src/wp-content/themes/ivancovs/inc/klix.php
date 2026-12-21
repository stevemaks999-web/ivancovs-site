<?php
/**
 * Оплата онлайн через Klix (Citadele): карта и интернет-банки, страница оплаты на стороне Klix.
 *
 * Ключи (Brand ID и Secret Key) в репозиторий не попадают: либо константы IVS_KLIX_BRAND_ID и
 * IVS_KLIX_SECRET в wp-config.php, либо настройки способа оплаты (WooCommerce → Платежи → Klix).
 *
 * Заказ считается оплаченным только после того, как мы сами запросили покупку у Klix и увидели
 * статус «paid», тот же номер заказа и ту же сумму. Тело обратного вызова не используется.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IVS_KLIX_API = 'https://portal.klix.app/api/v1/';

function ivs_klix_conf() {
	$s = (array) get_option( 'woocommerce_klix_settings', array() );
	return array(
		'brand'  => defined( 'IVS_KLIX_BRAND_ID' ) ? IVS_KLIX_BRAND_ID : ( $s['brand_id'] ?? '' ),
		'secret' => defined( 'IVS_KLIX_SECRET' ) ? IVS_KLIX_SECRET : ( $s['secret'] ?? '' ),
	);
}

/** Запрос к Klix API. Возвращает [ код, массив ] или WP_Error. */
function ivs_klix_api( $method, $path, $body = null ) {
	$c = ivs_klix_conf();
	if ( ! $c['secret'] ) {
		return new WP_Error( 'ivs_klix', 'Klix: ключ не задан' );
	}
	$args = array(
		'method'  => $method,
		'timeout' => 20,
		'headers' => array(
			'Authorization' => 'Bearer ' . $c['secret'],
			'Accept'        => 'application/json',
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( IVS_KLIX_API . ltrim( $path, '/' ), $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	return array( (int) wp_remote_retrieve_response_code( $res ), is_array( $j ) ? $j : array() );
}

/**
 * Сверяем покупку с заказом у Klix и, если всё совпало, отмечаем заказ оплаченным.
 * $via пишется в заметку заказа: видно, каким путём пришло подтверждение.
 */
function ivs_klix_confirm( $order, $via = '' ) {
	if ( ! $order instanceof WC_Order || 'klix' !== $order->get_payment_method() ) {
		return false;
	}
	if ( $order->is_paid() ) {
		return true;
	}
	$pid = $order->get_meta( '_ivs_klix_id' );
	if ( ! $pid ) {
		return false;
	}
	$r = ivs_klix_api( 'GET', 'purchases/' . rawurlencode( $pid ) . '/' );
	if ( is_wp_error( $r ) || 200 !== $r[0] ) {
		return false;
	}
	$p     = $r[1];
	$cents = (int) round( (float) $order->get_total() * 100 );
	$paid  = (int) ( $p['payment']['amount'] ?? ( $p['purchase']['total'] ?? 0 ) );
	if ( 'paid' !== ( $p['status'] ?? '' ) || (string) ( $p['reference'] ?? '' ) !== (string) $order->get_id() ) {
		return false;
	}
	if ( $paid && $paid !== $cents ) {
		$order->add_order_note( 'Klix: сумма оплаты ' . $paid . ' не совпадает с заказом ' . $cents . ', заказ не закрыт.' );
		return false;
	}
	$order->payment_complete( $pid );
	$order->add_order_note( 'Klix: оплата подтверждена' . ( $via ? ' (' . $via . ')' : '' ) . ', покупка ' . $pid );
	return true;
}

/* ---------- Обратный вызов и возвраты покупателя ---------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'ivancovs/v1', '/klix-callback', array(
		'methods'             => array( 'POST', 'GET' ),
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$order = wc_get_order( absint( $req->get_param( 'order' ) ) );
			if ( $order && hash_equals( (string) $order->get_order_key(), (string) $req->get_param( 'key' ) ) ) {
				// Один раз отмечаем, что уведомление Klix дошло до сайта (даже если заказ уже оплачен).
				if ( ! $order->get_meta( '_ivs_klix_cb' ) ) {
					$order->update_meta_data( '_ivs_klix_cb', time() );
					$order->add_order_note( 'Klix: уведомление о платеже дошло до сайта' );
					$order->save();
				}
				ivs_klix_confirm( $order, 'уведомление Klix' );
			}
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		},
	) );
} );

// Покупатель вернулся на страницу «спасибо»: если обратный вызов ещё не пришёл, спрашиваем Klix сами.
add_action( 'woocommerce_before_thankyou', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && 'klix' === $order->get_payment_method() && ! $order->is_paid() ) {
		ivs_klix_confirm( $order, 'покупатель вернулся на сайт' );
	}
} );

// Неудача или отмена на странице Klix: возвращаем в оформление с понятным сообщением.
add_action( 'template_redirect', function () {
	if ( empty( $_GET['ivs_klix'] ) || empty( $_GET['order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$order = wc_get_order( absint( $_GET['order'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $order || ! hash_equals( (string) $order->get_order_key(), (string) ( $_GET['key'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	if ( ivs_klix_confirm( $order, 'покупатель вернулся на сайт' ) ) {
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}
	if ( $order->has_status( array( 'pending', 'failed' ) ) ) {
		$order->update_status( 'cancelled', 'Klix: оплата не прошла или отменена покупателем.' );
	}
	wc_add_notice( ivs_t(
		'Maksājums netika pabeigts. Rezervācija nav apstiprināta, mēģiniet vēlreiz.',
		'Оплата не завершена. Бронь не подтверждена, попробуйте ещё раз.',
		'The payment was not completed. The booking is not confirmed, please try again.'
	), 'error' );
	wp_safe_redirect( wc_get_checkout_url() );
	exit;
} );

/* ---------- Способ оплаты ---------- */

if ( class_exists( 'WC_Payment_Gateway' ) && ! class_exists( 'IVS_Gateway_Klix' ) ) {

	class IVS_Gateway_Klix extends WC_Payment_Gateway {
		public function __construct() {
			$this->id                 = 'klix';
			$this->method_title       = 'Klix (Citadele)';
			$this->method_description = 'Оплата картой и через интернет-банки на странице Klix.';
			$this->has_fields         = false;
			$this->supports           = array( 'products' );
			$this->init_form_fields();
			$this->init_settings();
			$this->enabled     = $this->get_option( 'enabled' );
			$this->title       = ivs_t( 'Karte vai internetbanka (Klix)', 'Картой или через интернет-банк (Klix)', 'Card or internet bank (Klix)' );
			$this->description = ivs_t(
				'Pēc pasūtījuma tiksiet pārvirzīts uz drošu Klix maksājumu lapu. Kartes dati pārdevējam netiek nodoti.',
				'После оформления вы перейдёте на защищённую страницу оплаты Klix. Данные карты продавцу не передаются.',
				'After placing the order you will be taken to the secure Klix payment page. Card details are not passed to the seller.'
			);
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		}

		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'  => array( 'title' => 'Включить', 'type' => 'checkbox', 'label' => 'Принимать оплату через Klix', 'default' => 'no' ),
				'admin_only' => array( 'title' => 'Проба', 'type' => 'checkbox', 'label' => 'Показывать только администраторам (пробный платёж)', 'default' => 'yes' ),
				'brand_id' => array( 'title' => 'Brand ID', 'type' => 'text' ),
				'secret'   => array( 'title' => 'Secret Key', 'type' => 'password' ),
			);
		}

		public function is_available() {
			$c = ivs_klix_conf();
			if ( 'yes' === $this->get_option( 'admin_only', 'yes' ) && ! current_user_can( 'manage_options' ) ) {
				return false;
			}
			return 'yes' === $this->enabled && $c['brand'] && $c['secret'];
		}

		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			$c     = ivs_klix_conf();
			$key   = $order->get_order_key();
			$ret   = add_query_arg( array( 'ivs_klix' => 1, 'order' => $order_id, 'key' => $key ), home_url( '/' ) );
			$body  = array(
				'brand_id'         => $c['brand'],
				'reference'        => (string) $order_id,
				'success_callback' => add_query_arg( array( 'order' => $order_id, 'key' => $key ), rest_url( 'ivancovs/v1/klix-callback' ) ),
				'success_redirect' => $this->get_return_url( $order ),
				'failure_redirect' => add_query_arg( 'fail', 1, $ret ),
				'cancel_redirect'  => add_query_arg( 'cancel', 1, $ret ),
				// Неоплаченный заказ отменяется через 30 минут (ivs_book_release_unpaid), поэтому
				// страница Klix перестаёт принимать оплату раньше: через 25 минут.
				'due'              => time() + 25 * MINUTE_IN_SECONDS,
				'purchase'         => array(
					'language'   => function_exists( 'ivs_order_lang' ) ? ivs_order_lang( $order ) : 'lv',
					'due_strict' => true,
					'currency'   => 'EUR',
					'products'   => array( array(
						'name'     => 'Instrumentu noma, pasūtījums Nr. ' . $order->get_order_number(),
						'price'    => (int) round( (float) $order->get_total() * 100 ),
						'quantity' => 1,
					) ),
				),
				'client'           => array( 'email' => $order->get_billing_email() ),
			);
			if ( $order->get_billing_phone() ) {
				$body['client']['phone'] = $order->get_billing_phone();
			}
			$r = ivs_klix_api( 'POST', 'purchases/', $body );
			if ( is_wp_error( $r ) || ! in_array( $r[0], array( 200, 201 ), true ) || empty( $r[1]['checkout_url'] ) ) {
				$order->add_order_note( 'Klix: не удалось создать покупку. ' . ( is_wp_error( $r ) ? $r->get_error_message() : $r[0] . ' ' . wp_json_encode( $r[1] ) ) );
				throw new Exception( ivs_t(
					'Neizdevās izveidot maksājumu. Mēģiniet vēlreiz vai izvēlieties apmaksu saņemšanas brīdī.',
					'Не удалось создать платёж. Попробуйте ещё раз или выберите оплату при получении.',
					'Could not create the payment. Please try again or choose payment on pickup.'
				) );
			}
			$order->update_meta_data( '_ivs_klix_id', $r[1]['id'] );
			$order->update_status( 'pending', 'Klix: ждём оплату, покупка ' . $r[1]['id'] );
			return array( 'result' => 'success', 'redirect' => $r[1]['checkout_url'] );
		}
	}

}

add_filter( 'woocommerce_payment_gateways', function ( $g ) {
	$g[] = 'IVS_Gateway_Klix';
	return $g;
} );

/* ---------- Блочное оформление заказа ---------- */

add_action( 'woocommerce_blocks_payment_method_type_registration', function ( $reg ) {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	if ( ! class_exists( 'IVS_Klix_Block' ) ) {
	class IVS_Klix_Block extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
		protected $name = 'klix';
		public function initialize() {}
		public function is_active() {
			$g = WC()->payment_gateways()->payment_gateways();
			return isset( $g['klix'] ) && $g['klix']->is_available();
		}
		public function get_payment_method_script_handles() {
			wp_register_script( 'ivs-klix-block', get_template_directory_uri() . '/assets/klix-block.js', array( 'wc-blocks-registry', 'wp-element', 'wp-html-entities' ), filemtime( get_template_directory() . '/assets/klix-block.js' ), true );
			return array( 'ivs-klix-block' );
		}
		public function get_payment_method_data() {
			$g = WC()->payment_gateways()->payment_gateways()['klix'];
			return array( 'title' => $g->title, 'description' => $g->description );
		}
	}
	}
	$reg->register( new IVS_Klix_Block() );
} );
