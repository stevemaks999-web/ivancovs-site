<?php
/**
 * Цены «первый день / каждый следующий день», без PVN.
 *
 * Источник: data/instrument-prices.json (собирается скриптом scripts/apply_prices.py).
 * Один раз при смене версии файла цены записываются в товары, снятые приборы уходят в черновик.
 * Поля товара: _regular_price = первый день, _ivs_price_next = каждый следующий день.
 */

defined( 'ABSPATH' ) || exit;

/** Цена следующего дня (если не задана, равна цене первого дня). */
function ivs_price_next( $product_id ) {
	$n = (float) get_post_meta( $product_id, '_ivs_price_next', true );
	if ( $n > 0 ) {
		return $n;
	}
	return ivs_book_day_price( $product_id );
}

/** Короткая приписка «цены без PVN» для карточек, цен и описаний. */
function ivs_vat_note( $long = false ) {
	if ( $long ) {
		return ivs_t( 'Cenas norādītas bez PVN; PVN 21% tiek pievienots rēķinam.', 'Цены указаны без PVN; PVN 21% добавляется к счёту.', 'Prices exclude VAT; 21% VAT is added to the invoice.' );
	}
	return ivs_t( 'bez PVN', 'без PVN', 'excl. VAT' );
}

/** Одноразовое применение цен к товарам. */
function ivs_prices_apply() {
	if ( ! function_exists( 'wc_get_product_id_by_sku' ) || wp_doing_ajax() ) {
		return;
	}
	$file = get_template_directory() . '/data/instrument-prices.json';
	if ( ! is_readable( $file ) ) {
		return;
	}
	$j = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_array( $j ) || empty( $j['prices'] ) ) {
		return;
	}
	$ver = 'v' . (int) ( $j['version'] ?? 1 ) . '-' . md5( wp_json_encode( $j['prices'] ) );
	if ( get_option( 'ivs_prices_applied' ) === $ver ) {
		return;
	}
	foreach ( $j['prices'] as $sku => $row ) {
		$id = wc_get_product_id_by_sku( $sku );
		if ( ! $id ) {
			continue;
		}
		if ( empty( $row['active'] ) ) {
			if ( 'draft' !== get_post_status( $id ) ) {
				wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			}
			continue;
		}
		$p = wc_get_product( $id );
		if ( ! $p ) {
			continue;
		}
		$p->set_regular_price( (string) $row['first'] );
		$p->set_price( (string) $row['first'] );
		$p->save();
		update_post_meta( $id, '_ivs_price_next', (string) $row['next'] );
		// Недели и месяца в расчёте нет (сутки календарные): старые значения убираем.
		delete_post_meta( $id, '_ivs_price_week' );
		delete_post_meta( $id, '_ivs_price_month' );
		if ( isset( $row['discount'] ) ) {
			update_post_meta( $id, '_ivs_kit_discount', (string) $row['discount'] );
		}
		wc_delete_product_transients( $id );
	}
	update_option( 'ivs_prices_applied', $ver, false );
}
add_action( 'init', 'ivs_prices_apply', 30 );
