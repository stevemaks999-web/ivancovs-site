<?php
/**
 * Страница прибора: текст «Где применяют», вопросы и ответы (FAQ с разметкой), похожие приборы.
 * Всё строится из данных самого прибора (цены, залог, состав, описание) и общего текста категории.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Загружает и кэширует обогащённые SEO-тексты приборов и комплектов из data/product-seo-rich.json. */
function ivs_product_rich_all() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$cache = array();
	$file  = get_theme_file_path( 'data/product-seo-rich.json' );
	if ( file_exists( $file ) ) {
		$raw = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( is_array( $raw ) ) {
			$cache = $raw;
		}
	}
	return $cache;
}

/** Карта slug => ID для быстрого поиска переопределений из админки. */
function ivs_product_slug_id( $slug ) {
	static $map = null;
	if ( null === $map ) {
		global $wpdb;
		$map  = array();
		$rows = $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type='product'" ); // phpcs:ignore
		foreach ( $rows as $r ) {
			if ( '' !== $r->post_name ) {
				$map[ $r->post_name ] = (int) $r->ID;
			}
		}
	}
	return $map[ $slug ] ?? 0;
}

/** Возвращает локализованный блок SEO-данных по слагу или ID товара (пустой массив, если записи нет). */
function ivs_product_rich( $slug_or_id, $lang = null ) {
	$all  = ivs_product_rich_all();
	$id   = is_numeric( $slug_or_id ) ? (int) $slug_or_id : ivs_product_slug_id( (string) $slug_or_id );
	$slug = is_numeric( $slug_or_id ) ? (string) get_post_field( 'post_name', (int) $slug_or_id ) : (string) $slug_or_id;
	$lang = $lang ? $lang : ivs_lang();
	$base = ( '' !== $slug && ! empty( $all[ $slug ][ $lang ] ) && is_array( $all[ $slug ][ $lang ] ) ) ? $all[ $slug ][ $lang ] : array();
	if ( $id ) {
		$raw = get_post_meta( $id, '_ivs_rich_override', true );
		if ( is_string( $raw ) && '' !== $raw ) {
			$ovr = json_decode( $raw, true );
			if ( is_array( $ovr ) && ! empty( $ovr[ $lang ] ) && is_array( $ovr[ $lang ] ) ) {
				foreach ( $ovr[ $lang ] as $k => $v ) {
					$base[ $k ] = $v;
				}
			}
		}
	}
	return $base;
}

/** Общий текст категории: где применяют такие приборы. Ключ: слаг категории (для комплектов 'komplekti'). */
function ivs_category_usage() {
	return array(
		'gaisa-plusma-un-ventilacija'   => array(
			'lv' => 'Gaisa plūsmas un ātruma mērījumi ir pamats ventilācijas regulēšanai un nodošanai ekspluatācijā. Ar tiem pārbauda, vai gaisa daudzums uz restēm, difuzoriem un kanālos atbilst projektam, atrod disbalansu starp zariem un novērtē caurvēju telpās.',
			'ru' => 'Измерения скорости и расхода воздуха нужны для регулировки и сдачи вентиляции. Ими проверяют, соответствует ли расход на решётках, диффузорах и в воздуховодах проекту, находят дисбаланс между ветками и оценивают сквозняки в помещениях.',
			'en' => 'Air velocity and flow measurements are the basis of ventilation balancing and commissioning. They show whether the airflow at grilles, diffusers and in ducts matches the design, reveal imbalance between branches and help assess draughts in rooms.',
		),
		'spiediens'                     => array(
			'lv' => 'Spiediena starpības mērījumi vajadzīgi ventilācijas kanālu un filtru stāvokļa pārbaudei, ēkas spiediena režīma novērtēšanai, kanālu blīvuma testiem un apkures vai gāzes sistēmu kontrolei.',
			'ru' => 'Измерение перепада давления нужно для проверки воздуховодов и фильтров, оценки режима давления в здании, испытаний плотности каналов и контроля систем отопления или газа.',
			'en' => 'Pressure difference measurements are used to check ducts and filters, assess the pressure regime of a building, test duct tightness and inspect heating or gas systems.',
		),
		'temperatura-un-mitrums'        => array(
			'lv' => 'Temperatūras un mitruma mērījumi palīdz kontrolēt mikroklimatu telpās, pārbaudīt pamatni pirms grīdu un apdares darbiem, meklēt mitruma avotus konstrukcijās un koksnē, kā arī uzraudzīt noliktavas un dzīvojamās telpas.',
			'ru' => 'Измерения температуры и влажности помогают контролировать микроклимат, проверять основание перед укладкой полов и отделкой, искать источники влаги в конструкциях и древесине, следить за складами и жилыми помещениями.',
			'en' => 'Temperature and humidity measurements help control indoor climate, check a base before flooring and finishing, trace moisture sources in structures and timber and monitor warehouses and living spaces.',
		),
		'co2-un-gaisa-kvalitate'        => array(
			'lv' => 'CO₂ un gaisa kvalitātes mērījumi parāda, vai ventilācija telpā tiek galā ar cilvēku skaitu: birojos, mācību telpās, sanāksmju zālēs un dzīvokļos. Daļiņu skaitītājus izmanto tīrtelpām un filtru efektivitātes pārbaudei.',
			'ru' => 'Измерения CO₂ и качества воздуха показывают, справляется ли вентиляция с числом людей: в офисах, классах, переговорных и квартирах. Счётчики частиц используют для чистых помещений и проверки эффективности фильтров.',
			'en' => 'CO₂ and air quality measurements show whether ventilation copes with the number of people in offices, classrooms, meeting rooms and homes. Particle counters are used for cleanrooms and filter efficiency checks.',
		),
		'gazes-un-dumi'                 => array(
			'lv' => 'Gāzes detektori palīdz pārbaudīt tvana gāzi, degošu gāzu noplūdes un skābekļa trūkumu slēgtās vietās, piemēram, akās un tvertnēs. Dūmu ģenerators padara redzamas gaisa plūsmas un noplūdes.',
			'ru' => 'Газоанализаторы помогают проверить угарный газ, утечки горючих газов и нехватку кислорода в замкнутых местах, например в колодцах и резервуарах. Дым-генератор делает видимыми потоки воздуха и утечки.',
			'en' => 'Gas detectors help check carbon monoxide, combustible gas leaks and oxygen deficiency in confined spaces such as wells and tanks. A smoke generator makes airflows and leaks visible.',
		),
		'termokameras-un-endoskopi'     => array(
			'lv' => 'Termokamera atklāj siltuma zudumus, mitruma un izolācijas defektus un pārkarsētus elektrosavienojumus. Endoskops ļauj apskatīt vietas, kurām citādi nevar tikt klāt: caurules, dzinēju, starpsienas un šahtas.',
			'ru' => 'Тепловизор выявляет теплопотери, влагу и дефекты изоляции, перегретые электросоединения. Эндоскоп позволяет осмотреть места, куда иначе не добраться: трубы, двигатель, перегородки и шахты.',
			'en' => 'A thermal camera reveals heat loss, moisture and insulation defects and overheated electrical connections. An endoscope lets you inspect places you cannot otherwise reach: pipes, engines, partitions and shafts.',
		),
		'biezums-vibracija-ultraskana'  => array(
			'lv' => 'Biezuma, vibrācijas un ultraskaņas mērījumus izmanto krāsas slāņa pārbaudei pirms auto pirkuma, motoru un ventilatoru stāvokļa novērtēšanai un plūsmas mērīšanai caurulēs, tās neatverot.',
			'ru' => 'Измерения толщины, вибрации и ультразвуком применяют для проверки слоя краски перед покупкой авто, оценки состояния двигателей и вентиляторов и измерения потока в трубах без их вскрытия.',
			'en' => 'Thickness, vibration and ultrasonic measurements are used to check paint layers before buying a car, assess the condition of motors and fans and measure flow in pipes without opening them.',
		),
		'skana-gaisma-elektriba'        => array(
			'lv' => 'Skaņas līmeņa, apgaismojuma un elektrisko parametru mērījumi vajadzīgi darba vides novērtēšanai, elektroietaišu pārbaudei un iekārtu diagnostikai.',
			'ru' => 'Измерения уровня шума, освещённости и электрических параметров нужны для оценки рабочей среды, проверки электроустановок и диагностики оборудования.',
			'en' => 'Sound level, illuminance and electrical measurements are needed to assess working environments, inspect electrical installations and diagnose equipment.',
		),
		'komplekti'                     => array(
			'lv' => 'Gatavs komplekts apvieno instrumentus vienam uzdevumam, lai nav jāizvēlas tie pa vienam. Visi komplekta instrumenti tiek izīrēti kopā par vienu cenu.',
			'ru' => 'Готовый комплект собирает приборы под одну задачу, чтобы не подбирать их по одному. Все приборы комплекта сдаются вместе по одной цене.',
			'en' => 'A ready-made kit brings together instruments for one task so you do not have to pick them one by one. All instruments in the kit are rented together at one price.',
		),
	);
}

/** Текст категории для товара: по слагу категории или её родителя (комплекты). */
function ivs_product_usage_text( $post_id ) {
	$map   = ivs_category_usage();
	$terms = get_the_terms( $post_id, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	foreach ( $terms as $t ) {
		$slug = $t->slug;
		if ( $t->parent ) {
			$p = get_term( $t->parent, 'product_cat' );
			if ( $p && ! is_wp_error( $p ) && 'komplekti' === $p->slug ) {
				$slug = 'komplekti';
			}
		}
		if ( isset( $map[ $slug ] ) ) {
			return $map[ $slug ][ ivs_lang() ];
		}
	}
	return '';
}

function ivs_plain_price( $v ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $v ) ), ENT_QUOTES, 'UTF-8' );
}

/** Вопросы и ответы по прибору: [ [вопрос, ответ], ... ]. Только факты со страницы. */
function ivs_product_faq( $product ) {
	$id      = $product->get_id();
	$slug    = (string) get_post_field( 'post_name', $id );
	$raw_nm  = ivs_seo_name( get_the_title( $id ) );
	$name    = function_exists( 'ivs_seo_product_label' ) ? ivs_seo_product_label( $slug, $raw_nm ) : $raw_nm;
	$day     = ivs_plain_price( $product->get_price() );
	$next    = function_exists( 'ivs_price_next' ) ? (float) ivs_price_next( $id ) : 0;
	$dep     = (float) get_post_meta( $id, '_ivs_deposit', true );
	$kit     = trim( (string) get_post_meta( $id, '_ivs_kit_items', true ) );
	if ( $kit && function_exists( 'ivs_kit_device_title' ) && function_exists( 'ivs_kit_key' ) ) {
		$loc_kit = ivs_kit_device_title( ivs_kit_key( get_post_field( 'post_title', $id ) ) );
		if ( '' !== $loc_kit ) {
			$kit = str_replace( ' + ', ', ', $loc_kit );
		}
	}
	$rich    = ivs_product_rich( $id );
	$excerpt = trim( wp_strip_all_tags( get_the_excerpt( $id ) ) );
	$faq     = array();

	if ( ! empty( $rich['faqs'] ) && is_array( $rich['faqs'] ) ) {
		foreach ( $rich['faqs'] as $pair ) {
			if ( is_array( $pair ) && count( $pair ) >= 2 && '' !== trim( (string) $pair[0] ) && '' !== trim( (string) $pair[1] ) ) {
				$faq[] = array( (string) $pair[0], (string) $pair[1] );
			}
		}
	} elseif ( $excerpt ) {
		$faq[] = array( ivs_t( "Kam paredzēts $name?", "Для чего нужен $name?", "What is $name used for?" ), $excerpt );
	}

	$prices = $day . ivs_t( ' pirmā diena', ' за первые сутки', ' for the first day' );
	if ( $next > 0 ) {
		$prices .= ', ' . ivs_plain_price( $next ) . ivs_t( ' katra nākamā diena', ' за каждые следующие сутки', ' for each next day' );
	}
	$faq[] = array(
		ivs_t( "Cik maksā $name noma Rīgā?", "Сколько стоит аренда $name в Риге?", "How much does $name rental in Riga cost?" ),
		$prices . ivs_t( '. Rēķins tiek izrakstīts ar PVN 21%.', '. Счёт выставляется с PVN 21%.', '. The invoice is issued with 21% VAT.' ),
	);

	$faq[] = array(
		ivs_t( 'Vai nepieciešama drošības nauda?', 'Нужен ли залог?', 'Is a deposit required?' ),
		$dep > 0
			? ivs_t( 'Jā, drošības nauda ir ' . ivs_plain_price( $dep ) . '. To iemaksā ar karti saņemot instrumentu un atmaksā uz karti pēc atdošanas un apskates.', 'Да, залог составляет ' . ivs_plain_price( $dep ) . '. Его вносят картой при получении прибора и возвращают на карту после возврата и осмотра.', 'Yes, the deposit is ' . ivs_plain_price( $dep ) . '. It is paid by card at pick-up and refunded to the card after return and inspection.' )
			: ivs_t( 'Šim instrumentam drošības nauda nav nepieciešama.', 'Для этого прибора залог не нужен.', 'No deposit is required for this instrument.' ),
	);

	if ( $kit ) {
		$faq[] = array(
			ivs_t( 'Kādi instrumenti ir komplektā?', 'Какие приборы входят в комплект?', 'Which instruments are in the kit?' ),
			$kit . ivs_t( '. Komplekts tiek izīrēts kopā, atsevišķus instrumentus no tā rezervēt nevar.', '. Комплект сдаётся целиком, отдельные приборы из него забронировать нельзя.', '. The kit is rented as a whole; its instruments cannot be booked separately.' ),
		);
	}

	$faq[] = array(
		ivs_t( 'Kā saņemt un atdot instrumentu?', 'Как получить и вернуть прибор?', 'How do I pick up and return the instrument?' ),
		ivs_t(
			'Instruments tiek izsniegts Rīgā katru dienu no 9:00 līdz 18:00, atgriešana līdz 18:00 (atgriežot līdz 12:00, atgriešanas diena netiek skaitīta). Jāuzrāda dokuments (pase, tiesības vai ID).',
			'Прибор выдаётся в Риге ежедневно с 9:00 до 18:00, возврат до 18:00 (при возврате до 12:00 день возврата не считается). Нужен документ (паспорт, права или ID).',
			'The instrument is handed over in Riga every day from 9:00 to 18:00 and taken back by 18:00 (if returned by 12:00 the return day is not counted). An ID is required (passport, licence or ID card).'
		),
	);

	$faq[] = array(
		ivs_t( 'Kā rezervēt?', 'Как забронировать?', 'How do I book?' ),
		ivs_t(
			'Izvēlieties saņemšanas un atgriešanas datumus un laiku lapā, instruments tiks rezervēts bez dubultām rezervācijām. Jautājumus var uzdot WhatsApp.',
			'Выберите даты и время получения и возврата на странице, двойных броней не будет. Вопросы можно задать в WhatsApp.',
			'Choose pickup and return dates and times on the page; double bookings are not possible. Questions can be asked on WhatsApp.'
		),
	);
	return $faq;
}

/** Блоки под техническими данными: где применяют, вопросы и ответы, похожие приборы. */
add_action( 'ivs_after_content', function ( $product ) {
	$rich = ivs_product_rich( $product->get_id() );
	if ( ! empty( $rich['usage_intro'] ) || ! empty( $rich['usage_points'] ) ) {
		echo '<h2 style="margin-top:24px">' . esc_html( ivs_t( 'Kur izmanto', 'Где применяют', 'Where it is used' ) ) . '</h2>';
		if ( ! empty( $rich['usage_intro'] ) ) {
			echo '<p class="mut">' . esc_html( $rich['usage_intro'] ) . '</p>';
		}
		if ( ! empty( $rich['usage_points'] ) && is_array( $rich['usage_points'] ) ) {
			echo '<ul class="use-list">';
			foreach ( $rich['usage_points'] as $pt ) {
				echo '<li>' . esc_html( $pt ) . '</li>';
			}
			echo '</ul>';
		}
		if ( ! empty( $rich['field_notes'] ) ) {
			echo '<p class="mut field-note"><strong>' . esc_html( ivs_t( 'Darba nianses:', 'Практика на объекте:', 'Field notes:' ) ) . '</strong> ' . esc_html( $rich['field_notes'] ) . '</p>';
		}
	} else {
		$usage = ivs_product_usage_text( $product->get_id() );
		if ( $usage ) {
			echo '<h2 style="margin-top:24px">' . esc_html( ivs_t( 'Kur izmanto', 'Где применяют', 'Where it is used' ) ) . '</h2><p class="mut">' . esc_html( $usage ) . '</p>';
		}
	}
	$faq = ivs_product_faq( $product );
	if ( $faq ) {
		echo '<h2 style="margin-top:24px">' . esc_html( ivs_t( 'Biežākie jautājumi', 'Частые вопросы', 'FAQ' ) ) . '</h2>';
		foreach ( $faq as $qa ) {
			echo '<h3 style="margin:14px 0 4px;font-size:17px">' . esc_html( $qa[0] ) . '</h3><p class="mut" style="margin:0">' . esc_html( $qa[1] ) . '</p>';
		}
	}
	$terms = get_the_terms( $product->get_id(), 'product_cat' );
	if ( $terms && ! is_wp_error( $terms ) ) {
		$q = new WP_Query( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 4,
			'post__not_in'   => array( $product->get_id() ),
			'orderby'        => 'rand',
			'tax_query'      => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => wp_list_pluck( $terms, 'term_id' ) ) ), // phpcs:ignore
			'no_found_rows'  => true,
		) );
		if ( $q->have_posts() ) {
			echo '<h2 style="margin-top:24px">' . esc_html( ivs_t( 'Citi instrumenti šajā kategorijā', 'Другие приборы этой категории', 'Other instruments in this category' ) ) . '</h2><div class="grid g3 related">';
			while ( $q->have_posts() ) {
				$q->the_post();
				echo function_exists( 'ivs_cross_card' ) ? ivs_cross_card( get_the_ID() ) : ''; // phpcs:ignore
			}
			echo '</div>';
			wp_reset_postdata();
		}
	}
} );

/** Разметка FAQPage: те же вопросы и ответы, что видны на странице (товары и категории аренды). */
function ivs_category_seo_data( $term ) {
	if ( ! ( $term instanceof WP_Term ) ) {
		return array();
	}
	$slug = $term->slug;
	if ( $term->parent ) {
		$p = get_term( $term->parent, 'product_cat' );
		if ( $p && ! is_wp_error( $p ) && 'komplekti' === $p->slug ) {
			$slug = 'komplekti';
		}
	}
	$lang  = ivs_lang();
	$usage = ivs_category_usage();
	$intro = isset( $usage[ $slug ][ $lang ] ) ? $usage[ $slug ][ $lang ] : '';
	if ( '' === $intro ) {
		return array();
	}
	$extra = array(
		'termokameras-un-endoskopi'    => array(
			'lv' => array(
				'lead' => 'Termokameras noma Rīgā ļauj ātri atrast siltuma zudumus ēkas norobežojošajās konstrukcijās, siltās grīdas cauruļu kontūras, mitruma zonas un pārkarsētus elektrosavienojumus sadales skapjos. Endoskops ar 180° grozāmu kameru palīdz pārbaudīt dzinēja cilindrus, caurules un slēptas šahtas bez demontāžas.',
				'faqs' => array(
					array( 'Cik maksā termokameras noma Rīgā un vai nepieciešama drošības nauda?', 'Termokamera TOOLTOP maksā no 15 € bez PVN (18,15 € ar PVN) par pirmo dienu un 9 € bez PVN (10,89 € ar PVN) par katru nākamo dienu. Drošības nauda nav nepieciešama.' ),
					array( 'Kur un kad var saņemt termokameru vai endoskopu?', 'Izsniegšana un atgriešana notiek Rīgā, Lastādijas ielā 32, katru dienu no 9:00 līdz 18:00. Atgriežot līdz 12:00, atgriešanas diena netiek skaitīta.' ),
					array( 'Kā var samaksāt par instrumenta nomu?', 'Apmaksa pieejama tiešsaistē ar Klix (maksājumu karte, Apple Pay, Google Pay, internetbankas) vai ar karti / pārskaitījumu saņemot. Skaidrā naudā nomu nepieņemam.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда тепловизора в Риге помогает быстро найти теплопотери в стенах и окнах, контуры тёплого пола, скрытую влагу и перегретые контакты в электрощитах. Видеоэндоскоп с поворотной 180° камерой позволяет осмотреть цилиндры двигателя, трубы и шахты без разборки.',
				'faqs' => array(
					array( 'Сколько стоит аренда тепловизора в Риге и нужен ли залог?', 'Тепловизор TOOLTOP стоит от 15 € без PVN (18,15 € с PVN) за первые сутки и 9 € без PVN (10,89 € с PVN) за каждые следующие сутки. Залог не требуется.' ),
					array( 'Где и когда можно забрать тепловизор или эндоскоп?', 'Выдача и возврат в Риге, Lastādijas iela 32, ежедневно с 9:00 до 18:00. При возврате до 12:00 день возврата не считается.' ),
					array( 'Как оплатить аренду прибора?', 'Онлайн через Klix (карта, Apple Pay, Google Pay, интернет-банки) или картой / переводом на месте. Наличные не принимаются.' ),
				),
			),
			'en' => array(
				'lead' => 'Thermal camera rental in Riga lets you locate building heat loss, underfloor heating pipes, damp spots and overheated electrical connections in minutes. An articulating 180° borescope inspects engine cylinders, pipes and hidden shafts without disassembly.',
				'faqs' => array(
					array( 'How much is thermal camera rental in Riga and is a deposit needed?', 'The TOOLTOP thermal camera starts at €15 excl. VAT (€18.15 incl. VAT) for the 1st day and €9 excl. VAT (€10.89 incl. VAT) for each next day. No security deposit is required.' ),
					array( 'Where and when can I pick up a thermal camera or borescope?', 'Pick-up and return at Lastādijas iela 32, Riga, every day 09:00–18:00. Returning by 12:00 does not count as an extra rental day.' ),
					array( 'What payment methods are accepted?', 'Pay online via Klix (card, Apple Pay, Google Pay, Baltic internet banks) or by card / bank transfer at pick-up. Cash is not accepted.' ),
				),
			),
		),
		'gaisa-plusma-un-ventilacija'  => array(
			'lv' => array(
				'lead' => 'Anemometru un gaisa plūsmas mērītāju noma Rīgā (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i) ventilācijas regulēšanai, nodošanai ekspluatācijā un caurvēja pārbaudēm atbilstoši LVS EN 12599.',
			),
			'ru' => array(
				'lead' => 'Аренда анемометров и балометров в Риге (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i) для пусконаладки, балансировки вентиляции и проверки сквозняков по стандарту EN 12599.',
			),
			'en' => array(
				'lead' => 'Anemometer and airflow hood rental in Riga (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i) for ventilation balancing, commissioning and draught checks under EN 12599.',
			),
		),
		'co2-un-gaisa-kvalitate'       => array(
			'lv' => array(
				'lead' => 'CO₂ mērītāju un daļiņu skaitītāju noma Rīgā (Testo 535, SISCO PC-HZ011C, Nohawk NK800) biroju, skolu, dzīvokļu gaisa kvalitātes pārbaudei un tīrtelpu sertificēšanai pēc ISO 14644.',
			),
			'ru' => array(
				'lead' => 'Аренда измерителей CO₂ и счётчиков частиц в Риге (Testo 535, SISCO PC-HZ011C, Nohawk NK800) для проверки качества воздуха в офисах, школах, квартирах и чистых помещениях ISO 14644.',
			),
			'en' => array(
				'lead' => 'CO₂ meter and airborne particle counter rental in Riga (Testo 535, SISCO PC-HZ011C, Nohawk NK800) for indoor air quality checks in offices, schools, homes and ISO 14644 cleanrooms.',
			),
		),
	);
	$default_faqs = array(
		'lv' => array(
			array( 'Kā tiek aprēķināta nomas cena?', 'Cena tiek rēķināta par kalendārajām diennaktīm: pirmā diena + katra nākamā diena (lētāk). Atgriežot instrumentu līdz 12:00, atgriešanas diena netiek skaitīta. Rēķins ar PVN 21%.' ),
			array( 'Kur un kādos laikos notiek instrumentu saņemšana Rīgā?', 'Lastādijas ielā 32, Rīgā, katru dienu no 9:00 līdz 18:00 (ieskaitot brīvdienas). Saņemot nepieciešams personu apliecinošs dokuments.' ),
			array( 'Kā darbojas apmaksa un drošības nauda?', 'Nomu apmaksā tiešsaistē ar Klix (karte, Apple Pay, Google Pay, internetbankas) vai uz vietas ar karti / pārskaitījumu; skaidrā naudā nepieņemam. Drošības nauda attiecas tikai uz instrumentiem no 500 € vērtības (maks. 200 €, ar karti uz vietas).' ),
		),
		'ru' => array(
			array( 'Как рассчитывается стоимость аренды?', 'Аренда считается по календарным суткам: первые сутки + каждые следующие дешевле. При возврате до 12:00 день возврата не считается. Счёт выставляется с PVN 21%.' ),
			array( 'Где и когда выдаются приборы в Риге?', 'Lastādijas iela 32, Рига, ежедневно с 9:00 до 18:00 (включая выходные). При выдаче нужен паспорт, права или ID-карта.' ),
			array( 'Как оплатить аренду и внести залог?', 'Онлайн через Klix (карта, Apple Pay, Google Pay, интернет-банки) или на месте картой / переводом; наличные не принимаются. Залог нужен только для приборов от 500 € (макс. 200 €, картой при выдаче с возвратом на карту).' ),
		),
		'en' => array(
			array( 'How is the rental price calculated?', 'Rates are counted per calendar day: first day plus a lower rate for each next day. If you return the instrument by 12:00, the return day is not charged. Invoices include 21% VAT.' ),
			array( 'Where and when can I collect instruments in Riga?', 'At Lastādijas iela 32, Riga, every day from 09:00 to 18:00 (weekends included). Bring a passport, driving licence or national ID card.' ),
			array( 'How do payment and deposit work?', 'Pay online via Klix (card, Apple Pay, Google Pay, Baltic banks) or by card / bank transfer at pick-up; cash is not accepted. A card deposit (max €200) applies only to instruments worth €500+.' ),
		),
	);
	$cfg  = $extra[ $slug ][ $lang ] ?? array();
	$faqs = ! empty( $cfg['faqs'] ) ? $cfg['faqs'] : ( $default_faqs[ $lang ] ?? $default_faqs['lv'] );
	return array(
		'intro' => $intro,
		'lead'  => $cfg['lead'] ?? '',
		'faqs'  => $faqs,
	);
}

function ivs_render_category_seo( $term ) {
	$data = ivs_category_seo_data( $term );
	if ( ! $data ) {
		return;
	}
	echo '<section class="card" style="margin-top:28px;padding:24px">';
	echo '<h2 style="margin-top:0">' . esc_html( $term->name . ' — ' . ivs_t( 'noma Rīgā bez liekiem zvaniem', 'аренда в Риге без лишних звонков', 'rental in Riga with online booking' ) ) . '</h2>';
	if ( ! empty( $data['lead'] ) ) {
		echo '<p>' . esc_html( $data['lead'] ) . '</p>';
	}
	echo '<p class="mut">' . esc_html( $data['intro'] ) . '</p>';
	if ( ! empty( $data['faqs'] ) ) {
		echo '<h2 style="margin-top:20px">' . esc_html( ivs_t( 'Biežākie jautājumi par nomu', 'Частые вопросы об аренде', 'Rental FAQ' ) ) . '</h2>';
		foreach ( $data['faqs'] as $qa ) {
			echo '<h3 style="margin:14px 0 4px;font-size:17px">' . esc_html( $qa[0] ) . '</h3><p class="mut" style="margin:0">' . esc_html( $qa[1] ) . '</p>';
		}
	}
	echo '</section>';
}

add_action( 'wp_head', function () {
	$faq_pairs = array();
	if ( is_singular( 'product' ) ) {
		$product = wc_get_product( get_the_ID() );
		if ( $product ) {
			$faq_pairs = ivs_product_faq( $product );
		}
	} elseif ( is_tax( 'product_cat' ) ) {
		$data      = ivs_category_seo_data( get_queried_object() );
		$faq_pairs = $data['faqs'] ?? array();
	}
	if ( ! $faq_pairs ) {
		return;
	}
	$items = array();
	foreach ( $faq_pairs as $qa ) {
		$items[] = array(
			'@type'          => 'Question',
			'name'           => $qa[0],
			'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $qa[1] ),
		);
	}
	if ( $items ) {
		echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}, 21 );
