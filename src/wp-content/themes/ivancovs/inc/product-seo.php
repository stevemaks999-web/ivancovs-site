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
				'lead' => 'Termokameras (termovizora) noma Rīgā ļauj ātri atrast siltuma zudumus ēkas norobežojošajās konstrukcijās, siltās grīdas cauruļu kontūras, mitruma zonas un pārkarsētus elektrosavienojumus sadales skapjos. Endoskops jeb inspekcijas kamera ar 180° grozāmu zondi palīdz pārbaudīt dzinēja cilindrus, caurules un slēptas šahtas bez demontāžas.',
				'faqs' => array(
					array( 'Cik maksā termokameras un endoskopa noma Rīgā?', 'Termokamera TOOLTOP maksā 15 € bez PVN (18,15 € ar PVN) par pirmo dienu un 9 € bez PVN (10,89 € ar PVN) par katru nākamo. Grozāmais endoskops Anesok — 10 € / 5 € bez PVN. Drošības nauda nav nepieciešama.' ),
					array( 'Kādam darbam der termokamera (termogrāfija) un endoskops?', 'Termokamera noder siltuma zudumu, logu blīvējuma, grīdas apkures un elektroskāpju pārbaudei. Inspekcijas kamera (endoskops) — cauruļu, automašīnas dzinēja un slēptu būvkonstrukciju apskatei.' ),
					array( 'Kur un kad var saņemt instrumentus un kā samaksāt?', 'Lastādijas ielā 32, Rīgā, katru dienu 9:00–18:00 (atgriežot līdz 12:00, diena netiek skaitīta). Apmaksa tiešsaistē ar Klix vai ar karti / pārskaitījumu saņemot; skaidrā naudā nepieņemam.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда тепловизора в Риге помогает быстро найти теплопотери в стенах и окнах, контуры тёплого пола, скрытую влагу и перегретые контакты в электрощитах. Видеоэндоскоп с поворотной 180° камерой позволяет осмотреть цилиндры двигателя, трубы и шахты без разборки.',
				'faqs' => array(
					array( 'Сколько стоит аренда тепловизора и эндоскопа в Риге?', 'Тепловизор TOOLTOP стоит 15 € без PVN (18,15 € с PVN) за первые сутки и 9 € без PVN (10,89 € с PVN) за каждые следующие. Эндоскоп Anesok — 10 € / 5 € без PVN. Залог не требуется.' ),
					array( 'Для каких задач берут тепловизор и видеоэндоскоп?', 'Тепловизор нужен для поиска теплопотерь, мостиков холода, труб тёплого пола и перегрева контактов в щитках. Видеоэндоскоп — для осмотра двигателя, труб и скрытых полостей без демонтажа.' ),
					array( 'Где и когда можно забрать прибор и как оплатить?', 'Выдача и возврат в Риге, Lastādijas iela 32, ежедневно 9:00–18:00 (до 12:00 день возврата не считается). Оплата онлайн через Klix или картой / переводом на месте; наличные не принимаются.' ),
				),
			),
			'en' => array(
				'lead' => 'Thermal camera rental in Riga lets you locate building heat loss, underfloor heating pipes, damp spots and overheated electrical connections in minutes. An articulating 180° borescope inspects engine cylinders, pipes and hidden shafts without disassembly.',
				'faqs' => array(
					array( 'How much are thermal camera and borescope rental in Riga?', 'The TOOLTOP thermal camera is €15 excl. VAT (€18.15 incl. VAT) for day 1 and €9 excl. VAT (€10.89 incl. VAT) each next day. The Anesok borescope is €10 / €5 excl. VAT. No deposit required.' ),
					array( 'What tasks are thermal cameras and endoscopes used for?', 'Thermal imaging locates heat loss, insulation gaps, floor heating runs and hot electrical joints. The borescope inspects engines, pipes and enclosed cavities without dismantling.' ),
					array( 'Where and when can I collect instruments and pay?', 'Pick-up at Lastādijas iela 32, Riga, every day 09:00–18:00 (return by 12:00 is not charged). Pay online via Klix or by card / bank transfer on pick-up; cash is not accepted.' ),
				),
			),
		),
		'gaisa-plusma-un-ventilacija'  => array(
			'lv' => array(
				'lead' => 'Anemometru un gaisa plūsmas mērītāju noma Rīgā (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i, BTMETER BT-8806) ventilācijas regulēšanai, nodošanai ekspluatācijā un caurvēja pārbaudēm atbilstoši LVS EN 12599.',
				'faqs' => array(
					array( 'Cik maksā anemometra vai balometra noma Rīgā?', 'Portatīvie anemometri sākas no 8 € / 5 € bez PVN dienā (BTMETER BT-8806) un 12 € / 7 € (testo 410i); Testo 417 — 25 € / 20 € bez PVN; Fluke 922 — 32 € / 20 €; balometrs Testo 420 — 65 € / 40 € bez PVN (78,65 € / 48,40 € ar PVN).' ),
					array( 'Kādu gaisa plūsmas mērītāju izvēlēties?', 'Difuzoriem un restēm ātrākais ir balometrs Testo 420 vai spārnu anemometrs Testo 417. Kanālos izmanto termoanemometru testo 405i vai Fluke 922 ar Pito cauruli, bet caurvēja mērījumiem — zondi Swema 03+.' ),
					array( 'Vai anemometriem vajadzīga drošības nauda?', 'BTMETER BT-8806, testo 405i, testo 410i un Testo 417 — bez drošības naudas. Dārgākiem instrumentiem (Fluke 922 — 165 €, Swema 03+ — 120 €, Testo 420 — 200 €) depozītu iemaksā ar karti saņemot un atmaksā uz karti pēc atgriešanas.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда анемометров, балометров и измерителей расхода воздуха в Риге (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i, BTMETER BT-8806) для пусконаладки, балансировки вентиляции и проверки сквозняков по EN 12599.',
				'faqs' => array(
					array( 'Сколько стоит аренда анемометра и балометра в Риге?', 'Анемометры начинаются от 8 € / 5 € без PVN (BTMETER BT-8806) и 12 € / 7 € (testo 410i); Testo 417 — 25 € / 20 € без PVN; Fluke 922 — 32 € / 20 €; балометр Testo 420 — 65 € / 40 € без PVN.' ),
					array( 'Какой прибор выбрать для замеров вентиляции?', 'Для диффузоров и решёток удобны балометр Testo 420 и крыльчатый Testo 417, для замеров в воздуховодах — testo 405i или Fluke 922 с трубкой Пито, для проверки сквозняков — Swema 03+.' ),
					array( 'Нужен ли залог на анемометры?', 'На BTMETER BT-8806, testo 405i, testo 410i и Testo 417 залог не нужен. Для Fluke 922 (165 €), Swema 03+ (120 €) и Testo 420 (200 €) залог вносится картой при выдаче и возвращается на карту.' ),
				),
			),
			'en' => array(
				'lead' => 'Anemometer, vane probe and airflow hood rental in Riga (Testo 420, Testo 417, Fluke 922, Swema 03+, Testo 405i/410i, BTMETER BT-8806) for ventilation balancing, commissioning and draught checks under EN 12599.',
				'faqs' => array(
					array( 'How much is anemometer and flow hood rental in Riga?', 'Anemometers start from €8 / €5 excl. VAT (BTMETER BT-8806) and €12 / €7 (testo 410i); Testo 417 is €25 / €20; Fluke 922 is €32 / €20; Testo 420 flow hood is €65 / €40 excl. VAT per day.' ),
					array( 'Which airflow meter should I pick?', 'Use Testo 420 hood or Testo 417 vane anemometer for grilles and diffusers, testo 405i or Fluke 922 (Pitot tube) inside ducts, and Swema 03+ for low-velocity draught checks.' ),
					array( 'Is a deposit required for airflow instruments?', 'No deposit for BTMETER BT-8806, testo 405i, testo 410i and Testo 417. Fluke 922 (€165), Swema 03+ (€120) and Testo 420 (€200) require a refundable card deposit at pick-up.' ),
				),
			),
		),
		'spiediens'                    => array(
			'lv' => array(
				'lead' => 'Manometru, difmanometru un spiediena mērītāju noma Rīgā (Testo 440 dP, Testo 510i, Testo 549i, Testo 511, DR-S220, Manometer GT5101) ventilācijas kanālu, filtru, tīrtelpu un aukstuma sistēmu pārbaudēm.',
				'faqs' => array(
					array( 'Cik maksā manometra un difmanometra noma Rīgā?', 'Cenas sākas no 9 € / 5 € bez PVN (GT5101) un 10 € / 5 € (DR-S220). Smart zondes testo 510i / 511 / 549i ir 12 € / 7 €, bet daudzfunkciju Testo 440 dP — 35 € / 20 € bez PVN dienā.' ),
					array( 'Kurš spiediena mērītājs der ventilācijai un kurš saldēšanai?', 'Gaisa kanāliem un filtriem izvēlieties GT5101, DR-S220, testo 510i vai Testo 440 dP. Absolūtajam spiedienam un barometram — testo 511, bet siltumsūkņiem un aukstuma iekārtām — augstspiediena zondi testo 549i.' ),
					array( 'Vai manometriem ir drošības nauda?', 'Visiem šīs kategorijas instrumentiem, izņemot Testo 440 dP (kartes depozīts 90 €), drošības nauda nav nepieciešama.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда манометров, дифманометров и датчиков давления в Риге (Testo 440 dP, Testo 510i, Testo 549i, Testo 511, DR-S220, GT5101) для проверки фильтров, воздуховодов, чистых помещений и холодильных контуров.',
				'faqs' => array(
					array( 'Сколько стоит аренда манометра и дифманометра в Риге?', 'Цены начинаются от 9 € / 5 € без PVN (GT5101) и 10 € / 5 € (DR-S220); смарт-зонды testo 510i / 511 / 549i — 12 € / 7 €; Testo 440 dP — 35 € / 20 € без PVN за сутки.' ),
					array( 'Какой манометр выбрать для вентиляции, а какой для кондиционеров?', 'Для каналов и фильтров подойдут GT5101, DR-S220, testo 510i и Testo 440 dP. Для барометрического/абсолютного давления — testo 511, для холодильных систем — testo 549i.' ),
					array( 'Нужен ли залог при аренде манометров?', 'Залог не нужен ни на один прибор категории, кроме Testo 440 dP (залог 90 € картой при выдаче с возвратом на карту).' ),
				),
			),
			'en' => array(
				'lead' => 'Manometer and differential pressure meter rental in Riga (Testo 440 dP, testo 510i, testo 549i, testo 511, DR-S220, GT5101) for ducts, filters, cleanrooms and HVAC/refrigeration circuits.',
				'faqs' => array(
					array( 'How much is manometer rental in Riga?', 'Prices start at €9 / €5 excl. VAT (GT5101) and €10 / €5 (DR-S220). Smart probes testo 510i / 511 / 549i are €12 / €7, and Testo 440 dP is €35 / €20 excl. VAT per day.' ),
					array( 'Which pressure gauge fits my task?', 'Use GT5101, DR-S220, testo 510i or Testo 440 dP for ducts and filters, testo 511 for absolute/barometric pressure, and testo 549i for refrigeration high-pressure lines.' ),
					array( 'Is a deposit required?', 'Only Testo 440 dP requires a €90 refundable card deposit; all other pressure gauges are rented without a deposit.' ),
				),
			),
		),
		'temperatura-un-mitrums'       => array(
			'lv' => array(
				'lead' => 'Gaisa mitruma mērītāju, koksnes un betona mitruma mērītāju (HP-5000T), termohigrometru (testo 605i) un temperatūras datu reģistratoru (Freshliance, HTM208, TASI TA612A, testo 115i, testo 915i) noma Rīgā bez drošības naudas.',
				'faqs' => array(
					array( 'Cik maksā mitruma mērītāja vai termohigrometra noma Rīgā?', 'Loggeri un termometri sākas no 7 € / 3 € bez PVN (Freshliance) un 10 € / 5–6 € (TASI TA612A, testo 115i, testo 915i). Termohigrometrs testo 605i un mitruma mērītājs HP-5000T — 12 € / 7 € bez PVN dienā.' ),
					array( 'Kā izmērīt mitrumu koksnē, betonā vai telpas gaisā?', 'Gaisa relatīvajam mitrumam un rasas punktam der testo 605i; būvmateriāliem (koksne, betons, apmetums) bez bojājumiem — bezkontakta mitruma mērītājs HOLDPEAK HP-5000T.' ),
					array( 'Vai nepieciešama drošības nauda?', 'Nē — visi temperatūras un mitruma mērītāji un datu reģistratori šajā kategorijā ir pieejami bez drošības naudas.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда влагомеров для древесины и бетона (HOLDPEAK HP-5000T), термогигрометров (testo 605i), накладных термометров (testo 115i) и логгеров температуры (Freshliance, HTM208, TASI TA612A) в Риге без залога.',
				'faqs' => array(
					array( 'Сколько стоит аренда влагомера и термогигрометра в Риге?', 'Логгер Freshliance стоит 7 € / 3 € без PVN; термометры TASI TA612A, testo 115i и 915i — 10 € / 5–6 €; термогигрометр testo 605i и влагомер HP-5000T — 12 € / 7 € без PVN за сутки.' ),
					array( 'Чем мерить влажность воздуха, а чем — стяжки и дерева?', 'Для воздуха и точки росы нужен testo 605i; для неразрушающего замера влаги в бетоне, штукатурке и древесине — HOLDPEAK HP-5000T.' ),
					array( 'Нужен ли залог на приборы температуры и влажности?', 'Нет, все приборы этой категории сдаются без залога.' ),
				),
			),
			'en' => array(
				'lead' => 'Air humidity probe (testo 605i), pinless wood and concrete moisture meter (HOLDPEAK HP-5000T), clamp pipe thermometer (testo 115i) and multi-channel temperature logger rental in Riga without deposit.',
				'faqs' => array(
					array( 'How much is moisture meter and thermo-hygrometer rental in Riga?', 'Freshliance loggers start at €7 / €3 excl. VAT; TASI TA612A, testo 115i and 915i are €10 / €5–6; testo 605i and HP-5000T are €12 / €7 excl. VAT per day.' ),
					array( 'Which meter measures air vs building materials?', 'Use testo 605i for indoor %RH and dew point, and HOLDPEAK HP-5000T for non-destructive moisture checks in wood, concrete and plaster.' ),
					array( 'Is any deposit required?', 'No — all temperature and humidity instruments in this category require no deposit.' ),
				),
			),
		),
		'co2-un-gaisa-kvalitate'       => array(
			'lv' => array(
				'lead' => 'CO₂ (CO2) mērītāju, gaisa kvalitātes mērītāju un daļiņu skaitītāju noma Rīgā (Testo 535, SISCO PC-HZ011C, Nohawk NK800) biroju, skolu, dzīvokļu ventilācijas pārbaudei un tīrtelpu ISO 14644 kontrolei.',
				'faqs' => array(
					array( 'Cik maksā CO₂ mērītāja un daļiņu skaitītāja noma Rīgā?', 'Daļiņu skaitītājs Nohawk NK800 — 10 € / 5 € bez PVN (depozīts 150 €); CO₂ mērītājs Testo 535 — 22 € / 14 € bez PVN (depozīts 75 €); SISCO PC-HZ011C ar printeri — 35 € / 22 € bez PVN (depozīts 195 €).' ),
					array( 'Kur izmanto CO2 mērītāju Testo 535?', 'Testo 535 mēra ogļskābās gāzes (CO₂) koncentrāciju ar datu ierakstu birojos, klasēs, sanāksmju telpās un dzīvokļos, lai novērtētu, vai ventilācija nodrošina pietiekamu svaiga gaisa apmaiņu.' ),
					array( 'Kā tiek iemaksāta drošības nauda?', 'Depozītu iemaksā ar karti saņemot instrumentu Lastādijas ielā 32, Rīgā, un atmaksā uz karti pēc atgriešanas un pārbaudes.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда измерителей CO₂ (CO2), приборов качества воздуха и счётчиков частиц в Риге (Testo 535, SISCO PC-HZ011C, Nohawk NK800) для проверки вентиляции в офисах, школах, квартирах и чистых помещениях ISO 14644.',
				'faqs' => array(
					array( 'Сколько стоит аренда измерителя CO₂ и счётчика частиц в Риге?', 'Nohawk NK800 — 10 € / 5 € без PVN (залог 150 €); Testo 535 — 22 € / 14 € без PVN (залог 75 €); SISCO PC-HZ011C с принтером — 35 € / 22 € без PVN (залог 195 €).' ),
					array( 'Для чего берут CO₂-анализатор Testo 535?', 'Testo 535 измеряет и записывает уровень CO₂ в офисах, классах, переговорных и квартирах, показывая, справляется ли вентиляция с числом людей.' ),
					array( 'Как вносится залог?', 'Залог оплачивается картой при выдаче на Lastādijas iela 32 в Риге и возвращается на карту после осмотра прибора.' ),
				),
			),
			'en' => array(
				'lead' => 'CO₂ (CO2) meter and airborne particle counter rental in Riga (Testo 535, SISCO PC-HZ011C, Nohawk NK800) for indoor air quality checks in offices, schools, homes and ISO 14644 cleanrooms.',
				'faqs' => array(
					array( 'How much are CO₂ meter and particle counter rentals in Riga?', 'Nohawk NK800 is €10 / €5 excl. VAT (€150 deposit); Testo 535 is €22 / €14 (€75 deposit); SISCO PC-HZ011C with printer is €35 / €22 excl. VAT (€195 deposit).' ),
					array( 'Where is Testo 535 used?', 'Testo 535 logs indoor CO₂ levels in offices, classrooms, meeting rooms and flats to verify whether ventilation delivers enough fresh air.' ),
					array( 'How does the security deposit work?', 'The deposit is paid by card at pick-up (Lastādijas iela 32, Riga) and refunded to the card after return and inspection.' ),
				),
			),
		),
		'gazes-un-dumi'                => array(
			'lv' => array(
				'lead' => 'Tvana gāzes (CO) un 4 gāzu detektora (Bosean BH-4S), kā arī dūmu ģeneratoru (TELESIN C40, Eurolite NSF-150ADMX) noma Rīgā bez drošības naudas: gāzes noplūžu, slēgtu aku un ventilācijas plūsmu pārbaudei.',
				'faqs' => array(
					array( 'Cik maksā gāzes detektora un dūmu ģeneratora noma Rīgā?', '4 gāzu detektors Bosean BH-4S un portatīvais dūmu ģenerators TELESIN C40 maksā 12 € / 6 € bez PVN dienā; jaudīgais Eurolite NSF-150ADMX — 18 € / 10 € bez PVN. Drošības nauda nav nepieciešama.' ),
					array( 'Kādas gāzes mēra Bosean BH-4S?', 'Detektors vienlaikus kontrolē skābekli (O₂), tvana gāzi (CO), sērūdeņradi (H₂S) un degošās gāzes (LEL), dodot skaņas un vibrācijas trauksmi.' ),
					array( 'Kam izmanto dūmu ģeneratoru ventilācijā?', 'Droši glicerīna dūmi padara redzamas gaisa plūsmas, caurvēju un noplūdes kanālos, logu un durvju savienojumos.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда 4-газового газоанализатора (датчика угарного газа CO, O₂, H₂S, LEL — Bosean BH-4S) и генераторов дыма / дым-машин (TELESIN C40, Eurolite NSF-150ADMX) в Риге без залога для поиска утечек и визуализации потоков воздуха.',
				'faqs' => array(
					array( 'Сколько стоит аренда газоанализатора и дым-машины в Риге?', 'Bosean BH-4S и портативный дым-генератор TELESIN C40 стоят 12 € / 6 € без PVN за сутки; мощный Eurolite NSF-150ADMX — 18 € / 10 € без PVN. Залог не требуется.' ),
					array( 'Какие газы контролирует Bosean BH-4S?', 'Одновременно измеряет кислород (O₂), угарный газ (CO), сероводород (H₂S) и горючие газы (LEL) с громкой сигнализацией и вибрацией.' ),
					array( 'Зачем нужен генератор дыма при проверке вентиляции?', 'Безопасный дым наглядно показывает направление потоков, застойные зоны и места утечек в воздуховодах, окнах и дверях.' ),
				),
			),
			'en' => array(
				'lead' => '4-gas detector (O₂, CO, H₂S, LEL — Bosean BH-4S) and smoke machine (TELESIN C40, Eurolite NSF-150ADMX) rental in Riga with no deposit for confined-space checks, leak detection and airflow visualisation.',
				'faqs' => array(
					array( 'How much are gas detector and smoke machine rentals in Riga?', 'Bosean BH-4S and TELESIN C40 are €12 / €6 excl. VAT per day; Eurolite NSF-150ADMX is €18 / €10 excl. VAT. No deposit required.' ),
					array( 'Which gases does Bosean BH-4S detect?', 'It simultaneously monitors O₂, CO, H₂S and combustible gases (LEL) with audible and vibration alarms.' ),
					array( 'What is the smoke generator used for?', 'Safe glycerine fog makes airflow paths, draughts and leaks in ducts, doors and windows immediately visible.' ),
				),
			),
		),
		'biezums-vibracija-ultraskana' => array(
			'lv' => array(
				'lead' => 'Krāsas biezuma mērītāja (NK-200), metāla biezuma mērītāja (GM100), vibrometra (VM6370) un ultraskaņas plūsmas / siltumenerģijas skaitītāju (TUF-3000L, TUF-2000B) noma Rīgā.',
				'faqs' => array(
					array( 'Cik maksā krāsas biezuma mērītāja, vibrometra un ultraskaņas mērītāja noma?', 'NK-200 — 10 € / 5 € bez PVN; GM100 — 12 € / 7 €; vibrometrs VM6370 — 15 € / 9 € (visi bez depozīta). Ultraskaņas plūsmas un siltuma skaitītāji TUF-3000L un TUF-2000B — 20 € / 10 € bez PVN (depozīts 75 €).' ),
					array( 'Vai ultraskaņas ūdens plūsmas mērītājam jāgriež caurule?', 'Nē, uzliekamie (clamp-on) devēji mēra ūdens un siltuma plūsmu no ārpuses, bez sistēmas apturēšanas un caurules griešanas.' ),
					array( 'Kur izmanto NK-200 un VM6370?', 'NK-200 pārbauda auto krāsas slāni pirms pirkuma; VM6370 mēra elektromotoru, ventilatoru un sūkņu vibrāciju.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда толщиномера краски (NK-200), ультразвукового толщиномера металла (GM100), виброметра (VM6370) и накладных ультразвуковых расходомеров / теплосчётчиков (TUF-3000L, TUF-2000B) в Риге.',
				'faqs' => array(
					array( 'Сколько стоит аренда толщиномера, виброметра и расходомера в Риге?', 'Толщиномер краски NK-200 — 10 € / 5 € без PVN; GM100 — 12 € / 7 €; виброметр VM6370 — 15 € / 9 € (без залога). TUF-3000L и TUF-2000B — 20 € / 10 € без PVN (залог 75 €).' ),
					array( 'Нужно ли врезаться в трубу для ультразвукового расходомера?', 'Нет, накладные датчики clamp-on крепятся снаружи и измеряют расход без слива и остановки системы.' ),
					array( 'Где применяются NK-200 и VM6370?', 'NK-200 проверяет толщину ЛКП перед покупкой автомобиля; VM6370 оценивает вибрацию двигателей, вентиляторов и насосов.' ),
				),
			),
			'en' => array(
				'lead' => 'Paint thickness gauge (NK-200), ultrasonic wall thickness gauge (GM100), vibrometer (VM6370) and clamp-on ultrasonic water/heat flowmeter (TUF-3000L, TUF-2000B) rental in Riga.',
				'faqs' => array(
					array( 'How much are thickness gauge, vibrometer and flowmeter rentals?', 'NK-200 is €10 / €5 excl. VAT; GM100 is €12 / €7; VM6370 is €15 / €9 (no deposit). TUF-3000L and TUF-2000B are €20 / €10 excl. VAT (€75 card deposit).' ),
					array( 'Do I have to cut the pipe for ultrasonic flowmeters?', 'No — clamp-on transducers attach externally without draining or shutting down the pipeline.' ),
					array( 'What are NK-200 and VM6370 used for?', 'NK-200 checks car paint thickness before purchase; VM6370 monitors vibration of motors, fans and pumps.' ),
				),
			),
		),
		'skana-gaisma-elektriba'       => array(
			'lv' => array(
				'lead' => 'Trokšņu jeb decibelu mērītāja (PCE 318), luksmetra (SK8202), stroboskopa/tahometra (HoldPeak), strāvas knaibļu (Peakmeter PM2019A), osciloskopa (Hanmatek CO601), EMF mērītāja, spēka mērītāja, lāzera tālmēra un refraktometra noma Rīgā bez drošības naudas.',
				'faqs' => array(
					array( 'Cik maksā trokšņu (decibelu) mērītāja, luksmetra un stroboskopa noma?', 'Luksmetrs SK8202 — 7 € / 4 € bez PVN; stroboskops HoldPeak, spēka mērītājs AL-NK-200, refraktometrs un strāvas knaibles PM2019A — 7 € / 3 €; decibelu mērītājs PCE 318 — 18 € / 10 € bez PVN. Visi bez depozīta.' ),
					array( 'Vai decibelu mērītājs PCE 318 ieraksta datus?', 'Jā, 2. klases trokšņu mērītājs PCE 318 (26–130 dB, A/C filtri) saglabā mērījumus un ļauj tos eksportēt darba vides vai ventilācijas trokšņu analīzei.' ),
					array( 'Vai šajā kategorijā ir drošības nauda?', 'Nē — visi šīs kategorijas instrumenti tiek iznomāti bez drošības naudas.' ),
				),
			),
			'ru' => array(
				'lead' => 'Аренда шумомера (PCE 318), люксметра (SK8202), стробоскопического тахометра (HoldPeak), гибких токовых клещей до 3000 А (Peakmeter PM2019A), осциллографа (Hanmatek CO601), лазерного дальномера и рефрактометра в Риге без залога.',
				'faqs' => array(
					array( 'Сколько стоит аренда шумомера, люксметра и тахометра в Риге?', 'Люксметр SK8202 — 7 € / 4 € без PVN; тахометр-стробоскоп HoldPeak, токовые клещи PM2019A и рефрактометр — 7 € / 3 €; шумомер PCE 318 — 18 € / 10 € без PVN. Всё без залога.' ),
					array( 'Пишет ли шумомер PCE 318 лог замеров?', 'Да, шумомер 2-го класса PCE 318 (26–130 дБ, фильтры A/C) записывает данные для анализа шума вентиляции и рабочих мест.' ),
					array( 'Нужен ли залог?', 'Нет, все приборы в этой категории сдаются без залога.' ),
				),
			),
			'en' => array(
				'lead' => 'Sound level meter (PCE 318), lux meter (SK8202), strobe tachometer (HoldPeak), flexible Rogowski clamp meter (Peakmeter PM2019A), oscilloscope (Hanmatek CO601), laser distance meter and refractometer rental in Riga with no deposit.',
				'faqs' => array(
					array( 'How much are sound, lux and tachometer rentals in Riga?', 'SK8202 lux meter is €7 / €4 excl. VAT; HoldPeak strobe tachometer, PM2019A clamp meter and refractometer are €7 / €3; PCE 318 sound meter is €18 / €10 excl. VAT. All with no deposit.' ),
					array( 'Does PCE 318 record noise logs?', 'Yes, PCE 318 Class 2 meter (26–130 dB, A/C weighting) logs readings for HVAC and workplace noise analysis.' ),
					array( 'Is a deposit required?', 'No — all instruments in this category are rented without a deposit.' ),
				),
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

/** FAQ и краткий блок для корневой страницы каталога (/noma/, /ru/arenda/, /en/rent/). */
function ivs_catalog_seo_faqs() {
	$l = ivs_lang();
	$all = array(
		'lv' => array(
			array( 'Cik maksā mērinstrumentu noma un instrumentu īre Rīgā?', 'Cenas sākas no 7 € bez PVN (8,47 € ar PVN) par pirmo dienu un 3 € (3,63 € ar PVN) par katru nākamo. Termokamera TOOLTOP — 15 € / 9 €, CO₂ mērītājs Testo 535 — 22 € / 14 €, balometrs Testo 420 — 65 € / 40 € bez PVN.' ),
			array( 'Kā notiek apmaksa un drošības nauda?', 'Apmaksa tiešsaistē ar Klix (karte, Apple Pay, Google Pay, internetbankas) vai ar karti / pārskaitījumu saņemot. Skaidrā naudā nepieņemam. Depozīts (15 %, maks. 200 €) attiecas tikai uz instrumentiem no 500 € vērtības.' ),
			array( 'Kur un kad var saņemt un atgriezt instrumentus?', 'Lastādijas ielā 32, Rīgā, katru dienu no 9:00 līdz 18:00 (ieskaitot brīvdienas). Atgriežot līdz 12:00, atgriešanas diena netiek skaitīta.' ),
		),
		'ru' => array(
			array( 'Сколько стоит аренда и прокат измерительных приборов в Риге?', 'Цены начинаются от 7 € без PVN (8,47 € с PVN) за первые сутки и 3 € (3,63 € с PVN) за каждые следующие. Тепловизор TOOLTOP — 15 € / 9 €, CO₂-метр Testo 535 — 22 € / 14 €, балометр Testo 420 — 65 € / 40 € без PVN.' ),
			array( 'Как оплатить аренду и нужен ли залог?', 'Онлайн через Klix (карта, Apple Pay, Google Pay, интернет-банки) или картой / переводом на месте; наличные не принимаются. Залог (15 %, макс. 200 €) вносится картой только для приборов стоимостью от 500 €.' ),
			array( 'Где и когда можно забрать и вернуть инструмент?', 'Lastādijas iela 32, Рига, ежедневно с 9:00 до 18:00 (включая выходные). При возврате до 12:00 день возврата не считается.' ),
		),
		'en' => array(
			array( 'How much does measuring instrument rental in Riga cost?', 'Prices start from €7 excl. VAT (€8.47 incl. VAT) for day 1 and €3 (€3.63 incl. VAT) each next day. TOOLTOP thermal camera is €15 / €9, Testo 535 CO₂ meter €22 / €14, Testo 420 flow hood €65 / €40 excl. VAT.' ),
			array( 'How do payment and deposit work?', 'Pay online via Klix (card, Apple Pay, Google Pay, Baltic banks) or by card / bank transfer at pick-up; cash is not accepted. A card deposit (15%, max €200) applies only to instruments worth €500+.' ),
			array( 'Where and when are instruments collected and returned?', 'At Lastādijas iela 32, Riga, every day 09:00–18:00 (weekends included). Returning by 12:00 does not count as an extra day.' ),
		),
	);
	return $all[ $l ] ?? $all['lv'];
}

function ivs_render_catalog_seo() {
	$faqs = ivs_catalog_seo_faqs();
	echo '<section class="card" style="margin-top:28px;padding:24px">';
	echo '<h2 style="margin-top:0">' . esc_html( ivs_t( 'Biežākie jautājumi par instrumentu īri Rīgā', 'Частые вопросы об аренде и прокате в Риге', 'Measuring instrument rental FAQ' ) ) . '</h2>';
	foreach ( $faqs as $qa ) {
		echo '<h3 style="margin:14px 0 4px;font-size:17px">' . esc_html( $qa[0] ) . '</h3><p class="mut" style="margin:0">' . esc_html( $qa[1] ) . '</p>';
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
	} elseif ( function_exists( 'is_post_type_archive' ) && is_post_type_archive( 'product' ) && ! is_tax() ) {
		$faq_pairs = ivs_catalog_seo_faqs();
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
