<?php
/**
 * Отдаёт готовую страницу портала из pages/*.html (Волна 1: LV + RU + EN).
 * Адреса и файлы подставляются вместо меток:
 * __ORIGIN__ домен сайта (без слеша), __SITE__ корень сайта со слешем,
 * __A__ стили и картинки, __D__ PDF-документы Prihoda.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$slug = isset( $GLOBALS['prihoda_page'] ) ? (string) $GLOBALS['prihoda_page'] : 'lv__home';
$file = get_template_directory() . '/pages/' . $slug . '.html';
if ( ! preg_match( '/^[a-z0-9_-]+$/i', $slug ) || ! is_readable( $file ) ) {
	status_header( 404 );
	echo 'Not found';
	return;
}
// Всегда текущий домен БЕЗ Polylang-префиксов (/ru/glavnaya/, /en/home-en/).
$origin = function_exists( 'prihoda_origin' ) ? prihoda_origin() : untrailingslashit( (string) get_option( 'home' ) );
$site   = $origin . '/';
$assets = $origin . '/wp-content/themes/prihoda/assets/';
$css_f  = get_template_directory() . '/assets/prihoda.css';
$css_v  = is_readable( $css_f ) ? (string) filemtime( $css_f ) : '1';
$html   = (string) file_get_contents( $file );
$html   = str_replace(
	array( '__ORIGIN__', '__SITE__', '__A__prihoda.css', '__A__', '__D__' ),
	array( $origin, $site, $assets . 'prihoda.css?v=' . $css_v, $assets, $assets . 'docs/' ),
	$html
);
$lang    = substr( $slug, 0, 2 );
$staging = ! function_exists( 'prihoda_is_staging' ) || prihoda_is_staging();

// Картинка и подписи для ссылок в WhatsApp, Facebook и т. п., значок вкладки.
$pick = static function ( $re ) use ( $html ) {
	return preg_match( $re, $html, $m ) ? $m[1] : '';
};
$og   = array(
	'og:type'         => 'website',
	'og:site_name'    => 'Prihoda Latvija · IVANCOVS',
	'og:locale'       => array( 'lv' => 'lv_LV', 'ru' => 'ru_RU', 'en' => 'en_GB' )[ $lang ] ?? 'lv_LV',
	'og:title'        => $pick( '#<title>(.*?)</title>#s' ),
	'og:description'  => $pick( '#<meta name="description" content="([^"]*)"#' ),
	'og:url'          => $pick( '#<link rel="canonical" href="([^"]*)"#' ),
	'og:image'        => $assets . 'img/og-prihoda-' . $lang . '.jpg',
	'og:image:width'  => '1200',
	'og:image:height' => '630',
);
$head = '';
foreach ( $og as $k => $v ) {
	$head .= '<meta property="' . $k . '" content="' . $v . '">' . "\n"; // значения уже экранированы в самих страницах
}
$head .= '<meta name="twitter:card" content="summary_large_image">' . "\n";
$head .= '<link rel="alternate" type="text/markdown" href="' . $origin . '/auduma-gaisa-vadi/llms.txt" title="LLM Context: Prihoda">' . "\n";
$llms_full_map = array( 'lv' => 'llms-full-lv.txt', 'ru' => 'llms-full-ru.txt', 'en' => 'llms-full.txt' );
if ( isset( $llms_full_map[ $lang ] ) ) {
	$head .= '<link rel="alternate" type="text/markdown" hreflang="' . $lang . '" href="' . $origin . '/auduma-gaisa-vadi/' . $llms_full_map[ $lang ] . '" title="LLM Full Context: Prihoda (' . strtoupper( $lang ) . ')">' . "\n";
}
$icon  = get_site_icon_url( 192 );
if ( $icon ) {
	$head .= '<link rel="icon" href="' . esc_url( $icon ) . '">' . "\n";
}

// Вид для посетителей: без плашки черновика и запрета индексации, с согласием на cookie и аналитикой.
$body_open = '';
$foot      = '';
if ( function_exists( 'prihoda_is_final_look' ) && prihoda_is_final_look() ) {
	$html = preg_replace( '#<div class="draft-bar">.*?</div>\s*#s', '', $html, 1 );
	$html = str_replace( '<meta name="robots" content="noindex,nofollow">', '<meta name="robots" content="' . ( $staging ? 'noindex,nofollow' : 'index,follow,max-image-preview:large' ) . '">', $html );
	$t    = array(
		'lv' => array( 'privatuma-politika/', 'Privātuma politika', 'Sīkdatņu iestatījumi' ),
		'ru' => array( 'ru/politika-konfidencialnosti/', 'Политика конфиденциальности', 'Настройки cookie' ),
		'en' => array( 'en/privacy-policy/', 'Privacy policy', 'Cookie settings' ),
	);
	$t    = $t[ $lang ] ?? $t['lv'];
	$html = preg_replace( '#</div>\s*</div></footer>#', '<a href="' . $site . $t[0] . '">' . $t[1] . '</a><a href="#" class="ivc-cookie-settings">' . $t[2] . '</a></div></div></footer>', $html, 1 );
	if ( ! $staging ) {
		// Клики по телефону и WhatsApp попадают в тот же учёт заявок, что и на остальном сайте. На тесте выключено.
		$clicks = WP_CONTENT_DIR . '/themes/ivancovs/inc/click-log.php';
		if ( is_readable( $clicks ) ) {
			require_once $clicks;
		}
	}
	$head     .= prihoda_hook_part( 'wp_head', array( 'ivancovs-cookie-consent.php', 'ivancovs-gtm.php' ) );
	$body_open = prihoda_hook_part( 'wp_body_open', array( 'ivancovs-gtm.php' ) );
	$foot      = prihoda_hook_part( 'wp_footer', $staging ? array( 'ivancovs-cookie-consent.php' ) : array( 'ivancovs-cookie-consent.php', 'click-log.php' ) );
}
foreach ( array( '</head><body>' => $head . '</head><body>' . $body_open, '</body>' => $foot . '</body>' ) as $mark => $new ) {
	$pos = strrpos( $html, $mark );
	if ( false !== $pos ) {
		$html = substr_replace( $html, $new, $pos, strlen( $mark ) );
	}
}
if ( $staging ) {
	header( 'X-Robots-Tag: noindex, nofollow' );
}
header( 'Content-Type: text/html; charset=utf-8' );
echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
