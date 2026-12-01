<?php
/**
 * Учёт кликов по телефону и WhatsApp с источником.
 * Хранятся только счётчики по дням (без IP, без cookie, без личных данных).
 */
defined( 'ABSPATH' ) || exit;

define( 'IVS_CLICKS_OPT', 'ivs_click_counts' );

add_action( 'rest_api_init', function () {
	register_rest_route( 'ivs/v1', '/click', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$p = $req->get_json_params();
			$t = isset( $p['t'] ) && 'wa' === $p['t'] ? 'wa' : ( isset( $p['t'] ) && 'call' === $p['t'] ? 'call' : '' );
			if ( ! $t ) {
				return new WP_REST_Response( array( 'ok' => false ), 400 );
			}
			$s = strtolower( preg_replace( '/[^a-z0-9._\-]/i', '', substr( (string) ( $p['s'] ?? '' ), 0, 40 ) ) );
			$s = $s ? $s : 'direct';
			ivs_click_add( $t, $s );
			$pg = isset( $p['p'] ) ? preg_replace( '/[^a-z0-9\/._\-]/i', '', substr( (string) $p['p'], 0, 80 ) ) : '';
			ivs_click_notify( $t, $s, $pg );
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

/** Статусы звонящего. Первый ставится сам, остальные выбирает Дмитрий кнопкой. */
function ivs_lead_statuses() {
	return array(
		array( 'new', '⏳ Новый' ),
		array( 'empty', '⚪️ Пустой клик' ),
		array( 'nocall', '📵 Не дозвонился' ),
		array( 'talk', '💬 Думает' ),
		array( 'book', '📅 Забронировал' ),
		array( 'won', '🟢 Забрал прибор' ),
		array( 'price', '💰 Дорого' ),
		array( 'bad', '❌ Не целевой' ),
	);
}

function ivs_lead_label( $key ) {
	foreach ( ivs_lead_statuses() as $st ) {
		if ( $st[0] === $key ) {
			return $st[1];
		}
	}
	return '';
}

function ivs_lead_keyboard( $id, $cur ) {
	$btns = array();
	foreach ( array_slice( ivs_lead_statuses(), 1 ) as $st ) {
		$btns[] = array( 'text' => ( $st[0] === $cur ? '✓ ' : '' ) . $st[1], 'callback_data' => 'ld|' . $id . '|' . $st[0] );
	}
	return array_chunk( $btns, 2 );
}

function ivs_lead_text( $l ) {
	return ( 'wa' === $l['type'] ? '💬 <b>Нажали WhatsApp</b>' : '📞 <b>Нажали «Позвонить»</b>' ) . ' · лид №' . (int) $l['id'] . "\n"
		. 'Источник: ' . esc_html( $l['src'] ) . ( $l['page'] ? ' · ' . esc_html( $l['page'] ) : '' ) . "\n"
		. wp_date( 'd.m H:i', $l['ts'] ) . "\n"
		. '<b>Статус:</b> ' . esc_html( ivs_lead_label( $l['status'] ) );
}

function ivs_leads_get() {
	$a = get_option( IVS_LEADS_OPT, array() );
	return is_array( $a ) ? $a : array();
}

function ivs_leads_save( $a ) {
	$a = array_slice( $a, -300, null, true );
	update_option( IVS_LEADS_OPT, $a, false );
}

/** Новый лид: запись, карточка в Telegram, строка в таблице. Не чаще одного лида на тип в минуту. */
function ivs_click_notify( $type, $src, $page ) {
	if ( ! function_exists( 'ivs_tg_call' ) || ! ivs_tg_token() ) {
		return;
	}
	$o = ivs_tg_opts();
	if ( empty( $o['chats'] ) ) {
		return;
	}
	$key = 'ivs_clk_' . $type;
	if ( get_transient( $key ) ) {
		return;
	}
	set_transient( $key, 1, MINUTE_IN_SECONDS );
	$all = ivs_leads_get();
	$id  = (int) get_option( 'ivs_lead_seq', 0 ) + 1;
	update_option( 'ivs_lead_seq', $id, false );
	$l = array( 'id' => $id, 'ts' => time(), 'type' => $type, 'src' => $src, 'page' => $page, 'status' => 'new', 'hist' => '', 'by' => '', 'row' => 0, 'mids' => array() );
	foreach ( $o['chats'] as $chat ) {
		$r = ivs_tg_call( 'sendMessage', array(
			'chat_id'      => $chat,
			'text'         => ivs_lead_text( $l ),
			'parse_mode'   => 'HTML',
			'reply_markup' => array( 'inline_keyboard' => ivs_lead_keyboard( $id, 'new' ) ),
		) );
		if ( ! is_wp_error( $r ) && ! empty( $r['result']['message_id'] ) ) {
			$l['mids'][ $chat ] = (int) $r['result']['message_id'];
		}
	}
	$l['row']   = ivs_lead_sheet_append( $l );
	$all[ $id ] = $l;
	ivs_leads_save( $all );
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
	$l['hist']   = trim( $l['hist'] . "\n" . ivs_lead_label( $old ) . ' → ' . ivs_lead_label( $key ) . ' [' . wp_date( 'd.m H:i' ) . ', ' . $actor . ', Telegram]' );
	$l['status'] = $key;
	$l['by']     = $actor;
	$l['chg']    = wp_date( 'Y-m-d H:i' );
	$all[ $id ]  = $l;
	ivs_leads_save( $all );
	foreach ( (array) $l['mids'] as $c => $m ) {
		ivs_tg_call( 'editMessageText', array(
			'chat_id'      => $c,
			'message_id'   => $m,
			'text'         => ivs_lead_text( $l ),
			'parse_mode'   => 'HTML',
			'reply_markup' => array( 'inline_keyboard' => ivs_lead_keyboard( $id, $key ) ),
		) );
	}
	ivs_lead_sheet_update( $l );
	return ivs_lead_label( $key );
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
		'wa' === $l['type'] ? 'WhatsApp' : 'Звонок',
		$l['src'],
		$l['page'],
		ivs_lead_label( $l['status'] ),
		isset( $l['chg'] ) ? $l['chg'] : '',
		$l['hist'],
		$l['by'],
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
	wp_remote_request( 'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode( $c['sheet'] ) . '/values/F' . $row . ':I' . $row . '?valueInputOption=USER_ENTERED', array(
		'method'  => 'PUT',
		'timeout' => 10,
		'headers' => array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ),
		'body'    => wp_json_encode( array( 'values' => array( array_slice( ivs_lead_sheet_row( $l ), 5, 4 ) ) ) ),
	) );
}

/** Сумма кликов за период: array( 'call' => n, 'wa' => n, 'src' => array( 'google' => n ) ) */
function ivs_click_stats( $from, $to ) {
	$all = get_option( IVS_CLICKS_OPT, array() );
	$r   = array( 'call' => 0, 'wa' => 0, 'src' => array() );
	foreach ( (array) $all as $d => $rows ) {
		if ( $d < $from || $d > $to ) {
			continue;
		}
		foreach ( $rows as $key => $n ) {
			list( $t, $s ) = explode( '|', $key, 2 );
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
	$url = esc_url_raw( rest_url( 'ivs/v1/click' ) );
	?>
<script>
(function(){
  var u=<?php echo wp_json_encode( $url ); ?>;
  function src(){
    var s='';
    try{
      var q=new URLSearchParams(location.search).get('utm_source');
      if(q){s=q;sessionStorage.setItem('ivs_src',s);}
      else{
        s=sessionStorage.getItem('ivs_src')||'';
        if(!s&&document.referrer){var h=new URL(document.referrer).hostname.replace(/^www\./,'');if(h&&h!==location.hostname.replace(/^www\./,'')){s=h;sessionStorage.setItem('ivs_src',s);}}
      }
    }catch(e){}
    return s||'direct';
  }
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[href]');
    if(!a)return;
    var h=a.getAttribute('href')||'';
    var t=h.indexOf('tel:')===0?'call':(h.indexOf('wa.me')>-1||h.indexOf('whatsapp.com')>-1)?'wa':'';
    if(!t)return;
    var b=JSON.stringify({t:t,s:src(),p:location.pathname});
    try{if(navigator.sendBeacon){navigator.sendBeacon(u,new Blob([b],{type:'application/json'}));return;}}catch(x){}
    try{fetch(u,{method:'POST',headers:{'Content-Type':'application/json'},body:b,keepalive:true});}catch(x){}
  },true);
})();
</script>
	<?php
}, 98 );
