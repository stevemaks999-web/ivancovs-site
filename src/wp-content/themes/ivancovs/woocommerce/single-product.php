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
	$slug     = get_post_field( 'post_name', get_the_ID() );
	$rich     = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $slug ) : array();
	$h1_name  = function_exists( 'ivs_seo_product_label' ) ? ivs_seo_product_label( $slug, ivs_seo_name( get_the_title() ) ) : get_the_title();
	$overview = ! empty( $rich['overview'] ) ? $rich['overview'] : ( has_excerpt() ? get_the_excerpt() : '' );
	?>
<div class="wrap">
	<div class="crumbs"><a href="<?php echo esc_url( home_url( 'lv' === ivs_lang() ? '/' : '/' . ivs_lang() . '/' ) ); ?>"><?php ivs_e( 'Sākums', 'Главная', 'Home' ); ?></a> › <a href="<?php echo esc_url( ivs_lang_url( $shop ) ); ?>"><?php ivs_e( 'Noma', 'Аренда', 'Rental' ); ?></a><?php if ( $cat ) : ?> › <a href="<?php echo esc_url( ivs_lang_url( get_term_link( $cat ) ) ); ?>"><?php echo esc_html( $cat->name ); ?></a><?php endif; ?> › <?php the_title(); ?></div>
	<div class="prod">
		<div class="ptitle">
			<h1 style="margin:0"><?php echo esc_html( $h1_name ); ?> <?php ivs_e( 'noma Rīgā', 'аренда в Риге', 'rental in Riga' ); ?></h1>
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
			$ivs_week    = (float) get_post_meta( get_the_ID(), '_ivs_price_week', true );
			$ivs_month   = (float) get_post_meta( get_the_ID(), '_ivs_price_month', true );
			$ivs_deposit = (float) get_post_meta( get_the_ID(), '_ivs_deposit', true );
			?>
			<div class="card book" id="booking">
				<div class="price-line"><?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?> <small>/ <?php ivs_e( 'pirmā diena', 'первые сутки', '1st day' ); ?></small></div>
				<?php $ivs_next = ivs_price_next( get_the_ID() ); ?>
				<?php if ( abs( $ivs_next - (float) $product->get_price() ) > 0.001 ) : ?>
					<div class="price-line next"><?php echo wp_kses_post( wc_price( $ivs_next ) ); ?> <small>/ <?php ivs_e( 'katra nākamā diena', 'каждые следующие сутки', 'each next day' ); ?></small></div>
				<?php endif; ?>
				<div class="vatnote strong"><?php echo esc_html( ivs_vat_note( true ) ); ?></div>
				<?php echo ivs_kit_discount_html( get_the_ID() ); // phpcs:ignore ?>
				<?php if ( $ivs_week > 0 ) : ?>
					<div class="row"><span><?php ivs_e( 'Nedēļā (7 dienas)', 'Неделя (7 суток)', 'Week (7 days)' ); ?></span><span><?php echo wp_kses_post( wc_price( $ivs_week ) ); ?></span></div>
				<?php endif; ?>
				<?php if ( $ivs_month > 0 ) : ?>
					<div class="row"><span><?php ivs_e( 'Mēnesī', 'Месяц', 'Month' ); ?></span><span><?php echo wp_kses_post( wc_price( $ivs_month ) ); ?></span></div>
				<?php endif; ?>
				<div class="row"><span><?php ivs_e( 'Drošības nauda', 'Залог', 'Deposit' ); ?></span><span><?php echo $ivs_deposit > 0 ? wp_kses_post( wc_price( $ivs_deposit ) ) : esc_html( ivs_t( 'nav nepieciešama', 'не нужен', 'not required' ) ); ?></span></div>
				<?php
				// Фаза 6: календарь выбора дат и бронь.
				do_action( 'ivs_booking_calendar', $product );
				?>
				<div class="row"><span><?php ivs_e( 'Izsniegšana / atgriešana', 'Выдача / возврат', 'Pickup / return' ); ?></span><span><?php ivs_e( 'izsniegšana 9:00–18:00, atgriešana līdz 12:00', 'выдача 9:00–18:00, возврат до 12:00', 'pickup 9:00–18:00, return by 12:00' ); ?></span></div>
				<ul class="rules">
					<li><?php ivs_e( 'Jāuzrāda dokuments (pase, tiesības vai ID)', 'Нужен документ (паспорт, права или ID)', 'An ID is required (passport, licence or ID card)' ); ?></li>
					<li><?php ivs_e( 'Brīvdienas: pēc vienošanās', 'Выходные: по договорённости', 'Weekends: by arrangement' ); ?></li>
					<li><?php ivs_e( 'Cenas bez PVN; rēķinā pieskaita PVN 21%', 'Цены без PVN; в счёте добавляется PVN 21%', 'Prices exclude VAT; 21% VAT is added on the invoice' ); ?></li>
				</ul>
				<a class="btn wa block" href="<?php echo ivs_wa_link( $wa_text ); // phpcs:ignore ?>"><?php ivs_e( 'Jautāt WhatsApp', 'Спросить в WhatsApp', 'Ask on WhatsApp' ); ?></a>
			</div>
		</div>
		<div class="info">
			<?php do_action( 'ivs_after_booking', $product ); ?>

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
	<b><?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?> <small class="mut" style="font-weight:400">/ <?php ivs_e( 'diena', 'сутки', 'day' ); ?></small></b>
	<a class="btn" href="#booking"><?php ivs_e( 'Rezervēt', 'Забронировать', 'Book' ); ?></a>
	<a class="btn wa" href="<?php echo ivs_wa_link( $wa_text ); // phpcs:ignore ?>" aria-label="WhatsApp">WhatsApp</a>
</div>
	<?php
endwhile;
get_footer();
