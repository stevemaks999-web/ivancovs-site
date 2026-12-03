#!/usr/bin/env python3
"""Собирает llms.txt (английский) из живого сайта и data/woocommerce-import-en.csv.
Запуск: python3 scripts/build_llms.py  -> src/wp-content/themes/ivancovs/assets/llms.txt"""
import csv, json, re, time, urllib.request, html
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "src/wp-content/themes/ivancovs/assets/llms.txt"
BASE = "https://ivancovs.com"

def get(u):
    for i in range(5):
        try:
            time.sleep(0.4)
            return urllib.request.urlopen(urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0"}), timeout=30).read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            if i == 4:
                raise
            time.sleep(3 * (i + 1))

rows = {r["Name"].strip().lower(): r for r in csv.DictReader(open(ROOT / "data/woocommerce-import-en.csv", encoding="utf-8"))}
kit_php = (ROOT / "src/wp-content/themes/ivancovs/inc/kit-titles.php").read_text(encoding="utf-8")
kit_titles_block = kit_php.split("function ivs_kit_device_titles()")[0]
kit_en = {}
for lv_title, en_title in re.findall(r"'([^']+)'\s*=>\s*array\(\s*'[^']+',\s*'([^']+)'\s*\)", kit_titles_block):
    kit_en[lv_title.lower()] = en_title
lv_to_en_dev = [
    ("Anesok endoskops", "Anesok borescope"),
    ("Termokamera Tooltop T3/T7", "Tooltop T3/T7 thermal imager"),
    ("Dūmu ģenerators Telesin C40", "Telesin C40 smoke generator"),
    ("Refraktometrs RHA-503ATC", "Refractometer RHA-503ATC"),
    ("Gāzes analizators Bosean BH-4S", "Bosean BH-4S gas detector"),
]
urls = [u for u in re.findall(r"<loc>([^<]+)", get(BASE + "/product-sitemap.xml")) if "/product/" in u]

cats = {}
kits = []
for u in urls:
    page = get(u)
    en = re.search(r'hreflang="en" href="([^"]+)"', page)
    price = re.search(r'"price"\s*:\s*"([\d.]+)"', page)
    title = re.search(r"<title>([^<]+)", page)
    h1 = re.search(r"<h1[^>]*>([^<]+)", page)
    raw_name = html.unescape(h1.group(1)).replace(" noma Rīgā", "").strip() if h1 else ""
    name = raw_name or (html.unescape(title.group(1)).split(" noma")[0].split(" - ")[0].split(" | ")[0].strip() if title else "")
    if "product-category/komplekti/" in page:
        en_devs = name
        for lv_d, en_d in lv_to_en_dev:
            en_devs = en_devs.replace(lv_d, en_d)
        t = en_devs
        slug = u.rstrip("/").split("/")[-1]
        for lv_k, en_t in kit_en.items():
            norm = lv_k.replace("ā","a").replace("ē","e").replace("ī","i").replace("ū","u").replace("č","c").replace("ģ","g").replace("ķ","k").replace("ļ","l").replace("ņ","n").replace("š","s").replace("ž","z")
            norm_slug = re.sub(r"[^a-z0-9]+", "-", norm).strip("-")
            if norm_slug == slug:
                t = f"{en_t} ({en_devs})"
                break
        kits.append((t, price.group(1) if price else "", en.group(1) if en else u))
        continue
    row = rows.get(name.lower()) or next((r for k, r in sorted(rows.items(), key=lambda kv: -len(kv[0])) if k and (k in name.lower() or name.lower() in k)), None)
    if not (en and price and row):
        continue
    cat = row["Categories"].replace("\\,", ",")
    cats.setdefault(cat, []).append((row["Name"], price.group(1), row["Short description"], en.group(1)))

n = sum(len(v) for v in cats.values())
L = []
L.append("# IVANCOVS: measuring instrument rental in Riga, Latvia\n")
L.append("> IVANCOVS (SIA Delumix) rents professional measuring instruments by the day in Riga, Latvia: air velocity and flow meters, differential pressure gauges, thermal cameras, gas analysers, CO₂ and air-quality meters, data loggers, thickness gauges, vibration, sound and electrical testers. Customers are HVAC engineers, ventilation contractors, building services and energy auditors, and homeowners who need a tool for a few days instead of buying it. The site is in Latvian, Russian and English. Prices are in euros per day; longer rentals have weekly and monthly rates.\n")
L.append("## Key facts\n")
L += [
 "- Pick-up and return: Lastādijas iela 32, Rīga, LV-1050, daily 9:00-18:00; weekends by arrangement.",
 "- Phone / WhatsApp / Telegram: +371 25553244. E-mail: dmitrijs@ivancovs.com.",
 "- Booking: choose dates on the instrument page.",
 "- Deposit: for instruments with a purchase value from 500 EUR it is 15 % of the market price, at most 200 EUR; cheaper instruments need no deposit. The deposit is paid in cash at pick-up and returned in cash after the instrument is checked.",
 "- At pick-up show one ID document (passport, driving licence or ID card).",
 f"- Catalog: {n} instruments in {len(cats)} categories, plus ready-made kits for typical jobs (ventilation and air, heating and cooling, electrical certification and warehouses, car and plumbing diagnostics).",
 "- Training and practical articles on measurements (air balancing, ingress protection, leak testing, duct cleaning) are in the blog and training sections.",
 "",
]
L.append("## Main pages\n")
L += [
 f"- [Catalog, English]({BASE}/en/rent/): all instruments with daily prices",
 f"- [Katalogs, latviešu]({BASE}/noma/): visi mērinstrumenti ar cenām par dienu",
 f"- [Каталог, русский]({BASE}/ru/arenda/): все приборы с ценами за сутки",
 f"- [Sitemap]({BASE}/sitemap_index.xml)",
 f"- [Privacy policy]({BASE}/en/privacy-policy/)",
 "",
]
L.append("## Instruments by category (price per day, EUR)\n")
for cat in sorted(cats):
    L.append(f"### {cat}\n")
    for name, price, desc, url in sorted(cats[cat]):
        L.append(f"- [{name}]({url}): {desc} From {price} EUR/day.")
    L.append("")
if kits:
    L.append("## Ready-made kits (several instruments for one job, price per day, EUR)\n")
    for t, pr, u in sorted(kits):
        L.append(f"- [{t}]({u}): From {pr} EUR/day.")
    L.append("")
L.append("## Optional\n")
L.append("- Each instrument page has a use-case block, a FAQ, technical specifications and the contents of the rental set.")
OUT.write_text("\n".join(L) + "\n", encoding="utf-8")
print("wrote", OUT, n, "instruments", len(cats), "categories")
