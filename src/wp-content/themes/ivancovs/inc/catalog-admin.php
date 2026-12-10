<?php
/**
 * Быстрая админка каталога для Дмитрия: приборы, комплекты, цены, фото, переводы и безопасное удаление.
 * Работает через REST API (ivs/v1/catalog/*) и не грузит тяжёлые скрипты стандартного WooCommerce.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Меню и подключение ассетов ---------- */

add_action( 'admin_menu', function () {
	add_menu_page(
		'Каталог аренды',
		'Каталог аренды',
		'manage_woocommerce',
		'ivs-catalog',
		'ivs_catalog_admin_page',
		'dashicons-products',
		25
	);
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_ivs-catalog' !== $hook ) {
		return;
	}
	$dir     = get_template_directory_uri();
	$css_ver = (string) filemtime( get_theme_file_path( 'assets/catalog-admin.css' ) );
	$js_ver  = (string) filemtime( get_theme_file_path( 'assets/catalog-admin.js' ) );
	wp_enqueue_style( 'ivs-catalog-admin', $dir . '/assets/catalog-admin.css', array(), $css_ver );
	wp_enqueue_script( 'ivs-catalog-admin', $dir . '/assets/catalog-admin.js', array(), $js_ver, true );
	wp_add_inline_script(
		'ivs-catalog-admin',
		'window.IVS_CAT_CFG = ' . wp_json_encode( array(
			'rest'      => esc_url_raw( rest_url( 'ivs/v1/catalog' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'siteUrl'   => esc_url_raw( function_exists( 'ivs_shop_url' ) ? ivs_shop_url() : home_url( '/noma/' ) ),
			'ordersUrl' => esc_url_raw( admin_url( 'admin.php?page=wc-orders' ) ),
			'daysUrl'   => esc_url_raw( admin_url( 'admin.php?page=ivs-days' ) ),
			'invoiceUrl' => esc_url_raw( admin_url( 'admin.php?page=ivs-manual-invoice' ) ),
			'tgUrl'     => esc_url_raw( admin_url( 'admin.php?page=ivs-telegram' ) ),
			'isDev'     => function_exists( 'ivs_is_dev_install' ) ? ivs_is_dev_install() : false,
		) ) . ';',
		'before'
	);
} );

add_action( 'admin_head', function () {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'toplevel_page_ivs-catalog' === $screen->id ) {
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}
}, 1 );

function ivs_catalog_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	echo '<div id="ivs-cat-root" class="ivs-cat-root"><div class="ivs-cat-boot">Загрузка каталога…</div></div>';
}

/* ---------- Вспомогательные функции данных ---------- */

/** Разбирает стандартный LV-текст `<ul><li>...</li></ul><p><strong>Komplektācija:</strong> ...</p>` в строки. */
function ivs_cat_parse_lv_content( $html ) {
	$raw   = trim( (string) $html );
	$specs = array();
	$kit   = '';
	if ( '' === $raw ) {
		return array( 'mode' => 'lines', 'specs' => array(), 'kit' => '', 'html' => '' );
	}
	$work = $raw;
	if ( preg_match( '~<p>\s*<strong>\s*Komplekt[āa]cija:\s*</strong>\s*(.*?)\s*</p>~isu', $work, $km ) ) {
		$kit  = trim( html_entity_decode( wp_strip_all_tags( $km[1] ), ENT_QUOTES, 'UTF-8' ) );
		$work = trim( str_replace( $km[0], '', $work ) );
	}
	if ( preg_match( '~^\s*<ul>\s*(.*?)\s*</ul>\s*$~isu', $work, $um ) ) {
		if ( preg_match_all( '~<li>(.*?)</li>~isu', $um[1], $lm ) ) {
			foreach ( $lm[1] as $item ) {
				$item = preg_replace( '/<(?=\s*\d)/', '&lt;', $item );
				$line = trim( html_entity_decode( wp_strip_all_tags( $item ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $line ) {
					$specs[] = $line;
				}
			}
		}
		return array( 'mode' => 'lines', 'specs' => $specs, 'kit' => $kit, 'html' => $raw );
	}
	return array( 'mode' => 'html', 'specs' => array(), 'kit' => $kit, 'html' => $raw );
}

/** Собирает HTML из построчных характеристик и комплектации. */
function ivs_cat_build_lv_html( $specs, $kit ) {
	$out   = '';
	$lines = array_values( array_filter( array_map( 'trim', (array) $specs ), function ( $s ) {
		return '' !== $s;
	} ) );
	if ( $lines ) {
		$out .= '<ul>';
		foreach ( $lines as $l ) {
			$out .= '<li>' . esc_html( $l ) . '</li>';
		}
		$out .= '</ul>';
	}
	$kit = trim( (string) $kit );
	if ( '' !== $kit ) {
		$out .= '<p><strong>Komplektācija:</strong> ' . esc_html( $kit ) . '</p>';
	}
	return $out;
}

/** Подсчёт активных и будущих броней по товарам (без задвоения многосоставных комплектов). */
function ivs_cat_booking_counts() {
	global $wpdb;
	$counts = array();
	if ( ! function_exists( 'ivs_book_table' ) ) {
		return $counts;
	}
	$t     = ivs_book_table();
	$today = function_exists( 'ivs_book_today' ) ? ivs_book_today() : wp_date( 'Y-m-d' );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, order_id, item_id, product_id, component_id, date_from, date_to FROM {$t} WHERE active = 1 AND date_to >= %s", // phpcs:ignore
			$today
		)
	);
	$seen_prod = array();
	$seen_comp = array();
	foreach ( (array) $rows as $r ) {
		$pid = (int) $r->product_id;
		$cid = (int) $r->component_id;
		$sig = ( (int) $r->order_id > 0 )
			? (int) $r->order_id . ':' . (int) $r->item_id . ':' . $r->date_from . ':' . $r->date_to . ':' . $pid
			: 'blk:' . (int) $r->id;
		if ( $pid && empty( $seen_prod[ $pid ][ $sig ] ) ) {
			$seen_prod[ $pid ][ $sig ] = true;
			$counts[ $pid ]            = ( $counts[ $pid ] ?? 0 ) + 1;
		}
		if ( $cid && $cid !== $pid ) {
			$csig = ( (int) $r->order_id > 0 )
				? (int) $r->order_id . ':' . (int) $r->item_id . ':' . $r->date_from . ':' . $r->date_to . ':' . $cid
				: 'blk:' . (int) $r->id;
			if ( empty( $seen_comp[ $cid ][ $csig ] ) ) {
				$seen_comp[ $cid ][ $csig ] = true;
				$counts[ $cid ]            = ( $counts[ $cid ] ?? 0 ) + 1;
			}
		}
	}
	return $counts;
}

/** Формирует объект товара/комплекта для SPA. */
function ivs_cat_serialize_product( $post, $booking_counts = array(), $kit_refs = array(), $full = false ) {
	$id    = (int) $post->ID;
	$sku   = (string) get_post_meta( $id, '_sku', true );
	$first = (float) get_post_meta( $id, '_regular_price', true );
	if ( $first <= 0 ) {
		$first = (float) get_post_meta( $id, '_price', true );
	}
	$next  = (float) get_post_meta( $id, '_ivs_price_next', true );
	$week  = (float) get_post_meta( $id, '_ivs_price_week', true );
	$month = (float) get_post_meta( $id, '_ivs_price_month', true );
	$dep   = (float) get_post_meta( $id, '_ivs_deposit', true );
	$disc  = (float) get_post_meta( $id, '_ivs_kit_discount', true );
	$stock = get_post_meta( $id, '_stock', true );
	$units = '' === $stock ? 1 : max( 1, (int) $stock );
	$kit_items = trim( (string) get_post_meta( $id, '_ivs_kit_items', true ) );

	$terms   = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) );
	$cat_ids = is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
	$is_kit  = '' !== $kit_items || 0 === strpos( strtoupper( $sku ), 'KIT-' );

	$thumb_id  = (int) get_post_thumbnail_id( $id );
	$thumb_url = $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'medium' ) : '';

	$slug  = (string) $post->post_name;
	$title = trim( html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ) );
	$item  = array(
		'id'           => $id,
		'title'        => '' !== $title ? $title : '(Без названия #' . $id . ')',
		'slug'         => $slug,
		'status'       => (string) $post->post_status,
		'sku'          => $sku,
		'is_kit'       => $is_kit,
		'kit_items'    => $kit_items,
		'kit_discount' => $disc,
		'price_first'  => $first,
		'price_next'   => $next > 0 ? $next : $first,
		'price_week'   => $week,
		'price_month'  => $month,
		'deposit'      => $dep,
		'units'        => $units,
		'units_set'    => '' !== $stock,
		'sort_order'   => (int) $post->menu_order,
		'total_units'  => ( $is_kit && function_exists( 'ivs_book_total_units' ) ) ? max( 1, ivs_book_total_units( $id ) ) : $units,
		'cat_ids'      => $cat_ids,
		'thumb_id'     => $thumb_id,
		'thumb_url'    => $thumb_url,
		'bookings'     => (int) ( $booking_counts[ $id ] ?? 0 ),
		'in_kits'      => $kit_refs[ $id ] ?? array(),
		'permalink'    => get_permalink( $id ),
	);

	if ( $full ) {
		$gal_raw = (string) get_post_meta( $id, '_product_image_gallery', true );
		$gal_ids = array_values( array_filter( array_map( 'intval', explode( ',', $gal_raw ) ) ) );
		$gallery = array();
		foreach ( $gal_ids as $gid ) {
			$u = (string) wp_get_attachment_image_url( $gid, 'medium' );
			if ( $u ) {
				$gallery[] = array( 'id' => $gid, 'url' => $u );
			}
		}

		$lv_parsed = ivs_cat_parse_lv_content( $post->post_content );
		$rich_lv   = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $id, 'lv' ) : array();
		$rich_ru   = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $id, 'ru' ) : array();
		$rich_en   = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $id, 'en' ) : array();

		$short_lv = (string) $post->post_excerpt;
		if ( $is_kit && function_exists( 'ivs_kit_captions' ) && ! get_post_meta( $id, '_ivs_short_edited', true ) ) {
			$kmap = ivs_kit_captions();
			$kkey = function_exists( 'ivs_kit_key' ) ? ivs_kit_key( $post->post_title ) : $post->post_title;
			if ( isset( $kmap[ $kkey ] ) ) {
				$short_lv = $kmap[ $kkey ][2];
			}
		}
		$short_ru = (string) get_post_meta( $id, '_ivs_short_ru', true );
		$short_en = (string) get_post_meta( $id, '_ivs_short_en', true );
		if ( $is_kit && function_exists( 'ivs_kit_captions' ) && ! get_post_meta( $id, '_ivs_short_edited', true ) ) {
			$kmap = ivs_kit_captions();
			$kkey = function_exists( 'ivs_kit_key' ) ? ivs_kit_key( $post->post_title ) : $post->post_title;
			if ( isset( $kmap[ $kkey ] ) ) {
				$short_ru = '' !== $short_ru ? $short_ru : $kmap[ $kkey ][0];
				$short_en = '' !== $short_en ? $short_en : $kmap[ $kkey ][1];
			}
		}

		$desc_ru = (string) get_post_meta( $id, '_ivs_desc_ru', true );
		$desc_en = (string) get_post_meta( $id, '_ivs_desc_en', true );

		$item['main_image'] = $thumb_id ? array( 'id' => $thumb_id, 'url' => (string) wp_get_attachment_image_url( $thumb_id, 'large' ) ) : null;
		$item['gallery']    = $gallery;
		$item['lv_content'] = $lv_parsed;
		$item['i18n']       = array(
			'lv' => array(
				'label'        => (string) ( $rich_lv['label'] ?? '' ),
				'overview'     => (string) ( $rich_lv['overview'] ?? $short_lv ),
				'short'        => $short_lv,
				'usage_intro'  => (string) ( $rich_lv['usage_intro'] ?? '' ),
				'usage_points' => array_values( (array) ( $rich_lv['usage_points'] ?? array() ) ),
				'field_notes'  => (string) ( $rich_lv['field_notes'] ?? '' ),
				'faqs'         => array_values( (array) ( $rich_lv['faqs'] ?? array() ) ),
			),
			'ru' => array(
				'label'        => (string) ( $rich_ru['label'] ?? '' ),
				'overview'     => (string) ( $rich_ru['overview'] ?? $short_ru ),
				'short'        => $short_ru,
				'specs'        => ! empty( $rich_ru['specs'] ) ? array_values( (array) $rich_ru['specs'] ) : ivs_cat_parse_lv_content( $desc_ru )['specs'],
				'kit'          => (string) ( $rich_ru['kit'] ?? ivs_cat_parse_lv_content( $desc_ru )['kit'] ),
				'raw_desc'     => $desc_ru,
				'usage_intro'  => (string) ( $rich_ru['usage_intro'] ?? '' ),
				'usage_points' => array_values( (array) ( $rich_ru['usage_points'] ?? array() ) ),
				'field_notes'  => (string) ( $rich_ru['field_notes'] ?? '' ),
				'faqs'         => array_values( (array) ( $rich_ru['faqs'] ?? array() ) ),
			),
			'en' => array(
				'label'        => (string) ( $rich_en['label'] ?? '' ),
				'overview'     => (string) ( $rich_en['overview'] ?? $short_en ),
				'short'        => $short_en,
				'specs'        => ! empty( $rich_en['specs'] ) ? array_values( (array) $rich_en['specs'] ) : ivs_cat_parse_lv_content( $desc_en )['specs'],
				'kit'          => (string) ( $rich_en['kit'] ?? ivs_cat_parse_lv_content( $desc_en )['kit'] ),
				'raw_desc'     => $desc_en,
				'usage_intro'  => (string) ( $rich_en['usage_intro'] ?? '' ),
				'usage_points' => array_values( (array) ( $rich_en['usage_points'] ?? array() ) ),
				'field_notes'  => (string) ( $rich_en['field_notes'] ?? '' ),
				'faqs'         => array_values( (array) ( $rich_en['faqs'] ?? array() ) ),
			),
		);
	}

	return $item;
}

/** Возвращает карту «id прибора => список названий комплектов, куда он входит». */
function ivs_cat_kit_refs( $posts ) {
	$by_title = array();
	foreach ( $posts as $p ) {
		if ( 'trash' === $p->post_status ) {
			continue;
		}
		$k = mb_strtolower( trim( html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $k ) {
			$by_title[ $k ] = (int) $p->ID;
		}
	}
	$refs = array();
	foreach ( $posts as $p ) {
		if ( 'trash' === $p->post_status ) {
			continue;
		}
		$kit = trim( (string) get_post_meta( $p->ID, '_ivs_kit_items', true ) );
		if ( '' === $kit ) {
			continue;
		}
		foreach ( explode( ',', $kit ) as $part ) {
			$part = trim( $part );
			if ( preg_match( '/^\d+\s*[×x]\s*(.+)$/u', $part, $m ) ) {
				$part = trim( $m[1] );
			}
			$cid = $by_title[ mb_strtolower( $part ) ] ?? 0;
			if ( $cid ) {
				$refs[ $cid ][] = array(
					'id'     => (int) $p->ID,
					'title'  => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
					'status' => $p->post_status,
				);
			}
		}
	}
	return $refs;
}

/** Возвращает категории с русскими и латышскими названиями. */
function ivs_cat_get_categories() {
	$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$map    = function_exists( 'ivs_cat_names' ) ? ivs_cat_names() : array();
	$def_id = (int) get_option( 'default_product_cat' );
	$kits_t = function_exists( 'ivs_kits_term' ) ? ivs_kits_term() : null;
	$kits_id = $kits_t ? (int) $kits_t->term_id : 0;
	$out    = array();
	foreach ( $terms as $t ) {
		if ( (int) $t->term_id === $def_id ) {
			continue;
		}
		$ru = isset( $map[ $t->name ] ) ? $map[ $t->name ][0] : $t->name;
		$out[] = array(
			'id'     => (int) $t->term_id,
			'name'   => $t->name,
			'ru'     => $ru,
			'slug'   => $t->slug,
			'parent' => (int) $t->parent,
			'is_kit' => ( (int) $t->term_id === $kits_id ) || ( $kits_id && (int) $t->parent === $kits_id ),
		);
	}
	return $out;
}

/** Предлагает следующий свободный артикул (IVS-XX или KIT-XX). */
function ivs_cat_next_sku( $prefix ) {
	global $wpdb;
	$rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key='_sku' AND meta_value LIKE %s",
			$wpdb->esc_like( $prefix ) . '%'
		)
	);
	$max = 0;
	foreach ( (array) $rows as $val ) {
		if ( preg_match( '/^' . preg_quote( $prefix, '/' ) . '(\d+)$/i', trim( (string) $val ), $m ) ) {
			$max = max( $max, (int) $m[1] );
		}
	}
	return sprintf( '%s%02d', $prefix, $max + 1 );
}

/** При переименовании прибора обновляем его название в _ivs_kit_items у связанных комплектов. */
function ivs_cat_sync_renamed_instrument( $old_title, $new_title ) {
	global $wpdb;
	$old_clean = trim( html_entity_decode( (string) $old_title, ENT_QUOTES, 'UTF-8' ) );
	$new_clean = trim( html_entity_decode( (string) $new_title, ENT_QUOTES, 'UTF-8' ) );
	if ( '' === $old_clean || '' === $new_clean || mb_strtolower( $old_clean ) === mb_strtolower( $new_clean ) ) {
		return;
	}
	$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key='_ivs_kit_items' AND meta_value != ''" ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		$parts   = explode( ',', (string) $r->meta_value );
		$changed = false;
		$out     = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			$pref = '';
			$name = $part;
			if ( preg_match( '/^(\d+\s*[×x]\s*)(.+)$/u', $part, $m ) ) {
				$pref = $m[1];
				$name = trim( $m[2] );
			}
			if ( mb_strtolower( $name ) === mb_strtolower( $old_clean ) ) {
				$name    = $new_clean;
				$changed = true;
			}
			$out[] = $pref . $name;
		}
		if ( $changed ) {
			update_post_meta( (int) $r->post_id, '_ivs_kit_items', implode( ', ', $out ) );
			wc_delete_product_transients( (int) $r->post_id );
		}
	}
}

/* ---------- REST API маршруты ---------- */

add_action( 'rest_api_init', function () {
	$perm = function () {
		return current_user_can( 'manage_woocommerce' );
	};

	register_rest_route( 'ivs/v1/catalog', '/bootstrap', array(
		'methods'             => 'GET',
		'permission_callback' => $perm,
		'callback'            => function () {
			$posts = get_posts( array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'trash' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
			$bookings = ivs_cat_booking_counts();
			$kit_refs = ivs_cat_kit_refs( $posts );
			$items    = array();
			foreach ( $posts as $p ) {
				$items[] = ivs_cat_serialize_product( $p, $bookings, $kit_refs, false );
			}
			return new WP_REST_Response( array(
				'products'   => $items,
				'categories' => ivs_cat_get_categories(),
				'next_sku'   => array(
					'instrument' => ivs_cat_next_sku( 'IVS-' ),
					'kit'        => ivs_cat_next_sku( 'KIT-' ),
				),
			), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/products/(?P<id>\d+)', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => $perm,
			'callback'            => function ( WP_REST_Request $req ) {
				$post = get_post( absint( $req['id'] ) );
				if ( ! $post || 'product' !== $post->post_type ) {
					return new WP_Error( 'not_found', 'Товар не найден', array( 'status' => 404 ) );
				}
				$all = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) );
				return new WP_REST_Response(
					ivs_cat_serialize_product( $post, ivs_cat_booking_counts(), ivs_cat_kit_refs( $all ), true ),
					200
				);
			},
		),
		array(
			'methods'             => 'POST,PUT,PATCH',
			'permission_callback' => $perm,
			'callback'            => function ( WP_REST_Request $req ) {
				return ivs_cat_handle_save( absint( $req['id'] ), (array) $req->get_json_params() );
			},
		),
	) );

	register_rest_route( 'ivs/v1/catalog', '/products', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			return ivs_cat_handle_save( 0, (array) $req->get_json_params() );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/bulk-prices', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$body = (array) $req->get_json_params();
			$rows = isset( $body['items'] ) && is_array( $body['items'] ) ? $body['items'] : array();
			if ( ! $rows ) {
				return new WP_Error( 'empty', 'Нет изменений для сохранения', array( 'status' => 400 ) );
			}
			$updated  = array();
			$products = array();
			$bookings = ivs_cat_booking_counts();
			$all      = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) );
			$kit_refs = ivs_cat_kit_refs( $all );
			foreach ( $rows as $row ) {
				$id = absint( $row['id'] ?? 0 );
				$p  = $id ? wc_get_product( $id ) : null;
				if ( ! $p || 'trash' === $p->get_status() ) {
					continue;
				}
				if ( isset( $row['price_first'] ) ) {
					$first = max( 0, round( (float) $row['price_first'], 2 ) );
					$p->set_regular_price( (string) $first );
					$p->set_price( (string) $first );
				}
				if ( isset( $row['status'] ) && in_array( $row['status'], array( 'publish', 'draft', 'private' ), true ) ) {
					$p->set_status( $row['status'] );
				}
				$p->save();
				if ( isset( $row['price_next'] ) ) {
					update_post_meta( $id, '_ivs_price_next', (string) max( 0, round( (float) $row['price_next'], 2 ) ) );
				}
				if ( isset( $row['price_week'] ) ) {
					update_post_meta( $id, '_ivs_price_week', (string) max( 0, round( (float) $row['price_week'], 2 ) ) );
				}
				if ( isset( $row['price_month'] ) ) {
					update_post_meta( $id, '_ivs_price_month', (string) max( 0, round( (float) $row['price_month'], 2 ) ) );
				}
				if ( isset( $row['deposit'] ) ) {
					update_post_meta( $id, '_ivs_deposit', (string) max( 0, round( (float) $row['deposit'], 2 ) ) );
				}
				if ( isset( $row['units'] ) ) {
					update_post_meta( $id, '_stock', max( 1, (int) $row['units'] ) );
				}
				if ( isset( $row['sort_order'] ) ) {
					wp_update_post( array( 'ID' => $id, 'menu_order' => max( 0, (int) $row['sort_order'] ) ) );
				}
				wc_delete_product_transients( $id );
				clean_post_cache( $id );
				$updated[]  = $id;
				$products[] = ivs_cat_serialize_product( get_post( $id ), $bookings, $kit_refs, false );
			}
			return new WP_REST_Response( array( 'updated' => $updated, 'products' => $products ), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/products/(?P<id>\d+)/duplicate', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$src = get_post( absint( $req['id'] ) );
			if ( ! $src || 'product' !== $src->post_type ) {
				return new WP_Error( 'not_found', 'Товар не найден', array( 'status' => 404 ) );
			}
			$is_kit  = '' !== trim( (string) get_post_meta( $src->ID, '_ivs_kit_items', true ) );
			$new_sku = ivs_cat_next_sku( $is_kit ? 'KIT-' : 'IVS-' );
			$new_id  = wp_insert_post( array(
				'post_type'    => 'product',
				'post_status'  => 'draft',
				'post_title'   => $src->post_title . ' (копия)',
				'post_excerpt' => $src->post_excerpt,
				'post_content' => $src->post_content,
			), true );
			if ( is_wp_error( $new_id ) ) {
				return $new_id;
			}
			wp_set_object_terms( $new_id, array( 'simple' ), 'product_type' );
			$cats = wp_get_post_terms( $src->ID, 'product_cat', array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $cats ) && $cats ) {
				wp_set_object_terms( $new_id, array_map( 'intval', $cats ), 'product_cat' );
			}
			$copy_keys = array(
				'_regular_price', '_price', '_ivs_price_next', '_ivs_price_week', '_ivs_price_month',
				'_ivs_deposit', '_ivs_kit_items', '_ivs_kit_discount', '_stock', '_thumbnail_id',
				'_product_image_gallery', '_ivs_short_ru', '_ivs_short_en', '_ivs_desc_ru', '_ivs_desc_en',
				'_ivs_rich_override',
			);
			foreach ( $copy_keys as $mk ) {
				$val = get_post_meta( $src->ID, $mk, true );
				if ( '' !== $val && null !== $val ) {
					update_post_meta( $new_id, $mk, $val );
				}
			}
			// Если у оригинала SEO-блоки лежали в product-seo-rich.json без переопределения, перенесём их в копию.
			if ( '' === (string) get_post_meta( $new_id, '_ivs_rich_override', true ) && function_exists( 'ivs_product_rich' ) ) {
				$seed = array();
				foreach ( array( 'lv', 'ru', 'en' ) as $lcode ) {
					$r = ivs_product_rich( $src->ID, $lcode );
					if ( $r ) {
						unset( $r['meta_desc'] );
						$seed[ $lcode ] = $r;
					}
				}
				if ( $seed ) {
					update_post_meta( $new_id, '_ivs_rich_override', wp_json_encode( $seed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				}
			}
			update_post_meta( $new_id, '_sku', $new_sku );
			update_post_meta( $new_id, '_manage_stock', 'no' );
			update_post_meta( $new_id, '_stock_status', 'instock' );
			wc_delete_product_transients( $new_id );
			$post = get_post( $new_id );
			return new WP_REST_Response( ivs_cat_serialize_product( $post, array(), array(), false ), 201 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/products/(?P<id>\d+)/trash', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$id   = absint( $req['id'] );
			$post = get_post( $id );
			if ( ! $post || 'product' !== $post->post_type ) {
				return new WP_Error( 'not_found', 'Товар не найден', array( 'status' => 404 ) );
			}
			$counts = ivs_cat_booking_counts();
			if ( ! empty( $counts[ $id ] ) ) {
				return new WP_Error(
					'has_bookings',
					'У товара есть активные или будущие брони (' . (int) $counts[ $id ] . ' шт.). Чтобы ничего не сломать, скройте его с сайта (статус «Скрыт»), а удалить можно после возврата.',
					array( 'status' => 409 )
				);
			}
			wp_trash_post( $id );
			wc_delete_product_transients( $id );
			return new WP_REST_Response( array( 'id' => $id, 'status' => 'trash' ), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/products/(?P<id>\d+)/restore', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$id   = absint( $req['id'] );
			$post = get_post( $id );
			if ( ! $post || 'product' !== $post->post_type ) {
				return new WP_Error( 'not_found', 'Товар не найден', array( 'status' => 404 ) );
			}
			wp_untrash_post( $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
			wc_delete_product_transients( $id );
			return new WP_REST_Response( array( 'id' => $id, 'status' => 'draft' ), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/products/(?P<id>\d+)/purge', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$id   = absint( $req['id'] );
			$post = get_post( $id );
			if ( ! $post || 'product' !== $post->post_type || 'trash' !== $post->post_status ) {
				return new WP_Error( 'not_in_trash', 'Окончательно удалять можно только товары из корзины', array( 'status' => 400 ) );
			}
			$counts = ivs_cat_booking_counts();
			if ( ! empty( $counts[ $id ] ) ) {
				return new WP_Error( 'has_bookings', 'Есть активные брони', array( 'status' => 409 ) );
			}
			wp_delete_post( $id, true );
			return new WP_REST_Response( array( 'deleted' => $id ), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/media', array(
		'methods'             => 'GET',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$s    = sanitize_text_field( (string) $req->get_param( 's' ) );
			$page = max( 1, absint( $req->get_param( 'page' ) ) );
			$q    = new WP_Query( array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => 36,
				'paged'          => $page,
				's'              => $s,
				'orderby'        => 'date',
				'order'          => 'DESC',
			) );
			$items = array();
			foreach ( $q->posts as $att ) {
				$thumb = (string) wp_get_attachment_image_url( $att->ID, 'medium' );
				$full  = (string) wp_get_attachment_image_url( $att->ID, 'large' );
				if ( $thumb ) {
					$items[] = array(
						'id'    => (int) $att->ID,
						'title' => (string) $att->post_title,
						'thumb' => $thumb,
						'url'   => $full ? $full : $thumb,
					);
				}
			}
			return new WP_REST_Response( array(
				'items' => $items,
				'pages' => (int) $q->max_num_pages,
				'page'  => $page,
			), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/upload', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function () {
			if ( empty( $_FILES['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				return new WP_Error( 'no_file', 'Файл не получен', array( 'status' => 400 ) );
			}
			$file = $_FILES['file']; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
			$ext  = strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true ) ) {
				return new WP_Error( 'bad_type', 'Поддерживаются только изображения: JPG, PNG, WebP, GIF', array( 'status' => 400 ) );
			}
			if ( (int) ( $file['size'] ?? 0 ) > 12 * 1024 * 1024 ) {
				return new WP_Error( 'too_large', 'Файл больше 12 МБ. Уменьшите изображение перед загрузкой.', array( 'status' => 400 ) );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att_id = media_handle_upload( 'file', 0 );
			if ( is_wp_error( $att_id ) ) {
				return $att_id;
			}
			return new WP_REST_Response( array(
				'id'    => (int) $att_id,
				'title' => get_the_title( $att_id ),
				'thumb' => (string) wp_get_attachment_image_url( $att_id, 'medium' ),
				'url'   => (string) wp_get_attachment_image_url( $att_id, 'large' ),
			), 201 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/bookings', array(
		'methods'             => 'GET',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$pid = absint( $req->get_param( 'product_id' ) );
			return new WP_REST_Response( ivs_cat_bookings_payload( $pid ), 200 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/blocks', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			if ( ! function_exists( 'ivs_book_table' ) ) {
				return new WP_Error( 'no_booking', 'Модуль бронирования не подключён', array( 'status' => 500 ) );
			}
			$body = (array) $req->get_json_params();
			$pid  = absint( $body['product_id'] ?? 0 );
			$post = $pid ? get_post( $pid ) : null;
			if ( ! $post || 'product' !== $post->post_type || 'trash' === $post->post_status ) {
				return new WP_Error( 'not_found', 'Прибор не найден', array( 'status' => 404 ) );
			}
			if ( function_exists( 'ivs_book_is_kit' ) && ivs_book_is_kit( $pid ) ) {
				return new WP_Error( 'is_kit', 'Снимать с сайта можно отдельные приборы — комплекты закроются автоматически.', array( 'status' => 400 ) );
			}
			$from = sanitize_text_field( (string) ( $body['date_from'] ?? '' ) );
			$to   = sanitize_text_field( (string) ( $body['date_to'] ?? '' ) );
			$tf   = sanitize_text_field( (string) ( $body['t_from'] ?? '09:00' ) );
			$tt   = sanitize_text_field( (string) ( $body['t_to'] ?? '18:00' ) );
			$today = function_exists( 'ivs_book_today' ) ? ivs_book_today() : wp_date( 'Y-m-d' );
			if ( ! function_exists( 'ivs_book_is_ymd' ) || ! ivs_book_is_ymd( $from ) || ! ivs_book_is_ymd( $to ) || $to < $from ) {
				return new WP_Error( 'bad_dates', 'Укажите корректные даты (возврат не раньше начала).', array( 'status' => 400 ) );
			}
			if ( $to < $today ) {
				return new WP_Error( 'past_date', 'Нельзя снять прибор на прошедшие даты.', array( 'status' => 400 ) );
			}
			if ( function_exists( 'ivs_book_valid_time' ) && ( ! ivs_book_valid_time( $tf ) || ! ivs_book_valid_time( $tt ) ) ) {
				return new WP_Error( 'bad_time', 'Время должно быть с 09:00 до 18:00 (шаг 30 мин).', array( 'status' => 400 ) );
			}
			if ( $from === $to && function_exists( 'ivs_book_mins' ) && ivs_book_mins( $tt ) <= ivs_book_mins( $tf ) ) {
				return new WP_Error( 'bad_time_order', 'При снятии на один день время возврата должно быть позже начала.', array( 'status' => 400 ) );
			}
			$units = function_exists( 'ivs_book_units' ) ? ivs_book_units( $pid ) : 1;
			$qty   = max( 1, min( absint( $body['qty'] ?? $units ), $units ) );
			$free  = function_exists( 'ivs_book_free_for_range' ) ? ivs_book_free_for_range( $pid, $from, $to, 0, null, true ) : $units;
			if ( $free < $qty ) {
				return new WP_Error( 'busy', 'На эти даты свободно только ' . max( 0, (int) $free ) . ' шт.', array( 'status' => 409 ) );
			}
			global $wpdb;
			$wpdb->insert( ivs_book_table(), array( // phpcs:ignore
				'order_id'     => 0,
				'item_id'      => 0,
				'product_id'   => $pid,
				'component_id' => $pid,
				'qty'          => $qty,
				'date_from'    => $from,
				'date_to'      => $to,
				't_from'       => preg_replace( '/\D/', '', $tf ),
				't_to'         => preg_replace( '/\D/', '', $tt ),
				'active'       => 1,
				'created'      => current_time( 'mysql', true ),
			) );
			$view_pid = absint( $body['view_product_id'] ?? $pid );
			$res      = ivs_cat_bookings_payload( $view_pid );
			$res['booking_counts'] = ivs_cat_booking_counts();
			return new WP_REST_Response( $res, 201 );
		},
	) );

	register_rest_route( 'ivs/v1/catalog', '/blocks/(?P<id>\d+)/delete', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			if ( ! function_exists( 'ivs_book_table' ) ) {
				return new WP_Error( 'no_booking', 'Модуль бронирования не подключён', array( 'status' => 500 ) );
			}
			global $wpdb;
			$bid  = absint( $req['id'] );
			$body = (array) $req->get_json_params();
			$pid  = absint( $body['product_id'] ?? $req->get_param( 'product_id' ) );
			$wpdb->delete( ivs_book_table(), array( 'id' => $bid, 'order_id' => 0 ) ); // phpcs:ignore
			$res                   = ivs_cat_bookings_payload( $pid );
			$res['booking_counts'] = ivs_cat_booking_counts();
			return new WP_REST_Response( $res, 200 );
		},
	) );
} );

/** Формирует календарь занятости и список активных броней (по прибору или по всему каталогу). */
function ivs_cat_bookings_payload( $product_id = 0 ) {
	global $wpdb;
	$today   = function_exists( 'ivs_book_today' ) ? ivs_book_today() : wp_date( 'Y-m-d' );
	$horizon = defined( 'IVS_BOOK_HORIZON' ) ? IVS_BOOK_HORIZON : 60;
	$to      = gmdate( 'Y-m-d', strtotime( $today . ' UTC' ) + $horizon * DAY_IN_SECONDS );
	$special = function_exists( 'ivs_book_special_days' ) ? ivs_book_special_days() : array( 'open' => array(), 'closed' => array() );
	$out     = array(
		'today'        => $today,
		'horizon'      => $horizon,
		'special_days' => $special,
		'bookings'     => array(),
		'calendar'     => null,
	);
	if ( ! function_exists( 'ivs_book_table' ) ) {
		return $out;
	}

	$t    = ivs_book_table();
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, order_id, item_id, product_id, component_id, qty, date_from, date_to, t_from, t_to FROM {$t} WHERE active = 1 AND date_to >= %s ORDER BY date_from ASC, id ASC", // phpcs:ignore
			$today
		)
	);

	$filter_cids = array();
	if ( $product_id > 0 ) {
		$comp        = function_exists( 'ivs_book_components' ) ? ivs_book_components( $product_id ) : array( $product_id => 1 );
		$filter_cids = array_map( 'intval', array_keys( $comp ) );
	}

	$fmt_hhmm = function ( $v ) {
		$d = preg_replace( '/\D/', '', (string) $v );
		return 4 === strlen( $d ) ? substr( $d, 0, 2 ) . ':' . substr( $d, 2, 2 ) : '';
	};
	$st_labels = array(
		'on-hold'    => 'Ждёт оплаты',
		'pending'    => 'Не оплачен',
		'processing' => 'Принят',
		'completed'  => 'Закрыт',
		'cancelled'  => 'Отменён',
	);

	$grouped      = array();
	$orders_cache = array();
	foreach ( (array) $rows as $r ) {
		$oid = (int) $r->order_id;
		$pid = (int) $r->product_id;
		$cid = (int) $r->component_id;
		if ( $product_id > 0 && $pid !== $product_id && ! in_array( $cid, $filter_cids, true ) ) {
			continue;
		}
		$key = $oid > 0
			? ( $oid . ':' . (int) $r->item_id . ':' . $pid . ':' . $r->date_from . ':' . $r->date_to )
			: ( 'blk:' . (int) $r->id );

		if ( isset( $grouped[ $key ] ) ) {
			if ( $cid && ! in_array( $cid, $grouped[ $key ]['_cids'], true ) ) {
				$grouped[ $key ]['_cids'][]       = $cid;
				$grouped[ $key ]['components'][] = html_entity_decode( get_the_title( $cid ), ENT_QUOTES, 'UTF-8' );
			}
			continue;
		}

		$entry = array(
			'id'            => (int) $r->id,
			'order_id'      => $oid,
			'is_block'      => 0 === $oid,
			'product_id'    => $pid,
			'product_title' => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
			'component_id'  => $cid,
			'via_component' => ( $product_id > 0 && $pid !== $product_id ),
			'components'    => $cid ? array( html_entity_decode( get_the_title( $cid ), ENT_QUOTES, 'UTF-8' ) ) : array(),
			'_cids'         => $cid ? array( $cid ) : array(),
			'qty'           => (int) $r->qty,
			'date_from'     => $r->date_from,
			'date_to'       => $r->date_to,
			't_from'        => $fmt_hhmm( $r->t_from ),
			't_to'          => $fmt_hhmm( $r->t_to ),
		);

		if ( $oid > 0 ) {
			if ( ! array_key_exists( $oid, $orders_cache ) ) {
				$orders_cache[ $oid ] = function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
			}
			$order = $orders_cache[ $oid ];
			if ( $order ) {
				$st = $order->get_status();
				if ( $order->get_meta( '_ivs_returned_at' ) ) {
					$st_lbl = 'Возвращён';
				} elseif ( $order->get_meta( '_ivs_issued_at' ) ) {
					$st_lbl = 'Выдан';
				} else {
					$st_lbl = $st_labels[ $st ] ?? $st;
				}
				$item = $order->get_item( (int) $r->item_id );
				if ( $item ) {
					$entry['qty']    = (int) $item->get_quantity();
					$entry['t_from'] = (string) $item->get_meta( '_ivs_t_from' ) ?: $entry['t_from'];
					$entry['t_to']   = (string) $item->get_meta( '_ivs_t_to' ) ?: $entry['t_to'];
				}
				$entry['order_status']       = $st;
				$entry['order_status_label'] = $st_lbl;
				$entry['order_url']          = $order->get_edit_order_url();
				$entry['invoice_url']        = function_exists( 'ivs_doc_url' ) ? ivs_doc_url( $order, 'invoice' ) : '';
				$entry['pickup_name']        = function_exists( 'ivs_book_pickup_name' ) ? ivs_book_pickup_name( $order ) : '';
				$entry['customer_name']      = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
				$entry['customer_phone']     = (string) $order->get_billing_phone();
				$entry['customer_email']     = (string) $order->get_billing_email();
				$entry['issued_at']          = (string) $order->get_meta( '_ivs_issued_at' );
				$entry['returned_at']        = (string) $order->get_meta( '_ivs_returned_at' );
				$entry['total']              = (float) $order->get_total();
			}
		}

		$grouped[ $key ] = $entry;
	}

	foreach ( $grouped as &$g ) {
		unset( $g['_cids'] );
	}
	unset( $g );
	$out['bookings'] = array_values( $grouped );

	if ( $product_id > 0 && 'product' === get_post_type( $product_id ) ) {
		$is_kit = function_exists( 'ivs_book_is_kit' ) && ivs_book_is_kit( $product_id );
		$comp   = function_exists( 'ivs_book_components' ) ? ivs_book_components( $product_id ) : array( $product_id => 1 );
		$comps  = array();
		if ( $is_kit && ! isset( $comp[ $product_id ] ) ) {
			foreach ( $comp as $cid => $need ) {
				$comps[] = array(
					'id'    => (int) $cid,
					'title' => html_entity_decode( get_the_title( $cid ), ENT_QUOTES, 'UTF-8' ),
					'need'  => (int) $need,
					'units' => function_exists( 'ivs_book_units' ) ? ivs_book_units( $cid ) : 1,
				);
			}
		}
		$out['calendar'] = array(
			'product_id' => $product_id,
			'title'      => html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' ),
			'is_kit'     => $is_kit,
			'max'        => function_exists( 'ivs_book_total_units' ) ? max( 1, ivs_book_total_units( $product_id ) ) : 1,
			'free'       => (object) ( function_exists( 'ivs_book_busy_days' ) ? ivs_book_busy_days( $product_id, $today, $to ) : array() ),
			'endfree'    => (object) ( function_exists( 'ivs_book_busy_days' ) ? ivs_book_busy_days( $product_id, $today, $to, 0, null, 'end' ) : array() ),
			'ret'        => function_exists( 'ivs_book_return_days' ) ? ivs_book_return_days( $product_id, $today, $to ) : array(),
			'components' => $comps,
		);
	}

	return $out;
}

/** Сохранение (создание или обновление) товара или комплекта. */
function ivs_cat_handle_save( $id, $data ) {
	$title = trim( sanitize_text_field( (string) ( $data['title'] ?? '' ) ) );
	if ( '' === $title ) {
		return new WP_Error( 'no_title', 'Укажите название прибора или комплекта', array( 'status' => 400 ) );
	}
	$sku = trim( sanitize_text_field( (string) ( $data['sku'] ?? '' ) ) );
	if ( '' !== $sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
		$existing_id = (int) wc_get_product_id_by_sku( $sku );
		if ( $existing_id && $existing_id !== $id ) {
			return new WP_Error( 'dup_sku', 'Артикул ' . $sku . ' уже используется у другого товара', array( 'status' => 400 ) );
		}
	}

	$status = isset( $data['status'] ) && in_array( $data['status'], array( 'publish', 'draft', 'private' ), true ) ? $data['status'] : 'draft';
	$is_kit = ! empty( $data['is_kit'] );
	$old_title = '';
	$old_kit_items = '';

	// Если передана частичная правка только статуса с переключателя в списке.
	if ( $id && ! empty( $data['quick_status_only'] ) ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => $status ) );
		wc_delete_product_transients( $id );
		clean_post_cache( $id );
		$post = get_post( $id );
		$all  = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) );
		return new WP_REST_Response( ivs_cat_serialize_product( $post, ivs_cat_booking_counts(), ivs_cat_kit_refs( $all ), false ), 200 );
	}

	if ( $id ) {
		$prev = get_post( $id );
		if ( ! $prev || 'product' !== $prev->post_type ) {
			return new WP_Error( 'not_found', 'Товар не найден', array( 'status' => 404 ) );
		}
		$old_title     = (string) $prev->post_title;
		$old_kit_items = (string) get_post_meta( $id, '_ivs_kit_items', true );
	}

	$i18n    = isset( $data['i18n'] ) && is_array( $data['i18n'] ) ? $data['i18n'] : array();
	$lv      = isset( $i18n['lv'] ) && is_array( $i18n['lv'] ) ? $i18n['lv'] : array();
	$ru      = isset( $i18n['ru'] ) && is_array( $i18n['ru'] ) ? $i18n['ru'] : array();
	$en      = isset( $i18n['en'] ) && is_array( $i18n['en'] ) ? $i18n['en'] : array();
	$lv_cont = isset( $data['lv_content'] ) && is_array( $data['lv_content'] ) ? $data['lv_content'] : array();

	$clean_line = function ( $v ) {
		$s = preg_replace( '/<(?=\s*\d)/', '&lt;', (string) $v );
		return html_entity_decode( sanitize_text_field( $s ), ENT_QUOTES, 'UTF-8' );
	};
	$clean_text = function ( $v ) {
		$s = preg_replace( '/<(?=\s*\d)/', '&lt;', (string) $v );
		return html_entity_decode( sanitize_textarea_field( $s ), ENT_QUOTES, 'UTF-8' );
	};

	$short_lv = trim( $clean_text( $lv['short'] ?? $lv['overview'] ?? '' ) );
	$mode     = ( isset( $lv_cont['mode'] ) && 'html' === $lv_cont['mode'] ) ? 'html' : 'lines';
	if ( 'html' === $mode ) {
		$post_content = wp_kses_post( (string) ( $lv_cont['html'] ?? '' ) );
	} else {
		$post_content = ivs_cat_build_lv_html( $lv_cont['specs'] ?? array(), $lv_cont['kit'] ?? '' );
	}

	$slug = sanitize_title( (string) ( $data['slug'] ?? '' ) );
	$post_args = array(
		'post_type'    => 'product',
		'post_title'   => $title,
		'post_status'  => $status,
		'post_excerpt' => $short_lv,
		'post_content' => $post_content,
	);
	if ( '' !== $slug ) {
		$post_args['post_name'] = $slug;
	}
	if ( $id ) {
		$post_args['ID'] = $id;
		$res             = wp_update_post( $post_args, true );
	} else {
		$res = wp_insert_post( $post_args, true );
	}
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$id = (int) $res;
	wp_set_object_terms( $id, array( 'simple' ), 'product_type' );

	// Категории.
	$cat_ids = array_values( array_filter( array_map( 'absint', (array) ( $data['cat_ids'] ?? array() ) ) ) );
	if ( $is_kit && function_exists( 'ivs_kits_term' ) && ivs_kits_term() ) {
		$kits_root = (int) ivs_kits_term()->term_id;
		if ( ! in_array( $kits_root, $cat_ids, true ) ) {
			// Если выбрана подкатегория комплектов, корневая уже не обязательна, но если не выбрана ни одна — добавим.
			if ( ! $cat_ids ) {
				$cat_ids[] = $kits_root;
			}
		}
	}
	wp_set_object_terms( $id, $cat_ids, 'product_cat' );

	// Цены, склад (для параллельных броней), залог.
	$first = max( 0, round( (float) ( $data['price_first'] ?? 0 ), 2 ) );
	$next  = max( 0, round( (float) ( $data['price_next'] ?? $first ), 2 ) );
	$week  = max( 0, round( (float) ( $data['price_week'] ?? 0 ), 2 ) );
	$month = max( 0, round( (float) ( $data['price_month'] ?? 0 ), 2 ) );
	$dep   = max( 0, round( (float) ( $data['deposit'] ?? 0 ), 2 ) );
	$disc  = max( 0, round( (float) ( $data['kit_discount'] ?? 0 ), 2 ) );
	$units = max( 1, (int) ( $data['units'] ?? 1 ) );
	if ( isset( $data['sort_order'] ) ) {
		wp_update_post( array( 'ID' => $id, 'menu_order' => max( 0, (int) $data['sort_order'] ) ) );
	}

	if ( '' === $sku ) {
		$sku = ivs_cat_next_sku( $is_kit ? 'KIT-' : 'IVS-' );
	}
	update_post_meta( $id, '_sku', $sku );
	update_post_meta( $id, '_regular_price', (string) $first );
	update_post_meta( $id, '_price', (string) $first );
	update_post_meta( $id, '_ivs_price_next', (string) $next );
	update_post_meta( $id, '_ivs_price_week', (string) $week );
	update_post_meta( $id, '_ivs_price_month', (string) $month );
	update_post_meta( $id, '_ivs_deposit', (string) $dep );
	update_post_meta( $id, '_stock', $units );
	update_post_meta( $id, '_manage_stock', 'no' );
	update_post_meta( $id, '_stock_status', 'instock' );
	update_post_meta( $id, '_virtual', 'no' );
	update_post_meta( $id, '_sold_individually', 'no' );

	// Состав комплекта.
	if ( $is_kit ) {
		$kit_items = trim( sanitize_text_field( (string) ( $data['kit_items'] ?? '' ) ) );
		update_post_meta( $id, '_ivs_kit_items', $kit_items );
		update_post_meta( $id, '_ivs_kit_discount', (string) $disc );
		if ( ! $old_title || $kit_items !== $old_kit_items ) {
			update_post_meta( $id, '_ivs_kit_items_edited', '1' );
		}
		update_post_meta( $id, '_ivs_short_edited', '1' );
	} else {
		delete_post_meta( $id, '_ivs_kit_items' );
		delete_post_meta( $id, '_ivs_kit_discount' );
		delete_post_meta( $id, '_ivs_kit_items_edited' );
	}

	// Если прибор переименовали — синхронизируем имя в комплектах, чтобы не сломать календарь.
	if ( $old_title && ! $is_kit && $old_title !== $title ) {
		ivs_cat_sync_renamed_instrument( $old_title, $title );
	}

	// Фотографии.
	$thumb_id = absint( $data['thumb_id'] ?? 0 );
	if ( $thumb_id ) {
		set_post_thumbnail( $id, $thumb_id );
	} else {
		delete_post_thumbnail( $id );
	}
	$gal_ids = array_values( array_filter( array_map( 'absint', (array) ( $data['gallery_ids'] ?? array() ) ) ) );
	$gal_ids = array_values( array_diff( $gal_ids, array( $thumb_id ) ) );
	if ( $gal_ids ) {
		update_post_meta( $id, '_product_image_gallery', implode( ',', $gal_ids ) );
	} else {
		delete_post_meta( $id, '_product_image_gallery' );
	}

	// Переводы RU/EN в пост-мете.
	$short_ru = trim( $clean_text( $ru['short'] ?? $ru['overview'] ?? '' ) );
	$short_en = trim( $clean_text( $en['short'] ?? $en['overview'] ?? '' ) );
	update_post_meta( $id, '_ivs_short_ru', $short_ru );
	update_post_meta( $id, '_ivs_short_en', $short_en );

	$ru_specs = array_values( array_filter( array_map( $clean_line, (array) ( $ru['specs'] ?? array() ) ) ) );
	$ru_kit   = trim( $clean_line( $ru['kit'] ?? '' ) );
	$en_specs = array_values( array_filter( array_map( $clean_line, (array) ( $en['specs'] ?? array() ) ) ) );
	$en_kit   = trim( $clean_line( $en['kit'] ?? '' ) );

	$build_loc_html = function ( $specs, $kit, $lbl ) {
		$h = '';
		if ( $specs ) {
			$h .= '<ul>';
			foreach ( $specs as $s ) {
				$h .= '<li>' . esc_html( $s ) . '</li>';
			}
			$h .= '</ul>';
		}
		if ( '' !== $kit ) {
			$h .= '<p><strong>' . esc_html( $lbl ) . '</strong> ' . esc_html( $kit ) . '</p>';
		}
		return $h;
	};
	update_post_meta( $id, '_ivs_desc_ru', $ru_specs || $ru_kit ? $build_loc_html( $ru_specs, $ru_kit, 'Комплектация:' ) : wp_kses_post( (string) ( $ru['raw_desc'] ?? '' ) ) );
	update_post_meta( $id, '_ivs_desc_en', $en_specs || $en_kit ? $build_loc_html( $en_specs, $en_kit, 'Included:' ) : wp_kses_post( (string) ( $en['raw_desc'] ?? '' ) ) );

	// Сохраняем расширенные SEO-блоки (_ivs_rich_override) только для полей, отличающихся от product-seo-rich.json.
	$clean_faqs = function ( $arr ) use ( $clean_line, $clean_text ) {
		$out = array();
		foreach ( (array) $arr as $pair ) {
			if ( is_array( $pair ) && count( $pair ) >= 2 ) {
				$q = trim( $clean_line( $pair[0] ) );
				$a = trim( $clean_text( $pair[1] ) );
				if ( '' !== $q && '' !== $a ) {
					$out[] = array( $q, $a );
				}
			}
		}
		return $out;
	};
	$clean_pts = function ( $arr ) use ( $clean_line ) {
		return array_values( array_filter( array_map( $clean_line, (array) $arr ), function ( $x ) {
			return '' !== trim( $x );
		} ) );
	};

	$rich_candidate = array(
		'lv' => array(
			'label'        => trim( $clean_line( $lv['label'] ?? '' ) ),
			'overview'     => trim( $clean_text( $lv['overview'] ?? $short_lv ) ),
			'usage_intro'  => trim( $clean_text( $lv['usage_intro'] ?? '' ) ),
			'usage_points' => $clean_pts( $lv['usage_points'] ?? array() ),
			'field_notes'  => trim( $clean_text( $lv['field_notes'] ?? '' ) ),
			'faqs'         => $clean_faqs( $lv['faqs'] ?? array() ),
		),
		'ru' => array(
			'label'        => trim( $clean_line( $ru['label'] ?? '' ) ),
			'overview'     => trim( $clean_text( $ru['overview'] ?? $short_ru ) ),
			'specs'        => $ru_specs,
			'kit'          => $ru_kit,
			'usage_intro'  => trim( $clean_text( $ru['usage_intro'] ?? '' ) ),
			'usage_points' => $clean_pts( $ru['usage_points'] ?? array() ),
			'field_notes'  => trim( $clean_text( $ru['field_notes'] ?? '' ) ),
			'faqs'         => $clean_faqs( $ru['faqs'] ?? array() ),
		),
		'en' => array(
			'label'        => trim( $clean_line( $en['label'] ?? '' ) ),
			'overview'     => trim( $clean_text( $en['overview'] ?? $short_en ) ),
			'specs'        => $en_specs,
			'kit'          => $en_kit,
			'usage_intro'  => trim( $clean_text( $en['usage_intro'] ?? '' ) ),
			'usage_points' => $clean_pts( $en['usage_points'] ?? array() ),
			'field_notes'  => trim( $clean_text( $en['field_notes'] ?? '' ) ),
			'faqs'         => $clean_faqs( $en['faqs'] ?? array() ),
		),
	);
	$json_all      = function_exists( 'ivs_product_rich_all' ) ? ivs_product_rich_all() : array();
	$post_slug     = (string) get_post_field( 'post_name', $id );
	$json_base     = ( '' !== $post_slug && isset( $json_all[ $post_slug ] ) && is_array( $json_all[ $post_slug ] ) ) ? $json_all[ $post_slug ] : array();
	$rich_override = array();
	foreach ( $rich_candidate as $lcode => $fields ) {
		$base_lang = isset( $json_base[ $lcode ] ) && is_array( $json_base[ $lcode ] ) ? $json_base[ $lcode ] : array();
		foreach ( $fields as $fk => $fv ) {
			$has_base = array_key_exists( $fk, $base_lang );
			$is_empty = is_array( $fv ) ? empty( $fv ) : ( '' === $fv );
			if ( $has_base ) {
				if ( $fv !== $base_lang[ $fk ] ) {
					$rich_override[ $lcode ][ $fk ] = $fv;
				}
			} elseif ( ! $is_empty ) {
				$rich_override[ $lcode ][ $fk ] = $fv;
			}
		}
	}
	if ( $rich_override ) {
		update_post_meta( $id, '_ivs_rich_override', wp_json_encode( $rich_override, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	} else {
		delete_post_meta( $id, '_ivs_rich_override' );
	}

	wc_delete_product_transients( $id );
	clean_post_cache( $id );

	$post = get_post( $id );
	$all  = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1 ) );
	return new WP_REST_Response(
		ivs_cat_serialize_product( $post, ivs_cat_booking_counts(), ivs_cat_kit_refs( $all ), true ),
		200
	);
}
