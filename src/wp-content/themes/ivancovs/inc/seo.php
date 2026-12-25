<?php
/**
 * SEO: адреса, hreflang, заголовки, описания, разметка (по аудиту 17.11.2026).
 * Метатеги формирует Yoast, здесь только правки через его фильтры, без ручных дублей в <head>.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Тестовая установка (папка dev.ivancovs.com) или боевая. */
function ivs_is_dev_install() {
	return false !== strpos( wp_normalize_path( ABSPATH ), '/dev.ivancovs.com/' );
}

/** На боевом сайте адреса из общей базы иногда приходят с dev.ivancovs.com: заменяем на основной. */
function ivs_seo_fix_host( $v ) {
	if ( ivs_is_dev_install() ) {
		return $v;
	}
	if ( is_string( $v ) ) {
		return str_replace( array( 'https://dev.ivancovs.com', '//dev.ivancovs.com', 'https%3A%2F%2Fdev.ivancovs.com' ), array( 'https://ivancovs.com', '//ivancovs.com', 'https%3A%2F%2Fivancovs.com' ), $v );
	}
	if ( is_array( $v ) ) {
		foreach ( $v as $k => $item ) {
			$v[ $k ] = ivs_seo_fix_host( $item );
		}
	}
	return $v;
}
foreach ( array( 'home_url', 'site_url', 'wpseo_canonical', 'wpseo_opengraph_url', 'wpseo_schema_graph', 'pll_rel_hreflang_attributes', 'redirect_canonical', 'wp_redirect', 'wpseo_sitemap_url', 'oembed_discovery_links' ) as $ivs_hook ) {
	add_filter( $ivs_hook, 'ivs_seo_fix_host', 99 );
}

/** Главная страница на RU или EN (/ru/ и /en/): это языковая главная Polylang, а не обычная страница. */
function ivs_is_lang_home() {
	if ( is_admin() || is_404() ) {
		return false;
	}
	$q = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY ); // phpcs:ignore
	$p = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore
	return in_array( $p, array( 'ru', 'en' ), true ) && ( '' === $q || 0 === strpos( $q, 'ivl=' ) || 0 === strpos( $q, 'lang=' ) );
}

function ivs_is_any_home() {
	return is_front_page() || ivs_is_lang_home();
}

function ivs_home_title() {
	return ivs_t( 'Ventilācijas regulēšana, mērinstrumentu noma Rīgā', 'Регулировка вентиляции и аренда приборов в Риге', 'Ventilation balancing & instrument rental in Riga' ) . ' | IVANCOVS';
}

function ivs_home_desc() {
	return ivs_t(
		'Ventilācijas sistēmu regulēšana, auditi un ekspertīzes Rīgā. Profesionālu mērinstrumentu noma: anemometri, termokameras, CO₂ mērītāji. Dmitrijs Ivancovs.',
		'Регулировка, аудит и экспертиза вентиляции в Риге. Аренда профессиональных приборов: анемометры, тепловизоры, CO₂-измерители. Дмитрий Иванцов.',
		'Ventilation balancing, audits and expert assessments in Riga. Rental of professional instruments: anemometers, thermal cameras and CO₂ meters.'
	);
}

/** Страница каталога, товара или категории приборов. */
function ivs_is_catalog_page() {
	return function_exists( 'is_woocommerce' ) && is_woocommerce() && ! is_cart() && ! is_checkout() && ! is_account_page();
}

/** Адрес каталога: если WooCommerce отдаёт ?page_id=, берём красивый /noma/. */
function ivs_shop_url() {
	$u = wc_get_page_permalink( 'shop' );
	return ( ! $u || false !== strpos( $u, '?' ) ) ? home_url( '/noma/' ) : $u;
}

/** Язык версии страницы: на товарах RU/EN лежат на адресах с /ru/ и /en/. */
function ivs_catalog_lang_url( $lang ) {
	$base = ( is_singular( 'product' ) ) ? get_permalink() : ( ( is_tax() || is_post_type_archive( 'product' ) ) ? ( is_tax() ? get_term_link( get_queried_object() ) : ivs_shop_url() ) : '' );
	if ( ! $base || is_wp_error( $base ) ) {
		return '';
	}
	return ivs_lang_url( remove_query_arg( 'paged', $base ), $lang );
}

/** Canonical: сам на себя. Страница каталога на RU/EN канонична со своим адресом /ru/ или /en/. */
add_filter( 'wpseo_canonical', function ( $canonical ) {
	if ( is_string( $canonical ) && false !== strpos( $canonical, '?page_id=' ) && is_page() ) {
		return get_permalink( get_queried_object_id() );
	}
	if ( is_post_type_archive( 'product' ) && ( false !== strpos( (string) $canonical, '?' ) || ! $canonical ) ) {
		$canonical = ivs_shop_url();
	}
	if ( ivs_is_catalog_page() && 'lv' !== ivs_lang() ) {
		$u = ivs_catalog_lang_url( ivs_lang() );
		if ( $u ) {
			return $u;
		}
	}
	return $canonical;
}, 98 );

/** hreflang: добавляем x-default (латышский) и правим ссылки языковых главных (/ru/, /en/ вместо /ru/glavnaya/, /en/home-en/). */
add_filter( 'pll_rel_hreflang_attributes', function ( $urls ) {
	if ( ! is_array( $urls ) ) {
		return $urls;
	}
	$fix = array(
		'ru' => '/ru/glavnaya/',
		'en' => '/en/home-en/',
	);
	foreach ( $fix as $code => $suffix ) {
		if ( ! empty( $urls[ $code ] ) && substr( rtrim( $urls[ $code ], '/' ) . '/', -strlen( $suffix ) ) === $suffix ) {
			$urls[ $code ] = home_url( '/' . $code . '/' );
		}
	}
	if ( is_front_page() ) {
		$urls['lv'] = home_url( '/' );
		$urls['ru'] = home_url( '/ru/' );
		$urls['en'] = home_url( '/en/' );
	}
	if ( ! isset( $urls['x-default'] ) && isset( $urls['lv'] ) ) {
		$urls['x-default'] = $urls['lv'];
	}
	return $urls;
}, 98 );

/** Ссылка на машиночитаемый контекст /llms.txt для ИИ-поисковиков (llmstxt.org). */
add_action( 'wp_head', function () {
	echo '<link rel="alternate" type="text/markdown" href="' . esc_url( ivs_seo_fix_host( home_url( '/llms.txt' ) ) ) . '" title="LLM Context" />' . "\n";
}, 4 );

/** hreflang для каталога: Polylang его не знает, версии лежат на адресах /ru/... и /en/.... */
add_action( 'wp_head', function () {
	if ( ! ivs_is_catalog_page() || ( ! is_singular( 'product' ) && ! is_tax() && ! is_post_type_archive( 'product' ) ) || is_paged() ) {
		return;
	}
	$out = array();
	foreach ( array( 'lv', 'ru', 'en' ) as $l ) {
		$u = ivs_catalog_lang_url( $l );
		if ( ! $u ) {
			return;
		}
		$out[ $l ] = $u;
	}
	$out['x-default'] = $out['lv'];
	foreach ( $out as $l => $u ) {
		printf( "<link rel=\"alternate\" hreflang=\"%s\" href=\"%s\" />\n", esc_attr( $l ), esc_url( ivs_seo_fix_host( $u ) ) );
	}
}, 3 );

/** Обрезка по слову (числовые сравнения вроде «<50» не удаляются как HTML-теги). */
function ivs_seo_cut( $s, $max ) {
	$s = preg_replace( '/<(?=\s*\d)/', '&lt;', (string) $s );
	$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES, 'UTF-8' );
	$s = trim( preg_replace( '/\s+/u', ' ', $s ) );
	if ( mb_strlen( $s ) <= $max ) {
		return $s;
	}
	$s = mb_substr( $s, 0, $max + 1 );
	$s = preg_replace( '/\s+\S*$/u', '', $s );
	return rtrim( $s, " ,;:-–—" );
}

function ivs_seo_name( $name ) {
	return trim( str_replace( array( '«', '»', '"', '“', '”' ), '', html_entity_decode( (string) $name ) ) );
}

/** Цена «от» для заголовков и описаний: стоимость каждого следующего дня (целая, если без копеек), без PVN. */
function ivs_seo_price( $product ) {
	if ( ! $product ) {
		return '';
	}
	$p = function_exists( 'ivs_price_next' ) ? ivs_price_next( $product->get_id() ) : $product->get_price();
	return ( '' === $p || (float) $p <= 0 ) ? '' : rtrim( rtrim( number_format( (float) $p, 2, '.', '' ), '0' ), '.' );
}

/** Для моделей без родового слова в названии добавляем тип прибора в <title>, <h1> и JSON-LD Product. */
function ivs_seo_product_label( $slug, $name ) {
	if ( function_exists( 'ivs_product_rich' ) ) {
		$rich = ivs_product_rich( $slug );
		if ( ! empty( $rich['label'] ) ) {
			return $rich['label'];
		}
	}
	$map = array(
		'tooltop'            => array( 'Termokamera TOOLTOP', 'Тепловизор TOOLTOP', 'Thermal camera TOOLTOP' ),
		'holdpeak'           => array( 'Tahometrs HoldPeak', 'Тахометр HoldPeak', 'Strobe tachometer HoldPeak' ),
		'holdpeak-hp-5000t'  => array( 'Mitruma mērītājs HP-5000T', 'Влагомер HP-5000T', 'Moisture meter HP-5000T' ),
		'nk-200'             => array( 'Krāsas biezuma mērītājs NK-200', 'Толщиномер краски NK-200', 'Paint thickness gauge NK-200' ),
		'al-nk-200'          => array( 'Spēka mērītājs AL-NK-200', 'Динамометр AL-NK-200', 'Force gauge AL-NK-200' ),
		'cgp22c'             => array( 'CO₂ monitors CGP22C', 'Монитор CO₂ CGP22C', 'CO₂ monitor CGP22C' ),
		'dm502'              => array( 'Gaisa monitors DM502', 'Монитор воздуха DM502', 'Air quality monitor DM502' ),
		'sk8202'             => array( 'Luksmērs SK8202', 'Люксметр SK8202', 'Lux meter SK8202' ),
		'pce-318'            => array( 'Trokšņu mērītājs PCE 318', 'Шумомер PCE 318', 'Sound level meter PCE 318' ),
		'telesin'            => array( 'Dūmu ģenerators TELESIN', 'Дым-генератор TELESIN', 'Smoke machine TELESIN' ),
		'freshliance'        => array( 'Temperatūras reģistrators Freshliance', 'Логгер Freshliance', 'Temp logger Freshliance' ),
	);
	if ( isset( $map[ $slug ] ) ) {
		$idx = array( 'lv' => 0, 'ru' => 1, 'en' => 2 );
		return $map[ $slug ][ $idx[ ivs_lang() ] ?? 0 ];
	}
	return $name;
}

/**
 * Title до 60 знаков: название + хвост + цена + бренд. Если у комплекта перечень приборов длинный,
 * берём переведённое название комплекта по задаче (без многоточия и дублей), иначе режем по слову.
 */
function ivs_seo_fit_title( $name, $tail, $price, $brand, $alt_name = '' ) {
	foreach ( array( $name . $tail . $price . $brand, $name . $tail . $brand, $name . $tail ) as $t ) {
		if ( mb_strlen( $t ) <= 60 ) {
			return $t;
		}
	}
	if ( '' !== $alt_name && $alt_name !== $name ) {
		foreach ( array( $alt_name . $tail . $price . $brand, $alt_name . $tail . $brand, $alt_name . $tail ) as $t ) {
			if ( mb_strlen( $t ) <= 60 ) {
				return $t;
			}
		}
		return ivs_seo_cut( $alt_name, 60 - mb_strlen( $tail ) ) . $tail;
	}
	$parts = explode( ' + ', $name );
	for ( $n = count( $parts ) - 1; $n >= 1; $n-- ) {
		$nm = implode( ' + ', array_slice( $parts, 0, $n ) ) . ' + …';
		foreach ( array( $nm . $tail . $brand, $nm . $tail ) as $t ) {
			if ( mb_strlen( $t ) <= 60 ) {
				return $t;
			}
		}
	}
	return ivs_seo_cut( $name, 60 - mb_strlen( $tail ) ) . $tail;
}

/** Title: приборы, категории, каталог, главная, 404. Лимит 60 знаков. */
add_filter( 'wpseo_title', function ( $title ) {
	$brand = ' | IVANCOVS';
	$l     = ivs_lang();
	if ( is_404() ) {
		return ivs_t( 'Lapa nav atrasta', 'Страница не найдена', 'Page not found' ) . $brand;
	}
	if ( ivs_is_any_home() ) {
		return ivs_home_title();
	}
	if ( is_singular( 'product' ) ) {
		$post  = get_post( get_the_ID() );
		$slug  = $post ? $post->post_name : '';
		$name  = ivs_seo_product_label( $slug, ivs_seo_name( get_the_title() ) );
		$alt   = '';
		if ( $post && function_exists( 'ivs_kit_titles' ) && function_exists( 'ivs_kit_key' ) ) {
			$kmap = ivs_kit_titles();
			$kkey = ivs_kit_key( $post->post_title );
			if ( isset( $kmap[ $kkey ] ) ) {
				$alt = ( 'lv' === $l ) ? $kkey : $kmap[ $kkey ][ 'en' === $l ? 1 : 0 ];
			}
		}
		$p     = ivs_seo_price( wc_get_product( get_the_ID() ) );
		$tail  = ivs_t( ' noma Rīgā', ' аренда в Риге', ' rental in Riga' );
		$price = $p ? ivs_t( ' no ' . $p . ' €/dienā', ' от ' . $p . ' €/сутки', ' from €' . $p . '/day' ) : '';
		return ivs_seo_fit_title( $name, $tail, $price, $brand, $alt );
	}
	if ( is_post_type_archive( 'product' ) && ! is_tax() ) {
		return ivs_t( 'Mērinstrumentu noma Rīgā: 42 instrumenti', 'Аренда измерительных приборов в Риге: 42 прибора', 'Measuring instrument rental in Riga: 42 tools' ) . $brand;
	}
	if ( is_tax( 'product_cat' ) ) {
		$cat = ivs_seo_name( single_term_title( '', false ) );
		return ivs_seo_fit_title( $cat, ivs_t( ' noma Rīgā', ': аренда в Риге', ' rental in Riga' ), '', $brand );
	}
	// Страницы, записи и рубрики: короткие названия дополняем, длинные сокращаем (30–60 знаков), убираем ALL CAPS.
	if ( is_singular() || is_category() || ( is_home() && ! ivs_is_lang_home() ) ) {
		$base = is_singular() ? get_the_title( get_queried_object_id() ) : single_cat_title( '', false );
		$base = ivs_seo_name( $base );
		if ( mb_strlen( $base ) > 12 && mb_strtoupper( $base, 'UTF-8' ) === $base ) {
			$base = mb_strtoupper( mb_substr( $base, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_strtolower( mb_substr( $base, 1, null, 'UTF-8' ), 'UTF-8' );
			$base = preg_replace( '/\bhvac\b/iu', 'HVAC', $base );
		}
		if ( is_category() ) {
			$base .= ivs_t( ' – raksti par ventilāciju', ' – статьи о вентиляции', ' – ventilation articles' );
		}
		if ( $base && ! is_category() && mb_strlen( $base . $brand ) < 30 ) {
			$base .= ivs_t( ' – ventilācija un mērījumi', ' – вентиляция и измерения', ' – ventilation and measurements' );
		}
		if ( $base ) {
			if ( mb_strlen( $base . $brand ) > 60 ) {
				$base = ivs_seo_cut( $base, 60 - mb_strlen( $brand ) );
			}
			return $base . $brand;
		}
	}
	return $title;
}, 98 );

/** Description: приборы, категории, каталог, главная; запасной вариант из текста страницы. Цель 140–160 знаков. */
add_filter( 'wpseo_metadesc', function ( $desc ) {
	if ( ivs_is_any_home() ) {
		return ivs_home_desc();
	}
	if ( is_singular( 'product' ) ) {
		$post = get_post( get_the_ID() );
		$slug = $post ? $post->post_name : '';
		$name = ivs_seo_name( get_the_title() );
		$p    = ivs_seo_price( wc_get_product( get_the_ID() ) );
		$rich = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $slug ) : array();
		if ( ! empty( $rich['meta_desc'] ) ) {
			$d = str_replace( '{price}', $p ? $p : '—', $rich['meta_desc'] );
			$d = str_replace( array( '€/dienā', '€/сутки', '/day.' ), array( '€ bez PVN dienā', '€ без PVN в сутки', '/day excl. VAT.' ), $d );
			return ivs_seo_cut( $d, 158 );
		}
		if ( 'ru' === ivs_lang() ) {
			$d = $name . ' — аренда в Риге' . ( $p ? ' от ' . $p . ' € без PVN в сутки' : '' ) . '. Выберите даты на сайте и забронируйте онлайн, прибор выдаём в Риге. Залог и условия указаны на странице.';
		} elseif ( 'en' === ivs_lang() ) {
			$d = $name . ' rental in Riga' . ( $p ? ' from €' . $p . ' per day excl. VAT' : '' ) . '. Pick your dates and book online, pick up the instrument in Riga. Deposit and terms are shown on the page.';
		} else {
			$d = $name . ' noma Rīgā' . ( $p ? ' no ' . $p . ' € bez PVN dienā' : '' ) . '. Izvēlieties datumus un rezervējiet tiešsaistē, instrumentu saņemsiet Rīgā. Depozīts un nosacījumi norādīti lapā.';
		}
		return ivs_seo_cut( $d, 158 );
	}
	if ( is_post_type_archive( 'product' ) && ! is_tax() ) {
		return ivs_t(
			'Mērinstrumentu noma Rīgā: termokameras, anemometri, manometri, CO₂ un gāzes detektori. Cena par dienu, rezervācija tiešsaistē.',
			'Аренда измерительных приборов в Риге: тепловизоры, анемометры, манометры, CO₂ и газоанализаторы. Цена за сутки, бронь онлайн.',
			'Measuring instrument rental in Riga: thermal cameras, anemometers, manometers, CO₂ and gas detectors. Daily prices, online booking.'
		);
	}
	if ( is_tax( 'product_cat' ) ) {
		$cat = ivs_seo_name( single_term_title( '', false ) );
		return ivs_seo_cut( ivs_t(
			$cat . ': mērinstrumentu noma Rīgā. Cena par dienu, depozīts, rezervācija tiešsaistē. Izvēlieties atsevišķu instrumentu vai gatavu komplektu uzdevumam.',
			$cat . ': аренда приборов в Риге. Цена за сутки, залог, бронь онлайн. Выберите отдельный прибор или готовый комплект под задачу.',
			$cat . ': instrument rental in Riga. Daily price, deposit, online booking. Choose a single instrument or a ready kit for your task.'
		), 158 );
	}
	if ( ! $desc && ( is_singular() || is_category() || ( is_home() && ! ivs_is_lang_home() ) ) ) {
		$post = is_singular() ? get_queried_object() : null;
		$txt  = $post ? ( $post->post_excerpt ? $post->post_excerpt : strip_shortcodes( $post->post_content ) ) : '';
		$txt  = ivs_seo_cut( $txt, 158 );
		if ( mb_strlen( $txt ) >= 60 ) {
			return $txt;
		}
		// Текста мало (страница собирается шаблоном): описание по названию страницы.
		$t = ivs_seo_name( is_singular() ? get_the_title( get_queried_object_id() ) : wp_strip_all_tags( get_the_archive_title() ) );
		if ( $t ) {
			return ivs_seo_cut( ivs_t(
				$t . ': ventilācijas regulēšana, auditi, ekspertīzes un apmācības Rīgā. Dmitrijs Ivancovs, praktiska pieredze un mērinstrumenti.',
				$t . ': регулировка вентиляции, аудиты, экспертизы и обучение в Риге. Дмитрий Иванцов, практический опыт и измерительные приборы.',
				$t . ': ventilation balancing, audits, expert assessments and training in Riga. Dmitrijs Ivancovs, hands-on experience and instruments.'
			), 158 );
		}
	}
	return $desc;
}, 98 );

/** og:image: общая картинка по умолчанию, если у страницы своей нет. */
add_action( 'wpseo_add_opengraph_images', function ( $images ) {
	if ( is_object( $images ) && method_exists( $images, 'add_image' ) && ! is_singular( 'product' ) && ! has_post_thumbnail() ) {
		$images->add_image( array( 'url' => content_url( '/themes/ivancovs/assets/dmitrijs.jpg' ) ) );
	}
} );

/** Пустой alt у картинок: берём название прибора или файла. */
add_filter( 'wp_get_attachment_image_attributes', function ( $attr, $attachment ) {
	if ( empty( $attr['alt'] ) && ! is_admin() ) {
		$parent = $attachment && $attachment->post_parent ? get_the_title( $attachment->post_parent ) : '';
		$alt    = $parent ? $parent : ( $attachment ? $attachment->post_title : '' );
		if ( $alt ) {
			$attr['alt'] = ivs_seo_name( $alt );
		}
	}
	return $attr;
}, 20, 2 );

/** Корзина, оформление, кабинет, условия покупки и редиректные языковые главные (/ru/glavnaya/, /en/home-en/) не нужны в карте сайта. */
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$ids  = is_array( $ids ) ? $ids : array();
	$base = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
			$base[] = (int) wc_get_page_id( $p );
		}
	}
	$pv = get_page_by_path( 'pirkuma-veiksana' );
	if ( $pv ) {
		$base[] = (int) $pv->ID;
	}
	foreach ( array_filter( $base ) as $id ) {
		$ids[] = $id;
		if ( function_exists( 'pll_get_post_translations' ) ) {
			foreach ( (array) pll_get_post_translations( $id ) as $tid ) {
				$ids[] = (int) $tid;
			}
		}
	}
	$fid = (int) get_option( 'page_on_front' );
	if ( $fid && function_exists( 'pll_get_post_translations' ) ) {
		foreach ( (array) pll_get_post_translations( $fid ) as $lang => $tid ) {
			if ( 'lv' !== $lang ) {
				$ids[] = (int) $tid;
			}
		}
	}
	return array_values( array_unique( $ids ) );
} );

/** Убираем русское «Архивы …» из JSON-LD Yoast на категориях и ставим нормальное фото главной в графе. */
add_filter( 'wpseo_schema_graph', function ( $graph ) {
	if ( ! is_array( $graph ) ) {
		return $graph;
	}
	$home_img = content_url( '/themes/ivancovs/assets/dmitrijs.jpg' );
	foreach ( $graph as &$piece ) {
		if ( ! is_array( $piece ) ) {
			continue;
		}
		if ( isset( $piece['name'] ) && is_string( $piece['name'] ) ) {
			$piece['name'] = preg_replace( '/^(Архивы|Archives)\s+/iu', '', $piece['name'] );
		}
		if ( is_front_page() ) {
			if ( isset( $piece['thumbnailUrl'] ) && false !== strpos( (string) $piece['thumbnailUrl'], 'CT-300x131' ) ) {
				$piece['thumbnailUrl'] = $home_img;
			}
			if ( isset( $piece['@type'] ) && 'ImageObject' === $piece['@type'] && isset( $piece['url'] ) && false !== strpos( (string) $piece['url'], 'CT-300x131' ) ) {
				$piece['url']        = $home_img;
				$piece['contentUrl'] = $home_img;
			}
		}
	}
	unset( $piece );
	return $graph;
}, 99 );

/** Реальный бренд производителя прибора для Schema.org Product (для комплектов — IVANCOVS). */
function ivs_seo_product_brand( $slug, $name ) {
	$hay = strtolower( $slug . ' ' . $name );
	$map = array(
		'testo'       => 'Testo',
		'fluke'       => 'Fluke',
		'swema'       => 'Swema',
		'tooltop'     => 'Tooltop',
		'pce'         => 'PCE Instruments',
		'holdpeak'    => 'HoldPeak',
		'hp-5000t'    => 'HoldPeak',
		'hanmatek'    => 'Hanmatek',
		'fnirsi'      => 'FNIRSI',
		'nohawk'      => 'Nohawk',
		'nk-200'      => 'Nohawk',
		'al-nk-200'   => 'Handpi',
		'anesok'      => 'Anesok',
		'peakmeter'   => 'Peakmeter',
		'pm2019'      => 'Peakmeter',
		'eurolite'    => 'Eurolite',
		'nsf-150'     => 'Eurolite',
		'telesin'     => 'Telesin',
		'bosean'      => 'Bosean',
		'benetech'    => 'Benetech',
		'gt5101'      => 'Benetech',
		'gm100'       => 'Benetech',
		'btmeter'     => 'BTMETER',
		'bt-8806'     => 'BTMETER',
		'meokon'      => 'Meokon',
		'dr-s220'     => 'Meokon',
		'hantek'      => 'Hantek',
		'htm208'      => 'Hantek',
		'tasi'        => 'TASI',
		'ta612'       => 'TASI',
		'freshliance' => 'Freshliance',
		'landtek'     => 'Landtek',
		'vm6370'      => 'Landtek',
		'sisco'       => 'SISCO',
		'hz-011'      => 'SISCO',
		'snakol'      => 'Snakol',
		'sk8202'      => 'Snakol',
	);
	foreach ( $map as $needle => $brand ) {
		if ( false !== strpos( $hay, $needle ) ) {
			return $brand;
		}
	}
	return 'IVANCOVS';
}

/** Разметка Product + Offer (цена за сутки) на странице прибора и LocalBusiness на главной. */
add_action( 'wp_head', function () {
	$data = null;
	if ( is_singular( 'product' ) ) {
		$product = wc_get_product( get_the_ID() );
		if ( ! $product || '' === $product->get_price() ) {
			return;
		}
		$post  = get_post( get_the_ID() );
		$slug  = $post ? $post->post_name : '';
		$url   = ivs_seo_fix_host( ivs_catalog_lang_url( ivs_lang() ) ? ivs_catalog_lang_url( ivs_lang() ) : get_permalink() );
		$img   = get_the_post_thumbnail_url( get_the_ID(), 'large' );
		$name  = ivs_seo_product_label( $slug, ivs_seo_name( get_the_title() ) );
		$rich  = function_exists( 'ivs_product_rich' ) ? ivs_product_rich( $slug ) : array();
		$pdesc = ! empty( $rich['overview'] ) ? $rich['overview'] : ( get_the_excerpt() ? get_the_excerpt() : $name );
		$is_kit = has_term( 'komplekti', 'product_cat', get_the_ID() ) || ( function_exists( 'ivs_kits_term' ) && ivs_kits_term() && has_term( get_term_children( ivs_kits_term()->term_id, 'product_cat' ), 'product_cat', get_the_ID() ) );
		$brand  = $is_kit ? 'IVANCOVS' : ivs_seo_product_brand( $slug, $name );
		$data  = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => $name,
			'description' => ivs_seo_cut( $pdesc, 300 ),
			'url'         => $url,
			'inLanguage'  => ivs_lang(),
			'brand'       => array( '@type' => 'Brand', 'name' => $brand ),
			'offers'      => array(
				'@type'              => 'Offer',
				'url'                => $url,
				'priceCurrency'      => 'EUR',
				'price'              => (string) $product->get_price(),
				'valueAddedTaxIncluded' => false,
				'priceValidUntil'    => ( (int) gmdate( 'Y' ) + 1 ) . '-12-31',
				'availability'       => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
				'seller'             => array( '@type' => 'Organization', 'name' => 'SIA "Delumix" (IVANCOVS)', 'url' => 'https://ivancovs.com/' ),
				'priceSpecification' => array(
					'@type'         => 'UnitPriceSpecification',
					'price'         => (string) $product->get_price(),
					'priceCurrency' => 'EUR',
					'unitCode'      => 'DAY',
					'valueAddedTaxIncluded' => false,
					'description'   => 'First day; each next day from EUR ' . ( function_exists( 'ivs_price_next' ) ? ivs_price_next( $product->get_id() ) : $product->get_price() ) . '. Prices exclude VAT (21% VAT added on invoice).',
				),
			),
		);
		if ( $product->get_sku() ) {
			$data['sku'] = $product->get_sku();
		}
		if ( $img ) {
			$data['image'] = ivs_seo_fix_host( $img );
		}
	} elseif ( ivs_is_any_home() ) {
		$data = array(
			'@context'                  => 'https://schema.org',
			'@type'                     => 'LocalBusiness',
			'@id'                       => 'https://ivancovs.com/#business',
			'name'                      => 'IVANCOVS',
			'legalName'                 => 'SIA Delumix',
			'url'                       => 'https://ivancovs.com/',
			'telephone'                 => '+37125553244',
			'email'                     => 'dmitrijs@ivancovs.com',
			'priceRange'                => '€€',
			'image'                     => content_url( '/themes/ivancovs/assets/dmitrijs.jpg' ),
			'address'                   => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => 'Lastādijas iela 32',
				'addressLocality' => 'Rīga',
				'postalCode'      => 'LV-1050',
				'addressCountry'  => 'LV',
			),
			'openingHoursSpecification' => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ),
				'opens'     => '09:00',
				'closes'    => '18:00',
			),
			'sameAs'                    => array(
				'https://www.facebook.com/d.ivancovs/',
				'https://www.instagram.com/d.ivancovs/',
				'https://www.linkedin.com/in/dmitrijs-ivancovs-099863181/',
				'https://www.youtube.com/@dmitrijsivancovs7397',
			),
			'areaServed'                => 'Rīga',
		);
	}
	if ( $data ) {
		echo '<script type="application/ld+json">' . wp_json_encode( ivs_seo_fix_host( $data ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}, 20 );

/** Постоянные редиректы (301) со старых адресов, снятых приборов и пагинации на актуальные URL. */
add_action( 'template_redirect', function () {
	$map  = array(
		'en/blog-3'                                       => '/en/the-blog/',
		'en/blog'                                         => '/en/the-blog/',
		'apmacibas/gaisa_attirisana'                      => '/apmacibas/gaisa-attirisana/',
		'apmacibas/gaisa_kondicionesana'                  => '/apmacibas/gaisa-kondicionesana/',
		'apmacibas/ventilacijas_parbaude'                 => '/apmacibas/ventilacijas-parbaude/',
		'%d0%b8%d0%b7%d0%bc%d0%b5%d1%80%d0%b5%d0%bd%d0%b8%d1%8f-%d0%bf%d0%be-iso-7730' => '/ru/izmereniya-po-iso-7730/',
		'%d0%b8%d0%b7%d0%bc%d0%b5%d1%80%d0%b5%d0%bd%d0%b8%d0%b5-%d0%bc%d0%b5%d1%82%d0%be%d0%b4%d0%be%d0%bc-%d0%ba-%d1%84%d0%b0%d0%ba%d1%82%d0%be%d1%80' => '/ru/izmerenie-metodom-k-faktor/',
		'product-category/co%e2%82%82-un-gaisa-kvalitate' => '/product-category/co2-un-gaisa-kvalitate/',
	);
	$path = strtolower( trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ) ); // phpcs:ignore
	if ( isset( $map[ $path ] ) ) {
		wp_safe_redirect( home_url( $map[ $path ] ), 301 );
		exit;
	}
	// Снятые 04.12 приборы и комплекты: 301 на релевантную категорию на том же языке (ivs_router_pretty_langs уже привёл путь к product/... и выставил ivs_lang()).
	$retired = array(
		'product/cgp22c'                           => '/product-category/co2-un-gaisa-kvalitate/',
		'product/dm502'                            => '/product-category/co2-un-gaisa-kvalitate/',
		'product/st-b168dl'                        => '/product-category/spiediens/',
		'product/f-gazu-nopluzu-spiediena-tests'   => '/product-category/spiediens/',
		'product/xiaomi'                           => '/product-category/temperatura-un-mitrums/',
		'product/noliktavu-temperaturas-kartesana' => '/product-category/temperatura-un-mitrums/',
	);
	if ( isset( $retired[ $path ] ) ) {
		$dst = home_url( $retired[ $path ] );
		if ( function_exists( 'ivs_lang_url' ) ) {
			$dst = ivs_lang_url( $dst, ivs_lang() );
		}
		wp_safe_redirect( ivs_seo_fix_host( $dst ), 301 );
		exit;
	}
	// Пагинация каталога аренды больше не нужна (все приборы на 1-й странице): 301 с /noma/page/N/ на /noma/ (с учётом языка).
	if ( preg_match( '#^(noma|product-category/.+)/page/\d+$#', $path, $pm ) ) {
		$dst = home_url( '/' . $pm[1] . '/' );
		if ( function_exists( 'ivs_lang_url' ) ) {
			$dst = ivs_lang_url( $dst, ivs_lang() );
		}
		wp_safe_redirect( ivs_seo_fix_host( $dst ), 301 );
		exit;
	}
}, 1 );

/**
 * Карта сайта для RU и EN версий каталога (адреса /ru/ и /en/): подключается к индексу Yoast как ivl-sitemap.xml.
 * Версии приборов и категорий переведены, у каждой свой canonical и hreflang, поэтому Google их показываем явно.
 */
function ivs_ivl_sitemap_urls() {
	$urls = array(
		array( home_url( '/ru/' ), '' ),
		array( home_url( '/en/' ), '' ),
	);
	$add  = function ( $base, $mod ) use ( &$urls ) {
		if ( ! $base || is_wp_error( $base ) ) {
			return;
		}
		foreach ( array( 'ru', 'en' ) as $l ) {
			$urls[] = array( ivs_lang_url( $base, $l ), $mod );
		}
	};
	$add( ivs_shop_url(), '' );
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) );
	foreach ( $ids as $id ) {
		$add( get_permalink( $id ), get_post_modified_time( 'c', true, $id ) );
	}
	$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $t ) {
			$add( get_term_link( $t ), '' );
		}
	}
	return $urls;
}

add_action( 'init', function () {
	global $wpseo_sitemaps;
	if ( ! isset( $wpseo_sitemaps ) || ! is_object( $wpseo_sitemaps ) || ! method_exists( $wpseo_sitemaps, 'register_sitemap' ) ) {
		return;
	}
	$wpseo_sitemaps->register_sitemap( 'ivl', function () use ( $wpseo_sitemaps ) {
		// Yoast set_sitemap() сам добавляет <?xml ...> и xml-stylesheet; вторая декларация ломает XML-парсеры.
		$xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
		foreach ( ivs_ivl_sitemap_urls() as $u ) {
			$xml .= '<url><loc>' . esc_url( ivs_seo_fix_host( $u[0] ) ) . '</loc>' . ( $u[1] ? '<lastmod>' . esc_html( $u[1] ) . '</lastmod>' : '' ) . '</url>';
		}
		$xml .= '</urlset>';
		$wpseo_sitemaps->set_sitemap( $xml );
	} );
}, 20 );

add_filter( 'wpseo_sitemap_index', function ( $xml ) {
	return $xml . '<sitemap><loc>' . esc_url( home_url( '/ivl-sitemap.xml' ) ) . '</loc></sitemap>';
} );

/** Языковая главная (/ru/, /en/): Yoast на ней метатеги не выводит, поэтому здесь canonical, hreflang и Open Graph выводим сами. */
add_filter( 'pre_get_document_title', function ( $t ) {
	return ivs_is_lang_home() ? ivs_home_title() : $t;
}, 99 );
add_filter( 'wpseo_canonical', function ( $c ) {
	return ivs_is_lang_home() ? '' : $c;
}, 99 );
add_action( 'wp_head', function () {
	if ( ! ivs_is_lang_home() ) {
		return;
	}
	$l   = ivs_lang();
	$root = 'https://' . preg_replace( '/[^a-z0-9.-]/i', '', (string) ( $_SERVER['HTTP_HOST'] ?? 'ivancovs.com' ) ); // phpcs:ignore -- не home_url() и не option home: Polylang подставляет в них адрес языка
	$url  = $root . '/' . $l . '/';
	$loc  = array( 'ru' => 'ru_RU', 'en' => 'en_GB' );
	echo '<link rel="canonical" href="' . esc_url( ivs_seo_fix_host( $url ) ) . '" />' . "\n";
	foreach ( array( 'lv' => '/', 'ru' => '/ru/', 'en' => '/en/', 'x-default' => '/' ) as $code => $path ) {
		echo '<link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_url( ivs_seo_fix_host( $root . $path ) ) . '" />' . "\n";
	}
	echo '<meta property="og:locale" content="' . esc_attr( $loc[ $l ] ?? 'lv_LV' ) . '" />' . "\n";
	echo '<meta property="og:type" content="website" />' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( ivs_home_title() ) . '" />' . "\n";
	echo '<meta property="og:description" content="' . esc_attr( ivs_home_desc() ) . '" />' . "\n";
	echo '<meta property="og:url" content="' . esc_url( ivs_seo_fix_host( $url ) ) . '" />' . "\n";
	echo '<meta property="og:site_name" content="IVANCOVS" />' . "\n";
	echo '<meta property="og:image" content="' . esc_url( content_url( '/themes/ivancovs/assets/dmitrijs.jpg' ) ) . '" />' . "\n";
	echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
}, 2 );

require_once __DIR__ . '/seo-fixes.php';
require_once __DIR__ . '/hub-content.php';
