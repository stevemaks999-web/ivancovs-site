<?php
/**
 * Контентное обогащение хабов (блог, обучение) и H1 + CTA для /merinstrumenti/.
 * Подключается из seo.php, поэтому работает в обеих темах (hazel и ivancovs).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Идентифицирует тип целевой страницы: 'merinstrumenti', 'blog', 'training' или ''. */
function ivs_hub_kind() {
	if ( is_admin() || ! is_page() ) {
		return '';
	}
	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) ) {
		return '';
	}
	$slug = (string) $post->post_name;
	$id   = (int) $post->ID;
	if ( 'merinstrumenti' === $slug || 2085 === $id ) {
		return 'merinstrumenti';
	}
	if ( in_array( $slug, array( 'blog-2', 'blog', 'the-blog' ), true ) || in_array( $id, array( 1814, 3094, 3095 ), true ) ) {
		return 'blog';
	}
	if ( in_array( $slug, array( 'apmacibas', 'obuchenie', 'training' ), true ) || in_array( $id, array( 2546, 3076, 3077 ), true ) ) {
		return 'training';
	}
	return '';
}

/** Локализованный адрес магазина / категории без зависимости от functions.php новой темы. */
function ivs_hub_shop_url( $lang = null ) {
	$l   = $lang ? $lang : ( function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv' );
	$map = array( 'lv' => '/noma/', 'ru' => '/ru/arenda/', 'en' => '/en/rent/' );
	return ivs_seo_fix_host( home_url( $map[ $l ] ?? '/noma/' ) );
}

function ivs_hub_cat_url( $slug, $lang = null ) {
	$l    = $lang ? $lang : ( function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv' );
	$pref = array( 'lv' => '/product-category/', 'ru' => '/ru/kategoriya/', 'en' => '/en/category/' );
	return ivs_seo_fix_host( home_url( ( $pref[ $l ] ?? '/product-category/' ) . trim( $slug, '/' ) . '/' ) );
}

function ivs_hub_home_url( $lang = null ) {
	$l   = $lang ? $lang : ( function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv' );
	$map = array( 'lv' => '/', 'ru' => '/ru/', 'en' => '/en/' );
	return ivs_seo_fix_host( home_url( $map[ $l ] ?? '/' ) );
}

/** Стили для карточек и блоков хабов (подключаются только на целевых страницах). */
add_action( 'wp_head', function () {
	if ( '' === ivs_hub_kind() ) {
		return;
	}
	?>
<style id="ivs-hub-css">
.ivs-hub{max-width:1120px;margin:0 auto;padding:28px 0 42px;color:#1f2937;font-size:15px;line-height:1.65;box-sizing:border-box}
.ivs-hub *{box-sizing:border-box}
.ivs-hub h2{margin:30px 0 12px;font-size:24px;line-height:1.3;font-weight:700;color:#111827}
.ivs-hub h3{margin:0 0 8px;font-size:18px;line-height:1.35;font-weight:700;color:#111827}
.ivs-hub p{margin:0 0 14px;color:#374151}
.ivs-hub-lead{background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:22px 24px;margin-bottom:24px}
.ivs-hub-lead h2{margin-top:0}
.ivs-hub-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin:14px 0 24px}
.ivs-hub-card{display:flex;flex-direction:column;justify-content:space-between;background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:18px 20px;transition:border-color .15s ease,box-shadow .15s ease}
.ivs-hub-card:hover{border-color:#2563eb;box-shadow:0 4px 14px rgba(37,99,235,.08)}
.ivs-hub-card p{margin:0 0 10px;font-size:14px;color:#4b5563}
.ivs-hub-card a.ivs-card-title{color:#111827;text-decoration:none;font-weight:700}
.ivs-hub-card a.ivs-card-title:hover{color:#1d4ed8}
.ivs-hub-meta{font-size:12px;font-weight:600;color:#1d4ed8;text-transform:uppercase;letter-spacing:.03em}
.ivs-hub-list{list-style:none !important;list-style-type:none !important;margin:12px 0 24px;padding:0 !important;display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:14px}
.ivs-hub-list li{list-style:none !important;list-style-type:none !important;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:15px 18px}
.ivs-hub-list li::before{content:none !important;display:none !important}
.ivs-hub-list a{font-weight:700;color:#111827;text-decoration:none}
.ivs-hub-list a:hover{color:#1d4ed8;text-decoration:underline}
.ivs-hub-list p{margin:6px 0 0;font-size:14px;color:#4b5563}
.ivs-hub-badge{display:inline-block;margin-left:6px;padding:1px 6px;border-radius:4px;background:#eef2ff;color:#1d4ed8;font-size:11px;font-weight:700;vertical-align:middle}
.ivs-hub-cta{background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:22px 24px;margin-top:26px}
.ivs-hub-cta h2{margin-top:0;font-size:21px}
.ivs-hub-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
.ivs-btn-primary{display:inline-block;padding:10px 18px;border-radius:6px;background:#1d4ed8;color:#fff !important;font-weight:600;text-decoration:none !important;font-size:14px}
.ivs-btn-primary:hover{background:#1e40af}
.ivs-btn-ghost{display:inline-block;padding:10px 16px;border-radius:6px;background:#fff;border:1px solid #cbd5e1;color:#111827 !important;font-weight:600;text-decoration:none !important;font-size:14px}
.ivs-btn-ghost:hover{border-color:#1d4ed8;color:#1d4ed8 !important}
.ivs-mer-head{max-width:900px;margin:26px auto 4px;padding:22px 24px;text-align:center;background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;box-sizing:border-box}
.ivs-mer-head h1{margin:0 0 10px !important;font-size:30px !important;line-height:1.25 !important;font-weight:700 !important;letter-spacing:normal !important;text-transform:none !important;color:#111827 !important;overflow-wrap:anywhere}
.ivs-mer-head p{margin:0 0 14px;font-size:15px;line-height:1.6;color:#374151}
@media(max-width:600px){
.ivs-hub{padding:18px 0 28px}
.ivs-hub-lead,.ivs-hub-cta,.ivs-mer-head{padding:16px}
.ivs-mer-head h1{font-size:22px !important;line-height:1.3 !important}
}
</style>
	<?php
}, 30 );

/** Шапка с уникальным H1 и переходом в актуальный каталог аренды для /merinstrumenti/. */
function ivs_hub_merinstrumenti_html() {
	$shop = ivs_hub_shop_url( 'lv' );
	$kits = ivs_hub_cat_url( 'komplekti', 'lv' );
	return '<div class="ivs-mer-head">'
		. '<h1>Mērinstrumenti — profesionālais darba aprīkojums</h1>'
		. '<p>Šeit apkopoti profesionālie mērinstrumenti (Testo, Fluke, Swema, PCE, Tooltop u.c.), ko ikdienā izmantojam ventilācijas regulēšanā, energoauditos un ēku diagnostikā. Tagad visi 42 instrumenti un 18 gatavi komplekti uzdevumiem ir pieejami tiešsaistes rezervācijai Rīgā ar skaidru cenu par pirmo un katru nākamo dienu (bez PVN un ar PVN) un tiešsaistes apmaksu caur Klix.</p>'
		. '<div class="ivs-hub-actions" style="justify-content:center">'
		. '<a class="ivs-btn-primary" href="' . esc_url( $shop ) . '">Atvērt nomas katalogu un rezervēt →</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $kits ) . '">Gatavi komplekti uzdevumiem</a>'
		. '</div></div>';
}

/** Локализованные метаданные 6 рубрик блога. */
function ivs_hub_blog_categories_meta() {
	return array(
		'ventilacija'    => array(
			'lv' => array( 'Ventilācija', 'Gaisa apmaiņas aprēķini, ISO 7730, K-faktora mērījumi, hermētiskums un ventilācijas darbība ēkās.' ),
			'ru' => array( 'Вентиляция (LV)', 'Расчёты воздухообмена, ISO 7730, метод K-фактора, герметичность и работа вентиляции в зданиях.' ),
			'en' => array( 'Ventilation (LV)', 'Airflow calculations, ISO 7730 comfort, k-factor method, duct tightness, and building ventilation.' ),
		),
		'regulesana'     => array(
			'lv' => array( 'Regulēšana', 'Ieregulēšanas programmas, metodes izvēle, balansēšanas posmi un K-faktora praktiskā piemērošana.' ),
			'ru' => array( 'Регулировка и наладка (LV)', 'Программы пусконаладки, выбор метода балансировки и практическое применение K-фактора.' ),
			'en' => array( 'Balancing & Commissioning (LV)', 'Commissioning programmes, balancing method selection, and practical k-factor airflow measurements.' ),
		),
		'serviss'        => array(
			'lv' => array( 'Serviss un diagnostika', 'Ventilācijas tīrīšana, IP aizsardzības klases, mikroklimata novērtēšana un ekspluatācijas pārbaudes.' ),
			'ru' => array( 'Сервис и диагностика (LV)', 'Очистка воздуховодов, классы защиты IP, оценка микроклимата и эксплуатационные проверки.' ),
			'en' => array( 'Service & Diagnostics (LV)', 'Duct cleaning, IP protection ratings, indoor climate assessment, and operational inspections.' ),
		),
		'montaza'        => array(
			'lv' => array( 'Montāža', 'Gaisa vadu hermētiskuma pārbaudes, iekārtu IP aizsardzība un kvalitātes kontrole būvobjektos.' ),
			'ru' => array( 'Монтаж (LV)', 'Испытания герметичности воздуховодов, степень защиты IP оборудования и контроль монтажа.' ),
			'en' => array( 'Installation (LV)', 'Ductwork airtightness testing, equipment IP ingress protection, and site quality checks.' ),
		),
		'projektesana'   => array(
			'lv' => array( 'Projektēšana', 'Sprādzienbīstamās vides (ATEX) prasības, iekārtu izvēle un projektēšanas risinājumi.' ),
			'ru' => array( 'Проектирование (LV)', 'Требования к взрывоопасным средам (ATEX), подбор оборудования и проектные решения.' ),
			'en' => array( 'Design & Engineering (LV)', 'Explosive atmosphere (ATEX) classification, equipment selection, and HVAC design basics.' ),
		),
		'kondicionesana' => array(
			'lv' => array( 'Kondicionēšana', 'Dzesēšanas slodžu aprēķini, logu insolācijas ietekme un dzesēšanas sistēmu analīze.' ),
			'ru' => array( 'Кондиционирование (LV)', 'Расчёт теплопритоков, инсоляция через окна и анализ систем кондиционирования.' ),
			'en' => array( 'Air Conditioning (LV)', 'Cooling load estimation, window solar gain examples, and air-conditioning sizing.' ),
		),
	);
}

/** Локализованные заголовки и краткие описания статей блога (по слагу), чтобы на каждом языке текст оставался чистым по языку. */
function ivs_hub_blog_posts_meta() {
	return array(
		'ieregulesanas-programma'    => array(
			'lang' => 'lv',
			'lv'   => array( 'Ieregulēšanas darbu programma', 'Kā plānot ventilācijas sistēmas ieregulēšanu pa posmiem: dokumentācija, sagatavošanās un mērījumu secība.' ),
			'ru'   => array( 'Программа пусконаладочных работ', 'Как поэтапно спланировать наладку вентиляции: подготовка, документация и порядок замеров.' ),
			'en'   => array( 'Ventilation balancing programme', 'How to plan ventilation commissioning step by step: preparation, documentation, and measurement sequence.' ),
		),
		'ieregulesanas-metodes-izvele' => array(
			'lang' => 'lv',
			'lv'   => array( 'Ieregulēšanas metodes izvēle', 'Proporcionālās, secīgās un citās praksē lietotās balansēšanas metodes salīdzinājums konkrētam objektam.' ),
			'ru'   => array( 'Выбор метода балансировки вентиляции', 'Сравнение пропорционального и других методов наладки воздушных сетей под задачи объекта.' ),
			'en'   => array( 'Choosing a ventilation balancing method', 'Comparing proportional and step-by-step balancing methods for commercial and residential duct networks.' ),
		),
		'hermetiskuma-parbaude'      => array(
			'lang' => 'lv',
			'lv'   => array( 'Gaisa vadu hermētiskuma pārbaude', 'Kā nosaka gaisa noplūdes kanālos, kādi spiediena testi tiek veikti un kāpēc hermētiskums ietekmē enerģijas patēriņu.' ),
			'ru'   => array( 'Проверка герметичности воздуховодов', 'Как проверяют утечки воздуха в каналах, классы плотности и влияние герметичности на энергоэффективность.' ),
			'en'   => array( 'Ductwork airtightness testing', 'How air leakage in ducts is tested, pressure classes, and why sealing directly affects fan energy use.' ),
		),
		'kanalu-tirisana'            => array(
			'lang' => 'lv',
			'lv'   => array( 'Ventilācijas tīrīšana', 'Kad nepieciešama gaisa vadu tīrīšana, kā pārbauda piesārņojumu un kā sagatavot sistēmu ekspluatācijai.' ),
			'ru'   => array( 'Очистка систем вентиляции', 'Когда требуется чистка воздуховодов, как оценивают загрязнение и готовят систему к работе.' ),
			'en'   => array( 'Ventilation duct cleaning', 'When duct cleaning is required, how contamination is inspected, and how systems are restored.' ),
		),
		'spradzienbistamiba'         => array(
			'lang' => 'lv',
			'lv'   => array( 'Sprādzienbīstamība un ATEX zonas', 'Sprādzienbīstamu gāzu un putekļu maisījumu klasifikācija, zonu dalījums un prasības ventilācijai.' ),
			'ru'   => array( 'Взрывоопасность и зоны ATEX', 'Классификация взрывоопасных газовых и пылевых сред, зонирование и требования к вентиляции.' ),
			'en'   => array( 'Explosion hazard & ATEX zoning', 'Classification of explosive gas and dust atmospheres, zone definitions, and ventilation requirements.' ),
		),
		'ip-klasifikacija'           => array(
			'lang' => 'lv',
			'lv'   => array( 'IP aizsardzības klasifikācija', 'Ko nozīmē IP kodu cipari elektrotehnikā un HVAC iekārtās: aizsardzība pret putekļiem un mitrumu.' ),
			'ru'   => array( 'Классификация защиты IP', 'Расшифровка цифр кода IP для электрооборудования и элементов ОВК: защита от пыли и влаги.' ),
			'en'   => array( 'IP ingress protection rating', 'What the two IP code digits mean for electrical and HVAC equipment exposed to dust and moisture.' ),
		),
		'logu-insolacijas-piemers'   => array(
			'lang' => 'lv',
			'lv'   => array( 'Logu insolācijas piemērs', 'Praktisks piemērs, kā saules radiācija caur stiklojumu ietekmē telpas dzesēšanas slodzi.' ),
			'ru'   => array( 'Пример расчёта инсоляции окон', 'Практический разбор того, как солнечная радиация через остекление влияет на нагрузку охлаждения.' ),
			'en'   => array( 'Window solar gain example', 'Practical calculation example showing how solar radiation through glazing drives room cooling loads.' ),
		),
		'izmerenie-metodom-k-faktor' => array(
			'lang' => 'ru',
			'lv'   => array( 'Gaisa plūsmas mērīšana ar K-faktora metodi', 'Kā aprēķina gaisa daudzumu uz difuzoriem un vārstiem pēc spiediena starpības un K-koeficienta.' ),
			'ru'   => array( 'Измерение расхода воздуха методом K-фактора', 'Как рассчитать расход воздуха на диффузорах и клапанах по перепаду давления и коэффициенту K.' ),
			'en'   => array( 'Airflow measurement by k-factor method', 'How to calculate airflow at diffusers and valves from differential pressure and manufacturer k-factors.' ),
		),
		'izmereniya-po-iso-7730'     => array(
			'lang' => 'ru',
			'lv'   => array( 'Termālā komforta mērījumi pēc ISO 7730', 'Kādi mikroklimata parametri (temperatūra, mitrums, gaisa kustība) nosaka komfortu darba telpās.' ),
			'ru'   => array( 'Про измерения микроклимата по ISO 7730', 'Какие параметры микроклимата измеряют для оценки теплового комфорта PMV/PPD в помещениях.' ),
			'en'   => array( 'Thermal comfort measurements per ISO 7730', 'Which indoor climate parameters are measured to evaluate PMV/PPD thermal comfort in workspaces.' ),
		),
		'aeracija'                   => array(
			'lang' => 'ru',
			'lv'   => array( 'Spiediena sadale daudzstāvu ēkās', 'Kāpēc augstceltnēs veidojas spiediena starpība un kā tā ietekmē ventilācijas līdzsvaru.' ),
			'ru'   => array( 'Распределение давлений в высотных зданиях', 'Почему в многоэтажных зданиях возникает гравитационный перепад давления и как он влияет на вентиляцию.' ),
			'en'   => array( 'Pressure distribution in high-rise buildings', 'How stack effect creates pressure differentials across floors and affects ventilation balance.' ),
		),
		'nosuce-dzivokli'            => array(
			'lang' => 'ru',
			'lv'   => array( 'Virtuves tvaika nosūcēja ietekme dzīvoklī', 'Kāpēc jaudīgs nosūcējs bez pieplūdes rada retinājumu un apgriež vilkmi dabiskajā ventilācijā.' ),
			'ru'   => array( 'Влияние кухонной вытяжки на вентиляцию в квартире', 'Почему мощная вытяжка без притока создаёт разрежение и опрокидывает естественную тягу.' ),
			'en'   => array( 'Kitchen hood impact on apartment ventilation', 'Why a high-flow exhaust hood without make-up air causes negative pressure and back-draughting.' ),
		),
	);
}

/** Рендер хаба блога для LV (/blog-2/), RU (/ru/blog/) и EN (/en/the-blog/). */
function ivs_hub_blog_html() {
	$lang = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
	$shop = ivs_hub_shop_url( $lang );
	$train = function_exists( 'ivs_page_url' ) ? ivs_page_url( 'apmacibas' ) : home_url( '/apmacibas/' );
	$useful = function_exists( 'ivs_page_url' ) ? ivs_page_url( 'noderigi' ) : home_url( '/noderigi/' );
	$home = ivs_hub_home_url( $lang );

	$copy = array(
		'lv' => array(
			'lead_h'   => 'Praktiskais HVAC un mērījumu blogs',
			'lead_p1'  => 'Šajā sadaļā apkopoti Mg.sc.ing. Dmitrija Ivancova tehniskie raksti un lauka novērojumi par ventilācijas sistēmu regulēšanu, gaisa plūsmas un spiediena mērījumiem, hermētiskuma pārbaudēm un iekštelpu mikroklimatu (25 gadu pieredze, būvekspertīzes sertifikāts Nr. 6-00205, būvuzraudzības sertifikāts Nr. 4-06068).',
			'lead_p2'  => 'Raksti noderēs HVAC inženieriem, ieregulēšanas speciālistiem, būvuzraugiem, projektu vadītājiem un ēku apsaimniekotājiem, kuri meklē konkrētas metodikas, normatīvu skaidrojumus un praktiskus aprēķinu piemērus.',
			'cats_h'   => 'Bloga rubrikas',
			'posts_h'  => 'Raksti latviešu valodā',
			'other_h'  => 'Tehniskie raksti krievu valodā',
			'count_s'  => 'raksti',
			'read'     => 'Lasīt rakstu →',
			'cta_h'    => 'Saistītie instrumenti un mācību materiāli',
			'cta_p'    => 'Rakstos aprakstītajiem mērījumiem Rīgā pieejami 42 profesionāli mērinstrumenti un 18 gatavi komplekti (anemometri, diferenciālie manometri, CO₂ analizatori, termokameras), kā arī sistemātiski mācību moduļi un normatīvo aktu pārskats.',
			'btn_rent' => 'Mērinstrumentu noma',
			'btn_trn'  => 'Apmācību moduļi',
			'btn_use'  => 'Normatīvi un standarti',
			'btn_srv'  => 'Pakalpojumi un kontakti',
		),
		'ru' => array(
			'lead_h'   => 'Инженерный блог по вентиляции, наладке и измерениям',
			'lead_p1'  => 'Здесь собраны практические статьи и разборы из полевой практики Mg.sc.ing. Дмитрия Иванцова по балансировке систем вентиляции, замерам расхода воздуха и перепада давления, испытаниям герметичности и диагностике микроклимата (25 лет опыта, сертификаты строительной экспертизы № 6-00205 и надзора № 4-06068).',
			'lead_p2'  => 'Материалы ориентированы на инженеров ОВК, наладчиков, строительных надзирателей, проектировщиков и управляющих зданиями, которым нужны рабочие методики, ссылки на нормы и понятные примеры расчётов.',
			'cats_h'   => 'Рубрики блога',
			'posts_h'  => 'Статьи на русском языке',
			'other_h'  => 'Технические статьи на латышском языке',
			'count_s'  => 'материалов',
			'read'     => 'Читать статью →',
			'cta_h'    => 'Приборы для замеров и база знаний',
			'cta_p'    => 'Для всех описанных в блоге измерений в Риге доступна аренда 42 профессиональных приборов и 18 готовых комплектов (анемометры, дифманометры, измерители CO₂, тепловизоры), а также раздел обучения и свод строительных нормативов.',
			'btn_rent' => 'Аренда приборов',
			'btn_trn'  => 'Раздел «Обучение»',
			'btn_use'  => 'Нормы и стандарты',
			'btn_srv'  => 'Услуги и контакты',
		),
		'en' => array(
			'lead_h'   => 'Practical HVAC Engineering & Measurement Blog',
			'lead_p1'  => 'This technical blog collects field articles and engineering notes by Mg.sc.ing. Dmitrijs Ivancovs covering ventilation balancing, airflow and differential pressure testing, duct airtightness, and indoor climate diagnostics (25 years of hands-on experience, Latvian construction expertise cert. no. 6-00205, supervision cert. no. 4-06068).',
			'lead_p2'  => 'Designed for HVAC engineers, commissioning technicians, site supervisors, building managers, and designers looking for proven field methods, standard references, and calculation examples.',
			'cats_h'   => 'Blog Topics & Categories',
			'posts_h'  => 'Technical Articles & Field Guides',
			'other_h'  => '',
			'count_s'  => 'articles',
			'read'     => 'Open article →',
			'cta_h'    => 'Rent the Instruments & Explore Training',
			'cta_p'    => 'Every measurement workflow covered in the blog is backed by our Riga rental fleet of 42 instruments and 18 task-specific kits (anemometers, manometers, CO₂ monitors, thermal cameras), alongside structured HVAC training modules and standards.',
			'btn_rent' => 'Instrument Rental Catalog',
			'btn_trn'  => 'HVAC Training Modules',
			'btn_use'  => 'Standards & Useful Info',
			'btn_srv'  => 'Services & Contacts',
		),
	);
	$c = $copy[ $lang ] ?? $copy['lv'];

	$out  = '<div class="ivs-hub">';
	$out .= '<div class="ivs-hub-lead"><h2>' . esc_html( $c['lead_h'] ) . '</h2>';
	$out .= '<p>' . esc_html( $c['lead_p1'] ) . '</p><p>' . esc_html( $c['lead_p2'] ) . '</p></div>';

	// Рубрики блога.
	$cats_meta = ivs_hub_blog_categories_meta();
	$cats      = get_categories( array( 'hide_empty' => true ) );
	$cat_cards = '';
	if ( ! is_wp_error( $cats ) ) {
		foreach ( $cats as $cat ) {
			if ( 'uncategorized' === $cat->slug || ! isset( $cats_meta[ $cat->slug ] ) ) {
				continue;
			}
			$cm   = $cats_meta[ $cat->slug ][ $lang ] ?? $cats_meta[ $cat->slug ]['lv'];
			$link = ivs_seo_fix_host( get_category_link( $cat ) );
			$cat_cards .= '<div class="ivs-hub-card">'
				. '<div><span class="ivs-hub-meta">' . (int) $cat->count . ' ' . esc_html( $c['count_s'] ) . '</span>'
				. '<h3><a class="ivs-card-title" href="' . esc_url( $link ) . '">' . esc_html( $cm[0] ) . '</a></h3>'
				. '<p>' . esc_html( $cm[1] ) . '</p></div>'
				. '<a href="' . esc_url( $link ) . '">' . esc_html( $c['read'] ) . '</a>'
				. '</div>';
		}
	}
	if ( $cat_cards ) {
		$out .= '<h2>' . esc_html( $c['cats_h'] ) . '</h2><div class="ivs-hub-grid">' . $cat_cards . '</div>';
	}

	// Статьи блога: запрашиваем без фильтра языка Polylang ('lang' => '').
	$posts_meta = ivs_hub_blog_posts_meta();
	$posts      = get_posts( array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'lang'           => '',
	) );

	$primary_items   = '';
	$secondary_items = '';
	foreach ( $posts as $p ) {
		$slug = (string) $p->post_name;
		$pm   = $posts_meta[ $slug ] ?? null;
		$plang = $pm ? $pm['lang'] : ( function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $p->ID ) : 'lv' );
		if ( ! $plang ) {
			$plang = 'lv';
		}
		$title = $pm && ! empty( $pm[ $lang ][0] ) ? $pm[ $lang ][0] : get_the_title( $p );
		$desc  = $pm && ! empty( $pm[ $lang ][1] ) ? $pm[ $lang ][1] : wp_trim_words( wp_strip_all_tags( $p->post_content ), 22 );
		$url   = ivs_seo_fix_host( get_permalink( $p ) );
		$badge = ( $lang !== $plang ) ? '<span class="ivs-hub-badge">' . esc_html( strtoupper( $plang ) ) . '</span>' : '';
		$li    = '<li><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' . $badge . '<p>' . esc_html( $desc ) . '</p></li>';

		if ( 'en' === $lang || $plang === $lang ) {
			$primary_items .= $li;
		} else {
			$secondary_items .= $li;
		}
	}

	if ( $primary_items ) {
		$out .= '<h2>' . esc_html( $c['posts_h'] ) . '</h2><ul class="ivs-hub-list">' . $primary_items . '</ul>';
	}
	if ( $secondary_items && $c['other_h'] ) {
		$out .= '<h2>' . esc_html( $c['other_h'] ) . '</h2><ul class="ivs-hub-list">' . $secondary_items . '</ul>';
	}

	$out .= '<div class="ivs-hub-cta"><h2>' . esc_html( $c['cta_h'] ) . '</h2><p>' . esc_html( $c['cta_p'] ) . '</p>'
		. '<div class="ivs-hub-actions">'
		. '<a class="ivs-btn-primary" href="' . esc_url( $shop ) . '">' . esc_html( $c['btn_rent'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $train ) . '">' . esc_html( $c['btn_trn'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $useful ) . '">' . esc_html( $c['btn_use'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $home . '#kontakti' ) . '">' . esc_html( $c['btn_srv'] ) . '</a>'
		. '</div></div></div>';

	return $out;
}

/** Модули обучения и их описания (8 разделов) на LV, RU, EN. */
function ivs_hub_training_modules() {
	return array(
		array(
			'slug' => 'apmacibas/komforts',
			'lv'   => array( 'Termālais komforts', 'Iekštelpu mikroklimata parametri, gaisa temperatūra, relatīvais mitrums, kustības ātrums un komforta vērtēšana praksē.' ),
			'ru'   => array( 'Тепловой комфорт', 'Параметры микроклимата в помещениях: температура, влажность, скорость воздуха и практическая оценка комфорта.' ),
			'en'   => array( 'Thermal comfort', 'Indoor climate parameters including operative temperature, humidity, air velocity, and practical comfort evaluation.' ),
		),
		array(
			'slug' => 'apmacibas/ventilacijas-sistemas',
			'lv'   => array( 'Ventilācijas sistēmas', 'Pieplūdes un nosūces shēmas, gaisa sadales principi, spiediena zonas un gaisa vadu tīklu uzbūve.' ),
			'ru'   => array( 'Вентиляционные системы', 'Приточные и вытяжные схемы, принципы воздухораспределения, зоны давления и устройство сетей воздуховодов.' ),
			'en'   => array( 'Ventilation systems', 'Supply and exhaust layouts, air distribution principles, pressure zones, and ductwork network design.' ),
		),
		array(
			'slug' => 'apmacibas/ventilacijas-iekartas',
			'lv'   => array( 'Ventilācijas iekārtas', 'Gaisa apstrādes agregāti, siltuma atgūšanas siltummaiņi, ventilatori, vārsti un automātikas mezgli.' ),
			'ru'   => array( 'Вентиляционное оборудование', 'Приточно-вытяжные установки, рекуператоры тепла, вентиляторы, клапаны и узлы автоматизации.' ),
			'en'   => array( 'Ventilation equipment', 'Air handling units, heat recovery exchangers, fans, balancing dampers, and control components.' ),
		),
		array(
			'slug' => 'apmacibas/gaisa-attirisana',
			'lv'   => array( 'Gaisa attīrīšana', 'Filtru klases un izvēle, putekļu daļiņu aizture, spiediena krituma kontrole un tīro telpu prasības.' ),
			'ru'   => array( 'Очистка воздуха', 'Классы и подбор фильтров, удержание частиц, контроль перепада давления и требования для чистых помещений.' ),
			'en'   => array( 'Air purification', 'Filter classes and selection, particle capture, pressure-drop monitoring, and cleanroom air requirements.' ),
		),
		array(
			'slug' => 'apmacibas/ventilacijas-parbaude',
			'lv'   => array( 'Ventilācijas pārbaude', 'Gaisa plūsmas un spiediena mērīšanas metodes, sistēmu ieregulēšana, protokoli un nodošana ekspluatācijā.' ),
			'ru'   => array( 'Проверка вентиляции', 'Методы замеров расхода и давления воздуха, балансировка сетей, протоколы и сдача систем в эксплуатацию.' ),
			'en'   => array( 'Ventilation testing', 'Airflow and pressure measurement methods, network balancing, test protocols, and system commissioning.' ),
		),
		array(
			'slug' => 'apmacibas/apkure',
			'lv'   => array( 'Apkure', 'Siltumapgādes un apkures sistēmu darbība, balansēšana, temperatūras režīmi un siltuma zudumu diagnostika.' ),
			'ru'   => array( 'Отопление', 'Работа и балансировка систем отопления, температурные графики и диагностика теплопотерь.' ),
			'en'   => array( 'Heating', 'Heating system operation, hydronic balancing, temperature schedules, and heat-loss diagnostics.' ),
		),
		array(
			'slug' => 'apmacibas/gaisa-kondicionesana',
			'lv'   => array( 'Gaisa kondicionēšana', 'Telpu dzesēšanas slodzes, aukstuma apgādes sistēmas, mitruma kondensācija un efektivitātes pārbaude.' ),
			'ru'   => array( 'Кондиционирование воздуха', 'Холодильные нагрузки, системы холодоснабжения, конденсация влаги и проверка эффективности охлаждения.' ),
			'en'   => array( 'Air conditioning', 'Cooling load fundamentals, chilled water and DX systems, dehumidification, and performance verification.' ),
		),
		array(
			'slug' => 'apmacibas/juridiskie-aspekti',
			'lv'   => array( 'Juridiskie aspekti', 'Latvijas būvnormatīvi (LBN), ES regulas, higiēnas prasības un obligātā dokumentācija ēku nodošanā.' ),
			'ru'   => array( 'Юридические аспекты', 'Латвийские строительные нормативы (LBN), регламенты ЕС, гигиенические нормы и обязательная документация.' ),
			'en'   => array( 'Legal aspects', 'Latvian building regulations (LBN), EU directives, indoor hygiene standards, and statutory handover documentation.' ),
		),
	);
}

/** Рендер хаба обучения для LV (/apmacibas/), RU (/ru/obuchenie/) и EN (/en/training/). */
function ivs_hub_training_html() {
	$lang   = function_exists( 'ivs_lang' ) ? ivs_lang() : 'lv';
	$shop   = ivs_hub_shop_url( $lang );
	$cat_af = ivs_hub_cat_url( 'gaisa-plusma-un-ventilacija', $lang );
	$cat_pr = ivs_hub_cat_url( 'spiediens', $lang );
	$useful = function_exists( 'ivs_page_url' ) ? ivs_page_url( 'noderigi' ) : home_url( '/noderigi/' );
	$blog   = function_exists( 'ivs_page_url' ) ? ivs_page_url( 'blog-2' ) : home_url( '/blog-2/' );

	$copy = array(
		'lv' => array(
			'lead_h'   => 'HVAC sistēmu un mērījumu mācību programma',
			'lead_p1'  => 'Šī sadaļa apkopo 8 strukturētus mācību moduļus par ēku iekšējo klimatu, ventilāciju, apkuri, kondicionēšanu un regulējošajiem normatīviem. Saturu sagatavojis Mg.sc.ing. Dmitrijs Ivancovs, balstoties 25 gadu inženierpraksē (būvekspertīzes sertifikāts Nr. 6-00205, būvuzraudzības sertifikāts Nr. 4-06068).',
			'lead_p2'  => 'Moduļi ir noderīgi HVAC montāžas speciālistiem, ieregulētājiem, būvuzraugiem, projektētājiem, ēku pārvaldniekiem un nozares studentiem — gan teorijas sakārtošanai, gan sagatavojoties praktiskiem mērījumiem objektā.',
			'mods_h'   => '8 mācību tēmas',
			'open'     => 'Atvērt moduli →',
			'cta_h'    => 'No teorijas pie praktiskiem mērījumiem',
			'cta_p'    => 'Visiem apmācībās aplūkotajiem pārbaudes darbiem Rīgā varat iznomāt kalibrētus anemometrus, spiediena mērītājus, CO₂ analizatorus un termokameras, kā arī izmantot normatīvu sarakstu un tehnisko blogu.',
			'btn_rent' => 'Mērinstrumentu noma (42 ierīces)',
			'btn_af'   => 'Gaisa plūsmas mērītāji',
			'btn_pr'   => 'Spiediena un difmanometri',
			'btn_use'  => 'Noderīgi standarti',
			'btn_blog' => 'Tehniskais blogs',
		),
		'ru' => array(
			'lead_h'   => 'Учебная программа по системам ОВК и измерениям',
			'lead_p1'  => 'В этом разделе собраны 8 последовательных модулей по микроклимату зданий, вентиляции, отоплению, кондиционированию и нормативным требованиям. Материалы подготовил Mg.sc.ing. Дмитрий Иванцов на основе 25-летней практики пусконаладки и экспертиз (сертификаты № 6-00205 и № 4-06068).',
			'lead_p2'  => 'Раздел полезен монтажникам и наладчикам ОВК, строительным надзирателям, проектировщикам, управляющим объектами и студентам профильных специальностей для системной подготовки к замерам и приёмке систем.',
			'mods_h'   => '8 учебных тем',
			'open'     => 'Открыть тему →',
			'cta_h'    => 'От теории к практическим измерениям',
			'cta_p'    => 'Для всех проверок, описанных в учебных темах, в Риге доступна аренда 42 профессиональных приборов и 18 комплектов (анемометры, дифманометры, анализаторы CO₂, тепловизоры), а также свод стандартов и технический блог.',
			'btn_rent' => 'Каталог аренды приборов',
			'btn_af'   => 'Анемометры и поток воздуха',
			'btn_pr'   => 'Манометры и давление',
			'btn_use'  => 'Стандарты и нормы',
			'btn_blog' => 'Инженерный блог',
		),
		'en' => array(
			'lead_h'   => 'HVAC Engineering & Measurement Training Hub',
			'lead_p1'  => 'This hub brings together 8 structured modules covering indoor climate, ventilation systems, equipment, air purification, testing, heating, cooling, and statutory building regulations. Curated by Mg.sc.ing. Dmitrijs Ivancovs from 25 years of field commissioning and auditing experience (BIS certs no. 6-00205 and 4-06068).',
			'lead_p2'  => 'Built for HVAC technicians, balancing engineers, site supervisors, designers, facility managers, and engineering students looking to connect building physics theory with real-world site testing.',
			'mods_h'   => '8 Training Modules',
			'open'     => 'Open module →',
			'cta_h'    => 'Connect Theory with Field Measurements',
			'cta_p'    => 'Rent calibrated anemometers, differential manometers, CO₂ monitors, and thermal cameras in Riga for the testing procedures covered in these modules, or browse Latvian/EU standards and technical blog notes.',
			'btn_rent' => 'Instrument Rental Catalog',
			'btn_af'   => 'Airflow & Ventilation Meters',
			'btn_pr'   => 'Pressure & Manometers',
			'btn_use'  => 'Standards & Useful Info',
			'btn_blog' => 'Technical Blog',
		),
	);
	$c = $copy[ $lang ] ?? $copy['lv'];

	$out  = '<div class="ivs-hub">';
	$out .= '<div class="ivs-hub-lead"><h2>' . esc_html( $c['lead_h'] ) . '</h2>';
	$out .= '<p>' . esc_html( $c['lead_p1'] ) . '</p><p>' . esc_html( $c['lead_p2'] ) . '</p></div>';
	$out .= '<h2>' . esc_html( $c['mods_h'] ) . '</h2><div class="ivs-hub-grid">';

	foreach ( ivs_hub_training_modules() as $i => $m ) {
		$url = function_exists( 'ivs_page_url' ) ? ivs_seo_fix_host( ivs_page_url( $m['slug'] ) ) : ivs_seo_fix_host( home_url( '/' . $m['slug'] . '/' ) );
		$txt = $m[ $lang ] ?? $m['lv'];
		$num = sprintf( '%02d', $i + 1 );
		$out .= '<div class="ivs-hub-card">'
			. '<div><span class="ivs-hub-meta">' . esc_html( $num ) . '</span>'
			. '<h3><a class="ivs-card-title" href="' . esc_url( $url ) . '">' . esc_html( $txt[0] ) . '</a></h3>'
			. '<p>' . esc_html( $txt[1] ) . '</p></div>'
			. '<a href="' . esc_url( $url ) . '">' . esc_html( $c['open'] ) . '</a>'
			. '</div>';
	}

	$out .= '</div><div class="ivs-hub-cta"><h2>' . esc_html( $c['cta_h'] ) . '</h2><p>' . esc_html( $c['cta_p'] ) . '</p>'
		. '<div class="ivs-hub-actions">'
		. '<a class="ivs-btn-primary" href="' . esc_url( $shop ) . '">' . esc_html( $c['btn_rent'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $cat_af ) . '">' . esc_html( $c['btn_af'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $cat_pr ) . '">' . esc_html( $c['btn_pr'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $useful ) . '">' . esc_html( $c['btn_use'] ) . '</a>'
		. '<a class="ivs-btn-ghost" href="' . esc_url( $blog ) . '">' . esc_html( $c['btn_blog'] ) . '</a>'
		. '</div></div></div>';

	return $out;
}

/** Подставляет контент хабов и H1 для /merinstrumenti/ прямо в контейнер страницы (устойчиво к особенностям шаблона Hazel). */
function ivs_hub_filter_html( $html ) {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $html;
	}
	$kind = ivs_hub_kind();
	if ( '' === $kind ) {
		return $html;
	}
	if ( false !== strpos( $html, 'class="ivs-hub"' ) || false !== strpos( $html, 'class="ivs-mer-head"' ) ) {
		return $html;
	}
	$qid = (int) get_queried_object_id();
	if ( ! $qid ) {
		return $html;
	}
	$open_pat = '/(<section\b[^>]*\bid=["\']section-' . $qid . '["\'][^>]*>\s*<div\b[^>]*\bclass=["\'][^"\']*\bcontainer\b[^"\']*["\'][^>]*>)/is';

	if ( 'merinstrumenti' === $kind ) {
		$ins = "\n" . ivs_hub_merinstrumenti_html();
		return (string) preg_replace_callback( $open_pat, static function ( $m ) use ( $ins ) {
			return $m[1] . $ins;
		}, $html, 1 );
	}
	if ( 'blog' === $kind ) {
		$ins = "\n" . ivs_hub_blog_html();
		return (string) preg_replace_callback( $open_pat, static function ( $m ) use ( $ins ) {
			return $m[1] . $ins;
		}, $html, 1 );
	}
	if ( 'training' === $kind ) {
		$hub = ivs_hub_training_html();
		$out = preg_replace_callback(
			'/(<section\b[^>]*\bid=["\']section-' . $qid . '["\'][^>]*>\s*<div\b[^>]*\bclass=["\'][^"\']*\bcontainer\b[^"\']*["\'][^>]*>\s*)<section\b[^>]*\bclass=["\'][^"\']*\bwpb-content-wrapper\b[^"\']*["\'][^>]*>.*?<\/section>/is',
			static function ( $m ) use ( $hub ) {
				return $m[1] . $hub;
			},
			$html,
			1,
			$cnt
		);
		if ( $cnt > 0 && is_string( $out ) ) {
			return $out;
		}
		return (string) preg_replace_callback( $open_pat, static function ( $m ) use ( $hub ) {
			return $m[1] . "\n" . $hub;
		}, $html, 1 );
	}
	return $html;
}
