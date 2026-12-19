<?php
/**
 * Отдаёт готовую страницу портала из pages/*.html.
 * Адреса и файлы подставляются вместо меток: __B__ страницы, __A__ стили и картинки, __D__ PDF-документы Prihoda.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$slug = isset( $GLOBALS['prihoda_page'] ) ? (string) $GLOBALS['prihoda_page'] : 'home';
$file = get_template_directory() . '/pages/' . $slug . '.html';
if ( ! preg_match( '/^[a-z0-9_-]+$/i', $slug ) || ! is_readable( $file ) ) {
	status_header( 404 );
	echo 'Not found';
	return;
}
$base   = trailingslashit( home_url( '/' . PRIHODA_BASE . '/' ) );
$assets = trailingslashit( get_template_directory_uri() ) . 'assets/';
$html   = (string) file_get_contents( $file );
$html   = str_replace( array( '__B__', '__A__', '__D__' ), array( $base, $assets, $assets . 'docs/' ), $html );
header( 'X-Robots-Tag: noindex, nofollow' );
header( 'Content-Type: text/html; charset=utf-8' );
echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
