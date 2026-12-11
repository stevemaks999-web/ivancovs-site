<?php
/**
 * WooCommerce: каталог аренды без лишнего.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Свои шаблоны каталога и страницы прибора: убираем стандартные обёртки.
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );

add_filter( 'loop_shop_per_page', function () {
	return 24;
} );

/** Цена в карточке: первые сутки и каждые следующие, сразу без PVN и с PVN. */
function ivs_price_html( $product ) {
	$price = $product->get_price();
	if ( '' === $price ) {
		return '';
	}
	$next = function_exists( 'ivs_price_next' ) ? ivs_price_next( $product->get_id() ) : (float) $price;
	$out  = '<div class="price"><div class="pl">' . ivs_price_pair_html( $price ) . ' <small>/ ' . esc_html( ivs_t( 'pirmā diena', 'первые сутки', '1st day' ) ) . '</small></div>';
	if ( abs( $next - (float) $price ) > 0.001 ) {
		$out .= '<div class="pl">' . ivs_price_pair_html( $next ) . ' <small>/ ' . esc_html( ivs_t( 'katra nākamā', 'каждые следующие', 'each next day' ) ) . '</small></div>';
	}
	return $out . '</div>';
}

/** Скидка за комплект в евро (мета _ivs_kit_discount), 0 если не задана. */
function ivs_kit_discount( $id ) {
	return max( 0, (float) get_post_meta( $id, '_ivs_kit_discount', true ) );
}

/** Плашка «Скидка за комплект −5 €». */
function ivs_kit_discount_html( $id ) {
	$d = ivs_kit_discount( $id );
	if ( $d <= 0 ) {
		return '';
	}
	return '<div class="kitdisc">' . esc_html( ivs_t( 'Atlaide par komplektu', 'Скидка за комплект', 'Kit discount' ) ) . ' −' . wp_kses_post( wc_price( $d ) ) . '</div>';
}

/** Ссылки-чипы для фильтра. */
function ivs_chip( $url, $label, $on = false ) {
	printf( '<a href="%s"%s>%s</a>', esc_url( $url ), $on ? ' class="on"' : '', esc_html( $label ) );
}

/**
 * Тексты приборов на RU и EN лежат в полях товара (_ivs_short_ru, _ivs_desc_ru, _ivs_short_en, _ivs_desc_en).
 * Товар один, наличие и брони общие. Если поля нет, показываем латышский текст.
 */
function ivs_product_meta_text( $post_id, $key ) {
	$lang = ivs_lang();
	if ( 'lv' === $lang ) {
		return '';
	}
	$val = get_post_meta( $post_id, '_ivs_' . $key . '_' . $lang, true );
	return is_string( $val ) ? $val : '';
}

add_filter( 'get_the_excerpt', function ( $excerpt, $post ) {
	if ( $post && 'product' === $post->post_type ) {
		$t = ivs_product_meta_text( $post->ID, 'short' );
		if ( '' !== $t ) {
			return $t;
		}
	}
	return $excerpt;
}, 20, 2 );

// Корзина и оформление берут краткое описание из товара (Store API), поэтому подменяем и там.
add_filter( 'woocommerce_product_get_short_description', function ( $desc, $product ) {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_products' ) ) ) {
		return $desc;
	}
	if ( $product ) {
		$t = ivs_product_meta_text( $product->get_id(), 'short' );
		if ( '' !== $t ) {
			return $t;
		}
	}
	return $desc;
}, 15, 2 );

add_filter( 'the_content', function ( $content ) {
	$post = get_post();
	if ( $post && 'product' === $post->post_type && in_the_loop() ) {
		$lang = ivs_lang();
		if ( 'lv' !== $lang && function_exists( 'ivs_product_rich' ) ) {
			$rich = ivs_product_rich( $post->post_name, $lang );
			if ( ! empty( $rich['specs'] ) && is_array( $rich['specs'] ) ) {
				$html = '<ul>';
				foreach ( $rich['specs'] as $s ) {
					$html .= '<li>' . esc_html( $s ) . '</li>';
				}
				$html .= '</ul>';
				if ( ! empty( $rich['kit'] ) ) {
					$lbl   = ( 'ru' === $lang ) ? 'Комплектация:' : 'Included:';
					$html .= '<p><strong>' . esc_html( $lbl ) . '</strong> ' . esc_html( rtrim( $rich['kit'], '.' ) ) . '.</p>';
				}
				return $html;
			}
		}
		$t = ivs_product_meta_text( $post->ID, 'desc' );
		if ( '' !== $t ) {
			return $t;
		}
	}
	return $content;
}, 5 );

/** Названия категорий приборов и комплектов на RU и EN (в базе они латышские). */
function ivs_cat_names() {
	return array(
		'Gaisa plūsma un ventilācija'          => array( 'Поток воздуха и вентиляция', 'Airflow and ventilation' ),
		'Temperatūra un mitrums'               => array( 'Температура и влажность', 'Temperature and humidity' ),
		'Spiediens'                            => array( 'Давление', 'Pressure' ),
		'CO₂ un gaisa kvalitāte'               => array( 'CO₂ и качество воздуха', 'CO₂ and air quality' ),
		'Skaņa, gaisma, elektrība'             => array( 'Звук, свет, электричество', 'Sound, light, electricity' ),
		'Biezums, vibrācija, ultraskaņa'       => array( 'Толщина, вибрация, ультразвук', 'Thickness, vibration, ultrasound' ),
		'Gāzes un dūmi'                        => array( 'Газы и дым', 'Gases and smoke' ),
		'Termokameras un endoskopi'            => array( 'Тепловизоры и эндоскопы', 'Thermal cameras and endoscopes' ),
		'Komplekti'                            => array( 'Комплекты', 'Kits' ),
		'Ventilācija un gaiss'                 => array( 'Вентиляция и воздух', 'Ventilation and air' ),
		'Apkure, aukstums un siltums'          => array( 'Отопление, холод и тепло', 'Heating, cooling and heat' ),
		'Auto, grīdas, santehnika, drošība'    => array( 'Авто, полы, сантехника, безопасность', 'Cars, floors, plumbing, safety' ),
		'Sertifikācija, elektrība un noliktavas' => array( 'Аттестация, электрика и склады', 'Certification, electrical and warehouses' ),
	);
}

add_filter( 'get_term', function ( $term ) {
	if ( $term instanceof WP_Term && 'product_cat' === $term->taxonomy && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		$lang = ivs_lang();
		$map  = ivs_cat_names();
		if ( 'lv' !== $lang && isset( $map[ $term->name ] ) ) {
			$term->name = $map[ $term->name ][ 'ru' === $lang ? 0 : 1 ];
		}
	}
	return $term;
} );

/** В общем списке «Visi instrumenti» показываем отдельные приборы, комплекты открываются через ряд «Komplekti». Поиск и категории не затрагиваем. */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_post_type_archive( 'product' ) || $q->is_tax() || $q->is_search() ) {
		return;
	}
	$kits = ivs_kits_term();
	if ( ! $kits ) {
		return;
	}
	$tax   = (array) $q->get( 'tax_query' );
	$tax[] = array(
		'taxonomy'         => 'product_cat',
		'field'            => 'term_id',
		'terms'            => array( $kits->term_id ),
		'operator'         => 'NOT IN',
		'include_children' => true,
	);
	$q->set( 'tax_query', $tax );
} );


/**
 * Порядок приборов в каталоге: сначала те, у кого задан приоритет (1 = самый верх), остальные дальше по алфавиту.
 * Приоритет Дмитрий ставит в админке каталога (поле «Позиция в каталоге»).
 */
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || $q->is_search() || ! ( $q->is_post_type_archive( 'product' ) || $q->is_tax( 'product_cat' ) ) ) {
		return;
	}
	add_filter( 'posts_orderby', function ( $orderby ) {
		global $wpdb;
		return "(CASE WHEN {$wpdb->posts}.menu_order > 0 THEN 0 ELSE 1 END) ASC, {$wpdb->posts}.menu_order ASC, {$wpdb->posts}.post_title ASC";
	}, 99 );
} );
