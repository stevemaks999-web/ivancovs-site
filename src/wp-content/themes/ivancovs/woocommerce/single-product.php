<?php
/**
 * Страница прибора: фото, бронь (календарь появится в Фазе 6), для чего нужен, технические данные.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
get_header();

while ( have_posts() ) :
	the_post();
	$product = wc_get_product( get_the_ID() );
	if ( ! $product ) {
		continue;
	}
	$ids = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
	$shop = ivs_shop_url();
	$cats = get_the_terms( get_the_ID(), 'product_cat' );
	$cat  = ( $cats && ! is_wp_error( $cats ) ) ? $cats[0] : null;
	$wa_text = sprintf( ivs_t( 'Sveiki! Interesē noma: %s', 'Здравствуйте! Интересует аренда: %s', 'Hello! I am interested in renting: %s' ), get_the_title() );
	$slug       = get_post_field( 'post_name', get_the_ID() );
	$rich       = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $slug ) : array();
	$kit_task   = function_exists( 'ivs_seo_kit_task_title' ) ? ivs_seo_kit_task_title( get_the_ID() ) : '';
	$h1_name    = '' !== $kit_task ? $kit_task : ( function_exists( 'ivs_seo_product_label' ) ? ivs_seo_product_label( $slug, ivs_seo_name( get_the_title() ) ) : get_the_title() );
	$kit_devs   = '' !== $kit_task ? trim( ivs_seo_name( get_the_title() ) ) : '';
	$overview   = ! empty( $rich['overview'] ) ? $rich['overview'] : ( has_excerpt() ? get_the_excerpt() : '' );
	?>
<div class="wrap">
	<div class="crumbs"><a href="<?php echo esc_url( home_url( 'lv' === ivs_lang() ? '/' : '/' . ivs_lang() . '/' ) ); ?>"><?php ivs_e( 'Sākums', 'Главная', 'Home' ); ?></a> › <a href="<?php echo esc_url( ivs_lang_url( $shop ) ); ?>"><?php ivs_e( 'Noma', 'Аренда', 'Rental' ); ?></a><?php if ( $cat ) : ?> › <a href="<?php echo esc_url( ivs_lang_url( get_term_link( $cat ) ) ); ?>"><?php echo esc_html( $cat->name ); ?></a><?php endif; ?> › <?php echo esc_html( $h1_name ); ?></div>
	<div class="prod">
		<div class="ptitle">
			<h1 style="margin:0"><?php echo esc_html( $h1_name ); ?> <?php ivs_e( 'noma Rīgā', 'аренда в Риге', 'rental in Riga' ); ?></h1>
			<?php if ( '' !== $kit_devs && $kit_devs !== $h1_name ) : ?>
				<p class="mut" style="margin:6px 0 0;font-size:15px"><?php ivs_e( 'Komplektā:', 'В комплекте:', 'Included:' ); ?> <?php echo esc_html( $kit_devs ); ?></p>
			<?php endif; ?>
		</div>
		<div class="gal">
			<div class="ph" style="aspect-ratio:4/3;border-radius:12px;border:1px solid var(--line)"><?php echo $ids ? wp_get_attachment_image( $ids[0], 'large' ) : esc_html( ivs_t( 'foto', 'фото', 'photo' ) ); // phpcs:ignore ?></div>
			<?php if ( count( $ids ) > 1 ) : ?>
			<div class="grid g4" style="margin-top:12px;grid-template-columns:repeat(4,1fr)">
				<?php foreach ( array_slice( $ids, 1, 4 ) as $id ) : ?>
					<div class="ph" style="border-radius:8px"><?php echo wp_get_attachment_image( $id, 'medium_large' ); // phpcs:ignore ?></div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
		</div>
		<div class="bookcol">

			<?php
			$ivs_deposit = (float) get_post_meta( get_the_ID(), '_ivs_deposit', true );
			?>
			<div class="card book" id="booking">
				<div class="price-line"><?php echo ivs_price_pair_html( $product->get_price(), 'ivpp big' ); // phpcs:ignore ?> <small>/ <?php ivs_e( 'pirmā diena', 'первые сутки', '1st day' ); ?></small></div>
				<?php $ivs_next = ivs_price_next( get_the_ID() ); ?>
				<?php if ( abs( $ivs_next - (float) $product->get_price() ) > 0.001 ) : ?>
					<div class="price-line next"><?php echo ivs_price_pair_html( $ivs_next, 'ivpp big' ); // phpcs:ignore ?> <small>/ <?php ivs_e( 'katra nākamā diena', 'каждые следующие сутки', 'each next day' ); ?></small></div>
				<?php endif; ?>
				<?php echo ivs_kit_discount_html( get_the_ID() ); // phpcs:ignore ?>
				<div class="row"><span><?php ivs_e( 'Drošības nauda', 'Залог', 'Deposit' ); ?></span><span><?php echo $ivs_deposit > 0 ? wp_kses_post( wc_price( $ivs_deposit ) ) : esc_html( ivs_t( 'nav nepieciešama', 'не нужен', 'not required' ) ); ?></span></div>
				<?php
				// Фаза 6: календарь выбора дат и бронь.
				do_action( 'ivs_booking_calendar', $product );
				?>
				<div class="row"><span><?php ivs_e( 'Izsniegšana / atgriešana', 'Выдача / возврат', 'Pickup / return' ); ?></span><span><?php ivs_e( 'izsniegšana un atgriešana 9:00–18:00 (atgriežot līdz 12:00, atgriešanas diena netiek skaitīta)', 'выдача и возврат 9:00–18:00 (при возврате до 12:00 день возврата не считается)', 'pickup and return 9:00–18:00 (return day is not counted if returned by 12:00)' ); ?></span></div>
				<ul class="rules">
					<li><?php ivs_e( 'Jāuzrāda dokuments (pase, tiesības vai ID)', 'Нужен документ (паспорт, права или ID)', 'An ID is required (passport, licence or ID card)' ); ?></li>
				</ul>
				<a class="btn wa block" href="<?php echo ivs_wa_link( $wa_text ); // phpcs:ignore ?>"><?php ivs_e( 'Jautāt WhatsApp', 'Спросить в WhatsApp', 'Ask on WhatsApp' ); ?></a>
			</div>
		</div>
		<div class="crosscol">
			<?php do_action( 'ivs_after_booking', $product ); ?>
		</div>
		<div class="info">

			<?php if ( $overview ) : ?>
				<h2 style="margin-top:0"><?php ivs_e( 'Kam nepieciešams', 'Для чего нужен', 'What it is for' ); ?></h2>
				<p class="mut"><?php echo ! empty( $rich['overview'] ) ? esc_html( $overview ) : wp_kses_post( $overview ); ?></p>
			<?php endif; ?>
			<?php if ( get_the_content() ) : ?>
				<h2 style="margin-top:20px"><?php ivs_e( 'Tehniskie dati', 'Технические данные', 'Technical data' ); ?></h2>
				<div class="entry-body"><?php the_content(); ?></div>
			<?php endif; ?>
			<?php do_action( 'ivs_after_content', $product ); ?>
		</div>
	</div>
</div>
<div class="stick">
	<b><?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?> <small class="mut"><?php ivs_e( 'bez PVN', 'без PVN', 'excl. VAT' ); ?></small><span class="inc2"><?php echo wp_kses_post( wc_price( ivs_with_vat( $product->get_price() ) ) ); ?> <?php ivs_e( 'ar PVN', 'с PVN', 'incl. VAT' ); ?> / <?php ivs_e( 'diena', 'сутки', 'day' ); ?></span></b>
	<a class="btn" href="#booking"><?php ivs_e( 'Rezervēt', 'Забронировать', 'Book' ); ?></a>
	<a class="btn wa" href="<?php echo ivs_wa_link( $wa_text ); // phpcs:ignore ?>" aria-label="WhatsApp">WhatsApp</a>
</div>
	<?php
endwhile;
get_footer();
