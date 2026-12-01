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
			$pg = ivs_click_clean( $p['p'] ?? '', 80, '/[^a-z0-9\/._\-]/i' );
			$x  = array(
				'title' => trim( preg_replace( '/\s*[|\x{2013}\x{2014}\-]\s*IVANCOVS\s*$/iu', '', sanitize_text_field( mb_substr( (string) ( $p['ti'] ?? '' ), 0, 80 ) ) ) ),
				'land'  => ivs_click_clean( $p['land'] ?? '', 80, '/[^a-z0-9\/._\-]/i' ),
				'ref'   => strtolower( ivs_click_clean( $p['ref'] ?? '', 60, '/[^a-z0-9.\-]/i' ) ),
				'med'   => strtolower( ivs_click_clean( $p['med'] ?? '', 30, '/[^a-z0-9._\-]/i' ) ),
				'cmp'   => sanitize_text_field( mb_substr( (string) ( $p['cmp'] ?? '' ), 0, 60 ) ),
				'kw'    => sanitize_text_field( mb_substr( (string) ( $p['kw'] ?? '' ), 0, 60 ) ),
				'gc'    => ! empty( $p['gc'] ) ? 1 : 0,
				'dv'    => in_array( $p['dv'] ?? '', array( 'mobile', 'tablet', 'desktop' ), true ) ? $p['dv'] : '',
				'lg'    => strtolower( ivs_click_clean( $p['lg'] ?? '', 2, '/[^a-z]/i' ) ),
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

function ivs_lead_text( $l ) {
	$line = function ( $ico, $label, $v ) {
		return '' !== trim( (string) $v ) ? $ico . ' ' . $label . ': ' . esc_html( $v ) . "\n" : '';
	};
	$dev = array( 'mobile' => 'телефон', 'tablet' => 'планшет', 'desktop' => 'компьютер' );
	$dv  = trim( ( isset( $dev[ $l['dv'] ?? '' ] ) ? $dev[ $l['dv'] ] : '' ) . ( ! empty( $l['lg'] ) ? ' · ' . strtoupper( $l['lg'] ) : '' ), ' ·' );
	$seen = ! empty( $l['title'] ) ? '«' . $l['title'] . '»' . ( $l['page'] ? ' (' . $l['page'] . ')' : '' ) : ( '/' === $l['page'] ? '' : $l['page'] );
	return ( 'wa' === $l['type'] ? '💬' : '📞' ) . ' <b>Лид №' . (int) $l['id'] . '</b> · ' . ( 'wa' === $l['type'] ? 'WhatsApp' : 'Звонок' ) . ' · ' . wp_date( 'd.m H:i', $l['ts'] ) . "\n"
		. '📍 Источник: ' . esc_html( ivs_lead_source_label( $l ) ) . "\n"
		. $line( '🎯', 'Кампания', $l['cmp'] ?? '' )
		. $line( '🔑', 'Запрос', $l['kw'] ?? '' )
		. $line( '🛒', 'Смотрел', $seen )
		. ( ( $l['land'] ?? '' ) && ( $l['land'] ?? '' ) !== $l['page'] ? $line( '🚪', 'Зашёл на', $l['land'] ) : '' )
		. ( 0 === strpos( ivs_lead_source_label( $l ), '🔗' ) ? $line( '↩️', 'Откуда', $l['ref'] ?? '' ) : '' )
		. $line( '📱', 'Устройство', $dv )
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
function ivs_click_notify( $type, $src, $page, $x = array() ) {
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
	$l = array_merge( array( 'title' => '', 'land' => '', 'ref' => '', 'med' => '', 'cmp' => '', 'kw' => '', 'gc' => 0, 'dv' => '', 'lg' => '' ), $x, array( 'id' => $id, 'ts' => time(), 'type' => $type, 'src' => $src, 'page' => $page, 'status' => 'new', 'hist' => '', 'by' => '', 'row' => 0, 'mids' => array() ) );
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
		ivs_lead_source_label( $l ),
		$l['page'],
		ivs_lead_label( $l['status'] ),
		isset( $l['chg'] ) ? $l['chg'] : '',
		$l['hist'],
		$l['by'],
		'',
		'',
		$l['cmp'] ?? '',
		$l['kw'] ?? '',
		$l['land'] ?? '',
		$l['ref'] ?? '',
		( $l['dv'] ?? '' ) . ( ! empty( $l['lg'] ) ? ' ' . strtoupper( $l['lg'] ) : '' ),
		$l['title'] ?? '',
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
  var u=<?php echo wp_json_encode( $url ); ?>,S=null,q=new URLSearchParams(location.search);
  try{S=JSON.parse(sessionStorage.getItem('ivs_s')||'null');}catch(e){}
  if(!S){
    S={land:location.pathname,ref:'',src:'',med:'',cmp:'',kw:'',gc:0};
    try{if(document.referrer){var h=new URL(document.referrer).hostname.replace(/^www\./,'');if(h&&h!==location.hostname.replace(/^www\./,''))S.ref=h;}}catch(e){}
  }
  var us=q.get('utm_source');
  if(us){S.src=us;S.med=q.get('utm_medium')||'';S.cmp=q.get('utm_campaign')||'';S.kw=q.get('utm_term')||'';}
  if(q.get('gclid')||q.get('gbraid')||q.get('wbraid'))S.gc=1;
  if(!S.src)S.src=S.ref||'direct';
  try{sessionStorage.setItem('ivs_s',JSON.stringify(S));}catch(e){}
  var ua=navigator.userAgent||'',dv=/iPad|Tablet/i.test(ua)?'tablet':/Mobi|Android|iPhone/i.test(ua)?'mobile':'desktop';
  document.addEventListener('click',function(e){
    var a=e.target.closest&&e.target.closest('a[href]');
    if(!a)return;
    var h=a.getAttribute('href')||'';
    var t=h.indexOf('tel:')===0?'call':(h.indexOf('wa.me')>-1||h.indexOf('whatsapp.com')>-1)?'wa':'';
    if(!t)return;
    var b=JSON.stringify({t:t,s:S.src||'direct',p:location.pathname,ti:document.title,land:S.land,ref:S.ref,med:S.med,cmp:S.cmp,kw:S.kw,gc:S.gc,dv:dv,lg:(document.documentElement.lang||'').slice(0,2)});
    try{if(navigator.sendBeacon){navigator.sendBeacon(u,new Blob([b],{type:'application/json'}));return;}}catch(x){}
    try{fetch(u,{method:'POST',headers:{'Content-Type':'application/json'},body:b,keepalive:true});}catch(x){}
  },true);
})();
</script>
	<?php
}, 98 );
