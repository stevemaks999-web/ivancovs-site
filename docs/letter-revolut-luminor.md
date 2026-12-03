# Письма в Revolut и Luminor: залог на карте (блокировка суммы)

Цель: узнать, можно ли на сайте ivancovs.com блокировать залог на карте клиента (предавторизация, authorize only) без списания и потом снять блок или списать часть суммы.

---

## 1. Revolut Business (Merchant)

**Кому:** Revolut Business, поддержка / отдел Merchant (через чат в приложении Revolut Business или business-support@revolut.com, уточнить)

### Latviešu / English (отправлять EN, Revolut лучше отвечает по-английски)

**Subject:** Revolut Merchant: card pre-authorisation (hold) for rental deposits, WooCommerce, Latvia

Hello,

We are SIA "Delumix" (reg. no. 40203480127, Riga, Latvia). We rent out tools and measuring devices through our WooCommerce website ivancovs.com (languages: LV, RU, EN; 46 devices and 20 kits; individuals and companies).

We would like to accept online card payments and also place a security deposit hold on the customer's card (from 15% of the device value, up to EUR 200). The hold must be released after the device is returned, or partly/fully captured if the device is damaged.

Please confirm:
1. Is "Authorize Only" (manual capture) available for our Latvian Merchant account, and is it allowed for equipment rental (MCC / risk category)?
2. For how many days can a hold be kept before it expires? Can we have 14-30 days?
3. Can we capture only part of the held amount and release the rest?
4. Can one order have two operations: a normal payment for the rental and a separate hold for the deposit? Or do you recommend a separate order for the deposit?
5. Fees: card payment rate (EEA and non-EEA cards), fee for authorisation without capture, chargeback fee, settlement time.
6. Is the Revolut Gateway for WooCommerce plugin supported for Latvian accounts, and does it work with our multilingual setup?
7. Which documents do you need from us to activate the Merchant account?

Thank you and best regards,
Dmitrijs Ivancovs
SIA "Delumix"
+371 2555 32 44 · dmitrijs@ivancovs.com

### Русская версия (для вас, смысл тот же)

Здравствуйте! Мы SIA "Delumix" (рег. № 40203480127, Рига). Сдаём в аренду инструменты и приборы через сайт ivancovs.com (WooCommerce, LV/RU/EN, 46 приборов и 20 комплектов, физлица и юрлица).

Хотим принимать оплату картой и блокировать залог на карте клиента (от 15% стоимости прибора, не больше 200 €). После возврата прибора блок снимается, при повреждении списывается часть или вся сумма.

Просим подтвердить:
1. Есть ли «Authorize Only» (ручное списание) для латвийского Merchant-аккаунта и разрешено ли оно для аренды оборудования.
2. На сколько дней держится блок до истечения (нужно 14-30 дней).
3. Можно ли списать только часть заблокированной суммы, а остаток освободить.
4. Можно ли в одном заказе сделать обычный платёж за аренду и отдельный блок под залог, или лучше отдельный заказ на залог.
5. Комиссии: за карты EEA и не-EEA, за авторизацию без списания, чарджбэк, срок зачисления.
6. Работает ли плагин Revolut Gateway for WooCommerce для латвийских аккаунтов.
7. Какие документы нужны для активации Merchant.

---

## 2. Luminor

**Кому:** Luminor Bank AS Latvijas filiāle, отдел e-commerce / приём платежей картами (адрес уточнить у менеджера банка или на luminor.lv, раздел E-Commerce Gateway)

### Latviešu versija (отправлять её)

**Tēma:** Pieteikums E-Commerce Gateway: kartes pirmsautorizācija (summas rezervēšana) drošības depozītam, ivancovs.com

Labdien!

SIA “Delumix” (reģ. nr. 40203480127, PVN nr. LV40203480127, Lastādijas iela 32, Rīga, LV-1050) nodarbojas ar instrumentu un ierīču nomu Latvijā (46 ierīces un 20 gatavi komplekti; klienti — fiziskas un juridiskas personas). Mājaslapa ivancovs.com ir uz WordPress/WooCommerce platformas, valodas — latviešu, krievu, angļu.

Vēlamies pieslēgt Luminor E-Commerce Gateway un lūdzam skaidrot:
1. Vai e-komercijas pakalpojumā ir pieejama kartes **pirmsautorizācija** (summas rezervēšana bez ieturēšanas) drošības depozītam (no 15% no ierīces vērtības, līdz 200 €), ar vēlāku ieturēšanu pilnībā, daļēji vai rezervācijas atbrīvošanu?
2. Cik dienas var turēt rezervāciju? Zinām, ka nomas uzņēmumiem Luminor noteikumos ir 25 kalendārās dienas, vai tas attiecas arī uz interneta veikalu?
3. Vai mūsu darbības veids (instrumentu noma) ir atļauts šim pakalpojumam, un vai pirmsautorizācija būs pieejama bez papildu nosacījumiem?
4. Vai ir gatavs spraudnis WooCommerce un tehniskā dokumentācija (API, testa vide, testa kartes)?
5. Komisijas maksas (par maksājumu, par pirmsautorizāciju, strīda/chargeback maksa), norēķinu termiņš un vai tiks prasīts drošības depozīts no mūsu puses.
6. Nepieciešamo dokumentu saraksts un prasības mājaslapai (noteikumi, privātuma politika, atgriešanas noteikumi, rekvizīti).

Papildu informācija: mūsu pašreizējais banku partneris Citadele neatļāva depozīta rezervēšanu kartē, tāpēc meklējam risinājumu citā bankā.

Paldies un ar cieņu,
Dmitrijs Ivancovs
SIA “Delumix”
+371 2555 32 44 · dmitrijs@ivancovs.com

### Русская версия (для вас, смысл тот же)

Здравствуйте! SIA “Delumix” сдаёт в аренду инструменты и приборы в Латвии (46 приборов, 20 комплектов). Сайт ivancovs.com на WooCommerce, языки LV/RU/EN.

Хотим подключить Luminor E-Commerce Gateway. Просим уточнить:
1. Есть ли предавторизация карты (блок суммы без списания) для залога (от 15% стоимости прибора, до 200 €) с последующим полным или частичным списанием или снятием блока.
2. Срок блока. В правилах Luminor для прокатных компаний указано 25 календарных дней, действует ли это для интернет-магазина.
3. Разрешён ли наш вид деятельности (аренда инструментов) для этой услуги.
4. Есть ли плагин для WooCommerce и техдокументация (API, тестовая среда, тестовые карты).
5. Комиссии (платёж, предавторизация, чарджбэк), срок зачисления, потребуется ли обеспечение от нас.
6. Список документов и требований к сайту.

Дополнительно: Citadele не разрешил блок залога на карте, поэтому ищем решение в другом банке.

---

## Что сделать после отправки

- Записать дату отправки и ответы в PLAN.md (раздел «Залог / Банк»).
- Сравнить ответы по: срок блока, частичное списание, комиссия, наличие плагина WooCommerce.
- Если подойдёт только Revolut или Stripe: счёт Citadele остаётся основным, подключается отдельный Merchant.
