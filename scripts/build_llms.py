#!/usr/bin/env python3
"""Собирает llms.txt и llms-full.txt (английский, по спецификации llmstxt.org) из живого сайта, CSV и файлов темы.
Запуск: python3 scripts/build_llms.py -> src/wp-content/themes/ivancovs/assets/llms.txt + llms-full.txt"""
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
BASE = "https://ivancovs.com"


def get(u: str) -> str:
    for i in range(6):
        try:
            time.sleep(0.25)
            req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (compatible; IvancovsLLMSBuilder/1.0)"})
            with urllib.request.urlopen(req, timeout=30) as r:
                return r.read().decode("utf-8", "replace")
        except (urllib.error.URLError, TimeoutError, OSError) as e:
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


def parse_kit_maps():
    kit_php = (ROOT / "src/wp-content/themes/ivancovs/inc/kit-titles.php").read_text(encoding="utf-8")
    titles_blk = kit_php.split("function ivs_kit_device_titles()")[0]
    captions_blk = kit_php.split("function ivs_kit_captions()")[1].split("function ivs_kit_key(")[0]
    kit_en = {}
    for lv_t, en_t in re.findall(r"'([^']+)'\s*=>\s*array\(\s*'[^']+',\s*'([^']+)'\s*\)", titles_blk):
        kit_en[norm_lv_slug(lv_t)] = en_t
    kit_cap = {}
    for lv_t, en_c in re.findall(r"'([^']+)'\s*=>\s*array\(\s*'[^']+',\s*'([^']+)',\s*'[^']+'\s*\)", captions_blk):
        kit_cap[norm_lv_slug(lv_t)] = en_c
    return kit_en, kit_cap


def parse_category_usage():
    seo_php = (ROOT / "src/wp-content/themes/ivancovs/inc/product-seo.php").read_text(encoding="utf-8")
    m = re.search(r"function ivs_category_usage\(\)\s*\{(.*?)\n\}", seo_php, re.S)
    out = {}
    if not m:
        return out
    for slug, en_txt in re.findall(r"'([a-z0-9-]+)'\s*=>\s*array\(.*?'en'\s*=>\s*'([^']+)'", m.group(1), re.S):
        out[slug] = en_txt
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


def pricing_line(day: str, nxt: str, week: str, month: str, deposit: str) -> str:
    """Цены без PVN и с PVN 21%: первый день, каждый следующий, залог. Сутки календарные."""
    def with_vat(v: str) -> str:
        try:
            f = round(float(v) * 1.21, 2)
            return f"{f:.2f}".rstrip("0").rstrip(".")
        except Exception:
            return ""
    if nxt and nxt != day:
        head = f"{day} EUR 1st day ({with_vat(day)} EUR incl. VAT), then {nxt} EUR each next day ({with_vat(nxt)} EUR incl. VAT)"
    else:
        head = f"{day} EUR/day ({with_vat(day)} EUR incl. VAT)"
    if deposit and deposit != "0":
        dep_str = f"card deposit {deposit} EUR"
    else:
        dep_str = "no deposit"
    return f"{head}; {dep_str}. Prices shown excl. and incl. 21% VAT."


def main():
    raw_rows = list(csv.DictReader(open(ROOT / "data/woocommerce-import-en.csv", encoding="utf-8")))
    rows = {}
    for r in raw_rows:
        s = "fluke922" if r.get("SKU") == "IVS-13" else norm_lv_slug(r["Name"])
        rows[s] = r
    kit_en, kit_cap = parse_kit_maps()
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
            en_devs = h1_txt
            for lv_d, en_d in lv_to_en_dev:
                en_devs = en_devs.replace(lv_d, en_d)
            kit_title = kit_en.get(slug, en_devs)
            cap = kit_cap.get(slug, "") or what_for
            kits.append({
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
        week_val = ""
        month_val = ""
        dep_val = book["deposit"] if book["deposit"] != "" else (fmt_num(row.get("Meta: _ivs_deposit", "")) or "0")

        cats.setdefault(cat, []).append({
            "sku": row.get("SKU", ""),
            "name": row["Name"],
            "url": en_u,
            "short": row["Short description"],
            "day": day_val,
            "next": next_val,
            "week": week_val,
            "month": month_val,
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
        desc = cat_usage.get(slug, "")
        cat_pages.append((name, cu, desc, "/en/category/komplekti/" in cu))

    # 3. Fetch EN training pages & blog posts
    page_xml = get(BASE + "/page-sitemap.xml")
    en_train_urls = sorted(set(re.findall(r"<loc>(https://ivancovs\.com/en/training/[^<]+)</loc>", page_xml)))
    training_pages = []
    for tu in en_train_urls:
        p = get(tu)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", p, re.S)
        title = strip_html(h1_m.group(1)) if h1_m else tu.rstrip("/").split("/")[-1]
        meta_d = re.search(r'<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']', p, re.I)
        desc = html.unescape(meta_d.group(1)).strip() if meta_d else ""
        training_pages.append((title, tu, desc))

    post_xml = get(BASE + "/post-sitemap.xml")
    post_urls = [u for u in re.findall(r"<loc>([^<]+)</loc>", post_xml)]
    blog_posts = []
    for pu in post_urls:
        p = get(pu)
        h1_m = re.search(r"<h1[^>]*>(.*?)</h1>", p, re.S)
        title = strip_html(h1_m.group(1)) if h1_m else pu.rstrip("/").split("/")[-1]
        lang_m = re.search(r'<html[^>]+lang=["\']([^"\']+)', p)
        lang_tag = (lang_m.group(1)[:2].upper() if lang_m else "LV")
        meta_d = re.search(r'<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']', p, re.I)
        desc = html.unescape(meta_d.group(1)).strip() if meta_d else ""
        blog_posts.append((title, pu, lang_tag, desc))

    n = sum(len(v) for v in cats.values())

    # 4. Build compact llms.txt
    L = [
        "# IVANCOVS: measuring instrument rental in Riga, Latvia\n",
        "> IVANCOVS (SIA \"Delumix\") rents professional measuring instruments and task-specific kits in Riga, Latvia (1st day plus each next day in calendar days: pickup day counts, return by 12:00 does not, return 12:00–18:00 counts as an extra day; prices shown both excl. and incl. 21% VAT; online payment via Klix), alongside HVAC ventilation balancing, energy audits, and expert assessments led by Mg.sc.ing. Dmitrijs Ivancovs (25 years of experience).\n",
        "## About & Trust Credentials\n",
        "- **Operator:** SIA \"Delumix\" (Reg. No. LV40203480127; Construction company reg. no. 18743).",
        "- **Lead Specialist:** Mg.sc.ing. Dmitrijs Ivancovs — 25 years of practical experience in ventilation balancing, HVAC audits, expert assessments, and training.",
        "- **Official Certificates (Latvia):** Construction expert certificate no. 6-00205; Construction supervision certificate no. 4-06068.",
        "- **Reference Projects (2024–2025):** Art Museum \"RĪGAS BIRŽA\" (cooling supply audit), Riga East Clinical University Hospital (ventilation balancing), Riga Central Market pavilions (technical & energy survey), T/C Origo & Origo One (ventilation audit), Olaine Training Centre and Vidzeme Hospital Rehabilitation Centre (ventilation commissioning & balancing).",
        "- **Client Endorsements:** Recommended by Riga City Council Provision Department (G. Kukuts), SIA BIANT (Technical Director Ē. Ģelzis), and SIA AUKSTUMA SERVISS (Board Member E. Bricis).",
        "",
        "## Rental Terms & Contacts\n",
        "- **Pick-up & Return:** Lastādijas iela 32, Rīga, LV-1050; **every day 09:00–18:00** (including weekends). Return by 12:00 does not count as an extra day; return between 12:00 and 18:00 counts as an extra day.",
        "- **Contact:** Phone / WhatsApp / Telegram: +371 25553244 | E-mail: dmitrijs@ivancovs.com.",
        "- **Online Booking & Payment:** Instant date/time reservation per unit without double bookings; **online payment via Klix** (AS Citadele banka: Visa/Mastercard, Apple Pay, Google Pay, LV/LT/EE internet banks) or on-site by card (phone POS terminal) or bank transfer. **Cash is not accepted.** Invoices include 21% VAT (company details autofill via Latvian Enterprise Register).",
        "- **Pricing Model:** Calendar days (1st day + lower rate for each next day; no weekly or monthly bundles). Every price is displayed both excl. VAT and incl. 21% VAT.",
        "- **Deposit Policy:** Instruments with a purchase value from 500 EUR require a 15% security deposit (capped at 200 EUR); lower-value instruments require no deposit. The deposit is paid **by card** at pick-up and refunded to the card after return and inspection.",
        "- **ID Requirement:** Passport, driving licence, or national ID card at pick-up.",
        "",
        "## Main Catalog & Knowledge Base\n",
        f"- [Catalog, English]({BASE}/en/rent/): All {n} instruments and {len(kits)} kits with first-day and next-day rates (excl. and incl. 21% VAT).",
        f"- [Katalogs, latviešu]({BASE}/noma/): Visi mērinstrumenti un komplekti ar cenām Rīgā.",
        f"- [Каталог, русский]({BASE}/ru/arenda/): Аренда измерительных приборов и комплектов в Риге.",
        f"- [Full Technical Specs & FAQ (llms-full.txt)]({BASE}/llms-full.txt): Complete technical data, rental set contents, usage scenarios, and FAQs.",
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

    L.append("## Instruments by category (1st day, next days, EUR excl. VAT, and deposit)\n")
    for cat in sorted(cats):
        L.append(f"### {cat}\n")
        for it in sorted(cats[cat], key=lambda x: x["name"].lower()):
            p_str = pricing_line(it["day"], it["next"], it["week"], it["month"], it["deposit"])
            L.append(f"- [{it['name']}]({it['url']}): {it['short']} {p_str}")
        L.append("")

    if kits:
        L.append("## Ready-made kits (task, included instruments, rates & deposit)\n")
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
    print(f"wrote {OUT_COMPACT} ({OUT_COMPACT.stat().st_size} bytes) and {OUT_FULL} ({OUT_FULL.stat().st_size} bytes): {n} instruments, {len(kits)} kits, {len(cat_pages)} categories, {len(training_pages)} training, {len(blog_posts)} blog posts")


if __name__ == "__main__":
    main()
