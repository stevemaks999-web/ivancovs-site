<?php
/**
 * Счёт (rēķins) вручную, с нуля: для клиента без онлайн-оплаты и брони на сайте.
 *
 * Форма в админке (WooCommerce → «Счёт вручную»): имя, фамилия, телефон, для фирмы название и рег. номер,
 * приборы, даты, цена. Цена подставляется из каталога (первые и следующие сутки), её можно поправить.
 * Номер берётся из общего счётчика счетов (IVS-ГГГГ-NNNNN), заказ в магазине не создаётся.
 */

defined( 'ABSPATH' ) || exit;

function ivs_mi_all() {
	$a = get_option( 'ivs_manual_invoices', array() );
	return is_array( $a ) ? $a : array();
}

function ivs_mi_key( $id ) {
	return substr( hash_hmac( 'sha256', 'ivs_mi_' . $id, wp_salt() ), 0, 20 );
}

function ivs_mi_url( $id ) {
	return add_query_arg( array( 'ivs_doc' => 'minvoice', 'mid' => $id, 'key' => ivs_mi_key( $id ) ), home_url( '/' ) );
}

/** Следующий номер из общего счётчика счетов. */
function ivs_mi_next_no() {
	global $wpdb;
	$wpdb->get_var( "SELECT GET_LOCK('ivs_invoice_no', 5)" ); // phpcs:ignore
	$n = (int) get_option( 'ivs_invoice_counter', 0 ) + 1;
	update_option( 'ivs_invoice_counter', $n, false );
	$wpdb->get_var( "SELECT RELEASE_LOCK('ivs_invoice_no')" ); // phpcs:ignore
	return sprintf( 'IVS-%s-%05d', wp_date( 'Y' ), $n );
}

/** Суммы строки: [net, vat, gross] из введённой суммы. */
function ivs_mi_amounts( $amount, $with_vat ) {
	$amount = round( (float) $amount, 2 );
	if ( $with_vat ) {
		$net = round( $amount / ( 1 + IVS_VAT_RATE / 100 ), 2 );
		return array( $net, round( $amount - $net, 2 ), $amount );
	}
	$vat = round( $amount * IVS_VAT_RATE / 100, 2 );
	return array( $amount, $vat, round( $amount + $vat, 2 ) );
}

function ivs_mi_days( $from, $to ) {
	return function_exists( 'ivs_book_days' ) ? ivs_book_days( $from, $to ) : 1;
}

/* ---------- Страница в админке ---------- */

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'Счёт вручную', 'Счёт вручную', 'manage_woocommerce', 'ivs-manual-invoice', 'ivs_mi_page' );
} );

add_action( 'admin_post_ivs_mi_save', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Нет доступа' );
	}
	check_admin_referer( 'ivs_mi_save' );
	$g = function ( $k ) {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	};
	$err   = '';
	$first = $g( 'first' );
	$last  = $g( 'last' );
	$phone = $g( 'phone' );
	$firm  = ! empty( $_POST['is_firm'] ); // phpcs:ignore WordPress.Security.NonceVerification
	$d     = array(
		'first'   => $first,
		'last'    => $last,
		'phone'   => $phone,
		'email'   => sanitize_email( $g( 'email' ) ),
		'company' => $firm ? $g( 'company' ) : '',
		'reg'     => $firm ? $g( 'reg' ) : '',
		'vat'     => $firm ? $g( 'vatno' ) : '',
		'address' => $firm ? $g( 'address' ) : '',
		'with_vat' => '1' === $g( 'with_vat' ),
		'deposit' => max( 0, round( (float) str_replace( ',', '.', $g( 'deposit' ) ), 2 ) ),
		'lines'   => array(),
	);
	if ( '' === $first || '' === $last || '' === $phone ) {
		$err = 'Укажите имя, фамилию и телефон.';
	} elseif ( $firm && ( '' === $d['company'] || '' === $d['reg'] ) ) {
		$err = 'Для фирмы нужны название и регистрационный номер.';
	}
	$names = isset( $_POST['l_name'] ) ? (array) wp_unslash( $_POST['l_name'] ) : array(); // phpcs:ignore
	foreach ( $names as $i => $nm ) {
		$nm   = sanitize_text_field( $nm );
		$from = sanitize_text_field( wp_unslash( $_POST['l_from'][ $i ] ?? '' ) ); // phpcs:ignore
		$to   = sanitize_text_field( wp_unslash( $_POST['l_to'][ $i ] ?? '' ) ); // phpcs:ignore
		$qty  = max( 1, (int) ( $_POST['l_qty'][ $i ] ?? 1 ) ); // phpcs:ignore
		$sum  = (float) str_replace( ',', '.', (string) wp_unslash( $_POST['l_sum'][ $i ] ?? '0' ) ); // phpcs:ignore
		if ( '' === $nm && '' === $from && $sum <= 0 ) {
			continue;
		}
		if ( '' === $nm || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $to < $from || $sum <= 0 ) {
			$err = 'В строке прибора нужны название, даты (возврат не раньше выдачи) и цена больше нуля.';
			break;
		}
		$d['lines'][] = array( 'name' => $nm, 'from' => $from, 'to' => $to, 'qty' => $qty, 'sum' => round( $sum, 2 ) );
	}
	if ( ! $err && ! $d['lines'] ) {
		$err = 'Добавьте хотя бы один прибор.';
	}
	if ( $err ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ivs-manual-invoice', 'err' => rawurlencode( $err ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
	$all        = ivs_mi_all();
	$id         = (string) ( max( array_merge( array( 0 ), array_map( 'intval', array_keys( $all ) ) ) ) + 1 );
	$d['no']    = ivs_mi_next_no();
	$d['date']  = wp_date( 'd.m.Y' );
	$d['made']  = wp_date( 'd.m.Y H:i' );
	$all[ $id ] = $d;
	update_option( 'ivs_manual_invoices', $all, false );
	wp_safe_redirect( ivs_mi_url( $id ) );
	exit;
} );

add_action( 'admin_post_ivs_mi_mail', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Нет доступа' );
	}
	$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
	check_admin_referer( 'ivs_mi_mail_' . $id );
	$all = ivs_mi_all();
	$d   = $all[ $id ] ?? null;
	if ( ! $d || empty( $d['email'] ) ) {
		wp_die( 'Нет почты клиента.', 'Счёт', array( 'back_link' => true ) );
	}
	$body  = '<p>Labdien, ' . esc_html( $d['first'] ) . '!</p><p>Jūsu rēķins Nr. ' . esc_html( $d['no'] ) . ' ir gatavs: <a href="' . esc_url( ivs_mi_url( $id ) ) . '">atvērt rēķinu</a>.</p><p>Здравствуйте! Ваш счёт № ' . esc_html( $d['no'] ) . ' готов: ссылка выше.</p>';
	$mailer = WC()->mailer();
	$mailer->send( $d['email'], 'Rēķins Nr. ' . $d['no'] . ' / Счёт № ' . $d['no'], $mailer->wrap_message( 'Rēķins / Счёт', $body ) );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ivs-manual-invoice', 'sent' => 1 ), admin_url( 'admin.php' ) ) );
	exit;
} );

function ivs_mi_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$products = array();
	if ( function_exists( 'wc_get_products' ) ) {
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
			$products[] = array(
				't' => html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ),
				'f' => (float) $p->get_price(),
				'n' => function_exists( 'ivs_price_next' ) ? (float) ivs_price_next( $p->get_id() ) : (float) $p->get_price(),
				'd' => (float) get_post_meta( $p->get_id(), '_ivs_deposit', true ),
			);
		}
	}
	echo '<div class="wrap"><h1>Счёт вручную</h1>';
	echo '<p>Для клиента без онлайн-заказа: заполните данные, нажмите «Создать счёт» и откроется готовый rēķins (печать или PDF). Цена подставляется из каталога по датам, её можно поправить.</p>';
	if ( ! empty( $_GET['err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) ) . '</p></div>'; // phpcs:ignore
	}
	if ( ! empty( $_GET['sent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success"><p>Счёт отправлен клиенту на почту.</p></div>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="ivs-mi"><input type="hidden" name="action" value="ivs_mi_save">';
	wp_nonce_field( 'ivs_mi_save' );
	echo '<table class="form-table">';
	echo '<tr><th>Имя</th><td><input name="first" class="regular-text" required></td></tr>';
	echo '<tr><th>Фамилия</th><td><input name="last" class="regular-text" required></td></tr>';
	echo '<tr><th>Телефон</th><td><input name="phone" class="regular-text" required></td></tr>';
	echo '<tr><th>Почта (необязательно)</th><td><input name="email" type="email" class="regular-text"></td></tr>';
	echo '<tr><th>Это фирма</th><td><label><input type="checkbox" name="is_firm" value="1" id="mi-firm"> да, счёт на юридическое лицо</label></td></tr>';
	echo '<tbody id="mi-firmrows" style="display:none">';
	echo '<tr><th>Название фирмы</th><td><input name="company" class="regular-text"></td></tr>';
	echo '<tr><th>Рег. номер</th><td><input name="reg" class="regular-text"></td></tr>';
	echo '<tr><th>PVN номер (если есть)</th><td><input name="vatno" class="regular-text"></td></tr>';
	echo '<tr><th>Адрес (необязательно)</th><td><input name="address" class="regular-text"></td></tr></tbody>';
	echo '</table><h2>Приборы</h2><datalist id="mi-list">';
	foreach ( $products as $p ) {
		echo '<option value="' . esc_attr( $p['t'] ) . '"></option>';
	}
	echo '</datalist><table class="widefat" style="max-width:980px"><thead><tr><th>Прибор</th><th>Выдача</th><th>Возврат</th><th>Шт.</th><th>Сумма, €</th><th></th></tr></thead><tbody id="mi-rows"></tbody></table>';
	echo '<p><button type="button" class="button" id="mi-add">+ Ещё прибор</button></p>';
	echo '<p><label>Суммы указаны: <select name="with_vat"><option value="0">без PVN (21% добавится к счёту)</option><option value="1">с PVN (уже включён)</option></select></label></p>';
	echo '<p><label>Залог, € (вне PVN, необязательно): <input name="deposit" id="mi-dep" type="number" step="0.01" min="0" style="width:110px"></label></p>';
	echo '<p><button class="button button-primary button-large">Создать счёт</button></p></form>';

	$all = array_reverse( ivs_mi_all(), true );
	if ( $all ) {
		echo '<h2>Последние счета</h2><table class="widefat striped" style="max-width:980px"><thead><tr><th>№</th><th>Дата</th><th>Клиент</th><th></th></tr></thead><tbody>';
		foreach ( array_slice( $all, 0, 20, true ) as $id => $d ) {
			$who = $d['company'] ? $d['company'] . ', ' . $d['first'] . ' ' . $d['last'] : $d['first'] . ' ' . $d['last'];
			echo '<tr><td>' . esc_html( $d['no'] ) . '</td><td>' . esc_html( $d['date'] ) . '</td><td>' . esc_html( $who ) . '</td><td><a class="button" target="_blank" href="' . esc_url( ivs_mi_url( $id ) ) . '">Открыть</a>';
			if ( ! empty( $d['email'] ) ) {
				echo ' <a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'ivs_mi_mail', 'id' => $id ), admin_url( 'admin-post.php' ) ), 'ivs_mi_mail_' . $id ) ) . '">Отправить на почту</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div><script>(function(){var P=' . wp_json_encode( $products ) . ';var rows=document.getElementById("mi-rows");
function days(a,b){var d=Math.round((Date.parse(b)-Date.parse(a))/864e5);return Math.max(1,d);}
function calc(tr){var n=tr.querySelector(".mn").value,a=tr.querySelector(".mf").value,b=tr.querySelector(".mt").value,q=Math.max(1,+tr.querySelector(".mq").value||1);
var p=P.filter(function(x){return x.t===n})[0];if(!p||!a||!b||b<a)return;var d=days(a,b);tr.querySelector(".ms").value=(Math.round((p.f+(d-1)*p.n)*q*100)/100).toFixed(2);dep();}
function dep(){var s=0;[].forEach.call(rows.children,function(tr){var p=P.filter(function(x){return x.t===tr.querySelector(".mn").value})[0];if(p)s+=p.d*Math.max(1,+tr.querySelector(".mq").value||1);});if(!document.getElementById("mi-dep").dataset.u)document.getElementById("mi-dep").value=s?s.toFixed(2):"";}
function add(){var tr=document.createElement("tr");tr.innerHTML=\'<td><input name="l_name[]" class="mn" list="mi-list" style="width:260px"></td><td><input type="date" name="l_from[]" class="mf"></td><td><input type="date" name="l_to[]" class="mt"></td><td><input type="number" name="l_qty[]" class="mq" value="1" min="1" style="width:56px"></td><td><input name="l_sum[]" class="ms" style="width:90px"></td><td><a href="#" class="mx">убрать</a></td>\';
tr.addEventListener("change",function(e){if(!e.target.classList.contains("ms"))calc(tr);});tr.querySelector(".mx").onclick=function(e){e.preventDefault();if(rows.children.length>1){tr.remove();dep();}};rows.appendChild(tr);}
document.getElementById("mi-add").onclick=add;add();document.getElementById("mi-dep").addEventListener("input",function(){this.dataset.u=1;});
document.getElementById("mi-firm").onchange=function(){document.getElementById("mi-firmrows").style.display=this.checked?"":"none";};})();</script>';
}

/* ---------- Документ ---------- */

add_action( 'template_redirect', function () {
	if ( empty( $_GET['ivs_doc'] ) || 'minvoice' !== $_GET['ivs_doc'] || empty( $_GET['mid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	$id  = sanitize_key( wp_unslash( $_GET['mid'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$all = ivs_mi_all();
	if ( ! isset( $all[ $id ] ) || ! ( current_user_can( 'manage_woocommerce' ) || ( '' !== $key && hash_equals( ivs_mi_key( $id ), $key ) ) ) ) {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	header( 'Content-Type: text/html; charset=utf-8' );
	ivs_mi_render( $all[ $id ] );
	exit;
} );

function ivs_mi_render( $d ) {
	$s     = ivs_seller();
	$net   = 0.0;
	$vat   = 0.0;
	$gross = 0.0;
	$buyer = trim( $d['first'] . ' ' . $d['last'] );
	if ( $d['company'] ) {
		$buyer = $d['company'] . ', ' . $buyer;
	}
	ivs_doc_head( 'Rēķins ' . $d['no'] );
	echo '<h1>Rēķins Nr. ' . esc_html( $d['no'] ) . '</h1><div class="mut">Datums: ' . esc_html( $d['date'] ) . '</div>';
	echo '<div class="two"><div><b>Pakalpojuma sniedzējs</b><br>' . esc_html( $s['name'] ) . '<br>Reģ. Nr. ' . esc_html( $s['reg'] ) . '<br>PVN Nr. ' . esc_html( $s['vat'] ) . '<br>' . esc_html( $s['address'] );
	if ( $s['bank'] || $s['iban'] ) {
		echo '<br>' . esc_html( trim( $s['bank'] . ' ' . $s['iban'] ) );
	}
	echo '</div><div><b>Pakalpojuma saņēmējs</b><br>' . esc_html( $buyer );
	if ( $d['reg'] ) {
		echo '<br>Reģ. Nr. ' . esc_html( $d['reg'] );
	}
	if ( $d['vat'] ) {
		echo '<br>PVN Nr. ' . esc_html( $d['vat'] );
	}
	if ( $d['address'] ) {
		echo '<br>' . esc_html( $d['address'] );
	}
	echo '<br>' . esc_html( $d['phone'] );
	if ( $d['email'] ) {
		echo '<br>' . esc_html( $d['email'] );
	}
	echo '</div></div><table><tr><th>Pakalpojums</th><th>Periods</th><th class="r">Skaits</th><th class="r">Bez PVN</th><th class="r">PVN ' . (int) IVS_VAT_RATE . '%</th><th class="r">Kopā</th></tr>';
	foreach ( $d['lines'] as $l ) {
		list( $n, $v, $g ) = ivs_mi_amounts( $l['sum'], ! empty( $d['with_vat'] ) );
		$net   += $n;
		$vat   += $v;
		$gross += $g;
		echo '<tr><td>Mērinstrumenta noma: ' . esc_html( $l['name'] ) . '</td><td>' . esc_html( $l['from'] . ' – ' . $l['to'] ) . ' (' . (int) ivs_mi_days( $l['from'], $l['to'] ) . ' d.)</td><td class="r">' . (int) $l['qty'] . '</td><td class="r">' . esc_html( ivs_money( $n ) ) . '</td><td class="r">' . esc_html( ivs_money( $v ) ) . '</td><td class="r">' . esc_html( ivs_money( $g ) ) . '</td></tr>';
	}
	$dep = (float) $d['deposit'];
	if ( $dep > 0 ) {
		echo '<tr><td>Drošības nauda (atmaksājama pēc instrumenta atgriešanas, ārpus PVN)</td><td></td><td class="r">1</td><td class="r">' . esc_html( ivs_money( $dep ) ) . '</td><td class="r">0,00 €</td><td class="r">' . esc_html( ivs_money( $dep ) ) . '</td></tr>';
	}
	echo '</table><table class="tot"><tr><td class="r">Nomas summa bez PVN</td><td class="r" style="width:130px">' . esc_html( ivs_money( $net ) ) . '</td></tr>';
	echo '<tr><td class="r">PVN ' . (int) IVS_VAT_RATE . '%</td><td class="r">' . esc_html( ivs_money( $vat ) ) . '</td></tr>';
	if ( $dep > 0 ) {
		echo '<tr><td class="r">Drošības nauda (ārpus PVN)</td><td class="r">' . esc_html( ivs_money( $dep ) ) . '</td></tr>';
	}
	echo '<tr class="b"><td class="r">Apmaksai</td><td class="r">' . esc_html( ivs_money( $gross + $dep ) ) . '</td></tr></table>';
	if ( $s['iban'] ) {
		echo '<p>Apmaksa pārskaitījumā: ' . esc_html( $s['bank'] ) . ', konts ' . esc_html( $s['iban'] ) . ', atsauce: ' . esc_html( $d['no'] ) . '.</p>';
	}
	echo '<p class="mut">Rēķins sagatavots elektroniski un ir derīgs bez paraksta. Instrumentu izsniedz un pieņem 9:00–18:00 (atgriežot līdz 12:00, atgriešanas diena netiek skaitīta), uzrādot vienu dokumentu (pase, tiesības vai ID). ' . esc_html( $s['email'] . ', ' . $s['phone'] ) . '</p></body></html>';
}
