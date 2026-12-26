#!/usr/bin/env python3
"""Собирает llms.txt, llms-lv.txt, llms-ru.txt и llms-full.txt (по спецификации llmstxt.org) из живого сайта, CSV и файлов темы.
Запуск: python3 scripts/build_llms.py -> src/wp-content/themes/ivancovs/assets/llms*.txt"""
import csv
import html
import json
import re
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT_COMPACT = ROOT / "src/wp-content/themes/ivancovs/assets/llms.txt"
OUT_FULL = ROOT / "src/wp-content/themes/ivancovs/assets/llms-full.txt"
OUT_LV = ROOT / "src/wp-content/themes/ivancovs/assets/llms-lv.txt"
OUT_RU = ROOT / "src/wp-content/themes/ivancovs/assets/llms-ru.txt"
BASE = "https://ivancovs.com"

# Локализация 8 основных категорий: EN-название CSV -> (slug, LV, RU)
CAT_LOCAL = {
    "Airflow and ventilation": ("gaisa-plusma-un-ventilacija", "Gaisa plūsma un ventilācija", "Воздушный поток и вентиляция"),
    "CO₂ and air quality": ("co2-un-gaisa-kvalitate", "CO₂ un gaisa kvalitāte", "CO₂ и качество воздуха"),
    "Gases and smoke": ("gazes-un-dumi", "Gāzes un dūmi", "Газы и дым"),
    "Pressure": ("spiediens", "Spiediens", "Давление"),
    "Sound, light, electricity": ("skana-gaisma-elektriba", "Skaņa, gaisma, elektrība", "Звук, свет, электричество"),
    "Temperature and humidity": ("temperatura-un-mitrums", "Temperatūra un mitrums", "Температура и влажность"),
    "Thermal cameras and endoscopes": ("termokameras-un-endoskopi", "Termokameras un endoskopi", "Тепловизоры и эндоскопы"),
    "Thickness, vibration, ultrasound": ("biezums-vibracija-ultraskana", "Biezums, vibrācija, ultraskaņa", "Толщина, вибрация, ультразвук"),
}

KIT_SUBGROUPS = [
    ("komplekti", "Gatavie komplekti", "Готовые комплекты"),
    ("komplekti/ventilacija-un-gaiss", "Ventilācijas un gaisa komplekti", "Комплекты для вентиляции и воздуха"),
    ("komplekti/apkure-aukstums-un-siltums", "Apkures, aukstuma un siltuma komplekti", "Комплекты для отопления, холода и тепла"),
    ("komplekti/auto-gridas-santehnika-drosiba", "Auto, grīdu, santehnikas un drošības komplekti", "Комплекты для авто, полов, сантехники и безопасности"),
    ("komplekti/sertifikacija-elektriba-un-noliktavas", "Darba vides, elektrības un tīrtelpu komplekti", "Комплекты для аттестации рабочих мест, электрики и чистых помещений"),
]

# Проверенные описания 8 модулей обучения (вместо общей заглушки Yoast)
TRAINING_DESCS = {
    "air-conditioning": "Split vs. multi-split systems, heat pumps, operating principles and application limits.",
    "air-purification": "Air filter classification under EN ISO 16890 (four efficiency groups) and workplace dust control.",
    "heating": "Heat-carrier circulation types, hydraulic separators (low-loss headers) and heating system design.",
    "legal-aspects": "Latvian construction legislation, Cabinet of Ministers regulations and legal hierarchy for HVAC works.",
    "thermal-comfort": "Practical application of EN ISO 7730, PMV/PPD thermal comfort indices and draught evaluation exercises.",
    "ventilation-equipment": "Static, dynamic and total pressure, fan characteristic curves and ventilation system resistance.",
    "ventilation-systems": "Natural vs. mechanical ventilation, indoor comfort categories and energy efficiency fundamentals.",
    "ventilation-testing": "Ventilation system balancing methods, centrifugal vs. axial fans and heat recovery efficiency.",
}

# Проверенные описания 11 статей/видео блога (вместо заглушек и обрывов Yoast)
BLOG_DESCS = {
    "spradzienbistamiba": "Definition of explosive atmospheres (ATEX: flammable gases, vapours, mists and combustible dusts) in ventilation design.",
    "ip-klasifikacija": "Ingress Protection (IP) code reference tables for solid particles and water resistance in HVAC equipment.",
    "hermetiskuma-parbaude": "Field video demonstrating ventilation duct airtightness and leakage testing.",
    "kanalu-tirisana": "Field video showing first post-construction ventilation shaft cleaning and debris removal.",
    "logu-insolacijas-piemers": "Video example of solar heat gain (insolation) through windows in cooling load assessment.",
    "ieregulesanas-programma": "Ventilation commissioning and balancing work programme based on LVS EN 12599 test procedures.",
    "aeracija": "Video explanation of stack effect and air pressure distribution in high-rise buildings.",
    "nosuce-dzivokli": "Video analysis of how a kitchen range hood affects apartment ventilation balance and draught.",
    "ieregulesanas-metodes-izvele": "Video guide on choosing the right ventilation balancing method for an HVAC system.",
    "izmereniya-po-iso-7730": "Video guide to indoor thermal comfort and draught measurements under EN ISO 7730.",
    "izmerenie-metodom-k-faktor": "Video explanation of measuring airflow at diffusers and valves using the K-factor method.",
}


def get(u: str) -> str:
    for i in range(6):
        try:
            time.sleep(0.25)
            req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (compatible; IvancovsLLMSBuilder/1.0)"})
            with urllib.request.urlopen(req, timeout=30) as r:
                return r.read().decode("utf-8", "replace")
        except (urllib.error.URLError, TimeoutError, OSError):
            if i == 5:
                raise
            time.sleep(2 * (i + 1))
    return ""


def strip_html(raw: str) -> str:
    txt = re.sub(r"<br\s*/?>", "\n", raw, flags=re.I)
    txt = re.sub(r"</(p|li|tr|h[1-6]|div)>", "\n", txt, flags=re.I)
    txt = re.sub(r"<t[dh][^>]*>", " | ", txt, flags=re.I)
    txt = re.sub(r"<[^>]+>", "", txt)
    txt = html.unescape(txt).replace("\xa0", " ")
    lines = [" ".join(line.split()).strip(" |") for line in txt.splitlines()]
    return "\n".join(line for line in lines if line)


def norm_lv_slug(s: str) -> str:
    s = s.lower()
    for a, b in [("ā", "a"), ("ē", "e"), ("ī", "i"), ("ū", "u"), ("č", "c"), ("ģ", "g"), ("ķ", "k"), ("ļ", "l"), ("ņ", "n"), ("š", "s"), ("ž", "z")]:
        s = s.replace(a, b)
    return re.sub(r"[^a-z0-9]+", "-", s).strip("-")


def fmt_num(v: str) -> str:
    if not v:
        return ""
    try:
        f = float(str(v).replace(",", ".").strip())
        if f <= 0:
            return ""
        return str(int(f)) if f.is_integer() else f"{f:.2f}".rstrip("0").rstrip(".")
    except Exception:
        return ""


def first_sentence(text: str) -> str:
    """Извлекает первое полное предложение, не обрываясь на '2. klases', '(apm. 20 kgf)' и сокращениях."""
    t = " ".join((text or "").split()).strip()
    if not t:
        return ""
    abbrevs = ("apm.", "nr.", "plkst.", "utt.", "t.sk.", "u.c.", "maks.", "min.", "gab.", "т.д.", "т.п.", "см.", "ст.", "г.", "ок.", "прибл.", "approx.", "incl.", "excl.", "no.")
    upper_re = re.compile(r"[A-ZĀČĒĢĪĶĻŅŠŪŽА-ЯЁ]")
    depth = 0
    for i, ch in enumerate(t):
        if ch == "(":
            depth += 1
        elif ch == ")" and depth > 0:
            depth -= 1
        elif ch in ".!?" and depth == 0:
            if i + 1 == len(t):
                return t
            if t[i + 1] == " ":
                nxt = t[i + 2 : i + 3]
                prev_word = t[: i + 1].rsplit(None, 1)[-1].lower()
                if prev_word.endswith(abbrevs) or re.match(r"^\d+\.$", prev_word):
                    continue
                if nxt and upper_re.match(nxt):
                    return t[: i + 1].strip()
    return t if t.endswith((".", "!", "?")) else t + "."


def ru_plural(n: int, one: str, few: str, many: str) -> str:
    n100 = abs(n) % 100
    n10 = n100 % 10
    if 11 <= n100 <= 19:
        return many
    if n10 == 1:
        return one
    if 2 <= n10 <= 4:
        return few
    return many


def parse_kit_maps():
    kit_php = (ROOT / "src/wp-content/themes/ivancovs/inc/kit-titles.php").read_text(encoding="utf-8")
    titles_blk = kit_php.split("function ivs_kit_device_titles()")[0]
    dev_blk = kit_php.split("function ivs_kit_device_titles()")[1].split("function ivs_kit_device_title(")[0]
    captions_blk = kit_php.split("function ivs_kit_captions()")[1].split("function ivs_kit_key(")[0]

    kit_titles = {}
    for lv_t, ru_t, en_t in re.findall(r"'([^']+)'\s*=>\s*array\(\s*'([^']+)',\s*'([^']+)'\s*\)", titles_blk):
        kit_titles[norm_lv_slug(lv_t)] = {"lv": lv_t, "ru": ru_t, "en": en_t}

    kit_caps = {}
    for lv_t, ru_c, en_c, lv_c in re.findall(r"'([^']+)'\s*=>\s*array\(\s*'([^']+)',\s*'([^']+)',\s*'([^']+)'\s*\)", captions_blk):
        kit_caps[norm_lv_slug(lv_t)] = {"ru": ru_c, "en": en_c, "lv": lv_c}

    # Парсим локальные переменные $endo, $refr, $tool, $smoke = array(RU, EN, LV)
    var_map = {}
    for var_name, ru_v, en_v, lv_v in re.findall(r"\$([a-z]+)\s*=\s*array\(\s*'([^']+)',\s*'([^']+)',\s*'([^']+)'\s*\);", dev_blk):
        var_map[f"${var_name}"] = {"ru": ru_v, "en": en_v, "lv": lv_v}

    # Парсим состав каждого комплекта по языкам
    kit_devs = {}
    ret_blk = dev_blk.split("return array(", 1)[1].rsplit(");", 1)[0]
    for lv_t, items_raw in re.findall(r"'([^']+)'\s*=>\s*array\((.*?)\),\n", ret_blk, re.S):
        slug = norm_lv_slug(lv_t)
        per_lang = {"ru": [], "en": [], "lv": []}
        # Токены: inline array('ru','en','lv'), $var или 'literal'
        pos = 0
        while pos < len(items_raw):
            m_arr = re.match(r"\s*array\(\s*'([^']+)',\s*'([^']+)',\s*'([^']+)'\s*\)\s*,?", items_raw[pos:])
            if m_arr:
                per_lang["ru"].append(m_arr.group(1))
                per_lang["en"].append(m_arr.group(2))
                per_lang["lv"].append(m_arr.group(3))
                pos += m_arr.end()
                continue
            m_var = re.match(r"\s*(\$[a-z]+)\s*,?", items_raw[pos:])
            if m_var and m_var.group(1) in var_map:
                for lg in ("ru", "en", "lv"):
                    per_lang[lg].append(var_map[m_var.group(1)][lg])
                pos += m_var.end()
                continue
            m_str = re.match(r"\s*'([^']+)'\s*,?", items_raw[pos:])
            if m_str:
                for lg in ("ru", "en", "lv"):
                    per_lang[lg].append(m_str.group(1))
                pos += m_str.end()
                continue
            pos += 1
        kit_devs[slug] = {lg: " + ".join(per_lang[lg]) for lg in ("ru", "en", "lv")}

    return kit_titles, kit_caps, kit_devs


def parse_category_usage():
    seo_php = (ROOT / "src/wp-content/themes/ivancovs/inc/product-seo.php").read_text(encoding="utf-8")
    m = re.search(r"function ivs_category_usage\(\)\s*\{(.*?)\n\}", seo_php, re.S)
    out = {}
    if not m:
        return out
    for slug, blk in re.findall(r"'([a-z0-9-]+)'\s*=>\s*array\((.*?)\n\t\t\),", m.group(1), re.S):
        entry = {}
        for lg in ("lv", "ru", "en"):
            lm = re.search(rf"'{lg}'\s*=>\s*'([^']+)'", blk)
            if lm:
                entry[lg] = lm.group(1)
        out[slug] = entry
    return out


def parse_book_pricing(page: str):
    day_val = ""
    nxt_val = ""
    for raw_ld in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>', page, re.S):
        if '"Product"' not in raw_ld:
            continue
        try:
            obj = json.loads(raw_ld)
            offers = obj.get("offers", {})
            if isinstance(offers, dict):
                day_val = fmt_num(offers.get("price", ""))
                spec_desc = (offers.get("priceSpecification") or {}).get("description", "")
                m_nxt = re.search(r"next day from EUR\s*([\d.,]+)", spec_desc, re.I)
                if m_nxt:
                    nxt_val = fmt_num(m_nxt.group(1))
        except Exception:
            pass
    m = re.search(r'<div class="card book"[^>]*>(.*?)</form>', page, re.S)
    blk = strip_html(m.group(1)) if m else ""
    if not day_val:
        day_m = re.search(r"([\d.,]+)\s*€\s*(?:excl\.\s*VAT\s*)?.*?(?:/\s*(?:1st day|day))", blk, re.I)
        day_val = fmt_num(day_m.group(1)) if day_m else ""
    if not nxt_val:
        nxt_m = re.search(r"1st day\s*([\d.,]+)\s*€", blk, re.I)
        nxt_val = fmt_num(nxt_m.group(1)) if nxt_m else day_val
    dep = re.search(r"Deposit\s*(?:([\d.,]+)\s*€|not required)|No deposit", blk, re.I)
    dep_val = "0"
    if dep and dep.group(1):
        dep_val = fmt_num(dep.group(1))
    return {
        "day": day_val,
        "next": nxt_val or day_val,
        "week": "",
        "month": "",
        "deposit": dep_val,
    }


def parse_product_sections(page: str):
    what_for = ""
    tech_data = ""
    where_used = ""
    m_for = re.search(r"<h2[^>]*>What it is for</h2>\s*<p[^>]*>(.*?)</p>", page, re.S | re.I)
    if m_for:
        what_for = strip_html(m_for.group(1))
    m_tech = re.search(r'<h2[^>]*>Technical data</h2>\s*<div class="entry-body">(.*?)</div>', page, re.S | re.I)
    if m_tech:
        tech_data = strip_html(m_tech.group(1))
    m_use = re.search(r"<h2[^>]*>Where it is used</h2>(.*?)(?=<h2[^>]*>FAQ</h2>)", page, re.S | re.I)
    if m_use:
        where_used = strip_html(m_use.group(1))
    faqs = []
    for raw_ld in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>', page, re.S):
        if '"FAQPage"' not in raw_ld:
            continue
        try:
            obj = json.loads(raw_ld)
            for item in obj.get("mainEntity", []):
                q = item.get("name", "").strip()
                a = item.get("acceptedAnswer", {}).get("text", "").strip().replace("\xa0", " ")
                if q and a:
                    faqs.append((q, a))
        except Exception:
            pass
    return what_for, tech_data, where_used, faqs


def pricing_line(day: str, nxt: str, week: str, month: str, deposit: str, lang: str = "en") -> str:
    """Цены без PVN и с PVN 21%: первый день, каждый следующий, залог. Сутки календарные."""
    def fmt_eur(v: str) -> str:
        try:
            f = float(v)
            return str(int(f)) if f.is_integer() else f"{f:.2f}"
        except Exception:
            return v

    def with_vat(v: str) -> str:
        try:
            f = round(float(v) * 1.21, 2)
            return str(int(f)) if f.is_integer() else f"{f:.2f}"
        except Exception:
            return ""

    d_ex, d_in = fmt_eur(day), with_vat(day)
    n_ex, n_in = fmt_eur(nxt), with_vat(nxt)
    if lang == "lv":
        head = f"{d_ex} € 1. diena ({d_in} € ar PVN), tālāk {n_ex} €/diena ({n_in} € ar PVN)" if nxt and nxt != day else f"{d_ex} €/diena ({d_in} € ar PVN)"
        dep = f"kartes depozīts {fmt_eur(deposit)} €" if deposit and deposit != "0" else "bez depozīta"
        return f"{head}; {dep}."
    if lang == "ru":
        head = f"{d_ex} € 1-е сутки ({d_in} € с PVN), далее {n_ex} €/сутки ({n_in} € с PVN)" if nxt and nxt != day else f"{d_ex} €/сутки ({d_in} € с PVN)"
        dep = f"залог картой {fmt_eur(deposit)} €" if deposit and deposit != "0" else "без залога"
        return f"{head}; {dep}."
    if nxt and nxt != day:
        head = f"{d_ex} EUR 1st day ({d_in} EUR incl. VAT), then {n_ex} EUR/day ({n_in} EUR incl. VAT)"
    else:
        head = f"{d_ex} EUR/day ({d_in} EUR incl. VAT)"
    if deposit and deposit != "0":
        dep_str = f"card deposit {fmt_eur(deposit)} EUR"
    else:
        dep_str = "no deposit"
    return f"{head}; {dep_str}."


def main():
    raw_rows = list(csv.DictReader(open(ROOT / "data/woocommerce-import-en.csv", encoding="utf-8")))
    rows = {}
    for r in raw_rows:
        s = "fluke922" if r.get("SKU") == "IVS-13" else norm_lv_slug(r["Name"])
        rows[s] = r
    kit_titles, kit_caps, kit_devs = parse_kit_maps()
    cat_usage = parse_category_usage()
    lv_to_en_dev = [
        ("Anesok endoskops", "Anesok borescope"),
        ("Termokamera Tooltop T3/T7", "Tooltop T3/T7 thermal imager"),
        ("Dūmu ģenerators Telesin C40", "Telesin C40 smoke generator"),
        ("Refraktometrs RHA-503ATC", "Refractometer RHA-503ATC"),
        ("Gāzes analizators Bosean BH-4S", "Bosean BH-4S gas detector"),
    ]

    # 1. Fetch product list from product-sitemap.xml, then scrape EN versions directly
    lv_urls = [u for u in re.findall(r"<loc>([^<]+)", get(BASE + "/product-sitemap.xml")) if "/product/" in u]
    cats = {}
    kits = []

    rich_all = json.loads((ROOT / "src/wp-content/themes/ivancovs/data/product-seo-rich.json").read_text(encoding="utf-8"))
    for lv_u in lv_urls:
        slug = lv_u.rstrip("/").split("/")[-1]
        en_u = f"{BASE}/en/instrument/{slug}/"
        page = get(en_u)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", page, re.S)
        h1_txt = strip_html(h1_m.group(1)).replace(" rental in Riga", "").strip() if h1_m else slug
        book = parse_book_pricing(page)
        price_ld = re.search(r'"price"\s*:\s*"([\d.]+)"', page)
        day = book["day"] or (fmt_num(price_ld.group(1)) if price_ld else "")
        what_for, tech_data, where_used, faqs = parse_product_sections(page)

        if "komplekti" in page:
            en_devs = kit_devs.get(slug, {}).get("en") or h1_txt
            for lv_d, en_d in lv_to_en_dev:
                en_devs = en_devs.replace(lv_d, en_d)
            kit_title = kit_titles.get(slug, {}).get("en", en_devs)
            cap = kit_caps.get(slug, {}).get("en", "") or what_for
            kits.append({
                "slug": slug,
                "title": kit_title,
                "devices": en_devs,
                "url": en_u,
                "caption": cap,
                "day": day,
                "next": book["next"],
                "week": book["week"],
                "month": book["month"],
                "deposit": book["deposit"],
                "tech_data": tech_data,
                "where_used": where_used,
                "faqs": faqs,
            })
            continue

        row = rows.get(slug)
        if not row:
            continue
        cat = row["Categories"].replace("\\,", ",")
        day_val = day or fmt_num(row.get("Regular price", ""))
        next_val = book["next"] or fmt_num(row.get("Meta: _ivs_price_next", ""))
        dep_val = book["deposit"] if book["deposit"] != "" else (fmt_num(row.get("Meta: _ivs_deposit", "")) or "0")

        cats.setdefault(cat, []).append({
            "slug": slug,
            "sku": row.get("SKU", ""),
            "name": row["Name"],
            "url": en_u,
            "short": row["Short description"],
            "day": day_val,
            "next": next_val,
            "week": "",
            "month": "",
            "deposit": dep_val,
            "what_for": what_for,
            "tech_data": tech_data or strip_html(row.get("Description", "")),
            "where_used": where_used,
            "faqs": faqs,
        })

    # 2. Fetch EN categories from ivl-sitemap.xml
    ivl_xml = get(BASE + "/ivl-sitemap.xml")
    en_cat_urls = sorted(set(re.findall(r"<loc>(https://ivancovs\.com/en/category/[^<]+)</loc>", ivl_xml)))
    cat_pages = []
    for cu in en_cat_urls:
        p = get(cu)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", p, re.S)
        name = strip_html(h1_m.group(1)).replace(" rental in Riga", "").strip() if h1_m else cu.rstrip("/").split("/")[-1]
        slug = cu.rstrip("/").split("/")[-1]
        desc = cat_usage.get(slug, {}).get("en", "")
        cat_pages.append((name, cu, desc, "/en/category/komplekti/" in cu))

    # 3. Fetch EN training pages & blog posts
    page_xml = get(BASE + "/page-sitemap.xml")
    en_train_urls = sorted(set(re.findall(r"<loc>(https://ivancovs\.com/en/training/[^<]+)</loc>", page_xml)))
    training_pages = []
    for tu in en_train_urls:
        p = get(tu)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", p, re.S)
        slug = tu.rstrip("/").split("/")[-1]
        title = strip_html(h1_m.group(1)) if h1_m else slug
        desc = TRAINING_DESCS.get(slug, "")
        if not desc:
            meta_d = re.search(r'<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']', p, re.I)
            desc = first_sentence(html.unescape(meta_d.group(1))) if meta_d else ""
        training_pages.append((title, tu, desc))

    post_xml = get(BASE + "/post-sitemap.xml")
    post_urls = [u for u in re.findall(r"<loc>([^<]+)</loc>", post_xml)]
    blog_posts = []
    for pu in post_urls:
        p = get(pu)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", p, re.S)
        slug = pu.rstrip("/").split("/")[-1]
        title = strip_html(h1_m.group(1)) if h1_m else slug
        lang_m = re.search(r'<html[^>]+lang=["\']([^"\']+)', p)
        lang_tag = (lang_m.group(1)[:2].upper() if lang_m else "LV")
        desc = BLOG_DESCS.get(slug, "")
        if not desc:
            meta_d = re.search(r'<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']', p, re.I)
            desc = first_sentence(html.unescape(meta_d.group(1))) if meta_d else ""
        blog_posts.append((title, pu, lang_tag, desc))

    n = sum(len(v) for v in cats.values())

    # 4. Build compact llms.txt (EN)
    L = [
        "# IVANCOVS: measuring instrument rental & HVAC engineering in Riga, Latvia\n",
        "> IVANCOVS (SIA \"Delumix\") rents professional measuring instruments and task-specific kits in Riga, Latvia (in-person pick-up only, daily 09:00–18:00; 1st day + next-day calendar rates shown both excl. and incl. 21% VAT; online booking & Klix payment), alongside HVAC ventilation balancing, energy audits, certified construction expertise, and ongoing HVAC technical support led by Mg.sc.ing. Dmitrijs Ivancovs (25 years of experience).\n",
        "## About & Trust Credentials\n",
        "- **Operator:** SIA \"Delumix\" (Reg. No. LV40203480127; Construction company reg. no. 18743).",
        "- **Lead Specialist:** Mg.sc.ing. Dmitrijs Ivancovs — 25 years of practical experience in ventilation balancing, HVAC audits, expert assessments, and training.",
        "- **Official Certificates (Latvia):** Construction expert certificate no. 6-00205; Construction supervision certificate no. 4-06068.",
        "- **Addresses:** Rental pick-up & legal address: Lastādijas iela 32, Rīga, LV-1050 | Engineering office: Slokas iela 79A, Rīga, LV-1007.",
        "- **Reference Projects (2024–2025):** Art Museum \"RĪGAS BIRŽA\" (cooling supply audit), Riga East Clinical University Hospital (ventilation balancing), Riga Central Market pavilions (technical & energy survey), T/C Origo & Origo One (ventilation audit), Olaine Training Centre and Vidzeme Hospital Rehabilitation Centre (ventilation commissioning & balancing).",
        "- **Client Endorsements:** Recommended by Riga City Council Provision Department (G. Kukuts), SIA BIANT (Technical Director Ē. Ģelzis), and SIA AUKSTUMA SERVISS (Board Member E. Bricis).",
        "",
        "## HVAC Engineering Services (Latvia)\n",
        f"- **Ventilation Balancing & Commissioning:** Airflow measurements and branch balancing per LVS EN 12599 for commercial, industrial, medical, and residential buildings ([Home EN]({BASE}/en/) | [Sākumlapa LV]({BASE}/) | [Главная RU]({BASE}/ru/)).",
        "- **HVAC Audits & Energy Surveys:** Cooling, heating, and ventilation diagnostics, indoor microclimate/draught assessments (EN ISO 7730), and energy efficiency recommendations.",
        "- **Certified Construction Expertise & Supervision:** Independent technical assessments (expert cert. no. 6-00205) and site supervision (cert. no. 4-06068).",
        f"- **[Expert Technical Support for HVAC Operation (LV)]({BASE}/eksperta-tehniskais-atbalsts-hvac-sistemu-ekspluatacijai/):** Ongoing remote/on-site BMS & sensor monitoring, scheduled instrumental checks, parameter tuning, energy efficiency analysis, and consulting for building operation teams (excludes daily maintenance).",
        f"- **HVAC Training & Consulting:** Practical courses and technical guidance on ventilation testing, air purification, thermal comfort, heating, and regulations ([Training EN]({BASE}/en/training/)).",
        "",
        "## Rental Terms & Contacts\n",
        "- **Pick-up & Return (No Delivery):** In-person pick-up and return only at Lastādijas iela 32, Rīga, LV-1050 (**no courier delivery**); **every day 09:00–18:00** (including weekends). Return by 12:00 does not count as an extra day; return between 12:00 and 18:00 counts as an extra day.",
        "- **Contact:** Phone / WhatsApp / Telegram: +371 25553244 | E-mail: dmitrijs@ivancovs.com.",
        "- **Online Booking & Payment:** Instant date/time reservation per unit without double bookings; **online payment via Klix** (AS Citadele banka: Visa/Mastercard, Apple Pay, Google Pay, LV/LT/EE internet banks) or on-site by card (phone POS terminal) or bank transfer. **Cash is not accepted.** Invoices include 21% VAT (company details autofill via Latvian Enterprise Register).",
        "- **Pricing Model:** Calendar days (1st day + lower rate for each next day; no weekly or monthly bundles). Every price below is listed excl. VAT with incl. 21% VAT in parentheses.",
        "- **Deposit Policy:** Instruments with a purchase value from 500 EUR require a 15% security deposit (capped at 200 EUR); lower-value instruments require no deposit. The deposit is paid **by card** at pick-up and refunded to the card after return and inspection.",
        "- **Calibration Certificates & Standards:** All 12 Testo instruments (incl. Testo 420, 417, 440 dP, 535, and Smart Probes), Swema 03+ (Swema factory certificate, EN ISO 7730), and Freshliance BlueTag TH20 loggers (20 units in stock) are supplied with calibration protocols/certificates. Thickness gauges include on-site calibration standards (NK-200 Fe/NFe plates & foils; GM100 4.0 mm steel block).",
        "- **ID Requirement:** Passport, driving licence, or national ID card at pick-up.",
        "",
        "## Main Catalog & Knowledge Base\n",
        f"- [Catalog, English]({BASE}/en/rent/): All {n} instruments and {len(kits)} kits with first-day and next-day rates (excl. and incl. 21% VAT).",
        f"- [Katalogs, latviešu]({BASE}/noma/): Visi mērinstrumenti un komplekti ar cenām Rīgā.",
        f"- [Каталог, русский]({BASE}/ru/arenda/): Аренда измерительных приборов и комплектов в Риге.",
        f"- [Full Technical Specs & FAQ (llms-full.txt)]({BASE}/llms-full.txt): Complete technical data, rental set contents, usage scenarios, and FAQs.",
        f"- [Latvian version (llms-lv.txt)]({BASE}/llms-lv.txt): Mērinstrumentu noma un HVAC pakalpojumi Rīgā — cenas, kategorijas un atbildes latviski.",
        f"- [Russian version (llms-ru.txt)]({BASE}/llms-ru.txt): Аренда приборов и инженерные услуги HVAC в Риге — цены, категории и ответы по-русски.",
        "",
        "## Quick Answers & Multilingual Terms (EN / LV / RU)\n",
        "- **How much is thermal camera rental in Riga?** TOOLTOP thermal camera: 15 EUR 1st day (18.15 EUR incl. VAT), 9 EUR each next day (10.89 EUR incl. VAT), no deposit. Pick-up only: Lastādijas iela 32, Rīga, daily 09:00–18:00.",
        "- **How much is anemometer / airflow hood rental in Riga?** From 8 EUR / 5 EUR (BTMETER BT-8806) and 12 EUR / 7 EUR (testo 410i); Testo 417: 25 EUR / 20 EUR; Fluke 922: 32 EUR / 20 EUR; Testo 420 flow hood: 65 EUR / 40 EUR excl. VAT.",
        "- **How much is CO₂ meter rental in Riga?** Testo 535: 22 EUR 1st day (26.62 EUR incl. VAT), 14 EUR each next day (16.94 EUR incl. VAT), refundable card deposit 75 EUR, calibration protocol included.",
        "- **Is delivery available?** No courier delivery — in-person pick-up and return in Riga (Lastādijas iela 32), daily 09:00–18:00.",
        "- **Do instruments come with calibration certificates?** Yes for all 12 Testo instruments, Swema 03+ (factory certificate), and Freshliance BlueTag TH20 loggers (20 units in stock); NK-200 and GM100 include reference calibration blocks/plates.",
        "- **How to book and pay?** Instant online booking without double bookings; online payment via Klix (card, Apple Pay, Google Pay, LV/LT/EE banks) or card/transfer at pick-up. Cash is not accepted.",
        "",
        "| English | Latviešu | Русский |",
        "|---|---|---|",
        "| measuring instrument rental | mērinstrumentu noma, instrumentu īre | аренда и прокат измерительных приборов |",
        "| thermal camera | termokamera, termovizors | тепловизор |",
        "| anemometer, flow hood | anemometrs, balometrs | анемометр, балометр |",
        "| CO₂ meter | CO₂ (CO2) mērītājs, gaisa kvalitātes mērītājs | измеритель CO₂, анализатор воздуха |",
        "| borescope, inspection camera | endoskops, inspekcijas kamera | видеоэндоскоп, эндоскоп |",
        "| moisture meter | mitruma mērītājs, termohigrometrs | влагомер, термогигрометр |",
        "| gas detector, smoke machine | gāzes detektors, dūmu ģenerators | газоанализатор, генератор дыма / дым-машина |",
        "| sound level meter, lux meter | trokšņu / decibelu mērītājs, luksmetrs | шумомер, люксметр |",
        "| paint thickness gauge, vibrometer | krāsas biezuma mērītājs, vibrometrs | толщиномер краски, виброметр |",
        "| ventilation balancing, HVAC audit | ventilācijas regulēšana, HVAC audits | регулировка вентиляции, аудит HVAC |",
        "",
        "## Categories\n",
    ]
    for name, cu, desc, is_kit_sub in cat_pages:
        if is_kit_sub:
            continue
        L.append(f"- [{name}]({cu}): {desc}" if desc else f"- [{name}]({cu})")
    for name, cu, desc, is_kit_sub in cat_pages:
        if is_kit_sub:
            if cu.rstrip("/").endswith("/komplekti"):
                L.append(f"- [Kit group — {name}]({cu}): All {len(kits)} ready-made instrument kits grouped by task.")
            else:
                L.append(f"- [Kit group — {name}]({cu}): Ready-made instrument sets for {name.lower()}.")
    L.append("")

    L.append("## Instruments by category (1st day / next days, excl. & incl. 21% VAT, deposit)\n")
    for cat in sorted(cats):
        L.append(f"### {cat}\n")
        for it in sorted(cats[cat], key=lambda x: x["name"].lower()):
            p_str = pricing_line(it["day"], it["next"], it["week"], it["month"], it["deposit"])
            L.append(f"- [{it['name']}]({it['url']}): {it['short']} {p_str}")
        L.append("")

    if kits:
        L.append("## Ready-made kits (task, included instruments, rates excl. & incl. 21% VAT & deposit)\n")
        for k in sorted(kits, key=lambda x: x["title"].lower()):
            p_str = pricing_line(k["day"], k["next"], k["week"], k["month"], k["deposit"])
            cap = f" {k['caption']}" if k["caption"] else ""
            L.append(f"- [{k['title']} ({k['devices']})]({k['url']}):{cap} {p_str}")
        L.append("")

    L.append("## Training & Technical Articles\n")
    L.append(f"- [Training Hub (EN)]({BASE}/en/training/): Overview of HVAC engineering and measurement training modules.")
    for title, tu, desc in training_pages:
        L.append(f"- [{title}]({tu}): {desc}" if desc else f"- [{title}]({tu})")
    L.append(f"- [Useful Information & Standards (EN)]({BASE}/en/useful-information/): Reference norms for construction, ventilation design, hygiene, balancing, and energy efficiency.")
    L.append(f"- [Technical Blog (EN)]({BASE}/en/the-blog/) | [Blog (LV)]({BASE}/blog-2/) | [Блог (RU)]({BASE}/ru/blog/)")
    for title, pu, lang_tag, desc in blog_posts:
        L.append(f"- [{title} ({lang_tag})]({pu}): {desc}" if desc else f"- [{title} ({lang_tag})]({pu})")
    L.append("")

    L.append("## Optional\n")
    L += [
        f"- [Full Technical Catalog & FAQ (llms-full.txt)]({BASE}/llms-full.txt): Complete specifications, rental set contents, usage scenarios, and Q&A for all {n} instruments and {len(kits)} kits.",
        f"- [Distance Rental Contract (EN)]({BASE}/en/distance-contract/): Legal terms of rental, pick-up/return, deposits, and customer liability.",
        f"- [Privacy Policy (EN)]({BASE}/en/privacy-policy/): GDPR and cookie policy.",
        f"- [XML Sitemap]({BASE}/sitemap_index.xml): Index of all LV, RU, and EN pages.",
        "- [LinkedIn — Dmitrijs Ivancovs](https://www.linkedin.com/in/dmitrijs-ivancovs-099863181/): Professional profile.",
        "- [YouTube — Dmitrijs Ivancovs](https://www.youtube.com/@dmitrijsivancovs7397): Field videos and equipment demonstrations.",
        "- [Facebook — Dmitrijs Ivancovs](https://www.facebook.com/d.ivancovs/): Updates and case notes.",
        "- [Instagram — Dmitrijs Ivancovs](https://www.instagram.com/d.ivancovs/): Field measurements and instruments.",
    ]

    OUT_COMPACT.write_text("\n".join(L) + "\n", encoding="utf-8")

    # 5. Build comprehensive llms-full.txt
    F = L[: L.index("## Categories\n")]
    F += [
        "## Instrument Categories & Use Cases\n",
    ]
    for name, cu, desc, _ in cat_pages:
        F.append(f"- **{name}** ({cu}): {desc}" if desc else f"- **{name}** ({cu})")
    F.append("")
    F.append(f"## Complete Technical Specifications & FAQ — {n} Instruments\n")
    for cat in sorted(cats):
        F.append(f"### Category: {cat}\n")
        for it in sorted(cats[cat], key=lambda x: x["name"].lower()):
            F.append(f"#### {it['name']} ({it['sku']})")
            F.append(f"- **URL:** {it['url']}")
            F.append(f"- **Rates:** {pricing_line(it['day'], it['next'], it['week'], it['month'], it['deposit'])}")
            F.append(f"- **Summary:** {it['what_for'] or it['short']}")
            if it["tech_data"]:
                F.append("- **Technical Data & Included Items:**")
                for line in it["tech_data"].splitlines():
                    F.append(f"  - {line}")
            if it["where_used"]:
                F.append("- **Where It Is Used & Field Notes:**")
                for line in it["where_used"].splitlines():
                    F.append(f"  - {line}")
            if it["faqs"]:
                F.append("- **FAQ:**")
                for q, a in it["faqs"]:
                    F.append(f"  - **Q:** {q} **A:** {a}")
            F.append("")

    F.append(f"## Complete Task Kits — {len(kits)} Ready-Made Sets\n")
    for k in sorted(kits, key=lambda x: x["title"].lower()):
        F.append(f"### {k['title']}")
        F.append(f"- **URL:** {k['url']}")
        F.append(f"- **Included Instruments:** {k['devices']}")
        F.append(f"- **Task Description:** {k['caption']}")
        F.append(f"- **Rates:** {pricing_line(k['day'], k['next'], k['week'], k['month'], k['deposit'])}")
        if k["tech_data"]:
            F.append("- **Set Details:**")
            for line in k["tech_data"].splitlines():
                F.append(f"  - {line}")
        if k["where_used"]:
            F.append("- **Where It Is Used & Field Notes:**")
            for line in k["where_used"].splitlines():
                F.append(f"  - {line}")
        if k["faqs"]:
            F.append("- **FAQ:**")
            for q, a in k["faqs"]:
                F.append(f"  - **Q:** {q} **A:** {a}")
        F.append("")

    F += L[L.index("## Training & Technical Articles\n") :]
    OUT_FULL.write_text("\n".join(F) + "\n", encoding="utf-8")

    # 6. Build fully localized LV and RU llms files (same live prices, verified facts only)
    def build_local(lang: str) -> str:
        prod_pfx = "/product/" if lang == "lv" else "/ru/pribor/"
        cat_pfx = "/product-category/" if lang == "lv" else "/ru/kategoriya/"
        cat_url = f"{BASE}/noma/" if lang == "lv" else f"{BASE}/ru/arenda/"
        if lang == "lv":
            out = [
                "# IVANCOVS: mērinstrumentu noma un HVAC inženierpakalpojumi Rīgā, Latvijā\n",
                "> IVANCOVS (SIA \"Delumix\", reģ. nr. LV40203480127) iznomā profesionālus mērinstrumentus un gatavus komplektus Rīgā, Lastādijas ielā 32 (tikai saņemšana klātienē, katru dienu 09:00–18:00; cenas bez PVN un ar PVN 21 %; tiešsaistes rezervācija un apmaksa ar Klix), kā arī veic ventilācijas regulēšanu, auditus, būvekspertīzes un HVAC ekspluatācijas atbalstu.\n",
                "## Galvenie nosacījumi un kontakti\n",
                "- **Saņemšana un atgriešana (bez piegādes):** Tikai klātienē Rīgā, Lastādijas ielā 32, LV-1050 (kurjera piegāde netiek piedāvāta), **katru dienu 09:00–18:00** (ieskaitot brīvdienas). Atgriežot līdz 12:00, atgriešanas diena netiek skaitīta; 12:00–18:00 skaitās papildu diena.",
                "- **Kontakti:** +371 25553244 (tālrunis, WhatsApp, Telegram) | dmitrijs@ivancovs.com | Birojs: Slokas iela 79A, Rīga, LV-1007.",
                "- **Apmaksa:** tiešsaistē ar Klix (AS Citadele banka: karte, Apple Pay, Google Pay, LV/LT/EE internetbankas) vai uz vietas ar karti / pārskaitījumu. **Skaidrā naudā nepieņemam.**",
                "- **Drošības nauda:** 15 % (maks. 200 €) tikai instrumentiem no 500 € iegādes vērtības; maksā ar karti saņemot, atmaksā uz karti pēc atgriešanas. Saņemot jāuzrāda pase, ID karte vai vadītāja apliecība.",
                "- **Kalibrēšanas sertifikāti un etaloni:** Visi 12 Testo mērinstrumenti (t.sk. Testo 420, 417, 440 dP, 535, viedzondes), Swema 03+ (rūpnīcas kalibrēšanas sertifikāts, EN ISO 7730) un Freshliance BlueTag TH20 reģistratori (noliktavā 20 gab.) tiek izsniegti ar kalibrēšanas protokoliem/sertifikātiem. Biezuma mērītājiem komplektā ir etaloni (NK-200 Fe/NFe plāksnītes; GM100 4,0 mm etalons).",
                "- **Speciālists:** Mg.sc.ing. Dmitrijs Ivancovs — 25 gadu pieredze ventilācijas ieregulēšanā, auditos un ekspertīzēs (būveksperta sertifikāts Nr. 6-00205, būvuzraudzības Nr. 4-06068, būvkomersants Nr. 18743).",
                "- **Atsauces objekti (2024–2025):** Mākslas muzejs «RĪGAS BIRŽA» (aukstumapgādes audits), RAKUS (ventilācijas regulēšana), Rīgas Centrāltirgus paviljoni (tehniskā un energoapsekošana), T/C Origo un Origo One (ventilācijas audits), Olaines mācību centrs un Vidzemes slimnīcas rehabilitācijas centrs.",
                f"- **Katalogs:** [Visi {n} instrumenti un {len(kits)} komplekti]({cat_url}) | [Angļu pilnā versija (llms-full.txt)]({BASE}/llms-full.txt)",
                "",
                "## HVAC inženierpakalpojumi\n",
                f"- **Ventilācijas regulēšana un nodošana ekspluatācijā:** Gaisa plūsmu mērījumi un zaru balansēšana pēc LVS EN 12599 ([Sākumlapa]({BASE}/)).",
                "- **HVAC auditi un energoapsekošana:** Ventilācijas, apkures un dzesēšanas diagnostika, mikroklimata un caurvēja novērtējums (EN ISO 7730).",
                "- **Sertificētas būvekspertīzes un būvuzraudzība:** Būvekspertīzes sertifikāts Nr. 6-00205, būvuzraudzības sertifikāts Nr. 4-06068.",
                f"- **[Eksperta tehniskais atbalsts HVAC sistēmu ekspluatācijai]({BASE}/eksperta-tehniskais-atbalsts-hvac-sistemu-ekspluatacijai/):** BMS un sensoru monitorings, regulāras pārbaudes uz vietas, parametru korekcija, energoefektivitātes analīze un tehniskās konsultācijas ēku apsaimniekotājiem.",
                f"- **[Apmācības]({BASE}/apmacibas/) un [Noderīga informācija]({BASE}/noderigi/):** Praktiskas HVAC apmācības, normatīvi un [tehniskais blogs]({BASE}/blog-2/).",
                "",
                "## Ātrās atbildes\n",
                "- **Cik maksā termokameras (termovizora) noma Rīgā?** TOOLTOP: 15 € 1. diena (18.15 € ar PVN), 9 € katra nākamā diena (10.89 € ar PVN), bez depozīta.",
                "- **Cik maksā anemometra vai balometra noma?** No 8 € / 5 € (BTMETER BT-8806) un 12 € / 7 € (testo 410i); Testo 417 — 25 € / 20 €; Fluke 922 — 32 € / 20 €; Testo 420 — 65 € / 40 € bez PVN.",
                "- **Cik maksā CO₂ (CO2) mērītāja noma?** Testo 535: 22 € / 14 € bez PVN (26.62 € / 16.94 € ar PVN), kartes depozīts 75 €, komplektā kalibrēšanas protokols.",
                "- **Vai ir piegāde?** Kurjera piegāde netiek piedāvāta — saņemšana un atgriešana klātienē Rīgā, Lastādijas ielā 32, katru dienu 09:00–18:00.",
                "- **Vai instrumentiem ir kalibrēšanas sertifikāti?** Jā, visiem 12 Testo instrumentiem, Swema 03+ un 20 gab. Freshliance BlueTag TH20 reģistratoriem komplektā ir kalibrēšanas protokoli/sertifikāti.",
                "",
                "## Kategorijas\n",
            ]
        else:
            prib_word = ru_plural(n, "прибор", "прибора", "приборов")
            komp_word = ru_plural(len(kits), "комплект", "комплекта", "комплектов")
            out = [
                "# IVANCOVS: аренда измерительных приборов и услуги HVAC в Риге, Латвия\n",
                "> IVANCOVS (SIA \"Delumix\", рег. № LV40203480127) сдаёт в аренду профессиональные измерительные приборы и готовые комплекты в Риге на Lastādijas iela 32 (только самовывоз, ежедневно 09:00–18:00; цены без PVN и с PVN 21 %; онлайн-бронь и оплата через Klix), а также выполняет регулировку вентиляции, аудиты, строительные экспертизы и техподдержку эксплуатации HVAC.\n",
                "## Основные условия и контакты\n",
                "- **Выдача и возврат (только самовывоз):** Курьерской доставки нет — получение и возврат лично в Риге, Lastādijas iela 32, LV-1050, **ежедневно 09:00–18:00** (включая выходные). Возврат до 12:00 не считается дополнительными сутками; с 12:00 до 18:00 — дополнительные сутки.",
                "- **Контакты:** +371 25553244 (телефон, WhatsApp, Telegram) | dmitrijs@ivancovs.com | Офис: Slokas iela 79A, Рига, LV-1007.",
                "- **Оплата:** онлайн через Klix (AS Citadele banka: карта, Apple Pay, Google Pay, интернет-банки Балтии) или картой / переводом при выдаче. **Наличные не принимаются.**",
                "- **Залог:** 15 % (макс. 200 €) только для приборов стоимостью от 500 €; вносится картой при выдаче и возвращается на карту после осмотра. При выдаче нужен паспорт, ID-карта или водительские права.",
                "- **Сертификаты калибровки и эталоны:** Все 12 приборов Testo (включая Testo 420, 417, 440 dP, 535 и смарт-зонды), Swema 03+ (заводской сертификат Swema, EN ISO 7730) и логгеры Freshliance BlueTag TH20 (в наличии 20 шт.) выдаются с протоколами/сертификатами калибровки. Толщиномеры комплектуются эталонами (пластины Fe/NFe у NK-200; блок 4,0 мм у GM100).",
                "- **Специалист:** Mg.sc.ing. Дмитрий Иванцов — 25 лет опыта в наладке, аудите и экспертизе вентиляции (сертификат стройэксперта № 6-00205, стройнадзора № 4-06068, стройкоммерсант № 18743).",
                "- **Знаковые объекты (2024–2025):** Художественный музей «RĪGAS BIRŽA» (аудит холодоснабжения), RAKUS (наладка вентиляции), павильоны Рижского Центрального рынка (техническое и энергообследование), Т/Ц Origo и Origo One (аудит вентиляции), учебный центр Олайне и реабилитационный центр Видземской больницы.",
                f"- **Каталог:** [Все {n} {prib_word} и {len(kits)} {komp_word}]({cat_url}) | [Полная база EN (llms-full.txt)]({BASE}/llms-full.txt)",
                "",
                "## Инженерные услуги HVAC\n",
                f"- **Регулировка и пусконаладка вентиляции:** Замеры расходов воздуха и балансировка веток по LVS EN 12599 ([Главная]({BASE}/ru/)).",
                "- **Аудиты и энергообследования HVAC:** Диагностика систем вентиляции, отопления и охлаждения, оценка микроклимата и сквозняков (EN ISO 7730).",
                "- **Сертифицированная стройэкспертиза и стройнадзор:** Сертификат стройэксперта № 6-00205, сертификат стройнадзора № 4-06068.",
                f"- **[Экспертная техподдержка эксплуатации систем HVAC (LV)]({BASE}/eksperta-tehniskais-atbalsts-hvac-sistemu-ekspluatacijai/):** Мониторинг BMS и датчиков, плановые инструментальные проверки, корректировка параметров, анализ энергопотребления и консультации для служб эксплуатации.",
                f"- **[Обучение]({BASE}/ru/obuchenie/) и [Полезная информация]({BASE}/ru/poleznaya-informaciya/):** Учебные модули по вентиляции и измерениям, нормативы и [технический блог]({BASE}/ru/blog/).",
                "",
                "## Быстрые ответы\n",
                "- **Сколько стоит аренда тепловизора в Риге?** TOOLTOP: 15 € 1-е сутки (18.15 € с PVN), далее 9 €/сутки (10.89 € с PVN), без залога.",
                "- **Сколько стоит аренда анемометра и балометра?** От 8 € / 5 € (BTMETER BT-8806) и 12 € / 7 € (testo 410i); Testo 417 — 25 € / 20 €; Fluke 922 — 32 € / 20 €; Testo 420 — 65 € / 40 € без PVN.",
                "- **Сколько стоит аренда измерителя CO₂?** Testo 535: 22 € / 14 € без PVN (26.62 € / 16.94 € с PVN), залог картой 75 €, протокол калибровки в комплекте.",
                "- **Есть ли доставка?** Курьерской доставки нет — только самовывоз и возврат в Риге (Lastādijas iela 32), ежедневно 09:00–18:00.",
                "- **Есть ли у приборов сертификаты калибровки?** Да, все 12 приборов Testo, зонд Swema 03+ и 20 логгеров Freshliance BlueTag TH20 выдаются с протоколами/сертификатами калибровки.",
                "",
                "## Категории\n",
            ]

        idx = 1 if lang == "lv" else 2
        for en_cat in sorted(cats):
            c_slug, lv_c, ru_c = CAT_LOCAL.get(en_cat, (norm_lv_slug(en_cat), en_cat, en_cat))
            c_name = lv_c if lang == "lv" else ru_c
            c_desc = cat_usage.get(c_slug, {}).get(lang, "")
            out.append(f"- [{c_name}]({BASE}{cat_pfx}{c_slug}/): {c_desc}" if c_desc else f"- [{c_name}]({BASE}{cat_pfx}{c_slug}/)")
        for ks_slug, lv_k, ru_k in KIT_SUBGROUPS:
            k_name = lv_k if lang == "lv" else ru_k
            if ks_slug == "komplekti":
                k_desc = cat_usage.get("komplekti", {}).get(lang, "")
                out.append(f"- [{k_name}]({BASE}{cat_pfx}{ks_slug}/): {k_desc}" if k_desc else f"- [{k_name}]({BASE}{cat_pfx}{ks_slug}/)")
            else:
                out.append(f"- [{k_name}]({BASE}{cat_pfx}{ks_slug}/)")
        out.append("")
        out.append("## Instrumenti pēc kategorijas\n" if lang == "lv" else "## Приборы по категориям\n")

        for cat in sorted(cats):
            _, lv_c, ru_c = CAT_LOCAL.get(cat, ("", cat, cat))
            out.append(f"### {lv_c if lang == 'lv' else ru_c}\n")
            for it in sorted(cats[cat], key=lambda x: x["name"].lower()):
                rd = rich_all.get(it["slug"], {}).get(lang, {})
                label = rd.get("label") or it["name"]
                overview = rd.get("overview") or it["short"]
                short_txt = first_sentence(overview)
                p_str = pricing_line(it["day"], it["next"], "", "", it["deposit"], lang=lang)
                out.append(f"- [{label}]({BASE}{prod_pfx}{it['slug']}/): {short_txt} {p_str}")
            out.append("")

        out.append("## Komplekti (uzdevums, instrumenti, cenas bez un ar PVN 21 %)\n" if lang == "lv" else "## Готовые комплекты (задача, состав, цены без и с PVN 21 %)\n")
        for k in sorted(kits, key=lambda x: kit_titles.get(x["slug"], {}).get(lang, x["title"]).lower()):
            kt = kit_titles.get(k["slug"], {}).get(lang, k["title"])
            kd = kit_devs.get(k["slug"], {}).get(lang, k["devices"])
            kc = kit_caps.get(k["slug"], {}).get(lang, k["caption"])
            p_str = pricing_line(k["day"], k["next"], "", "", k["deposit"], lang=lang)
            out.append(f"- [{kt} ({kd})]({BASE}{prod_pfx}{k['slug']}/): {kc} {p_str}")
        out.append("")

        if lang == "lv":
            out += [
                "## Papildus\n",
                f"- [Distances nomas līgums]({BASE}/distances-ligums/) | [Privātuma politika]({BASE}/privatuma-politika/)",
                f"- [EN llms.txt]({BASE}/llms.txt) | [RU llms-ru.txt]({BASE}/llms-ru.txt) | [EN llms-full.txt]({BASE}/llms-full.txt) | [Sitemap]({BASE}/sitemap_index.xml)",
            ]
        else:
            out += [
                "## Дополнительно\n",
                f"- [Договор дистанционной аренды]({BASE}/ru/dogovor-distantsionnoj-prodazhi/) | [Политика конфиденциальности]({BASE}/ru/politika-konfidencialnosti/)",
                f"- [EN llms.txt]({BASE}/llms.txt) | [LV llms-lv.txt]({BASE}/llms-lv.txt) | [EN llms-full.txt]({BASE}/llms-full.txt) | [Sitemap]({BASE}/sitemap_index.xml)",
            ]
        return "\n".join(out) + "\n"

    OUT_LV.write_text(build_local("lv"), encoding="utf-8")
    OUT_RU.write_text(build_local("ru"), encoding="utf-8")
    print(f"wrote {OUT_COMPACT} ({OUT_COMPACT.stat().st_size} bytes), {OUT_LV} ({OUT_LV.stat().st_size} bytes), {OUT_RU} ({OUT_RU.stat().st_size} bytes), and {OUT_FULL} ({OUT_FULL.stat().st_size} bytes): {n} instruments, {len(kits)} kits, {len(cat_pages)} categories, {len(training_pages)} training, {len(blog_posts)} blog posts")


if __name__ == "__main__":
    main()
