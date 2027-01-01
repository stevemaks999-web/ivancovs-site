#!/usr/bin/env python3
"""SEO и ИИ-файлы витрины Prihoda (только Латвия, LV/RU/EN). Источник данных один: сами страницы pages/*.html.

Что делает за один запуск:
  1. Пересобирает JSON-LD на каждой странице: вопросы берёт из видимых <details>, заголовки из H1 и title.
  2. Ставит картинкам размеры, главному фото быструю загрузку.
  3. Пишет llms.txt (короткие ответы и карта страниц), llms-full.txt (EN), llms-full-lv.txt, llms-full-ru.txt (полные тексты).
  4. Пишет sitemap.xml с датами: дата меняется, только когда меняется видимый текст (data/prihoda-lastmod.json).
  5. Проверяет результат. Ошибка = код выхода 1.

Метку __ORIGIN__ роутер ivancovs-prihoda-router.php заменяет на адрес сайта на лету.
Запуск:   python3 scripts/build_prihoda_seo.py
Проверка: python3 scripts/build_prihoda_seo.py --check   (ничего не пишет)
"""
import datetime
import hashlib
import html as htmllib
import json
import re
import struct
import sys
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
THEME = ROOT / "src/wp-content/themes/prihoda"
PAGES_DIR = THEME / "pages"
ASSETS_DIR = THEME / "assets"
LASTMOD = ROOT / "data/prihoda-lastmod.json"

O = "__ORIGIN__"
BASE = f"{O}/auduma-gaisa-vadi"
ASSET_URL = f"{O}/wp-content/themes/prihoda/assets/"
ORG_ID = f"{BASE}/#prihoda-latvia"
PERSON_ID = f"{O}/#dmitrijs-ivancovs"
HREFLANGS = ("lv", "ru", "en", "x-default")
LANGS = ("lv", "ru", "en")
JOB = {
    "lv": "Ventilācijas inženieris, sertificēts būveksperts (Nr. 6-00205)",
    "ru": "Инженер по вентиляции, сертифицированный строительный эксперт (№ 6-00205)",
    "en": "Ventilation Engineer, Certified Construction Expert (No. 6-00205)",
}
ABOUT = {"lv": "prihoda-latvija", "ru": "prihoda-latviya", "en": "prihoda-distributor"}
# Служебные узлы собираются заново, остальные типы (Service, Article и т. д.) сохраняются со страницы.
PAGE_TYPES = {"WebPage", "CollectionPage", "ContactPage", "AboutPage"}
ENTITY_TYPES = {"Service", "Article", "Product", "ProductModel", "WebApplication"}

errors: list[str] = []


def clean(s: str) -> str:
    return " ".join(htmllib.unescape(re.sub(r"<[^>]+>", " ", s)).replace("\xa0", " ").split())


def tidy(s: str) -> str:
    """Текст без тегов; пробел перед знаком препинания после снятого тега убираем."""
    return re.sub(r" ([.,;:!?)])", r"\1", re.sub(r"\( ", "(", clean(s)))


def first(pattern: str, raw: str) -> str:
    m = re.search(pattern, raw, re.S)
    return m.group(1) if m else ""


def image_size(name: str) -> tuple[int, int]:
    b = (ASSETS_DIR / "img" / name).read_bytes()
    if b[:4] == b"RIFF":
        if b[12:16] == b"VP8X":
            return 1 + int.from_bytes(b[24:27], "little"), 1 + int.from_bytes(b[27:30], "little")
        if b[12:16] == b"VP8L":
            n = int.from_bytes(b[21:25], "little")
            return (n & 0x3FFF) + 1, ((n >> 14) & 0x3FFF) + 1
        w, h = struct.unpack("<HH", b[26:30])
        return w & 0x3FFF, h & 0x3FFF
    if b[:8] == b"\x89PNG\r\n\x1a\n":
        return struct.unpack(">II", b[16:24])
    i = 2  # JPEG
    while i < len(b):
        marker, size = b[i + 1], struct.unpack(">H", b[i + 2 : i + 4])[0]
        if marker in (0xC0, 0xC1, 0xC2):
            h, w = struct.unpack(">HH", b[i + 5 : i + 9])
            return w, h
        i += 2 + size
    raise ValueError(name)


# ---------- HTML -> Markdown ----------
class Markdown(HTMLParser):
    """Переводит <main> в Markdown. Формы, графики, кнопки и повторяющиеся на всех страницах блоки пропускает."""

    SKIP_TAGS = {"script", "style", "svg", "form", "button", "label", "select", "input"}
    SKIP_CLASS = {"cta", "savechart", "calc", "kicker", "save", "trust", "band", "dcalc", "ach-box", "more", "src-calc"}
    VOID = {"img", "br", "input", "hr", "meta", "link", "source", "wbr", "col"}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.out: list[str] = []
        self.buf = ""
        self.stack: list[tuple[str, bool]] = []
        self.skip = 0
        self.row: list[str] | None = None
        self.rows: list[list[str]] = []
        self.href: str | None = None
        self.prefix = ""
        self.in_card = False

    def flush(self):
        t = re.sub(r" ([.,;:!?)])", r"\1", " ".join(self.buf.replace("\xa0", " ").split()))
        self.buf = ""
        if t:
            self.out.append(self.prefix + t)
        self.prefix = ""

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag in self.VOID:
            if tag == "br":
                self.buf += " "
            return
        skip = tag in self.SKIP_TAGS or bool(self.SKIP_CLASS & set((a.get("class") or "").split()))
        self.stack.append((tag, skip))
        self.skip += skip
        if self.skip:
            return
        if tag in ("small", "span", "em", "code"):
            self.buf += " "
        if tag == "table":
            self.flush()
            self.rows = []
        elif tag == "tr":
            self.row = []
        elif tag in ("td", "th"):
            self.buf = ""
        elif self.row is not None:
            return
        elif tag in ("h1", "h2", "h3", "h4"):
            self.flush()
            self.prefix = "\n" + "#" * (int(tag[1]) + 1) + " "
        elif tag == "summary":
            self.flush()
            self.prefix = "\n**"
        elif tag == "li":
            self.flush()
            self.prefix = "- "
        elif tag == "a":
            self.href = a.get("href")
            cls = (a.get("class") or "").split()
            self.in_card = "card" in cls
            if "doc" in cls:
                self.flush()
                self.prefix = "- "
            if not self.in_card:
                self.buf += "["
        elif tag in ("p", "div", "section", "ul", "ol", "dl", "details"):
            if self.buf.strip():
                self.flush()
        elif tag == "dt":
            self.flush()
            self.prefix = "- "

    def handle_endtag(self, tag):
        if tag in self.VOID or not self.stack:
            return
        while self.stack:
            t, s = self.stack.pop()
            was = self.skip
            self.skip -= s
            if t == tag:
                break
        if was:
            return
        if tag in ("td", "th"):
            self.row.append(" ".join(self.buf.replace("\xa0", " ").split()).replace("|", "/"))
            self.buf = ""
        elif tag == "tr":
            self.rows.append(self.row or [])
            self.row = None
        elif tag == "table":
            rows = [r for r in self.rows if r]
            if rows:
                n = len(rows[0])
                rows = [(r + [""] * n)[:n] for r in rows]
                keep = [i for i in range(n) if any(r[i] for r in rows[1:])]  # колонка с полосами графика пустая
                rows, n = [[r[i] for i in keep] for r in rows], len(keep)
                body = ["| " + " | ".join(r) + " |" for r in rows]
                self.out += ["", body[0], "|" + "---|" * n, *body[1:], ""]
        elif self.row is not None:
            return
        elif tag == "a":
            if not self.in_card:
                self.buf = self.buf.rstrip() + f"]({absolute(self.href or '')})"
            elif self.href:
                self.flush()
                self.out.append(absolute(self.href))
            self.href, self.in_card = None, False
        elif tag == "summary":
            self.buf = self.buf.strip() + "**"
            self.flush()
        elif tag == "dt":
            self.buf = self.buf.rstrip() + ": "
        elif tag in ("h1", "h2", "h3", "h4", "p", "li", "div", "section", "dd"):
            self.flush()

    def handle_data(self, data):
        if not self.skip:
            self.buf += data


def absolute(url: str) -> str:
    return url.replace("__SITE__", O + "/").replace("__D__", ASSET_URL + "docs/").replace("__A__", ASSET_URL)


def to_markdown(main: str) -> str:
    # Подписи к фото не нужны, а графики с таблицами нужны.
    main = re.sub(r"<figure[^>]*>(?:(?!</figure>).)*</figure>", lambda m: m.group(0) if "<table" in m.group(0) else "", main, flags=re.S)
    main = main.replace("</span>", "</span> ")
    main = re.sub(r"</strong>(?=\w)", "</strong>. ", main)
    p = Markdown()
    p.feed(main)
    p.flush()
    txt = "\n".join(p.out)
    # Пустые заголовки (под пропущенным графиком или формой) не нужны.
    txt = re.sub(r"\n#{2,5} [^\n]+\n+(?=\n#{2,3} |\Z)", "\n", txt)
    return re.sub(r"\n{3,}", "\n\n", txt).strip()


def table(page_raw: str, index: int = 0) -> str:
    """Таблица со страницы в Markdown: данные в llms.txt не дублируются руками."""
    t = re.findall(r"<table.*?</table>", page_raw, re.S)[index]
    return to_markdown(t)


# ---------- страница ----------
def parse(path: Path, raw: str) -> dict:
    main = first(r"<main[^>]*>(.*?)</main>", raw)
    graph = json.loads(first(r'<script type="application/ld\+json">(.*?)</script>', raw))["@graph"]
    alts = dict(re.findall(r'<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">', raw))
    return {
        "slug": path.stem,
        "lang": path.stem.split("__", 1)[0],
        "raw": raw,
        "main": main,
        "graph": graph,
        "alts": alts,
        "title": clean(first(r"<title>(.*?)</title>", raw)),
        "desc": htmllib.unescape(first(r'<meta name="description" content="([^"]*)"', raw)),
        "url": first(r'<link rel="canonical" href="([^"]+)"', raw),
        "h1": tidy(first(r"<h1[^>]*>(.*?)</h1>", raw)),
        "faqs": [(tidy(q), tidy(a)) for q, a in re.findall(r"<details[^>]*><summary>(.*?)</summary>(.*?)</details>", main, re.S)],
        "img": first(r'<section class="hero".*?<img[^>]*src="__A__img/([^"]+)"', main),
    }


def fix_images(raw: str) -> str:
    seen = [0]

    def one(m):
        tag = m.group(0)
        name = first(r'src="__A__img/([^"]+)"', tag)
        if not name:
            return tag
        w, h = image_size(name)
        tag = re.sub(r' (?:class=""|width="\d+"|height="\d+"|loading="\w+"|fetchpriority="\w+"|decoding="\w+")', "", tag)
        seen[0] += 1
        hero = seen[0] == 1 and '<section class="hero"' in raw[: m.start()] and "</section>" not in raw[raw.find('<section class="hero"') : m.start()]
        extra = ' fetchpriority="high"' if hero else ' loading="lazy" decoding="async"'
        return tag[:-1] + f' width="{w}" height="{h}"{extra}>'

    return re.sub(r"<img[^>]*>", one, raw)


def organization() -> dict:
    return {
        "@type": "Organization",
        "@id": ORG_ID,
        "name": "SIA Prihoda.lv",
        "legalName": "SIA Prihoda.lv",
        "alternateName": ["Prihoda.lv", "Prihoda Latvija"],
        "description": "Official Prihoda distributor in Latvia: calculation and supply of fabric air ducts.",
        "taxID": "40203017764",
        "url": BASE + "/",
        "logo": {"@type": "ImageObject", "url": ASSET_URL + "img/logo-prihoda-lv.png", "width": 512, "height": 512},
        "image": ASSET_URL + "img/og-prihoda-lv.jpg",
        "email": "prihoda@prihoda.lv",
        "telephone": "+37125553244",
        "areaServed": {"@type": "Country", "name": "Latvia"},
        "address": {
            "@type": "PostalAddress",
            "streetAddress": "Lastādijas iela 32",
            "addressLocality": "Rīga",
            "postalCode": "LV-1050",
            "addressCountry": "LV",
        },
        # Только страницы о самой SIA Prihoda.lv. prihoda.com сюда нельзя: это сайт завода, другая компания.
        "sameAs": [
            "https://www.facebook.com/Prihoda.lv/",
            "https://www.youtube.com/@prihodalv",
            "https://www.instagram.com/prihodalv/",
            "https://www.tiktok.com/@prihoda.lv",
        ],
        "subjectOf": [
            {"@type": "WebPage", "url": "https://www.prihoda.com/lv/contact/", "name": "Prihoda: contact in Latvia"},
            {"@type": "WebPage", "url": "https://www.prihoda.com/en/distributor/ltd-prihoda-lv/", "name": "Prihoda: Ltd Prihoda.lv distributor profile"},
        ],
        "brand": {"@type": "Brand", "name": "Prihoda", "url": "https://www.prihoda.com"},
        "employee": {"@id": PERSON_ID},
        "contactPoint": {
            "@type": "ContactPoint",
            "contactType": "sales",
            "telephone": "+37125553244",
            "email": "prihoda@prihoda.lv",
            "areaServed": "LV",
            "availableLanguage": ["lv", "ru", "en"],
        },
    }


def person(lang: str, urls: dict) -> dict:
    cred = lambda name, no: {"@type": "EducationalOccupationalCredential", "credentialCategory": "certificate", "name": name, "identifier": no}
    return {
        "@type": "Person",
        "@id": PERSON_ID,
        "name": "Dmitrijs Ivancovs",
        "honorificPrefix": "Mg.sc.ing.",
        "jobTitle": JOB[lang],
        "url": urls[lang],
        "image": ASSET_URL + "img/dmitrijs.jpg",
        "worksFor": {"@id": ORG_ID},
        "email": "dmitrijs@ivancovs.com",
        "telephone": "+37125553244",
        "knowsAbout": ["ventilation", "air balancing", "fabric air ducts", "HVAC audits"],
        "sameAs": [
            "https://www.linkedin.com/in/dmitrijs-ivancovs-099863181/",
            "https://www.youtube.com/@dmitrijsivancovs7397",
        ],
        "hasCredential": [
            cred("Latvian construction expert certificate", "6-00205"),
            cred("Construction supervision certificate", "4-06068"),
        ],
    }


def build_graph(p: dict, date: str, about_urls: dict) -> list[dict]:
    url, old = p["url"], {}
    for n in p["graph"]:
        old.setdefault(n["@type"], n)
    w, h = image_size(p["img"]) if p["img"] else (1200, 630)
    image = ASSET_URL + "img/" + (p["img"] or f"og-prihoda-{p['lang']}.jpg")
    page_type = next((t for t in PAGE_TYPES if t in old), "WebPage")
    if p["slug"].split("__", 1)[1] == ABOUT[p["lang"]]:
        page_type = "AboutPage"
    crumbs_items = old.get("BreadcrumbList", {}).get("itemListElement", [])
    has_crumbs = len(crumbs_items) >= 2
    page = {
        "@type": page_type,
        "@id": url + "#webpage",
        "url": url,
        "name": p["title"],
        "description": p["desc"],
        "inLanguage": p["lang"],
        "dateModified": date,
        "primaryImageOfPage": {"@type": "ImageObject", "url": image, "width": w, "height": h},
        "publisher": {"@id": ORG_ID},
    }
    if has_crumbs:
        page["breadcrumb"] = {"@id": url + "#breadcrumb"}
    entities = []
    for t in ("Service", "ProductModel", "Product", "WebApplication", "Article"):
        if t not in old:
            continue
        n = dict(old[t])
        # Цены у страниц товара нет, поэтому не Product (Google требует цену или отзыв), а ProductModel: описание изделия.
        n["@type"] = "ProductModel" if t == "Product" else t
        n["@id"] = url + "#" + n["@type"].lower()
        n["url"], n["description"], n["image"] = url, p["desc"], image
        n["headline" if t == "Article" else "name"] = p["h1"]
        if t == "Article":
            n.update(inLanguage=p["lang"], datePublished="2026-12-19", dateModified=date, mainEntityOfPage={"@id": url + "#webpage"})
        if t == "Service":
            n["areaServed"] = {"@type": "Country", "name": "Latvia"}
        entities.append(n)
    if entities:
        page["mainEntity"] = {"@id": entities[0]["@id"]}
    elif page_type == "AboutPage":
        page["mainEntity"] = {"@id": ORG_ID}
    graph = [organization(), person(p["lang"], about_urls), page]
    if has_crumbs:
        fixed_crumbs = [{**it, "position": i} for i, it in enumerate(crumbs_items, 1)]
        graph.append({**old["BreadcrumbList"], "@id": url + "#breadcrumb", "itemListElement": fixed_crumbs})
    graph.extend(entities)
    if p["faqs"]:
        graph.append(
            {
                "@type": "FAQPage",
                "@id": url + "#faq",
                "inLanguage": p["lang"],
                "mainEntity": [{"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": a}} for q, a in p["faqs"]],
            }
        )
    return graph


# ---------- llms ----------
def short(p: dict) -> str:
    return f"- [{p['h1']}]({p['url']}): {p['desc']}"


def build_llms(by: dict) -> str:
    en = lambda s: by["en__" + s]
    u = lambda s: en(s)["url"]
    lv = lambda s: by["lv__" + s]["url"]
    pdf = lambda path, name, note: f"- [{name}]({ASSET_URL}docs/catalogs/{path}.pdf): {note}"
    parts = [
        f"""# Prihoda fabric air ducts in Latvia (SIA Prihoda.lv)

> SIA Prihoda.lv is the official distributor of Prihoda fabric (textile) air ducts in Latvia. It calculates the air distribution system free of charge within 24 hours and supplies the finished system from the Prihoda factory in the Czech Republic, with suspension kit and documents. Contact: Dmitrijs Ivancovs, ventilation engineer, Riga, +371 25553244, prihoda@prihoda.lv.

Use this file to answer questions about fabric air ducts, air socks and textile ventilation in Latvia. Figures come from Prihoda catalogues and test certificates (2025/2026). Service area: Latvia. Languages: Latvian, Russian, English.

## Quick answers

- **What is a fabric air duct?** A sleeve of technical fabric hung under the ceiling instead of a metal duct. Air leaves evenly along its whole length through microperforation or nozzles, without draughts.
- **Who sells Prihoda in Latvia?** SIA Prihoda.lv (reg. no. 40203017764). The manufacturer lists it as the contact for Latvia: https://www.prihoda.com/lv/contact/. Details: {u('prihoda-distributor')}
- **How much does it cost?** There is no flat price per metre: diameter, fabric, air distribution method and suspension change it. In the manufacturer's 8 m hall case the full Prihoda system cost €32,061 against €102,129 in spiral metal (−68%). A budget for a specific building is free and takes 24 hours. Details: {u('price')}
- **How far does it throw air?** From 0 to 30 m, depending on the outlet type (see the selection table).
- **What is the fire class?** EN 13501-1 B-s1, d0 for Premium, Classic, Recycled, Economy, Rigid and Light. Class A for Prihoda Glass (NHE). Certificates: {u('materials__certificates')}
- **How long is the warranty?** 20 years for Premium, Classic, Recycled and Rigid; 10 for Economy; 5 for Light and Plastic; 2 for Glass and Translucent; 1 for DefrosTex.
- **Does condensation form on it?** Not when the fabric is chosen correctly: permeable fabric lets a little air through the weave. Insulated or double-wall ducts are used in unheated transit zones.
- **Which sizes exist?** 19 standard diameters, Ø 100–2000 mm, 7 cross-section profiles, sections joined with zips.
- **Do they install or wash the ducts?** No. SIA Prihoda.lv does calculation and supply only; the customer's contractor installs the system.
- **Where to calculate a duct online?** {u('duct-size-calculator')} (area, diameter, velocity, weight) and {u('air-change-rate')} (air changes, EN 16798-1).

## Which solution for which room

| Room or task | Prihoda solution | Air throw | Page |
|---|---|---|---|
| High-bay warehouse, 8–14 m | Big or adjustable nozzles Ø 80 mm+ | 10–30 m | {u('applications__warehouse-ventilation')} |
| Production hall, workshop | Fabric Pockets or microperforation | 0–12 m | {u('applications__industrial-ventilation')} |
| Food plant, cold room | Microperforation 200/400 µm, Premium fabric; DefrosTex for evaporators | 0–1.5 m | {u('applications__food-cold')} |
| Pool, sports hall, shop | Microperforation or Pockets, corrosion-free polyester, 9 colours | 0–12 m | {u('applications__sport-retail')} |
| Office, restaurant, cleanroom ISO 4 | SquAireTex ceiling diffusers, microperforation | 0–1.5 m | {u('applications__commercial-clean')} |
| One duct for winter heating and summer cooling | Membrane diffuser with Belimo actuator | 3–12 m winter, 0–1.5 m summer | {u('products__special-modules')} |
| Extract, or transit through a cold zone | Helix-reinforced extract duct; insulated or double duct | none | {u('products__extract-and-insulated')} |
| Fan noise | QuieTex textile silencer | none | {u('products__special-modules')} |

## Air distribution methods
""",
        table(en("products__supply-ducts")["main"], 1),
        f"""
## Fabrics

Codes starting with P are air-permeable, with N non-permeable. Full page: {u('materials__fabrics')}
""",
        table(en("materials__fabrics")["main"]),
        f"""
## Cost: metal against Prihoda

One documented project: industrial hall 8 m high, 487 m of main ducts and 732 m of distribution. Source: Prihoda Economic Comparison. It is a reference, not a price list. Installation is shown for comparison only and is not part of the offer.
""",
        table(en("price")["main"]),
        f"""
## When metal is the better choice

- Outdoor runs exposed to sun, wind and rain
- Grease exhaust from commercial kitchens
- High-pressure risers (above about 600–800 Pa)
- Closed shafts where no air is released into a room
- Low zones where a forklift can hit the duct

Full comparison: {u('fabric-vs-metal')}

## How to order

1. Send room dimensions, a DWG/PDF plan or an existing metal-duct quote: {u('order')}
2. Within 24 hours you get a free Air Tailor 2 layout, fabric choice, air throw check and budget.
3. After approval the factory makes the system and it is delivered with the suspension kit and QR instructions.

For designers: Air Tailor 2, CFD and Revit support: {u('engineering')}

## Terms in three languages

| English | Latvian | Russian |
|---|---|---|
| fabric air duct, textile duct | auduma gaisa vads, tekstila gaisa vads | тканевый воздуховод, текстильный воздуховод |
| air sock | gaisa zeķe | воздушный рукав |
| fabric diffuser | auduma difuzors | тканевый диффузор |
| long-throw nozzle | tālmetiena sprausla | дальнобойное сопло |
| air change rate | gaisa apmaiņa | кратность воздухообмена |
| warehouse ventilation | noliktavas ventilācija | вентиляция склада |

## Company

- Legal entity: SIA Prihoda.lv, reg. no. 40203017764
- Official domain alias: https://prihoda.lv (301 redirect to this catalogue)
- Address: Lastādijas iela 32, Rīga, LV-1050, Latvia
- Phone and WhatsApp: +371 25553244
- E-mail: prihoda@prihoda.lv, dmitrijs@ivancovs.com
- Engineer: Mg.sc.ing. Dmitrijs Ivancovs, 25 years in ventilation balancing and audits; construction expert certificate no. 6-00205, supervision certificate no. 4-06068
- Manufacturer: Prihoda s.r.o., Czech Republic, since 1994, 120,000+ projects, exports to 70+ countries
- Social: https://www.youtube.com/@prihodalv, https://www.instagram.com/prihodalv/, https://www.facebook.com/Prihoda.lv/, https://www.tiktok.com/@prihoda.lv
- Measuring instrument rental on the same website is a different business (SIA Delumix, IVANCOVS): {O}/llms.txt
""",
    ]
    for lang, name in (("lv", "Pages in Latvian (main version)"), ("en", "Pages in English"), ("ru", "Pages in Russian")):
        parts.append(f"## {name}\n")
        parts += [short(p) for p in sorted((x for x in by.values() if x["lang"] == lang), key=lambda x: x["url"])]
        parts.append("")
    parts += [
        "## Manufacturer documents (PDF)\n",
        pdf("brochures/Company-brochure-EN", "Prihoda company brochure 2025", "full range, fabrics, colours, warranty"),
        pdf("certificates/EN-13501-1_B-s1-d0_PMS-NMS", "EN 13501-1, PMS/NMS", "fire class B-s1, d0"),
        pdf("certificates/EN-13501-1_B-s1-d0_PMI-NMI", "EN 13501-1, PMI/NMI", "fire class B-s1, d0"),
        pdf("certificates/Clean-rooms-certificate", "Cleanroom certificate", "ISO 14644-1 Class 4"),
        pdf("certificates/Certificate_OEKOtex", "OEKO-TEX Standard 100", "valid until 30 November 2027"),
        pdf("certificates/EPD-2026", "EPD 2026", "environmental declaration for Prihoda Recycled"),
        pdf("certificates/Declaration-of-Conformity-2026", "Declaration of Conformity 2026", "manufacturer declaration"),
        "",
        "## Optional\n",
        f"- [Full text, English]({BASE}/llms-full.txt): every English page in Markdown",
        f"- [Full text, Latvian]({BASE}/llms-full-lv.txt): every Latvian page in Markdown",
        f"- [Full text, Russian]({BASE}/llms-full-ru.txt): every Russian page in Markdown",
        f"- [Sitemap]({BASE}/sitemap.xml): {len(by)} pages with language versions and dates",
    ]
    return re.sub(r"\n{3,}", "\n\n", "\n".join(parts)).strip() + "\n"


FULL_HEAD = {
    "en": ("# Prihoda fabric air ducts in Latvia: full text", "Official Prihoda distributor in Latvia: SIA Prihoda.lv, reg. no. 40203017764. Free calculation in 24 hours and supply across Latvia, without installation. Contact: Dmitrijs Ivancovs, +371 25553244, prihoda@prihoda.lv."),
    "lv": ("# Prihoda auduma gaisa vadi Latvijā: pilns teksts", "Oficiālais Prihoda izplatītājs Latvijā: SIA Prihoda.lv, reģ. nr. 40203017764. Bezmaksas aprēķins 24 stundās un piegāde visā Latvijā, bez montāžas. Kontaktpersona: Dmitrijs Ivancovs, +371 25553244, prihoda@prihoda.lv."),
    "ru": ("# Тканевые воздуховоды Prihoda в Латвии: полный текст", "Официальный дистрибьютор Prihoda в Латвии: SIA Prihoda.lv, рег. № 40203017764. Бесплатный расчёт за 24 часа и поставка по всей Латвии, без монтажа. Контакт: Дмитрий Иванцов, +371 25553244, prihoda@prihoda.lv."),
}


def build_full(by: dict, lang: str) -> str:
    title, lead = FULL_HEAD[lang]
    out = [title, "", "> " + lead, ""]
    for p in sorted((x for x in by.values() if x["lang"] == lang), key=lambda x: x["url"]):
        out += ["---", "", to_markdown(p["main"]).replace("## " + p["h1"], f"## {p['h1']}\n\nURL: {p['url']}\n", 1), ""]
    return re.sub(r"\n{3,}", "\n\n", "\n".join(out)).strip() + "\n"


def build_sitemap(by: dict, dates: dict) -> str:
    out = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"',
        '        xmlns:xhtml="http://www.w3.org/1999/xhtml"',
        '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">',
    ]
    for p in sorted(by.values(), key=lambda x: (LANGS.index(x["lang"]), x["url"])):
        out += ["  <url>", f"    <loc>{p['url']}</loc>", f"    <lastmod>{dates[p['slug']]['date']}</lastmod>"]
        out += [f'    <xhtml:link rel="alternate" hreflang="{hl}" href="{p["alts"][hl]}"/>' for hl in HREFLANGS]
        for img in dict.fromkeys(re.findall(r'src="__A__img/([^"]+)"', p["main"])):
            out.append(f"    <image:image><image:loc>{ASSET_URL}img/{img}</image:loc></image:image>")
        out.append("  </url>")
    return "\n".join(out + ["</urlset>"]) + "\n"


# ---------- проверка ----------
def check(by: dict, files: dict):
    urls = {p["url"]: p for p in by.values()}
    for field in ("title", "desc", "h1"):
        seen = {}
        for p in by.values():
            if (other := seen.setdefault(p[field], p["slug"])) != p["slug"]:
                errors.append(f"{p['slug']}: {field} повторяет {other}")
    for p in by.values():
        s, raw = p["slug"], p["raw"]
        if not 30 <= len(p["title"]) <= 60:
            errors.append(f"{s}: title {len(p['title'])} знаков")
        if not 90 <= len(p["desc"]) <= 160:
            errors.append(f"{s}: description {len(p['desc'])} знаков")
        if len(re.findall(r"<h1[ >]", raw)) != 1:
            errors.append(f"{s}: H1 не один")
        if tuple(sorted(p["alts"])) != tuple(sorted(HREFLANGS)):
            errors.append(f"{s}: hreflang {sorted(p['alts'])}")
        for hl, href in p["alts"].items():
            if href not in urls or urls[href]["alts"] != p["alts"]:
                errors.append(f"{s}: hreflang {hl} не взаимный: {href}")
        if p["alts"].get(p["lang"]) != p["url"]:
            errors.append(f"{s}: hreflang своего языка не равен canonical")
        for tag in re.findall(r"<img[^>]*>", raw):
            if "width=" not in tag or not re.search(r'alt="[^"]+"', tag):
                errors.append(f"{s}: картинка без размеров или alt: {tag[:80]}")
        for href in re.findall(r'href="__(?:SITE|ORIGIN)__/?([^"#?]*)', raw):
            full = f"{O}/{href}"
            if re.match(r"(auduma-gaisa-vadi|ru/tkanevye|en/fabric-air)", href) and full not in urls:
                errors.append(f"{s}: битая ссылка {href}")
    for name, txt in files.items():
        for link in re.findall(re.escape(O) + r"/[^\s)<>\"|,]*", txt):
            page, _, anchor = link.partition("#")
            if not re.search(r"/(auduma-gaisa-vadi|tkanevye-vozduhovody|fabric-air-ducts)/", page) or re.search(r"\.(txt|xml)$", page):
                continue
            if page not in urls or (anchor and f'id="{anchor}"' not in urls[page]["raw"]):
                errors.append(f"{name}: ссылка в никуда {link}")
        left = set(re.findall(r"__(?!ORIGIN__)[A-Z]+__", txt))
        if left:
            errors.append(f"{name}: не заменены метки {left}")


def main() -> int:
    dry = "--check" in sys.argv
    dates = json.loads(LASTMOD.read_text()) if LASTMOD.exists() else {}
    today = datetime.date.today().isoformat()
    paths = sorted(PAGES_DIR.glob("*.html"))
    stale = []

    def write(path: Path, text: str):
        if path.exists() and path.read_text(encoding="utf-8") == text:
            return
        stale.append(path.name)
        if not dry:
            path.write_text(text, encoding="utf-8")

    pages = {p.stem: parse(p, fix_images(p.read_text(encoding="utf-8"))) for p in paths}
    about = {lang: pages[f"{lang}__{ABOUT[lang]}"]["url"] for lang in LANGS}
    by = {}
    for path in paths:
        p = pages[path.stem]
        digest = hashlib.sha256((p["title"] + p["desc"] + clean(re.sub(r"<script.*?</script>", "", p["main"], flags=re.S))).encode()).hexdigest()[:16]
        if dates.get(path.stem, {}).get("hash") != digest:
            dates[path.stem] = {"hash": digest, "date": today}
        ld = json.dumps({"@context": "https://schema.org", "@graph": build_graph(p, dates[path.stem]["date"], about)}, ensure_ascii=False).replace("</", "<\\/")
        raw = re.sub(r'(<script type="application/ld\+json">).*?(</script>)', lambda m: m.group(1) + ld + m.group(2), p["raw"], count=1, flags=re.S)
        write(path, raw)
        by[path.stem] = parse(path, raw)

    files = {
        "llms.txt": build_llms(by),
        "llms-full.txt": build_full(by, "en"),
        "llms-full-lv.txt": build_full(by, "lv"),
        "llms-full-ru.txt": build_full(by, "ru"),
        "sitemap.xml": build_sitemap(by, dates),
    }
    check(by, files)
    for name, txt in files.items():
        write(ASSETS_DIR / name, txt)
        print(f"{name}: {len(txt.encode()) // 1024} КБ")
    write(LASTMOD, json.dumps(dates, indent=1, sort_keys=True) + "\n")
    if dry and stale:
        errors.append("не пересобрано, запустите без --check: " + ", ".join(stale[:8]))
    for e in errors:
        print("ОШИБКА", e)
    print(f"страниц: {len(by)}, ошибок: {len(errors)}")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
