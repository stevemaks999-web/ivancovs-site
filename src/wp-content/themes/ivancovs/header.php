<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="site"><div class="wrap">
	<a class="logo" href="<?php echo esc_url( home_url( 'lv' === ivs_lang() ? '/' : '/' . ivs_lang() . '/' ) ); ?>" aria-label="IVANCOVS"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/logo.png' ); ?>" alt="IVANCOVS" width="600" height="70"></a>
	<nav><?php ivs_primary_nav(); echo function_exists( 'prihoda_nav_link' ) ? prihoda_nav_link() : ''; // phpcs:ignore ?></nav>
	<span class="sp"></span>
	<?php ivs_lang_switch(); ?>
	<?php ivs_cart_button(); ?>
	<a class="btn wa" href="<?php echo ivs_wa_link(); // phpcs:ignore ?>">WhatsApp</a>
	<button class="theme" id="theme" type="button" aria-label="<?php echo esc_attr( ivs_t( 'Tēma', 'Тема', 'Theme' ) ); ?>">🌙</button>
	<button class="burger" id="burger" type="button" aria-label="<?php echo esc_attr( ivs_t( 'Izvēlne', 'Меню', 'Menu' ) ); ?>">☰</button>
</div></header>
<main>
