<?php
/**
 * Документы по брони: счёт с PVN 21%, акт выдачи, письма клиенту, возврат прибора.
 *
 * Цены на сайте включают PVN 21%. Залог в PVN не входит.
 * Реквизиты продавца лежат в настройках сайта (WooCommerce → Реквизиты для счёта), не в коде.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IVS_VAT_RATE = 21;

/* ---------- Реквизиты продавца ---------- */

function ivs_seller_defaults() {
	return array(
		'name'    => 'SIA "Delumix"',
		'reg'     => '40203480127',
		'vat'     => 'LV40203480127',
		'address' => 'Lastādijas iela 32, Rīga, LV-1050',
		'bank'    => '',
		'iban'    => '',
		'email'   => IVS_EMAIL,
		'phone'   => IVS_PHONE,
	);
}

function ivs_seller() {
	$saved = get_option( 'ivs_seller', array() );
	return array_merge( ivs_seller_defaults(), is_array( $saved ) ? array_filter( $saved, 'strlen' ) : array() );
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'Реквизиты для счёта', 'Реквизиты для счёта', 'manage_woocommerce', 'ivs-seller', 'ivs_seller_page' );
} );

function ivs_seller_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( isset( $_POST['ivs_seller_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ivs_seller_nonce'] ) ), 'ivs_seller' ) ) {
		$new = array();
		foreach ( array_keys( ivs_seller_defaults() ) as $k ) {
			$new[ $k ] = isset( $_POST[ 'ivs_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'ivs_' . $k ] ) ) : '';
		}
		update_option( 'ivs_seller', $new, false );
		echo '<div class="updated"><p>Сохранено.</p></div>';
	}
	$s      = ivs_seller();
	$labels = array(
		'name'    => 'Название',
		'reg'     => 'Регистрационный номер',
		'vat'     => 'PVN-номер',
		'address' => 'Юридический адрес',
		'bank'    => 'Банк',
		'iban'    => 'IBAN',
		'email'   => 'Эл. почта в счёте',
		'phone'   => 'Телефон в счёте',
	);
	echo '<div class="wrap"><h1>Реквизиты для счёта</h1><p>Эти данные печатаются в счёте и акте. Проверьте их и впишите банк и IBAN.</p><form method="post"><table class="form-table">';
	foreach ( $labels as $k => $l ) {
		printf( '<tr><th><label for="ivs_%1$s">%2$s</label></th><td><input class="regular-text" id="ivs_%1$s" name="ivs_%1$s" value="%3$s"></td></tr>', esc_attr( $k ), esc_html( $l ), esc_attr( $s[ $k ] ) );
	}
	wp_nonce_field( 'ivs_seller', 'ivs_seller_nonce' );
	echo '</table><p><button class="button button-primary">Сохранить</button></p></form></div>';
}

/* ---------- Номер счёта ---------- */

function ivs_invoice_number( $order ) {
	$no = $order->get_meta( '_ivs_invoice_no' );
	if ( $no ) {
		return $no;
	}
	global $wpdb;
	$wpdb->get_var( "SELECT GET_LOCK('ivs_invoice_no', 5)" ); // phpcs:ignore
	$order->read_meta_data( true );
	$no = $order->get_meta( '_ivs_invoice_no' );
	if ( ! $no ) {
		$n  = (int) get_option( 'ivs_invoice_counter', 0 ) + 1;
		$no = sprintf( 'IVS-%s-%05d', wp_date( 'Y' ), $n );
		update_option( 'ivs_invoice_counter', $n, false );
		$order->update_meta_data( '_ivs_invoice_no', $no );
		$order->save();
	}
	$wpdb->get_var( "SELECT RELEASE_LOCK('ivs_invoice_no')" ); // phpcs:ignore
	return $no;
}

/** Бронь это заказ, где есть строки с датами. */
function ivs_order_has_booking( $order ) {
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( '_ivs_from' ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'woocommerce_order_status_changed', function ( $order_id, $from, $to, $order ) {
	if ( in_array( $to, array( 'on-hold', 'processing' ), true ) && ivs_order_has_booking( $order ) ) {
		ivs_invoice_number( $order );
	}
}, 10, 4 );

/* ---------- Ссылки на документы ---------- */

function ivs_doc_url( $order, $type ) {
	return add_query_arg( array(
		'ivs_doc'  => $type,
		'order_id' => $order->get_id(),
		'key'      => $order->get_order_key(),
	), home_url( '/' ) );
}

function ivs_doc_can_view( $order ) {
	if ( current_user_can( 'manage_woocommerce' ) ) {
		return true;
	}
	$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	return '' !== $key && hash_equals( $order->get_order_key(), $key );
}

function ivs_money( $v ) {
	return number_format( (float) $v, 2, ',', ' ' ) . ' €';
}

add_action( 'template_redirect', function () {
	if ( empty( $_GET['ivs_doc'] ) || empty( $_GET['order_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$type  = sanitize_key( wp_unslash( $_GET['ivs_doc'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$order = wc_get_order( absint( $_GET['order_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $order || ! ivs_order_has_booking( $order ) || ! ivs_doc_can_view( $order ) ) {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	if ( 'receipt' === $type && ! ivs_receipt_get( $order ) ) {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	if ( 'act' === $type && ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( 'invoice' === $type ) {
		ivs_render_invoice( $order );
	} elseif ( 'receipt' === $type ) {
		ivs_render_receipt( $order );
	} elseif ( 'act' === $type ) {
		ivs_render_act( $order );
	} else {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	exit;
} );

function ivs_doc_head( $title ) {
	echo '<!doctype html><html lang="lv"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title><style>
body{font:14px/1.45 Arial,Helvetica,sans-serif;color:#111;max-width:820px;margin:24px auto;padding:0 16px}
h1{font-size:22px;margin:0 0 4px}.mut{color:#555}.two{display:flex;gap:24px;margin:18px 0}.two>div{flex:1}
table{width:100%;border-collapse:collapse;margin:14px 0}th,td{border-bottom:1px solid #ccc;padding:7px 6px;text-align:left;vertical-align:top}th{background:#f2f2f2;font-size:12px}
td.r,th.r{text-align:right}.tot td{border:0;padding:3px 6px}.tot .b td{font-weight:bold;font-size:16px;border-top:2px solid #111}
.sign{display:flex;gap:40px;margin-top:48px}.sign div{flex:1;border-top:1px solid #111;padding-top:4px;font-size:12px}
.bar{margin-bottom:16px}.bar button{padding:8px 14px}@media print{.bar{display:none}body{margin:0}}
</style></head><body>' . ( empty( $GLOBALS['ivs_doc_pdf'] ) ? '<div class="bar"><button onclick="window.print()">Drukāt / Saglabāt PDF</button></div>' : '' );
}

/** Строки аренды и залог заказа. */
function ivs_order_lines( $order ) {
	$rent    = array();
	$deposit = 0.0;
	foreach ( $order->get_items() as $item ) {
		$gross  = (float) $item->get_total() + (float) $item->get_total_tax();
		$net    = round( $gross / ( 1 + IVS_VAT_RATE / 100 ), 2 );
		$rent[] = array(
			'name'  => $item->get_name(),
			'qty'   => (int) $item->get_quantity(),
			'from'  => $item->get_meta( '_ivs_from' ),
			'to'    => $item->get_meta( '_ivs_to' ),
			't_from' => $item->get_meta( '_ivs_t_from' ),
			't_to'  => $item->get_meta( '_ivs_t_to' ),
			'days'  => $item->get_meta( '_ivs_from' ) ? ivs_book_days( $item->get_meta( '_ivs_from' ), $item->get_meta( '_ivs_to' ), (string) $item->get_meta( '_ivs_t_to' ) ) : 0,
			'gross' => $gross,
			'net'   => $net,
			'vat'   => round( $gross - $net, 2 ),
		);
	}
	foreach ( $order->get_fees() as $fee ) {
		$deposit += (float) $fee->get_total();
	}
	return array( $rent, $deposit );
}

function ivs_render_invoice( $order ) {
	$s              = ivs_seller();
	$no             = ivs_invoice_number( $order );
	list( $rent, $deposit ) = ivs_order_lines( $order );
	$net            = array_sum( wp_list_pluck( $rent, 'net' ) );
	$vat            = array_sum( wp_list_pluck( $rent, 'vat' ) );
	$gross          = array_sum( wp_list_pluck( $rent, 'gross' ) );
	$buyer          = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	if ( $order->get_billing_company() ) {
		$buyer = $order->get_billing_company() . ', ' . $buyer;
	}
	$addr = trim( implode( ', ', array_filter( array( $order->get_billing_address_1(), $order->get_billing_city(), $order->get_billing_postcode() ) ) ) );
	list( $c_reg, $c_vat, $c_addr ) = ivs_order_company_data( $order );
	if ( $c_addr ) {
		$addr = $c_addr;
	}
	$company_ids = '';
	if ( $c_reg ) {
		$company_ids .= '<br>Reģ. Nr. ' . esc_html( $c_reg );
	}
	if ( $c_vat ) {
		$company_ids .= '<br>PVN Nr. ' . esc_html( $c_vat );
	}
	$date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd.m.Y' ) : wp_date( 'd.m.Y' );

	ivs_doc_head( 'Rēķins ' . $no );
	echo '<h1>Rēķins Nr. ' . esc_html( $no ) . '</h1><div class="mut">Datums: ' . esc_html( $date ) . ' · Pasūtījums Nr. ' . (int) $order->get_id() . '</div>';
	// В PDF вместо flex простая таблица: так колонки не слипаются в конвертере.
	$pdf = ! empty( $GLOBALS['ivs_doc_pdf'] );
	echo $pdf ? '<table style="width:100%;border:0;margin:18px 0"><tr><td style="border:0;width:50%">' : '<div class="two"><div>';
	echo '<b>Pakalpojuma sniedzējs</b><br>' . esc_html( $s['name'] ) . '<br>Reģ. Nr. ' . esc_html( $s['reg'] ) . '<br>PVN Nr. ' . esc_html( $s['vat'] ) . '<br>' . esc_html( $s['address'] );
	if ( $s['bank'] || $s['iban'] ) {
		echo '<br>' . esc_html( trim( $s['bank'] . ' ' . $s['iban'] ) );
	}
	echo $pdf ? '</td><td style="border:0;width:50%">' : '</div><div>';
	echo '<b>Pakalpojuma saņēmējs</b><br>' . esc_html( $buyer ) . $company_ids . '<br>' . esc_html( $addr ) . '<br>' . esc_html( $order->get_billing_email() );
	echo $pdf ? '</td></tr></table>' : '</div></div>';
	echo '<table><tr><th>Pakalpojums</th><th>Periods</th><th class="r">Skaits</th><th class="r">Bez PVN</th><th class="r">PVN ' . (int) IVS_VAT_RATE . '%</th><th class="r">Kopā</th></tr>';
	foreach ( $rent as $r ) {
		echo '<tr><td>Mērinstrumenta noma: ' . esc_html( $r['name'] ) . '</td><td>' . esc_html( $r['from'] . ' ' . $r['t_from'] . ' – ' . $r['to'] . ' ' . $r['t_to'] ) . ' (' . (int) $r['days'] . ' d.)</td><td class="r">' . (int) $r['qty'] . '</td><td class="r">' . esc_html( ivs_money( $r['net'] ) ) . '</td><td class="r">' . esc_html( ivs_money( $r['vat'] ) ) . '</td><td class="r">' . esc_html( ivs_money( $r['gross'] ) ) . '</td></tr>';
	}
	if ( $deposit > 0 ) {
		echo '<tr><td>Drošības nauda (atmaksājama pēc instrumenta atgriešanas, ārpus PVN)</td><td></td><td class="r">1</td><td class="r">' . esc_html( ivs_money( $deposit ) ) . '</td><td class="r">0,00 €</td><td class="r">' . esc_html( ivs_money( $deposit ) ) . '</td></tr>';
	}
	echo '</table><table class="tot"><tr><td class="r">Nomas summa bez PVN</td><td class="r" style="width:130px">' . esc_html( ivs_money( $net ) ) . '</td></tr>';
	echo '<tr><td class="r">PVN ' . (int) IVS_VAT_RATE . '%</td><td class="r">' . esc_html( ivs_money( $vat ) ) . '</td></tr>';
	if ( $deposit > 0 ) {
		echo '<tr><td class="r">Drošības nauda (ārpus PVN)</td><td class="r">' . esc_html( ivs_money( $deposit ) ) . '</td></tr>';
	}
	echo '<tr class="b"><td class="r">Apmaksai</td><td class="r">' . esc_html( ivs_money( $gross + $deposit ) ) . '</td></tr></table>';
	if ( $s['iban'] ) {
		echo '<p>Apmaksa pārskaitījumā: ' . esc_html( $s['bank'] ) . ', konts ' . esc_html( $s['iban'] ) . ', atsauce: ' . esc_html( $no ) . '.</p>';
	}
	echo '<p class="mut">Rēķins sagatavots elektroniski un ir derīgs bez paraksta. Instrumentu izsniedz un pieņem 9:00–18:00 (atgriežot līdz 12:00, atgriešanas diena netiek skaitīta), uzrādot vienu dokumentu (pase, tiesības vai ID). ' . esc_html( $s['email'] . ', ' . $s['phone'] ) . '</p></body></html>';
}

/* ---------- Акт выдачи ---------- */

/** Что выдаём: строки [ ключ => название ] по приборам внутри заказа (комплект раскрывается на приборы). */
function ivs_act_rows( $order ) {
	$rows = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		if ( ! $item->get_meta( '_ivs_from' ) ) {
			continue;
		}
		$qty = max( 1, (int) $item->get_quantity() );
		for ( $q = 1; $q <= $qty; $q++ ) {
			foreach ( ivs_book_components( (int) $item->get_product_id(), ivs_book_item_sel( $item ) ) as $cid => $n ) {
				for ( $i = 1; $i <= $n; $i++ ) {
					$rows[ $item_id . '_' . $q . '_' . $cid . '_' . $i ] = array(
						'item'  => $item->get_name(),
						'name'  => get_the_title( $cid ),
					);
				}
			}
		}
	}
	return $rows;
}

function ivs_render_act( $order ) {
	$s       = ivs_seller();
	$serials = (array) $order->get_meta( '_ivs_serials' );
	$doc     = $order->get_meta( '_ivs_doc_type' );
	$checked = (bool) $order->get_meta( '_ivs_doc_checked' );
	$issued  = $order->get_meta( '_ivs_issued_at' );
	$pick    = ivs_book_pickup_name( $order );
	list( , $deposit ) = ivs_order_lines( $order );
	$renter  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

	ivs_doc_head( 'Izsniegšanas akts ' . $order->get_id() );
	echo '<h1>Instrumentu izsniegšanas akts</h1><div class="mut">Pasūtījums Nr. ' . (int) $order->get_id() . ( $issued ? ' · Izsniegts: ' . esc_html( $issued ) : '' ) . '</div>';
	echo '<div class="two"><div><b>Iznomātājs</b><br>' . esc_html( $s['name'] ) . '<br>Reģ. Nr. ' . esc_html( $s['reg'] ) . '<br>' . esc_html( $s['address'] ) . '</div><div><b>Nomnieks</b><br>' . esc_html( $renter ) . '<br>Instrumentu saņem: ' . esc_html( $pick ) . '<br>' . esc_html( $order->get_billing_email() ) . '</div></div>';
	echo '<p>Dokuments: <b>' . esc_html( $doc ? $doc : '—' ) . '</b> · ' . ( $checked ? 'dokuments pārbaudīts ✔' : 'dokuments nav pārbaudīts' ) . '</p>';
	echo '<table><tr><th>Instruments</th><th>Sērijas numurs</th></tr>';
	foreach ( ivs_act_rows( $order ) as $key => $r ) {
		echo '<tr><td>' . esc_html( $r['name'] ) . ( $r['name'] !== $r['item'] ? ' <span class="mut">(' . esc_html( $r['item'] ) . ')</span>' : '' ) . '</td><td>' . esc_html( $serials[ $key ] ?? '' ) . '</td></tr>';
	}
	echo '</table>';
	foreach ( $order->get_items() as $item ) {
		if ( $item->get_meta( '_ivs_from' ) ) {
			echo '<p>' . esc_html( $item->get_name() ) . ': ' . esc_html( $item->get_meta( '_ivs_from' ) . ' ' . $item->get_meta( '_ivs_t_from' ) . ' – ' . $item->get_meta( '_ivs_to' ) . ' ' . $item->get_meta( '_ivs_t_to' ) ) . '</p>';
		}
	}
	if ( $deposit > 0 ) {
		echo '<p>Drošības nauda: <b>' . esc_html( ivs_money( $deposit ) ) . '</b> (atmaksājama pēc instrumentu atgriešanas).</p>';
	}
	echo '<p>Nomnieks apstiprina, ka instrumenti izsniegti darba kārtībā, bez redzamiem bojājumiem, un apņemas tos atgriezt norādītajā laikā (līdz 12:00) tādā pašā stāvoklī.</p>';
	echo '<div class="sign"><div>Iznomātājs (paraksts)</div><div>Nomnieks (paraksts)</div></div></body></html>';
}

/* ---------- Блок в заказе (админка): серийные номера, документ, выдача, возврат ---------- */

add_action( 'add_meta_boxes', function () {
	$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	add_meta_box( 'ivs_issue', 'Выдача и возврат приборов', 'ivs_issue_box', $screen, 'normal', 'high' );
} );

function ivs_issue_box( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
	if ( ! $order || ! ivs_order_has_booking( $order ) ) {
		echo '<p>В заказе нет аренды.</p>';
		return;
	}
	$serials = (array) $order->get_meta( '_ivs_serials' );
	$doc     = (string) $order->get_meta( '_ivs_doc_type' );
	$checked = (bool) $order->get_meta( '_ivs_doc_checked' );
	wp_nonce_field( 'ivs_issue_save', 'ivs_issue_nonce' );
	echo '<p>Кто заберёт: <b>' . esc_html( ivs_book_pickup_name( $order ) ) . '</b></p>';
	echo '<table class="widefat striped"><thead><tr><th>Прибор</th><th>Серийный номер</th></tr></thead><tbody>';
	foreach ( ivs_act_rows( $order ) as $key => $r ) {
		printf( '<tr><td>%s</td><td><input type="text" name="ivs_serial[%s]" value="%s" class="regular-text"></td></tr>', esc_html( $r['name'] ), esc_attr( $key ), esc_attr( $serials[ $key ] ?? '' ) );
	}
	echo '</tbody></table><p><label>Документ: <select name="ivs_doc_type">';
	foreach ( array( '', 'Pase', 'Autovadītāja apliecība', 'ID karte' ) as $d ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $d ), selected( $doc, $d, false ), esc_html( '' === $d ? '— выбрать —' : $d ) );
	}
	echo '</select></label> &nbsp; <label><input type="checkbox" name="ivs_doc_checked" value="1"' . checked( $checked, true, false ) . '> документ проверен</label></p>';
	echo '<input type="hidden" name="ivs_issue_action" value="">';
	echo '<p class="description">Нажмите «Обновить» в правой колонке, чтобы сохранить, или сразу нажмите «Прибор выдан» (данные сохранятся вместе с выдачей).</p><p>';
	echo '<a class="button" target="_blank" href="' . esc_url( ivs_doc_url( $order, 'act' ) ) . '">Акт выдачи (печать)</a> ';
	echo '<a class="button" target="_blank" href="' . esc_url( ivs_doc_url( $order, 'invoice' ) ) . '">Счёт</a> ';
	if ( ! $order->get_meta( '_ivs_issued_at' ) ) {
		if ( $order->has_status( array( 'on-hold', 'pending', 'processing' ) ) ) {
			echo '<button type="button" class="button button-primary" onclick="var f=this.form;if(f&&f.ivs_issue_action){f.ivs_issue_action.value=\'issue\';f.requestSubmit?f.requestSubmit():f.submit();}">Прибор выдан</button>';
		} else {
			echo '<span class="description">Выдача недоступна для статуса «' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . '».</span>';
		}
	} elseif ( ! $order->get_meta( '_ivs_returned_at' ) ) {
		echo 'Выдан: ' . esc_html( $order->get_meta( '_ivs_issued_at' ) ) . ' &nbsp; <button type="button" class="button button-primary" onclick="var f=this.form;if(f&&f.ivs_issue_action){f.ivs_issue_action.value=\'return\';f.requestSubmit?f.requestSubmit():f.submit();}">Прибор возвращён</button>';
	} else {
		echo 'Выдан: ' . esc_html( $order->get_meta( '_ivs_issued_at' ) ) . ' · Возвращён: ' . esc_html( $order->get_meta( '_ivs_returned_at' ) );
	}
	echo '</p>';
	echo ivs_receipt_admin_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput
}

add_action( 'woocommerce_process_shop_order_meta', function ( $order_id ) {
	if ( empty( $_POST['ivs_issue_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ivs_issue_nonce'] ) ), 'ivs_issue_save' ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}
	$serials = array();
	$post    = isset( $_POST['ivs_serial'] ) && is_array( $_POST['ivs_serial'] ) ? wp_unslash( $_POST['ivs_serial'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$allowed = ivs_act_rows( $order );
	foreach ( $post as $k => $v ) {
		if ( isset( $allowed[ $k ] ) ) {
			$serials[ $k ] = sanitize_text_field( $v );
		}
	}
	$order->update_meta_data( '_ivs_serials', $serials );
	$order->update_meta_data( '_ivs_doc_type', isset( $_POST['ivs_doc_type'] ) ? sanitize_text_field( wp_unslash( $_POST['ivs_doc_type'] ) ) : '' );
	$order->update_meta_data( '_ivs_doc_checked', empty( $_POST['ivs_doc_checked'] ) ? '' : '1' );
	$order->save();
	$act = isset( $_POST['ivs_issue_action'] ) ? sanitize_key( wp_unslash( $_POST['ivs_issue_action'] ) ) : '';
	if ( 'issue' === $act && $order->has_status( array( 'on-hold', 'pending', 'processing' ) ) ) {
		$err = ivs_do_issue( $order );
		if ( $err && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			WC_Admin_Meta_Boxes::add_error( $err );
		}
	} elseif ( 'return' === $act ) {
		$err = ivs_do_return( $order );
		if ( $err && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
			WC_Admin_Meta_Boxes::add_error( $err );
		}
	}
} );

/** Выдача одним нажатием: серийные номера и документ необязательны (их можно вписать в заказе для акта). Возвращает текст ошибки или ''. */
function ivs_do_issue( $order, $who = 'в админке' ) {
	if ( $order->get_meta( '_ivs_issued_at' ) ) {
		return 'Уже выдано.';
	}
	$order->update_meta_data( '_ivs_issued_at', wp_date( 'd.m.Y H:i' ) );
	$order->add_order_note( 'Приборы выданы (' . $who . ').' );
	$order->save();
	do_action( 'ivs_order_issued', $order );
	return '';
}

/** Возврат: освобождаем даты, закрываем заказ, пишем клиенту. */
function ivs_do_return( $order, $who = 'в админке' ) {
	if ( $order->get_meta( '_ivs_returned_at' ) ) {
		return 'Уже возвращено.';
	}
	global $wpdb;
	$order->update_meta_data( '_ivs_returned_at', wp_date( 'd.m.Y H:i' ) );
	$order->save();
	$order->update_status( 'completed', 'Приборы возвращены (' . $who . ').' );
	$wpdb->update( ivs_book_table(), array( 'active' => 0 ), array( 'order_id' => $order->get_id() ) ); // phpcs:ignore
	ivs_send_return_email( $order );
	do_action( 'ivs_order_returned', $order );
	return '';
}

add_action( 'admin_post_ivs_issue', function () {
	$id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	check_admin_referer( 'ivs_issue_' . $id );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Нет доступа' );
	}
	$order = wc_get_order( $id );
	if ( ! $order ) {
		wp_die( 'Заказ не найден' );
	}
	$err = ivs_do_issue( $order );
	if ( $err ) {
		wp_die( esc_html( $err ), 'Выдача', array( 'back_link' => true ) );
	}
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
} );

add_action( 'admin_post_ivs_return', function () {
	$id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	check_admin_referer( 'ivs_return_' . $id );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Нет доступа' );
	}
	$order = wc_get_order( $id );
	if ( ! $order ) {
		wp_die( 'Заказ не найден' );
	}
	ivs_do_return( $order );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
} );

/* ---------- Удалённый заказ освобождает даты ---------- */

// С хранением заказов в отдельных таблицах (HPOS) хук before_delete_post не срабатывает: слушаем свои.
function ivs_release_dates_of_order( $order_id ) {
	global $wpdb;
	$wpdb->delete( ivs_book_table(), array( 'order_id' => (int) $order_id ) ); // phpcs:ignore
}
function ivs_deactivate_dates_of_order( $order_id ) {
	global $wpdb;
	$wpdb->update( ivs_book_table(), array( 'active' => 0 ), array( 'order_id' => (int) $order_id ) ); // phpcs:ignore
}
add_action( 'woocommerce_before_delete_order', 'ivs_release_dates_of_order' );
add_action( 'woocommerce_delete_order', 'ivs_release_dates_of_order' );
add_action( 'woocommerce_before_trash_order', 'ivs_deactivate_dates_of_order' );
add_action( 'woocommerce_trash_order', 'ivs_deactivate_dates_of_order' );
add_action( 'wp_trash_post', function ( $post_id ) {
	if ( function_exists( 'wc_get_order' ) && wc_get_order( $post_id ) ) {
		ivs_deactivate_dates_of_order( $post_id );
	}
} );
add_action( 'woocommerce_untrash_order', function ( $order_id ) {
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
	if ( $order && function_exists( 'ivs_book_save_order' ) ) {
		ivs_book_save_order( $order );
	}
} );

// Один раз чистим брони уже удалённых заказов.
add_action( 'init', function () {
	if ( get_option( 'ivs_orphan_bookings_cleaned' ) || ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	global $wpdb;
	$ids = $wpdb->get_col( 'SELECT DISTINCT order_id FROM ' . ivs_book_table() . ' WHERE order_id > 0' ); // phpcs:ignore
	foreach ( $ids as $id ) {
		if ( ! wc_get_order( (int) $id ) ) {
			ivs_release_dates_of_order( $id );
		}
	}
	update_option( 'ivs_orphan_bookings_cleaned', '1', false );
}, 30 );

/* ---------- Письма клиенту: см. inc/emails.php ---------- */

/** Ссылка на счёт на странице «Заказ получен». */
add_action( 'woocommerce_thankyou', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && ivs_order_has_booking( $order ) ) {
		echo '<p><a class="btn" href="' . esc_url( ivs_doc_url( $order, 'invoice' ) ) . '">' . esc_html( ivs_t( 'Rēķins (PVN 21%)', 'Счёт (PVN 21%)', 'Invoice (21% VAT)' ) ) . '</a></p>';
	}
}, 5 );

/** При возврате клиент получает наше письмо о возврате, стандартное «Выполненный заказ» не нужно. */
add_filter( 'woocommerce_email_enabled_customer_completed_order', function ( $enabled, $order ) {
	return ( $order && ivs_order_has_booking( $order ) ) ? false : $enabled;
}, 10, 2 );

/** Служебные поля дат не показываем в заказе. */
add_filter( 'woocommerce_hidden_order_itemmeta', function ( $keys ) {
	return array_merge( $keys, array( '_ivs_from', '_ivs_to', '_ivs_t_from', '_ivs_t_to' ) );
} );
