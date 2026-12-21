<?php
/**
 * Plugin Name: Ivancovs: портал Prihoda (третья тема, Волна 1 LV + RU + EN)
 * Description: Адреса /auduma-gaisa-vadi/... (LV), /ru/tkanevye-vozduhovody/... (RU) и /en/fabric-air-ducts/... (EN) показываются темой prihoda (75 страниц Волны 1). Прежние адреса /fabric-air-ducts/... перенаправляются 301 на /en/fabric-air-ducts/... Работает только на тестовом сайте dev.ivancovs.com, на боевом ничего не делает. Тему аренды (ivancovs) и Hazel не меняет.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PRIHODA_THEME = 'prihoda';

/** Только тестовая установка: узнаём по папке, как в ivancovs-dev-activate-theme.php. */
function prihoda_is_staging() {
	return false !== strpos( wp_normalize_path( ABSPATH ), '/dev.ivancovs.com/' );
}

/** Префиксы языковых веток портала: префикс URL => префикс файла в pages/. */
function prihoda_lang_roots() {
	return array(
		'auduma-gaisa-vadi'       => 'lv',
		'ru/tkanevye-vozduhovody' => 'ru',
		'en/fabric-air-ducts'     => 'en',
	);
}

/** 301-редирект со старого тестового адреса /fabric-air-ducts/... на /en/fabric-air-ducts/... */
function prihoda_maybe_redirect_legacy() {
	if ( ! prihoda_is_staging() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore
		return;
	}
	$uri  = (string) $_SERVER['REQUEST_URI']; // phpcs:ignore
	$path = trim( rawurldecode( (string) wp_parse_url( $uri, PHP_URL_PATH ) ), '/' );
	if ( 'fabric-air-ducts' !== $path && 0 !== strpos( $path, 'fabric-air-ducts/' ) ) {
		return;
	}
	$sub = trim( substr( $path, strlen( 'fabric-air-ducts' ) ), '/' );
	$map = array(
		'about'                           => 'prihoda-distributor',
		'applications/industry-logistics' => 'applications/warehouse-ventilation',
	);
	if ( isset( $map[ $sub ] ) ) {
		$sub = $map[ $sub ];
	}
	$qs  = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	$dst = '/en/fabric-air-ducts/' . ( '' !== $sub ? $sub . '/' : '' ) . ( '' !== $qs ? '?' . $qs : '' );
	header( 'Location: ' . $dst, true, 301 );
	exit;
}
prihoda_maybe_redirect_legacy();

/** Корень текущего домена без Polylang-префиксов (/ru/glavnaya/, /en/home-en/). */
function prihoda_origin() {
	if ( ! empty( $_SERVER['HTTP_HOST'] ) ) { // phpcs:ignore
		$host   = strtolower( preg_replace( '/[^a-z0-9.\-:]/i', '', (string) $_SERVER['HTTP_HOST'] ) ); // phpcs:ignore
		$scheme = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? 'https' : 'https'; // phpcs:ignore
		if ( '' !== $host ) {
			return $scheme . '://' . $host;
		}
	}
	return untrailingslashit( (string) get_option( 'home' ) );
}

/** Отдаёт отдельные llms.txt, llms-full.txt и sitemap.xml витрины Prihoda (только на staging). */
function prihoda_maybe_serve_meta_file() {
	if ( ! prihoda_is_staging() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore
		return;
	}
	$path = trim( rawurldecode( (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ), '/' ); // phpcs:ignore
	$map  = array(
		'auduma-gaisa-vadi/llms.txt'      => array( 'llms.txt', 'text/plain; charset=utf-8' ),
		'auduma-gaisa-vadi/llms-full.txt' => array( 'llms-full.txt', 'text/plain; charset=utf-8' ),
		'auduma-gaisa-vadi/sitemap.xml'   => array( 'sitemap.xml', 'application/xml; charset=utf-8' ),
	);
	if ( ! isset( $map[ $path ] ) ) {
		return;
	}
	$file = WP_CONTENT_DIR . '/themes/' . PRIHODA_THEME . '/assets/' . $map[ $path ][0];
	if ( ! is_readable( $file ) ) {
		return;
	}
	$origin = prihoda_origin();
	$body   = str_replace( '__ORIGIN__', $origin, (string) file_get_contents( $file ) );
	status_header( 200 );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Content-Type: ' . $map[ $path ][1] );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}
add_action( 'init', 'prihoda_maybe_serve_meta_file', 1 );

/** Какую страницу портала просят? Возвращает имя файла в pages/ или '' если адрес не наш. */
function prihoda_requested_page() {
	static $res = null;
	if ( null !== $res ) {
		return $res;
	}
	$res = '';
	if ( ! prihoda_is_staging() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
		return $res;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore
		return $res;
	}
	$path = trim( rawurldecode( (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ), '/' ); // phpcs:ignore
	foreach ( prihoda_lang_roots() as $base => $lang ) {
		if ( $base === $path || 0 === strpos( $path, $base . '/' ) ) {
			$sub  = trim( substr( $path, strlen( $base ) ), '/' );
			$slug = $lang . '__' . ( '' === $sub ? 'home' : str_replace( '/', '__', $sub ) );
			if ( preg_match( '/^[a-z0-9_-]+$/i', $slug ) && is_readable( WP_CONTENT_DIR . '/themes/' . PRIHODA_THEME . '/pages/' . $slug . '.html' ) ) {
				$res = $slug;
			}
			break;
		}
	}
	return $res;
}

if ( '' !== prihoda_requested_page() ) {
	$GLOBALS['prihoda_page'] = prihoda_requested_page();
	$prihoda_child           = static function () {
		return PRIHODA_THEME;
	};
	add_filter( 'pre_option_stylesheet', $prihoda_child, 100 );
	add_filter( 'pre_option_template', $prihoda_child, 100 );
	// Не даём WordPress и Polylang увести адрес редиректом или показать 404.
	add_filter( 'redirect_canonical', '__return_false', 100 );
	add_filter( 'pll_check_canonical_url', '__return_false', 100 );
	add_filter( 'pre_handle_404', '__return_true', 100 );
	add_action( 'template_redirect', static function () {
		status_header( 200 );
	}, 0 );
}
