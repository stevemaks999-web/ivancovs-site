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
$origin = untrailingslashit( home_url( '/' ) );
$site   = trailingslashit( home_url( '/' ) );
$assets = trailingslashit( get_template_directory_uri() ) . 'assets/';
$html   = (string) file_get_contents( $file );
$html   = str_replace(
	array( '__ORIGIN__', '__SITE__', '__A__', '__D__' ),
	array( $origin, $site, $assets, $assets . 'docs/' ),
	$html
);
header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Content-Type: text/html; charset=utf-8' );
echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
