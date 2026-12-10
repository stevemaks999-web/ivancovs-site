<?php
/**
 * Чеки (квитанции об оплате): простой генератор в админке заказа и в боте Telegram.
 *
 * Чек выдаётся одной кнопкой: наличные, карта (терминал, NFC) или «оплачено онлайн».
 * В нём аренда с PVN, способ оплаты и отдельной строкой залог (вне PVN, возвращается).
 * Номер чека = номер счёта с приставкой K-. Повторное нажатие даёт тот же номер.
 * Чек можно открыть, распечатать и отправить клиенту на почту.
 */

defined( 'ABSPATH' ) || exit;

/** Способы оплаты в чеке. */
function ivs_receipt_methods() {
	return array(
		'cash'   => array( 'Наличные', 'Skaidrā nauda', 'Наличными', 'Cash' ), // старые чеки; новые наличными не выписываем
		'transfer' => array( 'Перевод', 'Pārskaitījums', 'Переводом', 'Bank transfer' ),
		'card'   => array( 'Карта (терминал, NFC)', 'Maksājumu karte (terminālis, NFC)', 'Картой (терминал, NFC)', 'Card (terminal, NFC)' ),
		'online' => array( 'Оплачено онлайн', 'Apmaksāts tiešsaistē (Klix)', 'Оплачено онлайн (Klix)', 'Paid online (Klix)' ),
	);
}

/** Выписан ли чек: массив [no, method, at] или пустой. */
function ivs_receipt_get( $order ) {
	$m = (string) $order->get_meta( '_ivs_receipt_pay' );
	if ( '' === $m ) {
		return array();
	}
	return array(
		'no'     => (string) $order->get_meta( '_ivs_receipt_no' ),
		'method' => $m,
		'at'     => (string) $order->get_meta( '_ivs_receipt_at' ),
	);
}

/** Выписать (или поправить способ оплаты). Возвращает текст ошибки или ''. */
function ivs_receipt_issue( $order, $method, $who = 'в админке' ) {
	if ( ! isset( ivs_receipt_methods()[ $method ] ) ) {
		return 'Неизвестный способ оплаты.';
	}
	if ( ! ivs_order_has_booking( $order ) ) {
		return 'В заказе нет аренды.';
	}
	$cur = ivs_receipt_get( $order );
	if ( $cur && $cur['method'] === $method ) {
		return '';
	}
	$order->update_meta_data( '_ivs_receipt_no', $cur ? $cur['no'] : 'K-' . ivs_invoice_number( $order ) );
	$order->update_meta_data( '_ivs_receipt_pay', $method );
	if ( ! $cur ) {
		$order->update_meta_data( '_ivs_receipt_at', wp_date( 'd.m.Y H:i' ) );
	}
	$lbl = ivs_receipt_methods()[ $method ][0];
	$order->add_order_note( ( $cur ? 'Чек перевыписан' : 'Чек выписан' ) . ': ' . $lbl . ' (' . $who . ').' );
	$order->save();
	return '';
}

/** Способ оплаты по умолчанию для заказа: онлайн, если уже оплачен не на месте. */
function ivs_receipt_default( $order ) {
	return ( 'cod' !== $order->get_payment_method() && $order->is_paid() ) ? 'online' : '';
}

/* ---------- Страница чека ---------- */

function ivs_render_receipt( $order ) {
	$r = ivs_receipt_get( $order );
	if ( ! $r ) {
		wp_die( 'Dokuments nav pieejams.', 'Dokuments', array( 'response' => 404 ) );
	}
	$s      = ivs_seller();
	list( $rent, $deposit ) = ivs_order_lines( $order );
	$net    = array_sum( wp_list_pluck( $rent, 'net' ) );
	$vat    = array_sum( wp_list_pluck( $rent, 'vat' ) );
	$gross  = array_sum( wp_list_pluck( $rent, 'gross' ) );
	$buyer  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	if ( $order->get_billing_company() ) {
		$buyer = $order->get_billing_company() . ', ' . $buyer;
	}
	$meth   = ivs_receipt_methods()[ $r['method'] ][1];
	$online = 'online' === $r['method'];

	ivs_doc_head( 'Kvīts ' . $r['no'] );
	echo '<h1>Kvīts Nr. ' . esc_html( $r['no'] ) . '</h1><div class="mut">' . esc_html( $r['at'] ) . ' · Pasūtījums Nr. ' . (int) $order->get_id() . ' · Rēķins ' . esc_html( ivs_invoice_number( $order ) ) . '</div>';
	echo '<p><b>' . esc_html( $s['name'] ) . '</b><br>Reģ. Nr. ' . esc_html( $s['reg'] ) . ', PVN Nr. ' . esc_html( $s['vat'] ) . '<br>' . esc_html( $s['address'] ) . '</p>';
	echo '<p>Maksātājs: <b>' . esc_html( $buyer ) . '</b></p>';
	echo '<table><tr><th>Pakalpojums</th><th>Periods</th><th class="r">Skaits</th><th class="r">Kopā</th></tr>';
	foreach ( $rent as $x ) {
		echo '<tr><td>Mērinstrumenta noma: ' . esc_html( $x['name'] ) . '</td><td>' . esc_html( $x['from'] . ' – ' . $x['to'] ) . ' (' . (int) $x['days'] . ' d.)</td><td class="r">' . (int) $x['qty'] . '</td><td class="r">' . esc_html( ivs_money( $x['gross'] ) ) . '</td></tr>';
	}
	echo '</table><table class="tot">';
	echo '<tr><td class="r">Nomas summa bez PVN</td><td class="r" style="width:130px">' . esc_html( ivs_money( $net ) ) . '</td></tr>';
	echo '<tr><td class="r">PVN ' . (int) IVS_VAT_RATE . '%</td><td class="r">' . esc_html( ivs_money( $vat ) ) . '</td></tr>';
	echo '<tr class="b"><td class="r">Samaksāts par nomu</td><td class="r">' . esc_html( ivs_money( $gross ) ) . '</td></tr></table>';
	echo '<p>Apmaksas veids: <b>' . esc_html( $meth ) . '</b></p>';
	if ( $deposit > 0 ) {
		$ret = (string) $order->get_meta( '_ivs_returned_at' );
		echo '<p>Drošības nauda (ārpus PVN, atmaksājama): <b>' . esc_html( ivs_money( $deposit ) ) . '</b>, ' . ( $online ? 'tiek ņemta skaidrā naudā, saņemot instrumentu' : 'skaidrā naudā' ) . ( $ret ? '. Atmaksāta skaidrā naudā ' . esc_html( $ret ) : '. Tiks atmaksāta skaidrā naudā pēc instrumenta atgriešanas un pārbaudes' ) . '.</p>';
	}
	echo '<p class="mut">Kvīts apliecina samaksu par nomu. ' . esc_html( $s['email'] . ', ' . $s['phone'] ) . '</p></body></html>';
}

/* ---------- Письмо клиенту ---------- */

function ivs_receipt_email( $order ) {
	$to = $order->get_billing_email();
	$r  = ivs_receipt_get( $order );
	if ( ! $to || ! $r ) {
		return 'Нет почты клиента или чек не выписан.';
	}
	$url = ivs_doc_url( $order, 'receipt' );
	$h   = ivs_em_greeting( $order, $order->get_billing_first_name() );
	$h  .= '<p>' . esc_html( ivs_em(
		$order,
		'Paldies par samaksu! Jūsu kvīts Nr. ' . $r['no'] . ' ir gatava.',
		'Спасибо за оплату! Ваш чек № ' . $r['no'] . ' готов.',
		'Thank you for your payment! Your receipt no. ' . $r['no'] . ' is ready.'
	) ) . '</p>';
	$h  .= '<p><a href="' . esc_url( $url ) . '">' . esc_html( ivs_em( $order, 'Atvērt kvīti', 'Открыть чек', 'Open the receipt' ) ) . '</a></p>';
	$h  .= ivs_em_contacts( $order, 'Ja rodas jautājumi:', 'По любым вопросам:', 'If you have any questions:', 'Veiksmīgu darbu,', 'Продуктивной работы,', 'Best regards,' );
	$subject = ivs_em( $order, 'Kvīts Nr. ' . $r['no'], 'Чек № ' . $r['no'], 'Receipt no. ' . $r['no'] );
	$GLOBALS['ivs_mail_order'] = (int) $order->get_id();
	$mailer = WC()->mailer();
	$mailer->send( $to, $subject, $mailer->wrap_message( ivs_em( $order, 'Paldies!', 'Спасибо!', 'Thank you!' ), $h ) );
	$order->add_order_note( 'Чек ' . $r['no'] . ' отправлен клиенту на ' . $to . '.' );
	return '';
}

/* ---------- Админка: кнопки в заказе ---------- */

function ivs_receipt_action_url( $order, $do, $pay = '' ) {
	return wp_nonce_url( add_query_arg( array(
		'action'   => 'ivs_receipt',
		'do'       => $do,
		'pay'      => $pay,
		'order_id' => $order->get_id(),
	), admin_url( 'admin-post.php' ) ), 'ivs_receipt_' . $order->get_id() );
}

add_action( 'admin_post_ivs_receipt', function () {
	$id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	check_admin_referer( 'ivs_receipt_' . $id );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Нет доступа' );
	}
	$order = wc_get_order( $id );
	if ( ! $order ) {
		wp_die( 'Заказ не найден' );
	}
	$do  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
	$pay = isset( $_GET['pay'] ) ? sanitize_key( wp_unslash( $_GET['pay'] ) ) : '';
	$err = '';
	if ( 'issue' === $do ) {
		$err = ivs_receipt_issue( $order, $pay );
	} elseif ( 'mail' === $do ) {
		$err = ivs_receipt_email( $order );
	}
	if ( $err ) {
		wp_die( esc_html( $err ), 'Чек', array( 'back_link' => true ) );
	}
	wp_safe_redirect( 'issue' === $do ? ivs_doc_url( $order, 'receipt' ) : ( wp_get_referer() ? wp_get_referer() : admin_url() ) );
	exit;
} );

/** Блок «Чек» в заказе: выписать, открыть, отправить на почту. */
function ivs_receipt_admin_html( $order ) {
	$r   = ivs_receipt_get( $order );
	$h   = '<p><b>Чек.</b> ';
	if ( $r ) {
		$h .= esc_html( $r['no'] . ' · ' . ivs_receipt_methods()[ $r['method'] ][0] . ' · ' . $r['at'] ) . ' &nbsp; ';
		$h .= '<a class="button" target="_blank" href="' . esc_url( ivs_doc_url( $order, 'receipt' ) ) . '">Открыть чек</a> ';
		$h .= '<a class="button" href="' . esc_url( ivs_receipt_action_url( $order, 'mail' ) ) . '">Отправить на почту</a> ';
		$h .= '<span class="description">Изменить способ оплаты:</span> ';
	} else {
		$h .= '<span class="description">Выписать чек:</span> ';
	}
	foreach ( ivs_receipt_methods() as $k => $m ) {
		if ( 'cash' === $k || ( $r && $r['method'] === $k ) ) {
			continue;
		}
		$h .= '<a class="button" href="' . esc_url( ivs_receipt_action_url( $order, 'issue', $k ) ) . '">' . esc_html( $m[0] ) . '</a> ';
	}
	return $h . '</p>';
}
