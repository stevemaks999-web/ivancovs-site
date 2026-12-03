<?php
/**
 * Счета в Google Drive владельца: PDF в папке месяца («2026-12»), имя файла = номер счёта.
 * Сайт отправляет HTML счёта в маленький скрипт Google (Apps Script, docs/drive-receiver.gs),
 * скрипт сам делает PDF и кладёт его в папку на Диске владельца.
 *
 * Адрес скрипта и секрет лежат на сервере вне папки сайта:
 *   <папка над public_html>/ivs-secrets/drive-webapp.json   {"url": "...", "token": "..."}
 * Если файла нет, отправка молча выключена.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ivs_drive_conf() {
	$f = trailingslashit( dirname( untrailingslashit( ABSPATH ) ) ) . 'ivs-secrets/drive-webapp.json';
	if ( ! is_readable( $f ) ) {
		return null;
	}
	$c = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return ( is_array( $c ) && ! empty( $c['url'] ) && ! empty( $c['token'] ) ) ? $c : null;
}

/** Отправить счёт заказа в Drive. Возвращает текст ошибки или ''. */
function ivs_drive_send_invoice( $order ) {
	$conf = ivs_drive_conf();
	if ( ! $conf ) {
		return 'не настроено';
	}
	$no = ivs_invoice_number( $order );
	$GLOBALS['ivs_doc_pdf'] = true;
	ob_start();
	ivs_render_invoice( $order );
	$html = ob_get_clean();
	unset( $GLOBALS['ivs_doc_pdf'] );
	$when = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m' ) : wp_date( 'Y-m' );
	// Скрипт Google отвечает редиректом на адрес с готовым ответом, его нужно открыть обычным GET (POST туда даёт ошибку 400).
	$res = wp_remote_post( $conf['url'], array(
		'timeout'     => 45,
		'redirection' => 0,
		'headers'     => array( 'Content-Type' => 'text/plain;charset=utf-8' ),
		'body'        => wp_json_encode( array( 'token' => $conf['token'], 'month' => $when, 'name' => $no, 'html' => $html ) ),
	) );
	if ( ! is_wp_error( $res ) && in_array( (int) wp_remote_retrieve_response_code( $res ), array( 301, 302, 303, 307 ), true ) && wp_remote_retrieve_header( $res, 'location' ) ) {
		// К этому моменту скрипт уже отработал и положил файл: ответ нужен только чтобы заметить ошибку. Если он не пришёл, считаем отправку удавшейся.
		$res = wp_remote_get( wp_remote_retrieve_header( $res, 'location' ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
	}
	if ( is_wp_error( $res ) ) {
		return $res->get_error_message();
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $j ) || empty( $j['ok'] ) ) {
		return is_array( $j ) && ! empty( $j['error'] ) ? (string) $j['error'] : 'код ' . wp_remote_retrieve_response_code( $res );
	}
	return '';
}

// Заказ с бронью получил счёт (ждёт оплаты или оплачен): ставим в очередь, один раз на заказ.
add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( ! in_array( $to, array( 'on-hold', 'processing' ), true ) || ! ivs_order_has_booking( $order ) || $order->get_meta( '_ivs_drive_sent' ) || ! ivs_drive_conf() ) {
		return;
	}
	$GLOBALS['ivs_drive_queue'][ (int) $order_id ] = true;
}, 30, 4 );

add_action( 'shutdown', function () {
	if ( empty( $GLOBALS['ivs_drive_queue'] ) ) {
		return;
	}
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request();
	}
	$ids = array_keys( $GLOBALS['ivs_drive_queue'] );
	$GLOBALS['ivs_drive_queue'] = array();
	foreach ( $ids as $id ) {
		$order = wc_get_order( $id );
		if ( ! $order || $order->get_meta( '_ivs_drive_sent' ) ) {
			continue;
		}
		$err = ivs_drive_send_invoice( $order );
		if ( $err ) {
			$order->add_order_note( 'Счёт не ушёл в Google Drive: ' . $err . '. Повторится при следующем сохранении заказа (кнопка «Обновить»).' );
		} else {
			$order->update_meta_data( '_ivs_drive_sent', wp_date( 'd.m.Y H:i' ) );
			$order->add_order_note( 'Счёт ' . ivs_invoice_number( $order ) . ' отправлен в Google Drive.' );
		}
		$order->save();
	}
}, 25 );

// Не ушло в первый раз: повторяем при ручном сохранении заказа в админке.
add_action( 'woocommerce_process_shop_order_meta', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && ivs_drive_conf() && ivs_order_has_booking( $order ) && ! $order->get_meta( '_ivs_drive_sent' ) && in_array( $order->get_status(), array( 'on-hold', 'processing', 'completed' ), true ) ) {
		$GLOBALS['ivs_drive_queue'][ (int) $order_id ] = true;
	}
}, 40 );
