<?php
/**
 * Каталог аренды: поиск, ряд «Комплекты по задачам», ряд категорий, карточки приборов.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();

$shop      = ivs_shop_url();
$kits      = ivs_kits_term();
$current   = get_queried_object();
$cur_id    = ( $current instanceof WP_Term ) ? $current->term_id : 0;
$kit_ids   = array();
$kit_terms = array();
if ( $kits ) {
	$kit_terms = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $kits->term_id, 'hide_empty' => false ) );
	$kit_terms = is_wp_error( $kit_terms ) ? array() : $kit_terms;
	foreach ( $kit_terms as $k ) {
		$kit_ids[] = $k->term_id;
	}
}
$cat_terms = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => false, 'exclude' => array_filter( array( (int) get_option( 'default_product_cat' ), $kits ? $kits->term_id : 0 ) ) ) );
$cat_terms = is_wp_error( $cat_terms ) ? array() : $cat_terms;
?>
<div class="wrap">
	<div class="crumbs"><a href="<?php echo esc_url( home_url( 'lv' === ivs_lang() ? '/' : '/' . ivs_lang() . '/' ) ); ?>"><?php ivs_e( 'Sākums', 'Главная', 'Home' ); ?></a> › <?php ivs_e( 'Noma', 'Аренда', 'Rental' ); ?></div>
	<h1 style="margin:0 0 16px;font-size:32px"><?php
	if ( $current instanceof WP_Term ) {
		echo esc_html( function_exists( 'ivs_category_h1' ) ? ivs_category_h1( $current ) : ( $current->name . ' ' . ivs_t( 'noma Rīgā', 'аренда в Риге', 'rental in Riga' ) ) );
	} else {
		ivs_e( 'Mērinstrumentu noma Rīgā', 'Аренда измерительных приборов в Риге', 'Measuring instrument rental in Riga' );
	}
?></h1>
	<?php if ( ! ( $current instanceof WP_Term ) ) : ?>
	<p class="mut" style="margin:-8px 0 18px;max-width:780px"><?php ivs_e( 'Profesionālu mērinstrumentu noma un instrumentu īre Rīgā (Lastādijas iela 32) katru dienu no 9:00 līdz 18:00. Cenas redzamas bez PVN un ar PVN 21 %, tiešsaistes rezervācija un apmaksa ar Klix.', 'Прокат и аренда профессионального измерительного инструмента и приборов в Риге (Lastādijas iela 32) ежедневно с 9:00 до 18:00. Цены указаны без PVN и с PVN 21 %, онлайн-бронь и оплата через Klix.', 'Professional measuring instrument rental in Riga (Lastādijas iela 32), every day 09:00–18:00. Prices shown excl. and incl. 21% VAT, instant online booking and payment via Klix.' ); ?></p>
	<?php endif; ?>

	<form class="bar" role="search" method="get" action="<?php echo esc_url( ivs_lang_url( $shop ) ); ?>">
		<label class="sr" for="ivs-s"><?php ivs_e( 'Meklēt', 'Поиск', 'Search' ); ?></label>
		<input id="ivs-s" type="search" name="s" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php echo esc_attr( ivs_t( 'Meklēt: testo 417, termokamera, CO₂…', 'Поиск: testo 417, тепловизор, CO₂…', 'Search: testo 417, thermal camera, CO₂…' ) ); ?>">
		<input type="hidden" name="post_type" value="product">
	</form>

	<?php if ( $kit_terms ) : ?>
	<div class="krow"><b><?php ivs_e( 'Komplekti:', 'Комплекты:', 'Kits:' ); ?></b>
		<?php foreach ( $kit_terms as $k ) : ?>
			<a href="<?php echo esc_url( ivs_lang_url( get_term_link( $k ) ) ); ?>"<?php echo $cur_id === $k->term_id ? ' class="on"' : ''; ?>><?php echo esc_html( $k->name ); ?></a>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>

	<div class="chipbar">
		<a href="<?php echo esc_url( ivs_lang_url( $shop ) ); ?>"<?php echo 0 === $cur_id ? ' class="on"' : ''; ?>><?php ivs_e( 'Visi instrumenti', 'Все приборы', 'All instruments' ); ?></a>
		<?php foreach ( $cat_terms as $c ) : ?>
			<a href="<?php echo esc_url( ivs_lang_url( get_term_link( $c ) ) ); ?>"<?php echo $cur_id === $c->term_id ? ' class="on"' : ''; ?>><?php echo esc_html( $c->name ); ?></a>
		<?php endforeach; ?>
	</div>

	<?php if ( woocommerce_product_loop() ) : ?>
		<div class="grid g3">
		<?php
		while ( have_posts() ) {
			the_post();
			$product = wc_get_product( get_the_ID() );
			if ( ! $product ) {
				continue;
			}
			?>
			<a class="card" href="<?php echo esc_url( ivs_lang_url( get_permalink() ) ); ?>">
				<div class="ph"><?php echo $product->get_image_id() ? wp_get_attachment_image( $product->get_image_id(), 'medium_large' ) : esc_html( ivs_t( 'foto', 'фото', 'photo' ) ); // phpcs:ignore ?></div>
				<div class="b"><h3><?php the_title(); ?></h3>
					<?php if ( has_excerpt() ) : ?><div class="mut"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 20 ) ); ?></div><?php endif; ?>
					<?php echo ivs_price_html( $product ); // phpcs:ignore ?>
				</div>
			</a>
			<?php
		}
		?>
		</div>
		<div class="pager"><?php
		$ivs_pager = paginate_links( array(
			'prev_text' => ivs_t( '« Iepriekšējā lapa', '« Предыдущая', '« Previous' ),
			'next_text' => ivs_t( 'Nākamā lapa »', 'Следующая »', 'Next »' ),
		) );
		if ( $ivs_pager && 'lv' !== ivs_lang() ) {
			$ivs_pager = preg_replace_callback( '#href=(["\'])([^"\']+)\1#', function ( $m ) {
				return 'href=' . $m[1] . esc_url( ivs_lang_url( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ) ) ) . $m[1];
			}, $ivs_pager );
		}
		echo wp_kses_post( $ivs_pager );
		?></div>
	<?php else : ?>
		<p class="mut"><?php ivs_e( 'Nekas netika atrasts.', 'Ничего не найдено.', 'Nothing found.' ); ?></p>
	<?php endif; ?>

	<?php if ( $current instanceof WP_Term && function_exists( 'ivs_render_category_seo' ) ) : ?>
		<?php ivs_render_category_seo( $current ); ?>
	<?php elseif ( ! ( $current instanceof WP_Term ) && function_exists( 'ivs_render_catalog_seo' ) ) : ?>
		<?php ivs_render_catalog_seo(); ?>
	<?php endif; ?>
</div>
<?php
get_footer();
