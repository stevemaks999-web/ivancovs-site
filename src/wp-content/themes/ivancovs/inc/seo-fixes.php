<?php
/**
 * SEO: правки по аудиту 25.11.2026.
 * Файл подключается из seo.php, поэтому работает и на страницах старой темы (главная, блог, обучение),
 * и на страницах аренды (новая тема).
 *
 * 1. Тестовый сайт закрыт от индексации.
 * 2. Страница бренда (давала 500) ведёт редиректом в каталог.
 * 3. Демо-записи темы, теги, автор и служебные записи брони: вне карты сайта и с noindex.
 * 4. Две русские страницы получают язык RU (адрес /ru/...).
 * 5. Главная: один H1; 7. alt у картинок; 9. og:image там, где Yoast его не вывел.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- 1. Тестовый сайт не для Google ---------- */
if ( function_exists( 'ivs_is_dev_install' ) && ivs_is_dev_install() ) {
	// Заголовок работает и для файлов, и для страниц. robots.txt не закрываем целиком: иначе Google не увидит noindex.
	add_action( 'send_headers', function () {
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}, 1 );
	add_filter( 'wpseo_robots', function () {
		return 'noindex, nofollow';
	}, 999 );
	add_filter( 'wp_robots', function ( $r ) {
		unset( $r['index'], $r['follow'], $r['max-image-preview'] );
		$r['noindex']  = true;
		$r['nofollow'] = true;
		return $r;
	}, 999 );
	add_filter( 'robots_txt', function ( $out ) {
		return trim( preg_replace( '/^Sitemap:.*$/mi', '', (string) $out ) ) . "\n";
	}, 999 );
}

/* ---------- 2. Страница бренда: редирект в каталог ---------- */
add_action( 'parse_request', function ( $wp ) {
	if ( is_admin() || empty( $wp->query_vars['product_brand'] ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/noma/' ), 301 );
	exit;
}, 1 );
add_action( 'template_redirect', function () {
	if ( taxonomy_exists( 'product_brand' ) && is_tax( 'product_brand' ) ) {
		wp_safe_redirect( home_url( '/noma/' ), 301 );
		exit;
	}
}, 2 );

/* ---------- 3. Лишнее вне карты сайта и вне поиска ---------- */
function ivs_seo_junk_post_types() {
	return array( 'portfolio', 'testimonials' );
}
function ivs_seo_junk_taxonomies() {
	return array( 'post_tag', 'product_tag', 'product_brand', 'portfolio_category', 'portfolio_type', 'testimonials_category', 'mwb_booking_cost', 'mwb_booking_service' );
}
add_filter( 'wpseo_sitemap_exclude_post_type', function ( $excluded, $type ) {
	return $excluded || in_array( $type, ivs_seo_junk_post_types(), true );
}, 20, 2 );
add_filter( 'wpseo_sitemap_exclude_taxonomy', function ( $excluded, $tax ) {
	return $excluded || in_array( $tax, ivs_seo_junk_taxonomies(), true );
}, 20, 2 );
add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', function ( $ids ) {
	$ids  = is_array( $ids ) ? $ids : array();
	$term = get_term_by( 'slug', 'uncategorized', 'category' );
	if ( $term && ! is_wp_error( $term ) ) {
		$ids[] = (int) $term->term_id;
	}
	return array_values( array_unique( $ids ) );
}, 20 );
add_filter( 'wpseo_sitemap_exclude_author', '__return_empty_array', 20 );

// noindex для этих страниц (ссылки на них оставляем, вес по ним ходит).
add_filter( 'wpseo_robots', function ( $robots ) {
	if ( is_admin() ) {
		return $robots;
	}
	$junk = ( is_singular( ivs_seo_junk_post_types() ) || is_post_type_archive( ivs_seo_junk_post_types() )
		|| is_tax( ivs_seo_junk_taxonomies() ) || is_tag() || is_author() || is_category( 'uncategorized' ) );
	return $junk ? 'noindex, follow' : $robots;
}, 40 );

/* ---------- 4. Русские страницы на латышском корне получают язык RU ---------- */
function ivs_seo_ru_post( $slug ) {
	$q = get_posts( array( 'name' => $slug, 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'numberposts' => 1, 'suppress_filters' => true ) );
	return $q ? $q[0] : null;
}

function ivs_seo_ru_slugs() {
	return array( 'izmereniya-po-iso-7730', 'izmerenie-metodom-k-faktor', 'aeracija', 'nosuce-dzivokli' );
}

// После загрузки Polylang: язык ставим, флаг пишем только когда язык действительно стал RU.
add_action( 'wp_loaded', function () {
	if ( get_option( 'ivs_ru_pages_lang_v4' ) || ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_get_post_language' ) ) {
		return;
	}
	$ok = true;
	foreach ( ivs_seo_ru_slugs() as $slug ) {
		$page = ivs_seo_ru_post( $slug );
		if ( ! $page ) {
			continue;
		}
		if ( 'ru' !== pll_get_post_language( $page->ID ) ) {
			pll_set_post_language( $page->ID, 'ru' );
		}
		if ( 'ru' !== pll_get_post_language( $page->ID ) ) {
			$ok = false;
		}
	}
	if ( $ok ) {
		update_option( 'ivs_ru_pages_lang_v4', 1, false );
		flush_rewrite_rules( false );
	}
} );

// Старый адрес без /ru/ ведёт на новый, но только если страница уже на RU (иначе получится петля).
add_action( 'template_redirect', function () {
	$path = strtolower( trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ) ); // phpcs:ignore
	if ( ! in_array( $path, ivs_seo_ru_slugs(), true ) || ! function_exists( 'pll_get_post_language' ) ) {
		return;
	}
	$page = ivs_seo_ru_post( $path );
	if ( $page && 'ru' === pll_get_post_language( $page->ID ) ) {
		wp_safe_redirect( home_url( '/ru/' . $path . '/' ), 301 );
		exit;
	}
}, 1 );

/* ---------- 5, 7, 9. Правка готового HTML: H1 главной, alt у картинок, og:image ---------- */
function ivs_seo_default_og() {
	$f = get_template_directory() . '/assets/og-default.jpg';
	return file_exists( $f ) ? array( content_url( '/themes/ivancovs/assets/og-default.jpg' ), 1200, 630 ) : array( content_url( '/themes/ivancovs/assets/dmitrijs.jpg' ), 600, 600 );
}

/** Картинка для соцсетей у страницы без своей: фото категории, первый прибор или общая. */
function ivs_seo_og_for_request() {
	$img = '';
	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		$term = get_queried_object();
		$tid  = $term ? (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) : 0;
		if ( $tid ) {
			$img = wp_get_attachment_image_url( $tid, 'large' );
		}
		if ( ! $img && $term ) {
			$q = get_posts( array(
				'post_type'      => 'product',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_thumbnail_id', // phpcs:ignore
				'tax_query'      => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => $term->term_id ) ), // phpcs:ignore
				'no_found_rows'  => true,
			) );
			if ( $q ) {
				$img = get_the_post_thumbnail_url( $q[0], 'large' );
			}
		}
	}
	if ( $img ) {
		return array( $img, 0, 0 );
	}
	return ivs_seo_default_og();
}

/** Читаемое имя из названия файла: "hermetic-test-2.jpg" => "hermetic test". */
function ivs_seo_alt_from_file( $src ) {
	$name = pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_FILENAME );
	$name = preg_replace( '/-(\d+x\d+|scaled|e\d{6,})$/i', '', $name );
	$name = trim( preg_replace( '/[\s_\-]+\d*$/', '', preg_replace( '/[_\-\s]+/', ' ', $name ) ) );
	if ( mb_strlen( $name ) < 8 || ! preg_match( '/\p{L}{3,}/u', $name ) || preg_match( '/^(img|dsc|screenshot|image|photo|pxl|mvimg|whatsapp)\b/i', $name ) ) {
		return '';
	}
	return $name;
}

function ivs_seo_alt_for_src( $src, $fallback ) {
	static $n = 0;
	if ( false !== strpos( $src, '/uploads/' ) && $n < 60 ) {
		++$n;
		$clean = preg_replace( '/-(\d+x\d+|scaled)(\.[a-z0-9]+)$/i', '$2', strtok( $src, '?' ) );
		$id    = attachment_url_to_postid( $clean );
		if ( $id ) {
			$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			if ( $alt ) {
				return $alt;
			}
			$title = trim( wp_strip_all_tags( get_the_title( $id ) ) );
			if ( $title && ivs_seo_alt_from_file( $title . '.jpg' ) ) {
				return $title;
			}
		}
	}
	$alt = ivs_seo_alt_from_file( $src );
	return $alt ? $alt : $fallback;
}

function ivs_seo_home_h1() {
	return ivs_t( 'Ventilācijas regulēšana un mērinstrumentu noma Rīgā', 'Регулировка вентиляции и аренда приборов в Риге', 'Ventilation balancing and instrument rental in Riga' );
}

function ivs_seo_filter_html( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '</head>' ) ) {
		return $html;
	}
	if ( function_exists( 'ivs_hub_filter_html' ) ) {
		$html = ivs_hub_filter_html( $html );
	}
	// Одна главная H1: заголовок баннера заменяем на запрос, остальные H1 понижаем до H2; делаем телефон кликабельным и чиним битую ссылку-превью.
	if ( function_exists( 'ivs_is_any_home' ) && ivs_is_any_home() ) {
		$first = true;
		$html  = preg_replace_callback( '#<h1\b([^>]*)>(.*?)</h1>#is', function ( $m ) use ( &$first ) {
			if ( $first ) {
				$first = false;
				return '<h1' . $m[1] . '>' . esc_html( ivs_seo_home_h1() ) . '</h1>';
			}
			return '<h2' . $m[1] . '>' . $m[2] . '</h2>';
		}, $html );
		$html = preg_replace( '#(<p[^>]*>\s*(?:Tel\.nr\.|Тел\.|Tel\.)\s*:\s*)(\+371\s*25553244)(\s*</p>)#iu', '$1<a href="tel:+37125553244">$2</a>$3', $html );
		$html = preg_replace( '#https?://ivancovs\.com/\?page_id=2869(?:&amp;|&\#038;|&)preview=true#i', 'https://ivancovs.com/eksperta-tehniskais-atbalsts-hvac-sistemu-ekspluatacijai/', $html );
	}
	// Рубрики блога в теме Hazel: заменяем английский «Archive for the<br/>‘…’ Category» на чистый латышский H1.
	if ( is_category() ) {
		$cat_name = trim( wp_strip_all_tags( single_cat_title( '', false ) ) );
		if ( '' !== $cat_name ) {
			$clean_h1 = $cat_name . ' — raksti par ventilāciju';
			$html     = preg_replace( '#<h1\b([^>]*)>\s*Archive for the.*?Category\s*</h1>#isu', '<h1$1>' . esc_html( $clean_h1 ) . '</h1>', $html, 1 );
		}
	}
	// Подвал старой темы Hazel: локализуем ссылку на политику конфиденциальности и добавляем «Настройки cookie» (GDPR).
	if ( false !== strpos( $html, 'footer_custom_text' ) && ! preg_match( '#<a\b[^>]+ivc-cookie-settings#i', $html ) ) {
		$l     = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
		$pp    = array(
			'lv' => array( '/privatuma-politika/', 'Privātuma politika', 'Sīkdatņu iestatījumi' ),
			'ru' => array( '/ru/politika-konfidencialnosti/', 'Политика конфиденциальности', 'Настройки cookie' ),
			'en' => array( '/en/privacy-policy/', 'Privacy policy', 'Cookie settings' ),
		);
		$t     = $pp[ $l ] ?? $pp['lv'];
		$p_url = ivs_seo_fix_host( home_url( $t[0] ) );
		$repl  = '<div class="footer_custom_text center"><p><a href="' . esc_url( $p_url ) . '">' . esc_html( $t[1] ) . '</a> · <a href="#" class="ivc-cookie-settings">' . esc_html( $t[2] ) . '</a></p></div>';
		$html  = preg_replace( '#<div class="footer_custom_text center">.*?</div>#is', $repl, $html, 1 );
	}
	// og:image: если Yoast вывел og:title, но не картинку.
	if ( false !== strpos( $html, 'property="og:title"' ) && false === strpos( $html, 'property="og:image"' ) ) {
		list( $u, $w, $h ) = ivs_seo_og_for_request();
		$meta = '<meta property="og:image" content="' . esc_url( ivs_seo_fix_host( $u ) ) . '" />' . "\n";
		if ( $w && $h ) {
			$meta .= '<meta property="og:image:width" content="' . (int) $w . '" />' . "\n" . '<meta property="og:image:height" content="' . (int) $h . '" />' . "\n";
		}
		$html = preg_replace( '#</head>#i', $meta . '</head>', $html, 1 );
	}
	// hreflang + x-default для одноязычных индексируемых страниц, записей и рубрик (если Polylang не вывел пары).
	$head_end = stripos( $html, '</head>' );
	if ( false !== $head_end ) {
		$head = substr( $html, 0, $head_end );
		$skip = is_admin() || is_404() || is_search() || is_paged() || is_tag() || is_author()
			|| is_category( 'uncategorized' )
			|| is_singular( ivs_seo_junk_post_types() ) || is_tax( ivs_seo_junk_taxonomies() )
			|| ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) );
		if ( ! $skip && ( is_singular() || is_category() || is_tax() ) && ! preg_match( '#<link\b[^>]+hreflang=#i', $head ) ) {
			$canon = '';
			if ( preg_match( '#<link\b[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']#i', $head, $cm )
				|| preg_match( '#<link\b[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']#i', $head, $cm ) ) {
				$canon = html_entity_decode( $cm[1], ENT_QUOTES, 'UTF-8' );
			}
			if ( ! $canon ) {
				if ( is_singular() ) {
					$canon = (string) get_permalink( get_queried_object_id() );
				} elseif ( is_category() || is_tax() ) {
					$tl    = get_term_link( get_queried_object() );
					$canon = is_wp_error( $tl ) ? '' : (string) $tl;
				}
			}
			if ( $canon ) {
				$hl_lang = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
				if ( preg_match( '#<html\b[^>]+lang=["\']([a-z]{2})#i', $head, $lm ) ) {
					$hl_lang = strtolower( $lm[1] );
				}
				if ( ! in_array( $hl_lang, array( 'lv', 'ru', 'en' ), true ) ) {
					$hl_lang = 'lv';
				}
				$canon = function_exists( 'ivs_seo_fix_host' ) ? ivs_seo_fix_host( $canon ) : $canon;
				$hl    = '<link rel="alternate" hreflang="' . esc_attr( $hl_lang ) . '" href="' . esc_url( $canon ) . '" />' . "\n";
				$hl   .= '<link rel="alternate" hreflang="x-default" href="' . esc_url( $canon ) . '" />' . "\n";
				$html  = substr( $html, 0, $head_end ) . $hl . substr( $html, $head_end );
			}
		}
	}
	// alt у картинок без описания.
	if ( false !== stripos( $html, '<img' ) ) {
		$fallback = ivs_seo_name( wp_strip_all_tags( is_singular() ? get_the_title( get_queried_object_id() ) : wp_get_document_title() ) );
		$fallback = trim( preg_replace( '/\s*[|–-]\s*IVANCOVS\s*$/u', '', $fallback ) );
		if ( function_exists( 'ivs_is_any_home' ) && ivs_is_any_home() ) {
			$fallback = ivs_seo_home_h1();
		}
		$html     = preg_replace_callback( '#<img\b[^>]*>#i', function ( $m ) use ( $fallback ) {
			$tag = $m[0];
			if ( ! preg_match( '#\s(?:data-src|src)=(["\'])(.*?)\1#is', $tag, $s ) ) {
				return $tag;
			}
			$has = preg_match( '#\salt=(["\'])(.*?)\1#is', $tag, $a );
			if ( $has && '' !== trim( $a[2] ) ) {
				return $tag;
			}
			if ( preg_match( '#\swidth=(["\']?)1\1[\s>/]#i', $tag ) || false !== stripos( $tag, 'role="presentation"' ) || false !== stripos( $tag, 'aria-hidden' ) ) {
				return $tag;
			}
			$ttl = preg_match( '#\stitle=(["\'])(.*?)\1#is', $tag, $t ) ? trim( html_entity_decode( $t[2] ) ) : '';
			$alt = $ttl ? esc_attr( $ttl ) : esc_attr( ivs_seo_alt_for_src( html_entity_decode( $s[2] ), $fallback ) );
			if ( '' === $alt ) {
				return $tag;
			}
			if ( $has ) {
				return str_replace( $a[0], ' alt="' . $alt . '"', $tag );
			}
			return preg_replace( '#<img\b#i', '<img alt="' . $alt . '"', $tag, 1 );
		}, $html );
	}
	return $html;
}

add_action( 'template_redirect', function () {
	if ( is_admin() || is_feed() || is_robots() || is_embed() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	ob_start( 'ivs_seo_filter_html' );
}, 0 );

/* ---------- 10. robots.txt: один блок User-agent, карта Prihoda и файл llms.txt для ИИ-поиска ---------- */
add_filter( 'robots_txt', function ( $out ) {
	// Yoast добавляет второй блок «User-agent: * / Disallow:» (пустой): убираем, правила WooCommerce остаются.
	$out = preg_replace( '/(# START YOAST BLOCK\R# -+\R)User-agent:\s*\*\R+Disallow:\s*\R+/i', '$1', (string) $out );
	if ( function_exists( 'prihoda_is_enabled' ) && prihoda_is_enabled() && ( ! function_exists( 'ivs_is_dev_install' ) || ! ivs_is_dev_install() ) ) {
		$sm = 'Sitemap: ' . prihoda_origin() . '/auduma-gaisa-vadi/sitemap.xml';
		if ( false === stripos( $out, $sm ) ) {
			$out = rtrim( $out ) . "\n" . $sm . "\n";
		}
	}
	return $out;
}, 100000 ); // Yoast дописывает свой блок на приоритете 99999, поэтому чистим после него

add_action( 'parse_request', function () {
	$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
	$map  = array(
		'/llms.txt'      => '/assets/llms.txt',
		'/llms-full.txt' => '/assets/llms-full.txt',
		'/llms-lv.txt'   => '/assets/llms-lv.txt',
		'/llms-ru.txt'   => '/assets/llms-ru.txt',
	);
	if ( ! isset( $map[ $path ] ) ) {
		return;
	}
	$file = get_template_directory() . $map[ $path ];
	if ( ! file_exists( $file ) ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Cache-Control: public, max-age=3600' );
	if ( function_exists( 'ivs_is_dev_install' ) && ivs_is_dev_install() ) {
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
	readfile( $file ); // собирается scripts/build_llms.py
	if ( function_exists( 'prihoda_is_enabled' ) && prihoda_is_enabled() ) {
		// Витрина Prihoda: отдельное направление и отдельная компания, здесь только указатель на её файл.
		if ( '/llms-lv.txt' === $path ) {
			echo "\n## Atsevišķs darbības virziens\n\n- [Prihoda auduma gaisa vadi Latvijā (SIA Prihoda.lv)](" . esc_url_raw( prihoda_origin() . '/auduma-gaisa-vadi/llms.txt' ) . "): Tekstila gaisa vadu aprēķins un piegāde. Atsevišķs uzņēmums un piedāvājums, nav daļa no instrumentu nomas.\n";
		} elseif ( '/llms-ru.txt' === $path ) {
			echo "\n## Отдельное направление\n\n- [Тканевые воздуховоды Prihoda в Латвии (SIA Prihoda.lv)](" . esc_url_raw( prihoda_origin() . '/auduma-gaisa-vadi/llms.txt' ) . "): Расчёт и поставка текстильных воздуховодов. Отдельная компания и услуга, не входит в аренду приборов.\n";
		} else {
			echo "\n## Separate business direction\n\n- [Prihoda fabric air ducts, Latvia (SIA Prihoda.lv)](" . esc_url_raw( prihoda_origin() . '/auduma-gaisa-vadi/llms.txt' ) . "): Calculation and supply of textile air ducts. Separate company and offer, not part of the instrument rental above.\n";
		}
	}
	exit;
}, 0 );

/* ---------- 11. Контекстная перелинковка из статей блога в каталог аренды и Prihoda ---------- */
add_filter( 'the_content', function ( $content ) {
	if ( is_admin() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$post = get_post();
	if ( ! $post ) {
		return $content;
	}
	$orig = rtrim( function_exists( 'ivs_seo_fix_host' ) ? ivs_seo_fix_host( home_url( '/' ) ) : home_url( '/' ), '/' );
	$map  = array(
		'ieregulesanas-programma'      => array(
			'title' => 'Noderīgie mērinstrumenti ieregulēšanai (noma Rīgā)',
			'links' => array(
				array( 'Balometrs Testo 420 (65 € / 40 € bez PVN)', '/product/testo-420/' ),
				array( 'Spārnu anemometrs Testo 417 (25 € / 20 €)', '/product/testo-417/' ),
				array( 'Mikromanometrs Fluke 922 (32 € / 20 €)', '/product/fluke922/' ),
				array( 'Komplekts «Ventilācijas nodošana PRO»', '/product/ventilacijas-nodosana-ekspluatacija-pro/' ),
			),
		),
		'hermetiskuma-parbaude'        => array(
			'title' => 'Instrumenti gaisa vadu hermētiskuma testam',
			'links' => array(
				array( 'Komplekts «Gaisa vadu noplūžu un spiediena tests»', '/product/gaisa-vadu-nopluzu-un-spiediena-tests/' ),
				array( 'Dūmu ģenerators TELESIN C40 (12 € / 6 €)', '/product/telesin/' ),
				array( 'Difspiediena mērītājs testo 510i (12 € / 7 €)', '/product/testo-510i/' ),
			),
		),
		'kanalu-tirisana'              => array(
			'title' => 'Pārbaude pēc kanālu tīrīšanas un alternatīva',
			'links' => array(
				array( 'Grozāmais endoskops Anesok (10 € / 5 € bez PVN)', '/product/endoskops/' ),
				array( 'Mazgājami auduma gaisa vadi Prihoda', '/auduma-gaisa-vadi/' ),
			),
		),
		'ieregulesanas-metodes-izvele' => array(
			'title' => 'Anemometri un spiediena mērītāji nomā',
			'links' => array(
				array( 'Visi anemometri un gaisa plūsmas mērītāji', '/product-category/gaisa-plusma-un-ventilacija/' ),
				array( 'Testo 440 dP daudzfunkciju mērītājs', '/product/testo-440-dp/' ),
			),
		),
		'logu-insolacijas-piemers'     => array(
			'title' => 'Pārbaudiet siltuma zudumus ar termokameru',
			'links' => array(
				array( 'Termokamera TOOLTOP (15 € / 9 € bez PVN, bez depozīta)', '/product/tooltop/' ),
				array( 'Termohigrometrs testo 605i (12 € / 7 €)', '/product/testo-605i/' ),
			),
		),
		'izmereniya-po-iso-7730'       => array(
			'title' => 'Приборы для замеров микроклимата по ISO 7730 (аренда в Риге)',
			'links' => array(
				array( 'Зонд сквозняков Swema 03+ (50 € / 30 € без PVN)', '/ru/pribor/swema-03/' ),
				array( 'Комплект «Комфортный микроклимат и сквозняки»', '/ru/pribor/komforta-mikroklimats-un-caurvejs/' ),
				array( 'Измеритель CO₂ Testo 535 (22 € / 14 €)', '/ru/pribor/testo-535/' ),
			),
		),
		'izmerenie-metodom-k-faktor'   => array(
			'title' => 'Приборы для замеров расхода методом K-фактора',
			'links' => array(
				array( 'Микроманометр Fluke 922 с трубкой Пито (32 € / 20 €)', '/ru/pribor/fluke922/' ),
				array( 'Дифманометр testo 510i (12 € / 7 €)', '/ru/pribor/testo-510i/' ),
				array( 'Анемометры и балометры в Риге', '/ru/kategoriya/gaisa-plusma-un-ventilacija/' ),
			),
		),
		'nosuce-dzivokli'              => array(
			'title' => 'Приборы для проверки вытяжки и тяги в квартире',
			'links' => array(
				array( 'Термоанемометр testo 405i (14 € / 8 € без PVN)', '/ru/pribor/testo-405i/' ),
				array( 'Генератор дыма TELESIN C40 (12 € / 6 €)', '/ru/pribor/telesin/' ),
			),
		),
		'aeracija'                     => array(
			'title' => 'Приборы для замера перепада давления в зданиях',
			'links' => array(
				array( 'Все манометры и дифманометры в аренду', '/ru/kategoriya/spiediens/' ),
				array( 'Тканевые воздуховоды Prihoda для складов и цехов', '/ru/tkanevye-vozduhovody/' ),
			),
		),
	);
	if ( ! isset( $map[ $post->post_name ] ) ) {
		return $content;
	}
	$cfg = $map[ $post->post_name ];
	$box = '<aside class="ivs-post-cta" style="margin:28px 0;padding:18px 20px;border:1px solid #d7e2ee;border-left:4px solid #0b6bcb;border-radius:8px;background:#f5f9fd">';
	$box .= '<p style="margin:0 0 10px;font-weight:700;color:#0f1b2d">' . esc_html( $cfg['title'] ) . '</p><ul style="margin:0;padding-left:18px">';
	foreach ( $cfg['links'] as $lk ) {
		$box .= '<li style="margin:4px 0"><a href="' . esc_url( $orig . $lk[1] ) . '">' . esc_html( $lk[0] ) . '</a></li>';
	}
	$box .= '</ul></aside>';
	return $content . $box;
}, 20 );
