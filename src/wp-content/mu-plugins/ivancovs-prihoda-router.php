<?php
/**
 * Plugin Name: Ivancovs: портал Prihoda (третья тема, Волна 1 LV + RU + EN)
 * Description: Адреса /auduma-gaisa-vadi/... (LV), /ru/tkanevye-vozduhovody/... (RU) и /en/fabric-air-ducts/... (EN) показываются темой prihoda (75 страниц Волны 1). Прежние адреса /fabric-air-ducts/... перенаправляются 301 на /en/fabric-air-ducts/... На тестовом сайте dev.ivancovs.com работает всегда, на боевом только когда включён PRIHODA_PRODUCTION. Тему аренды (ivancovs) и Hazel не меняет.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PRIHODA_THEME = 'prihoda';

/** Главный выключатель витрины на ivancovs.com: false = на боевом сайте витрины нет, true = открыта посетителям и Google. */
const PRIHODA_PRODUCTION = true;

/** 301-редирект домена prihoda.lv / www.prihoda.lv напрямую на витрину /auduma-gaisa-vadi/ (до WordPress/Polylang). */
function prihoda_maybe_redirect_domain() {
	if ( defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) || ! PRIHODA_PRODUCTION ) {
		return;
	}
	$host = strtolower( preg_replace( '/:\d+$/', '', (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ) ); // phpcs:ignore
	if ( 'prihoda.lv' !== $host && 'www.prihoda.lv' !== $host ) {
		return;
	}
	header( 'Location: https://ivancovs.com/auduma-gaisa-vadi/', true, 301 );
	exit;
}
prihoda_maybe_redirect_domain();

/** Только тестовая установка: узнаём по папке, как в ivancovs-dev-activate-theme.php. */
function prihoda_is_staging() {
	return false !== strpos( wp_normalize_path( ABSPATH ), '/dev.ivancovs.com/' );
}

/** Витрина доступна: на тесте всегда, на боевом сайте по выключателю. */
function prihoda_is_enabled() {
	return prihoda_is_staging() || PRIHODA_PRODUCTION;
}

/** Вид для посетителей (без плашки черновика, с cookie-баннером). На тесте его показывает параметр ?final=1. */
function prihoda_is_final_look() {
	return ! prihoda_is_staging() || isset( $_GET['final'] ); // phpcs:ignore WordPress.Security.NonceVerification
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
	if ( ! prihoda_is_enabled() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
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
	if ( ! prihoda_is_staging() ) {
		return 'https://ivancovs.com';
	}
	if ( ! empty( $_SERVER['HTTP_HOST'] ) ) { // phpcs:ignore
		$host   = strtolower( preg_replace( '/[^a-z0-9.\-:]/i', '', (string) $_SERVER['HTTP_HOST'] ) ); // phpcs:ignore
		$scheme = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? 'https' : 'https'; // phpcs:ignore
		if ( '' !== $host ) {
			return $scheme . '://' . $host;
		}
	}
	return untrailingslashit( (string) get_option( 'home' ) );
}

/** Отдаёт llms.txt, полные тексты на трёх языках и sitemap.xml витрины Prihoda (собирает scripts/build_prihoda_seo.py). */
function prihoda_maybe_serve_meta_file() {
	if ( ! prihoda_is_enabled() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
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
		'auduma-gaisa-vadi/llms-full-lv.txt' => array( 'llms-full-lv.txt', 'text/plain; charset=utf-8' ),
		'auduma-gaisa-vadi/llms-full-ru.txt' => array( 'llms-full-ru.txt', 'text/plain; charset=utf-8' ),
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
	if ( prihoda_is_staging() ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
	} else {
		header( 'Cache-Control: public, max-age=3600' );
	}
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
	if ( ! prihoda_is_enabled() || defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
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
	// В общей базе адрес сайта бывает dev.ivancovs.com: на боевом сайте меняем на основной (cookie-баннер, Tag Manager, учёт кликов).
	if ( ! prihoda_is_staging() ) {
		$prihoda_host = static function ( $url ) {
			return is_string( $url ) ? str_replace( '//dev.ivancovs.com', '//ivancovs.com', $url ) : $url;
		};
		add_filter( 'home_url', $prihoda_host, 99 );
		add_filter( 'site_url', $prihoda_host, 99 );
	}
}

/**
 * Страницы витрины готовые и не вызывают wp_head/wp_footer: иначе туда попали бы SEO-метки и скрипты аренды.
 * Берём из этих мест только нужные общие части по имени файла: согласие на cookie, Tag Manager, учёт кликов.
 */
function prihoda_hook_part( $hook, array $files ) {
	global $wp_filter;
	if ( empty( $wp_filter[ $hook ] ) ) {
		return '';
	}
	ob_start();
	foreach ( $wp_filter[ $hook ]->callbacks as $list ) {
		foreach ( $list as $cb ) {
			if ( $cb['function'] instanceof Closure && in_array( basename( (string) ( new ReflectionFunction( $cb['function'] ) )->getFileName() ), $files, true ) ) {
				call_user_func( $cb['function'] );
			}
		}
	}
	return (string) ob_get_clean();
}

/** Карта сайта витрины в общем индексе Yoast. */
add_filter( 'wpseo_sitemap_index', static function ( $xml ) {
	return prihoda_is_enabled() ? $xml . '<sitemap><loc>' . esc_url( prihoda_origin() . '/auduma-gaisa-vadi/sitemap.xml' ) . '</loc></sitemap>' : $xml;
} );

/** Ссылка на витрину для шапки ivancovs на языке страницы. Пустая строка, пока витрина на сайте выключена. */
function prihoda_nav_link( $class = '' ) {
	if ( ! prihoda_is_enabled() ) {
		return '';
	}
	$lang = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
	$root = array_search( $lang, prihoda_lang_roots(), true );
	$hint = array( 'lv' => 'Prihoda auduma gaisa vadi', 'ru' => 'Тканевые воздуховоды Prihoda', 'en' => 'Prihoda fabric air ducts' );
	return sprintf( '<a href="%s" title="%s"%s>Prihoda</a>', esc_url( prihoda_origin() . '/' . ( $root ? $root : 'auduma-gaisa-vadi' ) . '/' ), esc_attr( $hint[ $lang ] ?? $hint['lv'] ), $class ? ' class="' . esc_attr( $class ) . '"' : '' );
}

/** Пункт для меню прежней темы Hazel (главная, обучение, блог): десктопное и мобильное меню выводятся из одного места. */
function prihoda_hazel_nav_item() {
	$a = prihoda_nav_link( 'menu-link main-menu-link' );
	return $a ? '<li class="main-menu-item menu-item-even menu-item-depth-0 menu-item menu-item-type-custom">' . $a . '</li>' : '';
}
add_filter( 'wp_nav_menu_items', static function ( $items, $args ) {
	return 'PrimaryNavigation' === ( $args->theme_location ?? '' ) ? $items . prihoda_hazel_nav_item() : $items;
}, 20, 2 );
// На RU и EN меню в прежней теме не назначено: выводим полноценное локализованное меню (аренда, полезное, обучение, блог, Prihoda).
add_filter( 'pre_wp_nav_menu', static function ( $out, $args ) {
	if ( null !== $out || 'PrimaryNavigation' !== ( $args->theme_location ?? '' ) ) {
		return $out;
	}
	$loc = get_nav_menu_locations();
	if ( ! empty( $loc['PrimaryNavigation'] ) && wp_get_nav_menu_object( $loc['PrimaryNavigation'] ) ) {
		return $out;
	}
	$lang = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
	$orig = prihoda_origin();
	$defs = array(
		'ru' => array(
			array( 'Аренда приборов', '/ru/arenda/' ),
			array( 'Полезная информация', '/ru/poleznaya-informaciya/' ),
			array( 'Обучение', '/ru/obuchenie/' ),
			array( 'Блог', '/ru/blog/' ),
		),
		'en' => array(
			array( 'Instrument rental', '/en/rent/' ),
			array( 'Useful information', '/en/useful-information/' ),
			array( 'Training', '/en/training/' ),
			array( 'Blog', '/en/the-blog/' ),
		),
		'lv' => array(
			array( 'Mērinstrumentu noma', '/noma/' ),
			array( 'Noderīga informācija', '/noderigi/' ),
			array( 'Apmācības', '/apmacibas/' ),
			array( 'Blog', '/blog-2/' ),
		),
	);
	$items = '';
	foreach ( $defs[ $lang ] ?? $defs['lv'] as $pair ) {
		$items .= '<li class="main-menu-item menu-item-even menu-item-depth-0 menu-item menu-item-type-custom"><a href="' . esc_url( $orig . $pair[1] ) . '" class="menu-link main-menu-link">' . esc_html( $pair[0] ) . '</a></li>';
	}
	$items .= prihoda_hazel_nav_item();
	return '<ul class="' . esc_attr( $args->menu_class ) . '">' . $items . '</ul>'; // WordPress сам выведет эту строку
}, 20, 2 );
