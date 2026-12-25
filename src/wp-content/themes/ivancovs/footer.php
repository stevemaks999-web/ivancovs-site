<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
</main>
<footer><div class="wrap">
	<div><img class="flogo" src="<?php echo esc_url( get_template_directory_uri() . '/assets/logo-white.png' ); ?>" alt="IVANCOVS" width="600" height="70"><br>SIA “Delumix” · Rīga<br>Lastādijas iela 32, LV-1050</div>
	<div><a href="mailto:<?php echo esc_attr( IVS_EMAIL ); ?>"><?php echo esc_html( IVS_EMAIL ); ?></a><br><a href="tel:+37125553244"><?php echo esc_html( IVS_PHONE ); ?></a></div>
	<div><a href="<?php echo esc_url( function_exists( 'ivs_page_url' ) ? ivs_page_url( 'privatuma-politika' ) : get_privacy_policy_url() ); ?>"><?php ivs_e( 'Privātuma politika', 'Политика конфиденциальности', 'Privacy policy' ); ?></a><br><a href="#" class="ivc-cookie-settings"><?php ivs_e( 'Sīkdatņu iestatījumi', 'Настройки cookie', 'Cookie settings' ); ?></a><?php if ( function_exists( 'ivs_terms_url' ) && ivs_terms_url() ) : ?><br><a href="<?php echo esc_url( ivs_terms_url() ); ?>"><?php ivs_e( 'Distances līgums', 'Договор дистанционной продажи', 'Distance contract' ); ?></a><?php endif; ?><?php if ( function_exists( 'prihoda_is_enabled' ) && prihoda_is_enabled() ) : ?><br><a href="<?php echo esc_url( prihoda_origin() . ivs_t( '/auduma-gaisa-vadi/', '/ru/tkanevye-vozduhovody/', '/en/fabric-air-ducts/' ) ); ?>"><?php ivs_e( 'Prihoda auduma gaisa vadi', 'Тканевые воздуховоды Prihoda', 'Prihoda fabric air ducts' ); ?></a><?php endif; ?></div>
</div></footer>
<?php wp_footer(); ?>
</body>
</html>
