<?php
/**
 * Plugin Name: Ivancovs: HTML wrapper pages for top technical PDF guides (/guides/...)
 * Description: Lightweight standalone HTML wrappers and /guides/sitemap.xml for the top 5 indexed PDF documents. Intercepts before WordPress/Polylang with zero theme or Polylang leakage. Works on both dev.ivancovs.com (noindex,nofollow) and ivancovs.com (index,follow).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const IVS_GUIDES_LASTMOD = '2027-01-01';

/** Staging detection matching ivancovs-prihoda-router.php. */
function ivs_guides_is_staging() {
	$abspath = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( ABSPATH ) : str_replace( '\\', '/', ABSPATH );
	return false !== strpos( $abspath, '/dev.ivancovs.com/' );
}

/** Public origin without Polylang language prefixes. */
function ivs_guides_origin() {
	if ( ! ivs_guides_is_staging() ) {
		return 'https://ivancovs.com';
	}
	$host = strtolower( preg_replace( '/[^a-z0-9.\-:]/i', '', (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ) ); // phpcs:ignore
	return 'https://' . ( '' !== $host ? $host : 'dev.ivancovs.com' );
}

/** Safe HTML escaping that also works outside full WordPress bootstrap. */
function ivs_guides_esc( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Verified catalog of the top 5 technical PDF wrapper pages.
 * Every fact, author/publisher, page count, size, and TOC item is verified from the live PDF files.
 */
function ivs_guides_catalog() {
	return array(
		'din-en-1886-ahu-mechanical-performance' => array(
			'lang'             => 'en',
			'lang_tag'         => 'en-GB',
			'title'            => 'DIN EN 1886: AHU Mechanical Performance (PDF) | IVANCOVS',
			'h1'               => 'DIN EN 1886:1998 — Air Handling Units Mechanical Performance',
			'meta_description' => 'Download DIN EN 1886:1998-07 (29 pages, 865 KB PDF). Mechanical performance requirements and test methods for air handling units, plus AHU test instruments.',
			'lead'             => 'English version of European Standard EN 1886:1998 (German national status DIN EN 1886:1998-07), prepared by CEN/TC 156. Specifies mechanical performance requirements and test methods for air handling units.',
			'pdf_url'          => 'https://ivancovs.com/wp-content/uploads/2025/07/DIN-EN-1886-Air-handling-units-Mechanical-performance.pdf',
			'pdf_label'        => 'Download PDF (865 KB)',
			'pdf_size_bytes'   => 885686,
			'pages'            => 29,
			'pages_note'       => '29 PDF pages (27 EN pages)',
			'edition'          => 'May / July 1998',
			'doc_code'         => 'DIN EN 1886:1998-07 (ICS 91.140.30)',
			'publisher'        => 'CEN / DIN Deutsches Institut für Normung e.V.',
			'author_schema'    => array(
				'@type' => 'Organization',
				'name'  => 'CEN/TC 156 (European Committee for Standardization)',
			),
			'home_url'         => '/en/',
			'home_label'       => 'Home',
			'breadcrumb_label' => 'DIN EN 1886:1998',
			'summary_heading'  => 'What this document covers',
			'summary_items'    => array(
				'European Standard EN 1886:1998 approved by CEN on 1998-03-26 (German edition DIN EN 1886:1998-07, Ref. No. EN 1886:1998 E).',
				'Mechanical strength and ratings/performance of AHU components and sections.',
				'Casing air leakage and filter bypass leakage classification and testing.',
				'Thermal performance and acoustic insulation of AHU casings.',
				'Fire protection and mechanical safety requirements for air handling units.',
			),
			'meta_labels'      => array(
				'standard' => 'Reference',
				'issuer'   => 'Issued by',
				'edition'  => 'Edition',
				'pages'    => 'Length',
				'size'     => 'File size',
				'lang'     => 'Document language',
			),
			'doc_lang_label'   => 'English',
			'cta_heading'      => 'AHU Testing & Pressure Measurement Rental in Riga',
			'cta_text'         => 'Performing commissioning, casing pressure checks, or airflow verification on air handling units? Rent airflow and differential-pressure meters directly from IVANCOVS in Riga.',
			'cta_primary'      => array(
				'label' => 'Browse Rental Catalog →',
				'url'   => '/en/rent/',
			),
			'cta_links'        => array(
				array(
					'label' => 'Testo 440 dP',
					'url'   => '/en/instrument/testo-440-dp/',
					'note'  => 'Airflow & differential pressure',
				),
				array(
					'label' => 'Fluke 922',
					'url'   => '/en/instrument/fluke922/',
					'note'  => 'Airflow meter & micromanometer',
				),
				array(
					'label' => 'Pressure meters',
					'url'   => '/en/category/spiediens/',
					'note'  => 'Manometers & leakage checks',
				),
			),
		),
		'flaktwoods-k-factor' => array(
			'lang'             => 'en',
			'lang_tag'         => 'en-GB',
			'title'            => 'Fläkt Woods k-Factor Guide: Airflow Balancing | IVANCOVS',
			'h1'               => 'Fläkt Woods — Regulation of Air Flow & k-Factor Guide (4989)',
			'meta_description' => 'Download Fläkt Woods Regulation of Air Flow PDF (130 pp., 2.2 MB, 2007.03). k-factor formulas, error evaluation and tables for diffusers, valves and grilles.',
			'lead'             => 'Official Fläkt Woods airflow measurement and regulation handbook (publication 4989 GB 2007.03, March 2007). Covers differential-pressure k-factor calculations and product-by-product balancing tables across 130 pages.',
			'pdf_url'          => 'https://ivancovs.com/wp-content/uploads/2025/07/Flaktwoods-k-faktor.pdf',
			'pdf_label'        => 'Download PDF (2.2 MB)',
			'pdf_size_bytes'   => 2328832,
			'pages'            => 130,
			'pages_note'       => '130 pages',
			'edition'          => 'March 2007',
			'doc_code'         => 'Fläkt Woods 4989 GB 2007.03',
			'publisher'        => 'Fläkt Woods',
			'author_schema'    => array(
				'@type' => 'Organization',
				'name'  => 'Fläkt Woods',
			),
			'home_url'         => '/en/',
			'home_label'       => 'Home',
			'breadcrumb_label' => 'Fläkt Woods k-factor',
			'summary_heading'  => 'Contents verified in the PDF',
			'summary_items'    => array(
				'Core formulas on the cover: q = k · √Δpm (l/s) and q = 3.6 · k · √Δpm (m³/h), plus inverse Δpm calculation from target airflow.',
				'Measurement methods, definitions of symbols, error evaluation (with worked example), and air-density correction (pp. 7–9).',
				'Ceiling, swirl, nozzle, wall, displacement, and exhaust air diffusers (pp. 10–26), including ROKA/RPKA, VFKA, DYCB, DVHA, and HPKA series.',
				'Supply and exhaust air valves (NE, KE, KTS, KTI, NK, KK, KSO, GPDF, KGEA, VEF), natural ventilation, grilles, transfer grilles, HEPA diffusers, chilled beams, and Varimix units (pp. 27–129).',
			),
			'meta_labels'      => array(
				'standard' => 'Document code',
				'issuer'   => 'Publisher',
				'edition'  => 'Edition',
				'pages'    => 'Length',
				'size'     => 'File size',
				'lang'     => 'Document language',
			),
			'doc_lang_label'   => 'English',
			'cta_heading'      => 'Airflow Balancing & Instrument Rental in Riga',
			'cta_text'         => 'Balancing diffusers and valves by manufacturer k-factors takes a differential manometer or flow hood. Rent a Testo 420 or Fluke 922 in Riga — book only the days you need.',
			'cta_primary'      => array(
				'label' => 'Rent Balancing Instruments →',
				'url'   => '/en/rent/',
			),
			'cta_links'        => array(
				array(
					'label' => 'Testo 420',
					'url'   => '/en/instrument/testo-420/',
					'note'  => 'Flow hood for diffuser balancing',
				),
				array(
					'label' => 'Fluke 922',
					'url'   => '/en/instrument/fluke922/',
					'note'  => 'Δp & k-factor airflow meter',
				),
				array(
					'label' => 'Airflow meters',
					'url'   => '/en/category/gaisa-plusma-un-ventilacija/',
					'note'  => 'Full ventilation test category',
				),
			),
		),
		'lindab-k-factor' => array(
			'lang'             => 'lv',
			'lang_tag'         => 'lv-LV',
			'title'            => 'Lindab k-faktors un KSU vārsti (PDF) | IVANCOVS',
			'h1'               => 'Lindab Valves — montāžas instrukcija un k-faktori (t.sk. KSU 100)',
			'meta_description' => 'Lejupielādējiet Lindab Valves montāžas un k-faktoru PDF (33 lpp., 2.7 MB). Vārsti KSU 100–200 mm, KU, KVB, VRG, TAV — k-faktori D, B un T uzstādījumiem.',
			'lead'             => 'Lindab oficiālā montāžas un regulēšanas instrukcija (2020.05.06., 33 lpp.) ar pārskatu par difuzoriem un vārstiem, montāžas veidiem un k-faktoru tabulām, ieskaitot Lindab KSU 100, 125, 150, 160 un 200 mm.',
			'pdf_url'          => 'https://ivancovs.com/wp-content/uploads/2025/08/Lindab-k-faktor_2.pdf',
			'pdf_label'        => 'Lejupielādēt PDF (2.7 MB)',
			'pdf_size_bytes'   => 2799407,
			'pages'            => 33,
			'pages_note'       => '33 lpp.',
			'edition'          => '2020.05.06',
			'doc_code'         => 'Lindab Valves — Mounting instructions',
			'publisher'        => 'Lindab',
			'author_schema'    => array(
				'@type' => 'Organization',
				'name'  => 'Lindab',
			),
			'home_url'         => '/',
			'home_label'       => 'Sākums',
			'breadcrumb_label' => 'Lindab k-faktors',
			'summary_heading'  => 'Kas atrodams PDF dokumentā',
			'summary_items'    => array(
				'Difuzoru, vārstu un pārsegu pārskats: KSU, KU, KVB, VVTK, VTTB, SHH, VRFU, VRFM, VRR, VRGU, VRGL, VRGM, IL, KPT, KI, KIR un TAV.',
				'Skaidrojums, kad lietot atšķirīgos k-faktoru tipus: D (kanālā / Duct), B (90° līkumā / Bend 90°) un T (trejgabala pieslēgumā / T-piece).',
				'Atsevišķa sadaļa vārstam Lindab KSU diametriem Ø 100, 125, 150, 160 un 200 mm ar regulēšanas pozīcijas „a” [mm] un k-faktora tabulām.',
			),
			'meta_labels'      => array(
				'standard' => 'Dokuments',
				'issuer'   => 'Izdevējs',
				'edition'  => 'Redakcija',
				'pages'    => 'Apjoms',
				'size'     => 'Faila izmērs',
				'lang'     => 'Dokumenta valoda',
			),
			'doc_lang_label'   => 'Angļu (EN)',
			'cta_heading'      => 'Gaisa plūsmas mērījumi un mērinstrumentu noma Rīgā',
			'cta_text'         => 'Regulējot Lindab KSU un citus gaisa vārstus pēc k-faktora vai tiešās plūsmas, Rīgā varat iznomāt Testo 420, Testo 417 vai Fluke 922 ar rezervāciju tiešsaistē.',
			'cta_primary'      => array(
				'label' => 'Atvērt nomas katalogu →',
				'url'   => '/noma/',
			),
			'cta_links'        => array(
				array(
					'label' => 'Testo 420',
					'url'   => '/product/testo-420/',
					'note'  => 'Balometrs difuzoru mērīšanai',
				),
				array(
					'label' => 'Testo 417',
					'url'   => '/product/testo-417/',
					'note'  => 'Lāpstiņu anemometrs un piltuves',
				),
				array(
					'label' => 'Fluke 922',
					'url'   => '/product/fluke922/',
					'note'  => 'Spiediena starpība un k-faktors',
				),
			),
		),
		'selegovskis-heating-systems-calculation' => array(
			'lang'             => 'lv',
			'lang_tag'         => 'lv-LV',
			'title'            => 'R. Šeļegovskis: Apsildes sistēmu aprēķini | IVANCOVS',
			'h1'               => 'R. Šeļegovskis — Apsildes sistēmu elementu aprēķina metodika un piemēri',
			'meta_description' => 'LLU metodiskais līdzeklis (R. Šeļegovskis, 2008, 59 lpp., 704 KB PDF): katla jauda, hidrauliskais aprēķins, izplešanās un akumulācijas tvertnes shēma.',
			'lead'             => 'Latvijas Lauksaimniecības universitātes (LLU) Tehniskās fakultātes Lauksaimniecības Enerģētikas institūta metodiskais līdzeklis studiju priekšmetā „Siltumapgādes sistēmu projektēšana” (Jelgava, 2008, 59 lpp.).',
			'pdf_url'          => 'https://ivancovs.com/wp-content/uploads/2025/07/R.Selegovskis-Apsildes-sistemu-element-aprekina-metodika-un-piemeri.pdf',
			'pdf_label'        => 'Lejupielādēt PDF (704 KB)',
			'pdf_size_bytes'   => 721111,
			'pages'            => 59,
			'pages_note'       => '59 lpp.',
			'edition'          => 'Jelgava, 2008',
			'doc_code'         => 'LLU metodiskais līdzeklis',
			'publisher'        => 'Latvijas Lauksaimniecības universitāte (LLU)',
			'author_schema'    => array(
				'@type' => 'Person',
				'name'  => 'Raimunds Šeļegovskis',
			),
			'home_url'         => '/',
			'home_label'       => 'Sākums',
			'breadcrumb_label' => 'Šeļegovskis — apsildes aprēķini',
			'summary_heading'  => 'Saturs un galvenās nodaļas (pēc PDF satura rādītāja)',
			'summary_items'    => array(
				'Ūdens centrālapsildes sistēmas ar sildķermeņiem un apsildes katla jaudas izvēle (7.–18. lpp.).',
				'Telpas siltuma zudumu un sildķermeņu jaudas aprēķina piemēri (19.–26. lpp.).',
				'Hidrauliskais aprēķins: cirkulācijas sūkņa parametri, cauruļvadi pēc īpatnējiem spiediena zudumiem un regulēšanas vārstu koeficients (27.–39. lpp.).',
				'Termiskās kompensācijas elementi caurulēm (40.–41. lpp.) un slēgtas izplešanās tvertnes tilpuma aprēķins (42.–44. lpp.).',
				'Akumulācijas tvertnes izvēle, tilpuma aprēķins (VAT = 50·P un precīzā metodika) un elementārā pieslēguma shēma ar trīsceļu vārstu un termovārstu (45.–48. lpp., 9. att.).',
			),
			'meta_labels'      => array(
				'standard' => 'Veids',
				'issuer'   => 'Iestāde / Autors',
				'edition'  => 'Izdevums',
				'pages'    => 'Apjoms',
				'size'     => 'Faila izmērs',
				'lang'     => 'Dokumenta valoda',
			),
			'doc_lang_label'   => 'Latviešu (LV)',
			'cta_heading'      => 'Apkures sistēmu diagnostika, cauruļvadu mērījumi un noma',
			'cta_text'         => 'Pārbaudāt plūsmu vai siltuma zudumus apkures un akumulācijas sistēmā? Rīgā nomā pieejams ultraskaņas plūsmas mērītājs TUF-3000L un termokamera TOOLTOP.',
			'cta_primary'      => array(
				'label' => 'Atvērt nomas katalogu →',
				'url'   => '/noma/',
			),
			'cta_links'        => array(
				array(
					'label' => 'TUF-3000L',
					'url'   => '/product/tuf-3000l-heat-water-flowmeter/',
					'note'  => 'Ultraskaņas siltuma/ūdens plūsmas mērītājs',
				),
				array(
					'label' => 'TOOLTOP termokamera',
					'url'   => '/product/tooltop/',
					'note'  => 'Termogrāfija un energoaudits',
				),
				array(
					'label' => 'Apkures audita komplekti',
					'url'   => '/product-category/apkure-aukstums-un-siltums/',
					'note'  => 'Gatavi komplekti uzdevumiem',
				),
			),
		),
		'tekstilnye-sistemy-raspredeleniya-vozduha' => array(
			'lang'             => 'ru',
			'lang_tag'         => 'ru-RU',
			'title'            => 'Текстильные системы распределения воздуха | IVANCOVS',
			'h1'               => 'Текстильные системы распределения воздуха (обзор PDF)',
			'meta_description' => 'PDF-обзор «Текстильные системы распределения воздуха» (6 стр., 170 КБ): способы раздачи, рабочие параметры, мембранные каналы и расчёт Prihoda за 24 ч.',
			'lead'             => 'Технический обзор (6 стр., июль 2012) о принципах работы текстильных воздуховодов и воздухораспределителей для систем вентиляции, кондиционирования и холодоснабжения — альтернативы металлическим воздуховодам.',
			'pdf_url'          => 'https://ivancovs.com/wp-content/uploads/2025/07/%D0%A2%D0%B5%D0%BA%D1%81%D1%82%D0%B8%D0%BB%D1%8C%D0%BD%D1%8B%D0%B5-%D1%81%D0%B8%D1%81%D1%82%D0%B5%D0%BC%D1%8B-%D1%80%D0%B0%D1%81%D0%BF%D1%80%D0%B5%D0%B4%D0%B5%D0%BB%D0%B5%D0%BD%D0%B8%D1%8F-%D0%B2%D0%BE%D0%B7%D0%B4%D1%83%D1%85%D0%B01.pdf',
			'pdf_label'        => 'Скачать PDF (170 КБ)',
			'pdf_size_bytes'   => 173864,
			'pages'            => 6,
			'pages_note'       => '6 стр.',
			'edition'          => 'Июль 2012',
			'doc_code'         => 'Обзорная публикация (Prihoda)',
			'publisher'        => 'IVANCOVS / Prihoda публикация',
			'author_schema'    => array(
				'@type' => 'Person',
				'name'  => 'Dmitrijs Ivancovs',
			),
			'home_url'         => '/ru/tkanevye-vozduhovody/',
			'home_label'       => 'Тканевые воздуховоды',
			'breadcrumb_label' => 'Текстильные системы (PDF)',
			'summary_heading'  => 'Основные тезисы из документа',
			'summary_items'    => array(
				'Способы раздачи воздуха: воздухопроницаемая ткань, лазерная микроперфорация и перфорация, текстильные сопла и открытый конец (диаметры Ø 100–2000 мм).',
				'Проектные параметры из обзора: рекомендуемая скорость на входе 5–8 м/с (до 10 м/с в промышленности, макс. 12 м/с), рабочее давление 30–500 Па (на разрыв до 2000 Па).',
				'Особенности эксплуатации: секции по 5–10 м на молниях, крепление на тросах или профилях, температура подачи до +280 °C в зависимости от ткани.',
				'Изолированные и мембранные воздуховоды для переключения режимов отопления и кондиционирования, стирка в промышленной машине и дезинфекция.',
				'Преимущества, ограничения (индивидуальный расчёт официальными дистрибьюторами) и сферы применения: пищепром, склады, бассейны, цеха, офисы, мероприятия.',
			),
			'meta_labels'      => array(
				'standard' => 'Материал',
				'issuer'   => 'Подготовил',
				'edition'  => 'Дата файла',
				'pages'    => 'Объём',
				'size'     => 'Размер файла',
				'lang'     => 'Язык документа',
			),
			'doc_lang_label'   => 'Русский (RU)',
			'cta_heading'      => 'Тканевые воздуховоды Prihoda и бесплатный расчёт Air Tailor 2',
			'cta_text'         => 'Прикиньте диаметр и ориентир бюджета в онлайн-калькуляторе или пришлите параметры объекта на бесплатный расчёт в Air Tailor 2 за 24 ч.',
			'cta_primary'      => array(
				'label' => 'Тканевые воздуховоды Prihoda →',
				'url'   => '/ru/tkanevye-vozduhovody/',
			),
			'cta_links'        => array(
				array(
					'label' => 'Калькулятор воздуховодов',
					'url'   => '/ru/tkanevye-vozduhovody/kalkulyator-vozduhovodov/',
					'note'  => 'Предварительный расчёт диаметра и бюджета',
				),
				array(
					'label' => 'Заказать расчёт Air Tailor 2',
					'url'   => '/ru/tkanevye-vozduhovody/zakazat/',
					'note'  => 'Бесплатный подбор под объект',
				),
				array(
					'label' => 'Проектировщикам',
					'url'   => '/ru/tkanevye-vozduhovody/proektirovshchikam/',
					'note'  => 'Исходные данные и BIM/CAD',
				),
			),
		),
	);
}

/** Generate XML sitemap for all 5 wrapper pages. */
function ivs_guides_render_sitemap( $origin ) {
	$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( array_keys( ivs_guides_catalog() ) as $slug ) {
		$loc  = rtrim( $origin, '/' ) . '/guides/' . $slug . '/';
		$xml .= "\t<url>\n";
		$xml .= "\t\t<loc>" . ivs_guides_esc( $loc ) . "</loc>\n";
		$xml .= "\t\t<lastmod>" . IVS_GUIDES_LASTMOD . "</lastmod>\n";
		$xml .= "\t</url>\n";
	}
	$xml .= '</urlset>' . "\n";
	return $xml;
}

/** Render a standalone, responsive engineering HTML wrapper page for a guide entry. */
function ivs_guides_render_html( $slug, array $g, $origin, $is_staging ) {
	$origin    = rtrim( $origin, '/' );
	$canonical = $origin . '/guides/' . $slug . '/';
	$robots    = $is_staging ? 'noindex,nofollow' : 'index,follow';
	$ui_lang   = $g['lang'];
	$labels_ui = array(
		'lv' => array( 'eyebrow' => 'Tehniskais PDF materiāls', 'meta_h' => 'Dokumenta dati', 'direct' => 'Tiešā saite uz oriģinālo failu', 'all_rights' => 'SIA "Delumix" (IVANCOVS), Lastādijas iela 32, Rīga, LV-1050' ),
		'ru' => array( 'eyebrow' => 'Технический PDF-материал', 'meta_h' => 'Сведения о документе', 'direct' => 'Прямая ссылка на исходный файл', 'all_rights' => 'SIA "Delumix" (IVANCOVS), Lastādijas iela 32, Rīga, LV-1050' ),
		'en' => array( 'eyebrow' => 'Technical PDF Reference', 'meta_h' => 'Document details', 'direct' => 'Direct link to original PDF file', 'all_rights' => 'SIA "Delumix" (IVANCOVS), Lastādijas iela 32, Rīga, LV-1050' ),
	);
	$ui        = $labels_ui[ $ui_lang ] ?? $labels_ui['en'];

	$size_mb = $g['pdf_size_bytes'] >= 1048576
		? number_format( $g['pdf_size_bytes'] / 1048576, 2, '.', '' ) . ' MB'
		: round( $g['pdf_size_bytes'] / 1024 ) . ' KB';

	$json_ld = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array(
				'@type'          => 'TechArticle',
				'@id'            => $canonical . '#article',
				'headline'       => $g['h1'],
				'description'    => $g['meta_description'],
				'inLanguage'     => $g['lang_tag'],
				'url'            => $canonical,
				'mainEntityOfPage' => $canonical,
				'dateModified'   => IVS_GUIDES_LASTMOD,
				'author'         => $g['author_schema'],
				'publisher'      => array(
					'@type' => 'Organization',
					'name'  => 'IVANCOVS',
					'url'   => 'https://ivancovs.com/',
				),
				'associatedMedia' => array(
					'@type'          => 'MediaObject',
					'contentUrl'     => $g['pdf_url'],
					'encodingFormat' => 'application/pdf',
					'contentSize'    => $size_mb,
				),
			),
			array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $canonical . '#breadcrumb',
				'itemListElement' => array(
					array(
						'@type'    => 'ListItem',
						'position' => 1,
						'name'     => $g['home_label'],
						'item'     => $origin . $g['home_url'],
					),
					array(
						'@type'    => 'ListItem',
						'position' => 2,
						'name'     => $g['breadcrumb_label'],
						'item'     => $canonical,
					),
				),
			),
		),
	);

	$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
	$schema_str = json_encode( $json_ld, $json_flags );

	$summary_li = '';
	foreach ( $g['summary_items'] as $item ) {
		$summary_li .= "\t\t\t\t<li>" . ivs_guides_esc( $item ) . "</li>\n";
	}

	$cta_cards = '';
	foreach ( $g['cta_links'] as $lnk ) {
		$href       = ( 0 === strpos( $lnk['url'], 'http' ) ) ? $lnk['url'] : $origin . $lnk['url'];
		$cta_cards .= "\t\t\t\t<a class=\"cta-item\" href=\"" . ivs_guides_esc( $href ) . "\">"
			. '<strong>' . ivs_guides_esc( $lnk['label'] ) . '</strong>'
			. '<span>' . ivs_guides_esc( $lnk['note'] ) . "</span></a>\n";
	}

	$primary_href = ( 0 === strpos( $g['cta_primary']['url'], 'http' ) ) ? $g['cta_primary']['url'] : $origin . $g['cta_primary']['url'];
	$home_href    = $origin . $g['home_url'];

	return '<!DOCTYPE html>
<html lang="' . ivs_guides_esc( $ui_lang ) . '">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>' . ivs_guides_esc( $g['title'] ) . '</title>
	<meta name="description" content="' . ivs_guides_esc( $g['meta_description'] ) . '" />
	<meta name="robots" content="' . ivs_guides_esc( $robots ) . '" />
	<link rel="canonical" href="' . ivs_guides_esc( $canonical ) . '" />
	<meta property="og:type" content="article" />
	<meta property="og:title" content="' . ivs_guides_esc( $g['title'] ) . '" />
	<meta property="og:description" content="' . ivs_guides_esc( $g['meta_description'] ) . '" />
	<meta property="og:url" content="' . ivs_guides_esc( $canonical ) . '" />
	<meta property="og:site_name" content="IVANCOVS" />
	<meta property="og:locale" content="' . ivs_guides_esc( str_replace( '-', '_', $g['lang_tag'] ) ) . '" />
	<script type="application/ld+json">' . $schema_str . '</script>
	<style>
		:root{
			color-scheme:light dark;
			--bg:#f4f6f9;
			--surface:#ffffff;
			--surface-alt:#eef2f6;
			--border:#d5dce4;
			--text:#121820;
			--muted:#4b5563;
			--accent:#0f4c81;
			--accent-hover:#0b3a63;
			--cta-bg:#f0f5fa;
			--cta-border:#bfd2e6;
		}
		@media(prefers-color-scheme:dark){
			:root{
				--bg:#0d1117;
				--surface:#161b22;
				--surface-alt:#1f2630;
				--border:#303846;
				--text:#e6edf3;
				--muted:#9aa6b5;
				--accent:#4ea1e8;
				--accent-hover:#73b7f0;
				--cta-bg:#132132;
				--cta-border:#2b4a6f;
			}
		}
		*{box-sizing:border-box}
		html,body{margin:0;padding:0;background:var(--bg);color:var(--text);font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;line-height:1.58;-webkit-font-smoothing:antialiased}
		a{color:var(--accent);text-decoration:none}
		a:hover{text-decoration:underline}
		.site-header{background:var(--surface);border-bottom:1px solid var(--border)}
		.wrap{max-width:980px;margin:0 auto;padding:0 20px}
		.header-inner{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0}
		.brand{font-weight:800;font-size:15px;letter-spacing:.08em;color:var(--text);text-decoration:none}
		.brand:hover{text-decoration:none;color:var(--accent)}
		.crumb{font-size:13px;color:var(--muted);display:flex;flex-wrap:wrap;gap:6px;align-items:center}
		.crumb a{color:var(--muted)}
		.crumb a:hover{color:var(--accent)}
		main{padding:28px 0 44px}
		.hero{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:28px;margin-bottom:20px}
		.eyebrow{display:inline-block;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--accent);background:var(--surface-alt);border:1px solid var(--border);border-radius:4px;padding:4px 9px;margin-bottom:14px}
		h1{margin:0 0 12px;font-size:clamp(22px,3.2vw,31px);line-height:1.22;font-weight:750;letter-spacing:-.015em}
		.lead{margin:0 0 22px;font-size:16px;color:var(--muted);max-width:74ch}
		.download-row{display:flex;flex-wrap:wrap;align-items:center;gap:14px}
		.btn-dl{display:inline-flex;align-items:center;gap:10px;padding:13px 22px;border-radius:6px;background:var(--accent);color:#fff !important;font-weight:650;font-size:15px;text-decoration:none !important;transition:background .15s ease}
		.btn-dl:hover{background:var(--accent-hover)}
		@media(prefers-color-scheme:dark){.btn-dl{color:#0b1220 !important}}
		.dl-note{font-size:13px;color:var(--muted);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}
		.grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(0,1fr);gap:20px;margin-bottom:20px}
		.card{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:22px 24px}
		.card h2{margin:0 0 14px;font-size:17px;font-weight:700;letter-spacing:-.01em}
		.summary{margin:0;padding-left:19px}
		.summary li{margin:0 0 9px;font-size:14.5px;color:var(--text)}
		.summary li:last-child{margin-bottom:0}
		dl.meta{margin:0;display:grid;grid-template-columns:1fr;gap:0}
		.meta-row{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid var(--border);font-size:13.5px}
		.meta-row:first-child{padding-top:2px}
		.meta-row:last-child{border-bottom:0;padding-bottom:0}
		dt{color:var(--muted);font-weight:500}
		dd{margin:0;font-weight:600;text-align:right;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12.5px}
		.cta{background:var(--cta-bg);border:1px solid var(--cta-border);border-radius:10px;padding:24px 26px}
		.cta h2{margin:0 0 8px;font-size:19px;font-weight:720}
		.cta p{margin:0 0 18px;font-size:14.5px;color:var(--muted);max-width:72ch}
		.cta-primary{display:inline-block;padding:10px 18px;border-radius:6px;background:var(--accent);color:#fff !important;font-weight:650;font-size:14px;text-decoration:none !important;margin-bottom:16px}
		.cta-primary:hover{background:var(--accent-hover)}
		@media(prefers-color-scheme:dark){.cta-primary{color:#0b1220 !important}}
		.cta-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
		.cta-item{display:flex;flex-direction:column;gap:4px;background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:13px 15px;color:var(--text);text-decoration:none !important;transition:border-color .15s ease}
		.cta-item:hover{border-color:var(--accent)}
		.cta-item strong{font-size:14px;color:var(--accent)}
		.cta-item span{font-size:12.5px;color:var(--muted)}
		footer{border-top:1px solid var(--border);background:var(--surface);padding:18px 0;font-size:12.5px;color:var(--muted)}
		.footer-inner{display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px}
		@media(max-width:780px){
			.grid{grid-template-columns:1fr}
			.cta-grid{grid-template-columns:1fr}
			.hero,.card,.cta{padding:18px 16px}
			main{padding:18px 0 32px}
			.meta-row{flex-direction:column;gap:2px}
			dd{text-align:left}
		}
	</style>
</head>
<body>
	<header class="site-header">
		<div class="wrap header-inner">
			<a class="brand" href="' . ivs_guides_esc( $home_href ) . '">IVANCOVS</a>
			<nav class="crumb" aria-label="Breadcrumb">
				<a href="' . ivs_guides_esc( $home_href ) . '">' . ivs_guides_esc( $g['home_label'] ) . '</a>
				<span aria-hidden="true">/</span>
				<span>' . ivs_guides_esc( $g['breadcrumb_label'] ) . '</span>
			</nav>
		</div>
	</header>
	<main>
		<div class="wrap">
			<section class="hero">
				<span class="eyebrow">' . ivs_guides_esc( $ui['eyebrow'] ) . '</span>
				<h1>' . ivs_guides_esc( $g['h1'] ) . '</h1>
				<p class="lead">' . ivs_guides_esc( $g['lead'] ) . '</p>
				<div class="download-row">
					<a class="btn-dl" href="' . ivs_guides_esc( $g['pdf_url'] ) . '" target="_blank" rel="noopener">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
						' . ivs_guides_esc( $g['pdf_label'] ) . '
					</a>
					<span class="dl-note">' . ivs_guides_esc( $ui['direct'] . ' · ' . $g['pages_note'] ) . '</span>
				</div>
			</section>
			<div class="grid">
				<section class="card">
					<h2>' . ivs_guides_esc( $g['summary_heading'] ) . '</h2>
					<ul class="summary">
' . $summary_li . '					</ul>
				</section>
				<aside class="card">
					<h2>' . ivs_guides_esc( $ui['meta_h'] ) . '</h2>
					<dl class="meta">
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['standard'] ) . '</dt><dd>' . ivs_guides_esc( $g['doc_code'] ) . '</dd></div>
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['issuer'] ) . '</dt><dd>' . ivs_guides_esc( $g['publisher'] ) . '</dd></div>
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['edition'] ) . '</dt><dd>' . ivs_guides_esc( $g['edition'] ) . '</dd></div>
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['pages'] ) . '</dt><dd>' . ivs_guides_esc( $g['pages_note'] ) . '</dd></div>
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['size'] ) . '</dt><dd>' . ivs_guides_esc( $size_mb ) . '</dd></div>
						<div class="meta-row"><dt>' . ivs_guides_esc( $g['meta_labels']['lang'] ) . '</dt><dd>' . ivs_guides_esc( $g['doc_lang_label'] ) . '</dd></div>
					</dl>
				</aside>
			</div>
			<section class="cta">
				<h2>' . ivs_guides_esc( $g['cta_heading'] ) . '</h2>
				<p>' . ivs_guides_esc( $g['cta_text'] ) . '</p>
				<a class="cta-primary" href="' . ivs_guides_esc( $primary_href ) . '">' . ivs_guides_esc( $g['cta_primary']['label'] ) . '</a>
				<div class="cta-grid">
' . $cta_cards . '				</div>
			</section>
		</div>
	</main>
	<footer>
		<div class="wrap footer-inner">
			<span>' . ivs_guides_esc( $ui['all_rights'] ) . '</span>
			<span><a href="' . ivs_guides_esc( $origin . '/guides/sitemap.xml' ) . '">sitemap.xml</a></span>
		</div>
	</footer>
</body>
</html>
';
}

/** Intercept /guides/... requests early before WordPress / Polylang routing. */
function ivs_guides_maybe_serve() {
	if ( defined( 'WP_ADMIN' ) || defined( 'DOING_AJAX' ) || defined( 'DOING_CRON' ) || defined( 'WP_CLI' ) ) {
		return;
	}
	if ( PHP_SAPI === 'cli' && ! defined( 'IVS_GUIDES_FORCE_SERVE' ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET'; // phpcs:ignore
	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || empty( $_SERVER['REQUEST_URI'] ) ) { // phpcs:ignore
		return;
	}
	$raw_path = (string) ( parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ?? '' ); // phpcs:ignore
	$path     = trim( rawurldecode( $raw_path ), '/' );
	if ( 0 !== strpos( $path, 'guides/' ) ) {
		return;
	}
	$sub        = substr( $path, strlen( 'guides/' ) );
	$origin     = ivs_guides_origin();
	$is_staging = ivs_guides_is_staging();

	if ( 'sitemap.xml' === $sub ) {
		http_response_code( 200 );
		if ( $is_staging ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
		} else {
			header( 'Cache-Control: public, max-age=3600' );
		}
		header( 'Content-Type: application/xml; charset=utf-8' );
		if ( 'GET' === $method ) {
			echo ivs_guides_render_sitemap( $origin ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		exit;
	}

	$catalog = ivs_guides_catalog();
	if ( ! isset( $catalog[ $sub ] ) ) {
		return;
	}

	// Enforce canonical trailing slash.
	if ( '/' !== substr( $raw_path, -1 ) ) {
		$qs  = (string) ( parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY ) ?? '' ); // phpcs:ignore
		$dst = $origin . '/guides/' . $sub . '/' . ( '' !== $qs ? '?' . $qs : '' );
		header( 'Location: ' . $dst, true, 301 );
		exit;
	}

	http_response_code( 200 );
	if ( $is_staging ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
	} else {
		header( 'Cache-Control: public, max-age=3600' );
	}
	header( 'Content-Type: text/html; charset=utf-8' );
	if ( 'GET' === $method ) {
		echo ivs_guides_render_html( $sub, $catalog[ $sub ], $origin, $is_staging ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	exit;
}
ivs_guides_maybe_serve();

/** Register /guides/sitemap.xml in the Yoast sitemap index. */
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'wpseo_sitemap_index', static function ( $xml ) {
		return $xml . '<sitemap><loc>' . ivs_guides_esc( ivs_guides_origin() . '/guides/sitemap.xml' ) . '</loc></sitemap>';
	} );
}
