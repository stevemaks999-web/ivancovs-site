<?php
/**
 * Plugin Name: Ivancovs: портал Prihoda (третья тема)
 * Description: Адреса /fabric-air-ducts/... показываются темой prihoda (английский черновик витрины тканевых воздуховодов). Работает только на тестовом сайте dev.ivancovs.com, на боевом ничего не делает. Тему аренды (ivancovs) и Hazel не меняет. Файл называется так, чтобы грузиться раньше ivancovs-theme-router.php, а фильтры тут идут с приоритетом 100 и перекрывают его.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PRIHODA_BASE  = 'fabric-air-ducts';
const PRIHODA_THEME = 'prihoda';

/** Только тестовая установка: узнаём по папке, как в ivancovs-dev-activate-theme.php. */
function prihoda_is_staging() {
	return false !== strpos( wp_normalize_path( ABSPATH ), '/dev.ivancovs.com/' );
}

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
	if ( PRIHODA_BASE !== $path && 0 !== strpos( $path, PRIHODA_BASE . '/' ) ) {
		return $res;
	}
	$sub  = trim( substr( $path, strlen( PRIHODA_BASE ) ), '/' );
	$slug = '' === $sub ? 'home' : str_replace( '/', '__', $sub );
	if ( preg_match( '/^[a-z0-9_-]+$/i', $slug ) && is_readable( WP_CONTENT_DIR . '/themes/' . PRIHODA_THEME . '/pages/' . $slug . '.html' ) ) {
		$res = $slug;
	}
	return $res;
}

if ( '' !== prihoda_requested_page() ) {
	$GLOBALS['prihoda_page'] = prihoda_requested_page();
	$prihoda_child  = static function () {
		return PRIHODA_THEME;
	};
	add_filter( 'pre_option_stylesheet', $prihoda_child, 100 );
	add_filter( 'pre_option_template', $prihoda_child, 100 );
	// Не даём WordPress и Polylang увести адрес редиректом или показать 404.
	add_filter( 'redirect_canonical', '__return_false', 100 );
	add_filter( 'pre_handle_404', '__return_true', 100 );
	add_action( 'template_redirect', static function () {
		status_header( 200 );
	}, 0 );
}
