<?php
/**
 * Учёт кликов по телефону и WhatsApp с источником. На витрине Prihoda ещё и клики по почте; её лиды идут отдельно от аренды с пометкой PRIHODA.
 * Счётчики по дням хранятся без IP и личных данных. Случайный id посетителя (для «уже обращался») создаётся в браузере
 * только если в cookie-баннере разрешена аналитика; без согласия его нет, и повторы ловятся лишь по номеру клиента.
 */
defined( 'ABSPATH' ) || exit;

define( 'IVS_CLICKS_OPT', 'ivs_click_counts' );

/** Направление по адресу страницы: 'prihoda' для витрины тканевых воздуховодов, '' для аренды и остального сайта. */
function ivs_click_dir( $page ) {
	$p = trim( (string) $page, '/' );
	foreach ( function_exists( 'prihoda_lang_roots' ) ? array_keys( prihoda_lang_roots() ) : array() as $root ) {
		if ( $p === $root || 0 === strpos( $p, $root . '/' ) ) {
			return 'prihoda';
		}
	}
	return '';
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'ivs/v1', '/click', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$p = $req->get_json_params();
			$pg  = ivs_click_clean( $p['p'] ?? '', 80, '/[^a-z0-9\/._\-]/i' );
			$dir = ivs_click_dir( $pg );
			$t   = in_array( $p['t'] ?? '', $dir ? array( 'wa', 'call', 'mail' ) : array( 'wa', 'call' ), true ) ? $p['t'] : '';
			if ( ! $t ) {
				return new WP_REST_Response( array( 'ok' => false ), 400 );
			}
			$s = strtolower( preg_replace( '/[^a-z0-9._\-]/i', '', substr( (string) ( $p['s'] ?? '' ), 0, 40 ) ) );
			$s = $s ? $s : 'direct';
			ivs_click_add( ( $dir ? 'p_' : '' ) . $t, $s ); // p_ = клики витрины Prihoda, в статистике отдельно
			$x  = array(
				'title' => trim( preg_replace( '/\s*[|\x{2013}\x{2014}\-]\s*IVANCOVS\s*$/iu', '', sanitize_text_field( mb_substr( (string) ( $p['ti'] ?? '' ), 0, 80 ) ) ) ),
				'land'  => ivs_click_clean( $p['land'] ?? '', 80, '/[^a-z0-9\/._\-]/i' ),
				'ref'   => strtolower( ivs_click_clean( $p['ref'] ?? '', 60, '/[^a-z0-9.\-]/i' ) ),
				'med'   => strtolower( ivs_click_clean( $p['med'] ?? '', 30, '/[^a-z0-9._\-]/i' ) ),
				'cmp'   => sanitize_text_field( mb_substr( (string) ( $p['cmp'] ?? '' ), 0, 60 ) ),
				'kw'    => sanitize_text_field( mb_substr( (string) ( $p['kw'] ?? '' ), 0, 60 ) ),
				'gid'   => ivs_click_clean( $p['gid'] ?? '', 140, '/[^A-Za-z0-9_\-]/' ),
				'gc'    => ( ! empty( $p['gc'] ) || ! empty( $p['gid'] ) ) ? 1 : 0,
				'dv'    => in_array( $p['dv'] ?? '', array( 'mobile', 'tablet', 'desktop' ), true ) ? $p['dv'] : '',
				'lg'    => strtolower( ivs_click_clean( $p['lg'] ?? '', 2, '/[^a-z]/i' ) ),
				'vid'   => substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $p['v'] ?? '' ) ) ), 0, 32 ),
			);
			ivs_click_notify( $t, $s, $pg, $x );
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		},
	) );
} );

function ivs_click_add( $type, $src ) {
	$all = get_option( IVS_CLICKS_OPT, array() );
	$all = is_array( $all ) ? $all : array();
	$d   = wp_date( 'Y-m-d' );
	$key = $type . '|' . $src;
	if ( ! isset( $all[ $d ] ) ) {
		$all[ $d ] = array();
	}
	if ( ! isset( $all[ $d ][ $key ] ) && count( $all[ $d ] ) >= 60 ) {
		$key = $type . '|other';
	}
	$all[ $d ][ $key ] = ( $all[ $d ][ $key ] ?? 0 ) + 1;
	$cut               = wp_date( 'Y-m-d', strtotime( '-400 days' ) );
	foreach ( array_keys( $all ) as $k ) {
		if ( $k < $cut ) {
			unset( $all[ $k ] );
		}
	}
	update_option( IVS_CLICKS_OPT, $all, false );
}

/* ---------- Лиды со статусами (как в CRM BlueChip): карточка в Telegram + строка в Google Таблице ---------- */

define( 'IVS_LEADS_OPT', 'ivs_leads' );
define( 'IVS_LEAD_MERGE_SEC', DAY_IN_SECONDS );   // тот же посетитель за сутки = тот же лид

/** Статусы звонящего, как в CRM BlueChip: ключ => [ короткий для таблицы, длинный для карточки ]. */
function ivs_lead_statuses() {
	return array(
		'new'     => array( '⏳ Новый', '⏳ ОЖИДАНИЕ КОНТАКТА' ),
		'nocall'  => array( '📵 Не позвонил', '📵 ЗВОНОК НЕ ПРОШЁЛ / СБРОС' ),
		'nowa'    => array( '📭 Не написал', '📭 НЕ НАПИСАЛ В WHATSAPP' ),
		'won'     => array( '🟢 Забрал прибор', '🟢 ЗАБРАЛ ПРИБОР (сделка закрыта)' ),
		'book'    => array( '📅 Забронировал', '📅 ЗАБРОНИРОВАЛ' ),
		'consult' => array( '💡 Консультация', '💡 КОНСУЛЬТАЦИЯ ПРОВЕДЕНА' ),
		'talk'    => array( '💬 Думает', '💬 ДУМАЕТ' ),
		'price'   => array( '💰 Дорого', '💰 ДОРОГО / УШЁЛ' ),
		'nohelp'  => array( '🚫 Не поможем', '🚫 НЕВОЗМОЖНО ПОМОЧЬ (нет прибора)' ),
		'bad'     => array( '❌ Не целевой', '❌ НЕ ЦЕЛЕВОЙ / СПАМ' ),
	);
}

/** Лид с витрины Prihoda? */
function ivs_lead_is_prihoda( $l ) {
	return is_array( $l ) && 'prihoda' === ( $l['dir'] ?? '' );
}

/** Название статуса: короткое (таблица) или длинное (карточка). Для лида Prihoda вместо прибора и брони заказ и расчёт. */
function ivs_lead_label( $key, $long = false, $l = null ) {
	$st = ivs_lead_statuses();
	if ( ivs_lead_is_prihoda( $l ) ) {
		$st['won']    = array( '🟢 Заказал', '🟢 ЗАКАЗАЛ (сделка закрыта)' );
		$st['book']   = array( '📐 Расчёт', '📐 ДЕЛАЕМ РАСЧЁТ' );
		$st['nohelp'] = array( '🚫 Не поможем', '🚫 НЕВОЗМОЖНО ПОМОЧЬ' );
		if ( 'mail' === $l['type'] ) {
			$st['nowa'] = array( '📭 Не написал', '📭 НЕ НАПИСАЛ НА ПОЧТУ' );
		}
	}
	return isset( $st[ $key ] ) ? $st[ $key ][ $long ? 1 : 0 ] : '';
}

/** Кнопки карточки: набор зависит от статуса, как у BlueChip. */
function ivs_lead_keyboard( $l ) {
	$id = (int) $l['id'];
	$b  = function ( $text, $key ) use ( $id ) {
		return array( 'text' => $text, 'callback_data' => 'ld|' . $id . '|' . $key );
	};
	$pr   = ivs_lead_is_prihoda( $l );
	$won  = $pr ? '🟢 Заказал' : '🟢 Забрал прибор';
	$book = $pr ? '📐 Делаем расчёт' : '📅 Забронировал';
	$from = array( 'wa' => '✏️ Вписать номер из WhatsApp', 'mail' => '✏️ Вписать номер из письма' );
	$ph   = array( 'text' => ! empty( $l['phone'] ) ? '✏️ Изменить номер' : ( $from[ $l['type'] ] ?? '✏️ Вписать номер телефона' ), 'callback_data' => 'lp|' . $id );
	$menu = array( 'text' => '🔄 Сменить статус', 'callback_data' => 'lm|' . $id );
	switch ( $l['status'] ) {
		case 'won':
			return array( array( array( 'text' => '✅ СДЕЛКА ЗАКРЫТА', 'callback_data' => 'lm|' . $id ) ), array( $ph, $menu ) );
		case 'book':
			return array( array( $b( $pr ? $won : '🟢 Клиент забрал прибор', 'won' ) ), array( $b( $pr ? '❌ Отказался' : '❌ Отменил бронь', 'bad' ), $ph ) );
		case 'consult':
			return array( array( $b( $book, 'book' ), $b( $won, 'won' ) ), array( $b( '💬 Думает', 'talk' ), $b( '💰 Дорого', 'price' ) ), array( $b( '🚫 Не поможем', 'nohelp' ), $ph ) );
		case 'nohelp':
			return array( array( $b( '🔄 Вернуть в работу', 'talk' ), $b( $won, 'won' ) ), array( $ph ) );
		case 'nocall':
		case 'nowa':
			return array( array( array( 'text' => 'nowa' === $l['status'] ? '✏️ Клиент всё-таки написал (вписать номер)' : '✏️ Клиент всё-таки позвонил (вписать номер)', 'callback_data' => 'lp|' . $id ) ), array( $menu ) );
		case 'bad':
		case 'price':
			return array( array( $b( '🔄 Вернуть в работу', 'talk' ) ), array( $b( $won, 'won' ) ) );
	}
	$nowrite   = array( 'wa' => '📭 Не написал в WhatsApp', 'mail' => '📭 Не написал на почту' );
	$nocontact = isset( $nowrite[ $l['type'] ] ) && empty( $l['phone'] ) ? $b( $nowrite[ $l['type'] ], 'nowa' ) : ( empty( $l['phone'] ) ? $b( '📵 Звонок не прошёл / сброс', 'nocall' ) : $menu );
	return array(
		array( $ph ),
		array( $nocontact ),
		array( $b( $won, 'won' ) ),
		array( $b( $book, 'book' ), $b( '💡 Консультация', 'consult' ) ),
		array( $b( '💬 Думает', 'talk' ), $b( '💰 Дорого', 'price' ) ),
		array( $b( '🚫 Не поможем', 'nohelp' ), $b( '❌ Не целевой', 'bad' ) ),
	);
}

function ivs_click_clean( $v, $len, $re ) {
	return preg_replace( $re, '', substr( (string) $v, 0, $len ) );
}

/** Откуда пришёл человек, по-человечески: реклама, поиск, ИИ-сервисы, соцсети, прямой заход. */
function ivs_lead_source_label( $l ) {
	$src = strtolower( (string) $l['src'] );
	$med = strtolower( (string) ( $l['med'] ?? '' ) );
	$ref = strtolower( (string) ( $l['ref'] ?? '' ) );
	$h   = $src . ' ' . $ref;
	if ( ! empty( $l['gc'] ) || in_array( $med, array( 'cpc', 'ppc', 'paid' ), true ) ) {
		return '💰 Реклама Google';
	}
	$ai = array( 'chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT', 'perplexity' => 'Perplexity', 'claude' => 'Claude', 'gemini' => 'Gemini', 'copilot' => 'Copilot', 'grok' => 'Grok' );
	foreach ( $ai as $k => $name ) {
		if ( false !== strpos( $h, $k ) ) {
			return '🤖 ИИ: ' . $name;
		}
	}
	$soc = array( 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'fb.' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 't.me' => 'Telegram', 'telegram' => 'Telegram' );
	foreach ( $soc as $k => $name ) {
		if ( false !== strpos( $h, $k ) ) {
			return '📣 ' . $name;
		}
	}
	foreach ( array( 'google' => 'Google', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'yandex' => 'Яндекс', 'yahoo' => 'Yahoo' ) as $k => $name ) {
		if ( false !== strpos( $h, $k ) ) {
			return '🔎 ' . $name . ' (поиск)';
		}
	}
	if ( 'direct' === $src || '' === $src ) {
		return '🚶 Прямой заход (адрес, закладка, письмо)';
	}
	return '🔗 ' . $l['src'];
}

/** Прошлые лиды с тем же номером клиента (до двух последних). Работает только после того, как номер вписан в карточку. */
function ivs_lead_repeats( $l ) {
	$d   = preg_replace( '/\D+/', '', (string) ( $l['phone'] ?? '' ) );
	$vid = (string) ( $l['vid'] ?? '' );
	if ( strlen( $d ) < 7 && '' === $vid ) {
		return array();
	}
	$out = array();
	foreach ( array_reverse( ivs_leads_get(), true ) as $o ) {
		if ( (int) $o['id'] === (int) ( $l['id'] ?? 0 ) ) {
			continue;
		}
		$same_phone = strlen( $d ) >= 7 && preg_replace( '/\D+/', '', (string) ( $o['phone'] ?? '' ) ) === $d;
		$same_vid   = '' !== $vid && ( $o['vid'] ?? '' ) === $vid;
		if ( $same_phone || $same_vid ) {
			$out[] = $o;
			if ( count( $out ) >= 2 ) {
				break;
			}
		}
	}
	return $out;
}

function ivs_lead_text( $l ) {
	$e   = function ( $v ) {
		return esc_html( (string) $v );
	};
	$dev = array( 'mobile' => 'телефон', 'tablet' => 'планшет', 'desktop' => 'компьютер' );
	$dv  = trim( ( isset( $dev[ $l['dv'] ?? '' ] ) ? $dev[ $l['dv'] ] : '' ) . ( ! empty( $l['lg'] ) ? ' · ' . strtoupper( $l['lg'] ) : '' ), ' ·' );
	$wa  = 'wa' === $l['type'];
	$ml  = 'mail' === $l['type'];
	$t   = ivs_lead_is_prihoda( $l ) ? "🌀 <b>PRIHODA</b> · тканевые воздуховоды\n" : '';
	$t  .= ( $wa ? '💬 <b>ПЕРЕХОД В WHATSAPP!</b>' : ( $ml ? '✉️ <b>КЛИК ПО ПОЧТЕ!</b>' : '📞 <b>КЛИК ПО НОМЕРУ ТЕЛЕФОНА!</b>' ) ) . ' · лид №' . (int) $l['id'] . "\n\n";
	$t  .= '⏱ <b>Время клика:</b> <code>' . wp_date( 'H:i:s (d.m.Y)', $l['ts'] ) . "</code>\n";
	$t  .= '🌐 <b>Источник:</b> <b>' . $e( ivs_lead_source_label( $l ) ) . "</b>\n";
	if ( ! empty( $l['phone'] ) ) {
		$t .= '📞 <b>Телефон:</b> <code>' . $e( $l['phone'] ) . "</code> ✅\n";
	}
	if ( ! empty( $l['rep'] ) ) {
		$last = end( $l['rep'] );
		$t   .= '🔁 <b>Нажимал снова:</b> ' . count( $l['rep'] ) . ' раз(а), последний ' . wp_date( 'd.m H:i', $last['ts'] ) . "\n";
	}
	foreach ( ivs_lead_repeats( $l ) as $r ) {
		$t .= '🔁 <b>Уже обращался:</b> лид №' . (int) $r['id'] . ' (' . ( ivs_lead_is_prihoda( $r ) ? 'Prihoda, ' : '' ) . wp_date( 'd.m', $r['ts'] ) . ', ' . $e( ivs_lead_label( $r['status'], false, $r ) ) . ")\n";
	}
	if ( ! empty( $l['cmp'] ) ) {
		$t .= '🎯 <b>Кампания:</b> <code>' . $e( $l['cmp'] ) . "</code>\n";
	}
	if ( ! empty( $l['kw'] ) ) {
		$t .= '🔍 <b>Ключевое слово:</b> <code>' . $e( $l['kw'] ) . "</code>\n";
	}
	if ( ! empty( $l['gid'] ) ) {
		$t .= '🏷 <b>GCLID:</b> <code>' . $e( substr( $l['gid'], 0, 16 ) ) . "...</code>\n";
	}
	$pg = ! empty( $l['title'] ) ? $l['title'] : ( '/' === $l['page'] ? 'Главная' : $l['page'] );
	$t .= '📄 <b>Страница:</b> ' . $e( $pg ) . ( ! empty( $l['title'] ) && '/' !== $l['page'] && $l['page'] ? ' <code>' . $e( $l['page'] ) . '</code>' : '' ) . "\n";
	if ( ! empty( $l['land'] ) && $l['land'] !== $l['page'] ) {
		$t .= '🚪 <b>Зашёл на:</b> <code>' . $e( $l['land'] ) . "</code>\n";
	}
	if ( $dv ) {
		$t .= '📱 <b>Устройство:</b> ' . $e( $dv ) . "\n";
	}
	if ( 'new' === $l['status'] ) {
		if ( ! empty( $l['phone'] ) ) {
			$t .= "\n👇 <b>Выберите статус лида:</b>";
		} elseif ( $wa ) {
			$t .= "\n👇 <b>Вам написали в WhatsApp? Впишите номер написавшего или выберите статус:</b>";
		} elseif ( $ml ) {
			$t .= "\n👇 <b>Вам написали на почту? Впишите номер из письма или выберите статус:</b>";
		} else {
			$t .= "\n👇 <b>Вам сейчас звонят? Впишите номер звонящего или выберите статус:</b>";
		}
	} else {
		$t .= "\n📊 <b>Статус:</b> " . $e( ivs_lead_label( $l['status'], true, $l ) );
	}
	return $t;
}

/** Тестовая карточка: те же текст и кнопки, что у настоящего лида, но без записи в базу и таблицу (id 0, кнопки не действуют). */
function ivs_lead_send_test() {
	if ( ! function_exists( 'ivs_tg_call' ) || ! ivs_tg_token() ) {
		return false;
	}
	$o = ivs_tg_opts();
	if ( empty( $o['chats'] ) ) {
		return false;
	}
	$l = array( 'id' => 0, 'ts' => time(), 'type' => 'call', 'src' => 'google', 'page' => '/product/fluke922/', 'title' => 'ТЕСТ: карточка лида', 'status' => 'new', 'land' => '/', 'cmp' => 'тест', 'kw' => 'аренда fluke 922', 'gc' => 1, 'gid' => 'TESTTESTTESTTEST', 'dv' => 'mobile', 'lg' => 'ru', 'phone' => '', 'hist' => '', 'by' => '', 'ref' => '', 'med' => '' );
	foreach ( $o['chats'] as $chat ) {
		ivs_tg_call( 'sendMessage', array(
			'chat_id'      => $chat,
			'text'         => ivs_lead_text( $l ),
			'parse_mode'   => 'HTML',
			'reply_markup' => array( 'inline_keyboard' => ivs_lead_keyboard( $l ) ),
		) );
	}
	return true;
}

function ivs_leads_get() {
	$a = get_option( IVS_LEADS_OPT, array() );
	return is_array( $a ) ? $a : array();
}

function ivs_leads_save( $a ) {
	$a = array_slice( $a, -300, null, true );
	update_option( IVS_LEADS_OPT, $a, false );
}

/** Новый лид: запись, карточка в Telegram, строка в таблице. Не чаще одного лида на тип в минуту, аренда и Prihoda считаются отдельно. */
function ivs_click_notify( $type, $src, $page, $x = array() ) {
	if ( ! function_exists( 'ivs_tg_call' ) || ! ivs_tg_token() ) {
		return;
	}
	$o = ivs_tg_opts();
	if ( empty( $o['chats'] ) ) {
		return;
	}
	$dir = ivs_click_dir( $page );
	$key = 'ivs_clk_' . ( $dir ? 'p_' : '' ) . $type;
	if ( get_transient( $key ) ) {
		return;
	}
	set_transient( $key, 1, MINUTE_IN_SECONDS );
	$all = ivs_leads_get();
	$vid = substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $x['vid'] ?? '' ) ) ), 0, 32 );
	if ( '' !== $vid ) {
		foreach ( array_reverse( $all, true ) as $old ) {
			if ( ( $old['vid'] ?? '' ) === $vid && ( $old['dir'] ?? '' ) === $dir && time() - (int) $old['ts'] < IVS_LEAD_MERGE_SEC ) {
				ivs_lead_add_repeat( $all, $old, $type, $page );
				return;
			}
		}
	}
	$id  = (int) get_option( 'ivs_lead_seq', 0 ) + 1;
	update_option( 'ivs_lead_seq', $id, false );
	$l = array_merge( array( 'title' => '', 'land' => '', 'ref' => '', 'med' => '', 'cmp' => '', 'kw' => '', 'gc' => 0, 'gid' => '', 'dv' => '', 'lg' => '', 'phone' => '', 'vid' => '' ), $x, array( 'id' => $id, 'ts' => time(), 'type' => $type, 'dir' => $dir, 'src' => $src, 'page' => $page, 'status' => 'new', 'hist' => '', 'by' => '', 'row' => 0, 'mids' => array() ) );
	foreach ( $o['chats'] as $chat ) {
		$r = ivs_tg_call( 'sendMessage', array(
			'chat_id'      => $chat,
			'text'         => ivs_lead_text( $l ),
			'parse_mode'   => 'HTML',
			'reply_markup' => array( 'inline_keyboard' => ivs_lead_keyboard( $l ) ),
		) );
		if ( ! is_wp_error( $r ) && ! empty( $r['result']['message_id'] ) ) {
			$l['mids'][ $chat ] = (int) $r['result']['message_id'];
		}
	}
	$l['row']   = ivs_lead_sheet_append( $l );
	$all[ $id ] = $l;
	ivs_leads_save( $all );
}

/** Тот же посетитель нажал снова: отметка в исходной карточке и короткое сообщение-ответ на неё, без нового лида. */
function ivs_lead_add_repeat( $all, $l, $type, $page ) {
	$id           = (int) $l['id'];
	$l['rep']     = array_slice( array_merge( (array) ( $l['rep'] ?? array() ), array( array( 'ts' => time(), 'type' => $type ) ) ), -20 );
	$all[ $id ]   = $l;
	ivs_leads_save( $all );
	$what = array( 'wa' => '💬 WhatsApp', 'mail' => '✉️ Почта' )[ $type ] ?? '📞 Звонок';
	$t    = ( ivs_lead_is_prihoda( $l ) ? "🌀 <b>PRIHODA</b> · тканевые воздуховоды\n" : '' ) . '🔁 <b>ТОТ ЖЕ ПОСЕТИТЕЛЬ СНОВА НАЖАЛ</b> · лид №' . $id . "\n\n";
	$t   .= '⏱ <b>Время:</b> <code>' . wp_date( 'H:i:s (d.m.Y)' ) . "</code>\n";
	$t   .= '👆 <b>Нажал:</b> ' . $what . ( $page ? ' <code>' . esc_html( $page ) . '</code>' : '' ) . "\n";
	$t   .= '🕒 <b>Первое обращение:</b> ' . wp_date( 'd.m H:i', $l['ts'] ) . ' · всего нажатий: ' . ( count( $l['rep'] ) + 1 ) . "\n";
	$t   .= '⚡ <b>Статус:</b> ' . esc_html( ivs_lead_label( $l['status'], true, $l ) ) . "\n";
	$t   .= '<i>Кнопки и статус в первой карточке (ответ на неё).</i>';
	foreach ( (array) $l['mids'] as $chat => $mid ) {
		ivs_tg_call( 'sendMessage', array(
			'chat_id'                     => $chat,
			'text'                        => $t,
			'parse_mode'                  => 'HTML',
			'reply_to_message_id'         => $mid,
			'allow_sending_without_reply' => true,
		) );
	}
	ivs_lead_refresh( $l );
}

/** Обновить карточку во всех чатах и строку в таблице. */
function ivs_lead_refresh( $l, $keyboard = null ) {
	foreach ( (array) $l['mids'] as $c => $m ) {
		ivs_tg_call( 'editMessageText', array(
			'chat_id'      => $c,
			'message_id'   => $m,
			'text'         => ivs_lead_text( $l ),
			'parse_mode'   => 'HTML',
			'reply_markup' => array( 'inline_keyboard' => null !== $keyboard ? $keyboard : ivs_lead_keyboard( $l ) ),
		) );
	}
	ivs_lead_sheet_update( $l );
}

/** Смена статуса кнопкой в Telegram. Возвращает короткий ответ для всплывашки. */
function ivs_lead_set_status( $id, $key, $actor, $chat, $mid ) {
	$all = ivs_leads_get();
	if ( empty( $all[ $id ] ) || ! ivs_lead_label( $key ) ) {
		return 'Лид не найден';
	}
	$l   = $all[ $id ];
	$old = $l['status'];
	if ( $old === $key ) {
		return 'Этот статус уже стоит';
	}
	$l['hist']   = trim( $l['hist'] . "\n" . ivs_lead_label( $old, false, $l ) . ' → ' . ivs_lead_label( $key, false, $l ) . ' [' . wp_date( 'd.m H:i' ) . ', ' . $actor . ', Telegram]' );
	$l['status'] = $key;
	$l['by']     = $actor;
	$l['chg']    = wp_date( 'Y-m-d H:i' );
	$all[ $id ]  = $l;
	ivs_leads_save( $all );
	ivs_lead_refresh( $l );
	return ivs_lead_label( $key, false, $l );
}

/** «🔄 Сменить статус»: показать полный набор кнопок. */
function ivs_lead_menu( $id ) {
	$all = ivs_leads_get();
	if ( empty( $all[ $id ] ) ) {
		return;
	}
	$l           = $all[ $id ];
	$l['status'] = 'talk';
	ivs_lead_refresh( $all[ $id ], ivs_lead_keyboard( $l ) );
}

/** «✏️ Вписать номер»: ждём следующее сообщение из этого чата. */
function ivs_lead_ask_phone( $chat, $id ) {
	set_transient( 'ivs_lead_ph_' . $chat, (int) $id, 15 * MINUTE_IN_SECONDS );
	ivs_tg_ping( $chat, '✏️ Пришлите номер клиента одним сообщением, например +371 20000000 (лид №' . (int) $id . ')' );
}

/** Номер из чата: сохранить, обновить карточку и таблицу. Возвращает true, если принят. */
function ivs_lead_set_phone( $id, $text, $actor ) {
	$digits = preg_replace( '/\D+/', '', $text );
	if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 ) {
		return false;
	}
	$all = ivs_leads_get();
	if ( empty( $all[ $id ] ) ) {
		return false;
	}
	$l          = $all[ $id ];
	$l['phone'] = '+' . $digits;
	$l['hist']  = trim( $l['hist'] . "\n" . 'Номер ' . $l['phone'] . ' [' . wp_date( 'd.m H:i' ) . ', ' . $actor . ', Telegram]' );
	$l['by']    = $actor;
	$all[ $id ] = $l;
	ivs_leads_save( $all );
	ivs_lead_refresh( $l );
	return true;
}

/* ---------- Google Таблица (Sheets API). Выключено, пока нет ключа и номера таблицы на сервере ---------- */

function ivs_lead_sheet_conf() {
	if ( ! function_exists( 'ivs_gcal_dir' ) || ! function_exists( 'ivs_gcal_b64' ) ) {
		return null;
	}
	$f = ivs_gcal_dir() . 'leads-sheet-id.txt';
	$c = function_exists( 'ivs_gcal_conf' ) ? ivs_gcal_conf() : null;
	if ( ! $c || ! is_readable( $f ) ) {
		return null;
	}
	$id = trim( (string) file_get_contents( $f ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $id ? array( 'key' => $c['key'], 'sheet' => $id ) : null;
}

function ivs_lead_sheet_token( $conf ) {
	$t = get_transient( 'ivs_leads_token' );
	if ( $t ) {
		return $t;
	}
	$now = time();
	$in  = ivs_gcal_b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . ivs_gcal_b64( wp_json_encode( array(
		'iss'   => $conf['key']['client_email'],
		'scope' => 'https://www.googleapis.com/auth/spreadsheets',
		'aud'   => 'https://oauth2.googleapis.com/token',
		'iat'   => $now,
		'exp'   => $now + 3600,
	) ) );
	$sig = '';
	if ( ! openssl_sign( $in, $sig, $conf['key']['private_key'], OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	$res = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 10, 'body' => array(
		'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
		'assertion'  => $in . '.' . ivs_gcal_b64( $sig ),
	) ) );
	$j = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $j['access_token'] ) ) {
		return '';
	}
	set_transient( 'ivs_leads_token', $j['access_token'], 3300 );
	return $j['access_token'];
}

function ivs_lead_sheet_row( $l ) {
	return array(
		$l['id'],
		wp_date( 'Y-m-d H:i', $l['ts'] ),
		( ivs_lead_is_prihoda( $l ) ? 'Prihoda · ' : '' ) . ( array( 'wa' => 'WhatsApp', 'mail' => 'Почта' )[ $l['type'] ] ?? 'Звонок' ),
		ivs_lead_source_label( $l ),
		$l['page'],
		ivs_lead_label( $l['status'], false, $l ),
		isset( $l['chg'] ) ? $l['chg'] : '',
		$l['hist'],
		$l['by'],
		$l['phone'] ?? '',
		'',
		$l['cmp'] ?? '',
		$l['kw'] ?? '',
		$l['land'] ?? '',
		$l['ref'] ?? '',
		( $l['dv'] ?? '' ) . ( ! empty( $l['lg'] ) ? ' ' . strtoupper( $l['lg'] ) : '' ),
		$l['title'] ?? '',
		$l['gid'] ?? '',
	);
}

/** Добавить строку, вернуть её номер (0, если таблица не подключена или запрос не прошёл). */
function ivs_lead_sheet_append( $l ) {
	$c = ivs_lead_sheet_conf();
	if ( ! $c ) {
		return 0;
	}
	$tok = ivs_lead_sheet_token( $c );
	if ( ! $tok ) {
		return 0;
	}
	$res = wp_remote_post( 'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode( $c['sheet'] ) . '/values/A1:append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS', array(
		'timeout' => 10,
		'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'values' => array( ivs_lead_sheet_row( $l ) ) ) ),
	) );
	$j = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! empty( $j['updates']['updatedRange'] ) && preg_match( '/(\d+)(?::[A-Z]+(\d+))?$/', $j['updates']['updatedRange'], $m ) ) {
		return (int) $m[1];
	}
	return 0;
}

function ivs_lead_sheet_update( $l ) {
	$c = ivs_lead_sheet_conf();
	if ( ! $c || empty( $l['row'] ) ) {
		return;
	}
	$tok = ivs_lead_sheet_token( $c );
	if ( ! $tok ) {
		return;
	}
	$row = (int) $l['row'];
	wp_remote_request( 'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode( $c['sheet'] ) . '/values/F' . $row . ':J' . $row . '?valueInputOption=USER_ENTERED', array(
		'method'  => 'PUT',
		'timeout' => 10,
		'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'values' => array( array_slice( ivs_lead_sheet_row( $l ), 5, 5 ) ) ) ),
	) );
}

/** Сумма кликов за период: array( 'call' => n, 'wa' => n, 'src' => array( 'google' => n ), 'prihoda' => array( 'call' => n, 'wa' => n, 'mail' => n ) ) */
function ivs_click_stats( $from, $to ) {
	$all = get_option( IVS_CLICKS_OPT, array() );
	$r   = array( 'call' => 0, 'wa' => 0, 'src' => array(), 'prihoda' => array( 'call' => 0, 'wa' => 0, 'mail' => 0 ) );
	foreach ( (array) $all as $d => $rows ) {
		if ( $d < $from || $d > $to ) {
			continue;
		}
		foreach ( $rows as $key => $n ) {
			list( $t, $s ) = explode( '|', $key, 2 );
			if ( 0 === strpos( $t, 'p_' ) ) {
				$r['prihoda'][ substr( $t, 2 ) ] += $n;
				continue;
			}
			$r[ $t ]      += $n;
			$r['src'][ $s ] = ( $r['src'][ $s ] ?? 0 ) + $n;
		}
	}
	arsort( $r['src'] );
	return $r;
}

add_action( 'wp_footer', function () {
	if ( is_admin() || is_user_logged_in() ) {
		return;
	}
	// Витрина Prihoda: адрес без языковых приставок Polylang, плюс клики по почте и события для Tag Manager.
	$pr  = ! empty( $GLOBALS['prihoda_page'] ) && function_exists( 'prihoda_origin' );
	$url = $pr ? prihoda_origin() . '/wp-json/ivs/v1/click' : esc_url_raw( rest_url( 'ivs/v1/click' ) );
	?>
<script>
(function(){
  var u=<?php echo wp_json_encode( $url ); ?>,P=<?php echo $pr ? 1 : 0; ?>,S=null,q=new URLSearchParams(location.search);
  try{S=JSON.parse(sessionStorage.getItem('ivs_s')||'null');}catch(e){}
  if(!S){
    S={land:location.pathname,ref:'',src:'',med:'',cmp:'',kw:'',gc:0};
    try{if(document.referrer){var h=new URL(document.referrer).hostname.replace(/^www\./,'');if(h&&h!==location.hostname.replace(/^www\./,''))S.ref=h;}}catch(e){}
  }
  var gi=q.get('gclid')||q.get('gbraid')||q.get('wbraid')||'';if(gi&&!S.gid)S.gid=gi;var us=q.get('utm_source');
  if(us){S.src=us;S.med=q.get('utm_medium')||'';S.cmp=q.get('utm_campaign')||'';S.kw=q.get('utm_term')||'';}
  if(gi)S.gc=1;
  if(!S.src)S.src=S.ref||'direct';
  try{sessionStorage.setItem('ivs_s',JSON.stringify(S));}catch(e){}
  var CK='ivancovs_cookie_consent_analytics',V=null;
  try{ if(localStorage.getItem(CK)==='1'){V=localStorage.getItem('ivs_vid');if(!V){V=Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)),function(n){return('0'+n.toString(16)).slice(-2);}).join('');localStorage.setItem('ivs_vid',V);}}else{localStorage.removeItem('ivs_vid');} }catch(e){V=null;}
  var ua=navigator.userAgent||'',dv=/iPad|Tablet/i.test(ua)?'tablet':/Mobi|Android|iPhone/i.test(ua)?'mobile':'desktop';
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[href]');
    if(!a)return;
    var h=a.getAttribute('href')||'';
    var t=h.indexOf('tel:')===0?'call':(h.indexOf('wa.me')>-1||h.indexOf('whatsapp.com')>-1)?'wa':(P&&h.indexOf('mailto:')===0)?'mail':'';
    if(!t)return;
    if(P)(window.dataLayer=window.dataLayer||[]).push({event:{call:'click_call',wa:'click_whatsapp',mail:'click_email'}[t],link_location:'prihoda',page_path:location.pathname,page_lang:document.documentElement.lang||''});
    var b=JSON.stringify({t:t,s:S.src||'direct',p:location.pathname,ti:document.title,land:S.land,ref:S.ref,med:S.med,cmp:S.cmp,kw:S.kw,gc:S.gc,gid:S.gid||'',v:V||'',dv:dv,lg:(document.documentElement.lang||'').slice(0,2)});
    try{if(navigator.sendBeacon){navigator.sendBeacon(u,new Blob([b],{type:'application/json'}));return;}}catch(x){}
    try{fetch(u,{method:'POST',headers:{'Content-Type':'application/json'},body:b,keepalive:true});}catch(x){}
  },true);
})();
</script>
	<?php
}, 98 );
