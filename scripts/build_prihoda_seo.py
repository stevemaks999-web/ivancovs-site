#!/usr/bin/env python3
"""Генерирует отдельные llms.txt, llms-full.txt и sitemap.xml для витрины Prihoda (только Латвия, LV/RU/EN).

Файлы пишутся с меткой __ORIGIN__, которую роутер ivancovs-prihoda-router.php подставляет на лету
(dev.ivancovs.com на тесте, ivancovs.com на боевом сайте при выходе в прод).
Запуск: python3 scripts/build_prihoda_seo.py
"""
import html as htmllib
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PAGES_DIR = ROOT / "src/wp-content/themes/prihoda/pages"
ASSETS_DIR = ROOT / "src/wp-content/themes/prihoda/assets"

OUT_LLMS = ASSETS_DIR / "llms.txt"
OUT_LLMS_FULL = ASSETS_DIR / "llms-full.txt"
OUT_SITEMAP = ASSETS_DIR / "sitemap.xml"

ORIGIN_TOK = "__ORIGIN__"


def strip_html(raw: str) -> str:
    txt = re.sub(r"<script.*?</script>", "", raw, flags=re.S | re.I)
    txt = re.sub(r"<style.*?</style>", "", txt, flags=re.S | re.I)
    txt = re.sub(r"<(br|p|div|li|h[1-6]|tr|figcaption|summary)[^>]*>", "\n", txt, flags=re.I)
    txt = re.sub(r"<[^>]+>", " ", txt)
    txt = htmllib.unescape(txt).replace("\xa0", " ")
    lines = [" ".join(line.split()).strip() for line in txt.splitlines()]
    return "\n".join(line for line in lines if line)


def parse_page(path: Path) -> dict:
    raw = path.read_text(encoding="utf-8")
    name = path.name
    lang = name.split("__", 1)[0]

    title_m = re.search(r"<title>(.*?)</title>", raw, re.S)
    desc_m = re.search(r'<meta name="description" content="(.*?)"', raw, re.S)
    canon_m = re.search(r'<link rel="canonical" href="([^"]+)"', raw)

    alternates = {}
    for hl, href in re.findall(r'<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">', raw):
        alternates[hl] = href

    main_m = re.search(r"<main[^>]*>(.*?)</main>", raw, re.S)
    body = strip_html(main_m.group(1) if main_m else raw)

    faqs = []
    ld_m = re.search(r'<script type="application/ld\+json">(.*?)</script>', raw, re.S)
    if ld_m:
        try:
            data = json.loads(ld_m.group(1))
            for node in data.get("@graph", []):
                if node.get("@type") == "FAQPage":
                    for q in node.get("mainEntity", []):
                        qn = q.get("name", "").strip()
                        qa = q.get("acceptedAnswer", {}).get("text", "").strip()
                        if qn and qa:
                            faqs.append((qn, qa))
        except Exception:
            pass

    pdfs = sorted(set(re.findall(r'href="(__D__[^"]+\.pdf)"', raw)))
    return {
        "file": name,
        "lang": lang,
        "title": htmllib.unescape(title_m.group(1).strip()) if title_m else name,
        "desc": htmllib.unescape(desc_m.group(1).strip()) if desc_m else "",
        "url": canon_m.group(1) if canon_m else "",
        "alternates": alternates,
        "body": body,
        "faqs": faqs,
        "pdfs": pdfs,
    }


def build_llms(pages: list[dict]) -> str:
    by_lang = {"lv": [], "ru": [], "en": []}
    for p in pages:
        if p["lang"] in by_lang:
            by_lang[p["lang"]].append(p)

    lines = [
        "# Prihoda Fabric Air Ducts — Latvia (SIA Prihoda.lv)",
        "",
        "> Official Prihoda distributor in Latvia (**SIA Prihoda.lv**, reg. no. 40203017764, listed on prihoda.com). Engineering calculation (Air Tailor 2, CFD, Revit BIM) and factory supply of Prihoda textile air distribution systems **for Latvia only**.",
        "",
        "## Scope & Entity Separation",
        "- Separate business direction hosted on the same domain as IVANCOVS measuring instrument rental (`/noma/`).",
        "- Do not mix Prihoda fabric air duct supply (`#prihoda-latvia`) with instrument rental (`#organization`, SIA Delumix).",
        "- Territory: **Latvia (LV) only** — no sales/distribution rights in LT, EE, FI, or UA.",
        "- Languages: Latvian (LV, primary), Russian (RU), English (EN).",
        "- Services provided: Free Air Tailor 2 calculation within 24 hours + complete factory supply with suspension kit and QR documentation.",
        "- Services NOT provided: No installation labour, no fabric washing contracts.",
        "",
        "## Contact",
        "- Contact person: Mg.sc.ing. Dmitrijs Ivancovs (Latvian construction expert cert. no. 6-00205, supervision cert. no. 4-06068)",
        "- Address: Lastādijas iela 32, Rīga, LV-1050, Latvia",
        "- Phone / WhatsApp: +371 25553244",
        "- Email: prihoda@prihoda.lv / dmitrijs@ivancovs.com",
        f"- Full reference: {ORIGIN_TOK}/auduma-gaisa-vadi/llms-full.txt",
        f"- Sitemap: {ORIGIN_TOK}/auduma-gaisa-vadi/sitemap.xml",
        "",
        "## Key Verified Facts (Manufacturer Catalogues 2025/2026)",
        "- Manufacturer: Prihoda s.r.o. (Czech Republic, since 1994, 120,000+ projects, 99% on-time dispatch).",
        "- Diameters: Ø 100–2000 mm (19 standard steps), 7 cross-section profiles, sections up to 200 m, Zip joints.",
        "- Air throw: Microperforation 0–1.5 m (Bevel 0–3 m), Fabric Pockets 3–12 m, small nozzles 4–15 m, big/adjustable nozzles 10–30 m.",
        "- Fire safety (EN 13501-1): B-s1, d0 for polyester grades (PMI/PMS/PMSre/PMC/PMR/PLS); Class A for glass fabric NHE.",
        "- Sustainability: Prihoda Recycled (PMSre/NMSre, 100% REPREVE® PET, 13 bottles/m², 20-year warranty, EPD 2026).",
        "- Reference cost comparison (8 m industrial hall, 487 m main + 732 m distribution): €102,129 metal spiral vs €32,061 100% Prihoda (−68%; materials −61%, installation labour −90%). Reference case only, not a price list.",
        "",
    ]

    labels = {
        "lv": "Latvian Pages (LV — primary)",
        "ru": "Russian Pages (RU)",
        "en": "English Pages (EN)",
    }
    for lang in ("lv", "ru", "en"):
        lines.append(f"## {labels[lang]}")
        for p in sorted(by_lang[lang], key=lambda x: x["url"]):
            desc = f": {p['desc']}" if p["desc"] else ""
            lines.append(f"- [{p['title']}]({p['url']}){desc}")
        lines.append("")

    return "\n".join(lines).rstrip() + "\n"


def build_llms_full(pages: list[dict]) -> str:
    lines = [
        "# Prihoda Fabric Air Ducts — Latvia (Full AI Knowledge Base)",
        "",
        "Entity: SIA Prihoda.lv (reg. no. 40203017764, official Prihoda distributor in Latvia).",
        "Territory: Latvia (LV) only. Languages: LV, RU, EN.",
        "Scope: Free 24h Air Tailor 2 calculation + factory supply only (no installation, no washing).",
        "Separate from IVANCOVS instrument rental (`/noma/`, `#organization`).",
        "Contact: Mg.sc.ing. Dmitrijs Ivancovs · +371 25553244 · prihoda@prihoda.lv · dmitrijs@ivancovs.com · Lastādijas iela 32, Rīga, LV-1050.",
        "",
        "---",
        "",
        "## Technical Fabrics Summary (10 Grades)",
        "| Grade | Code | Weight (g/m²) | Composition | EN 13501-1 | Key Feature |",
        "|---|---|---|---|---|---|",
        "| Prihoda Premium | PMI / NMI | 229 / 205 | 100% PES | B-s1, d0 | Antistatic + antibacterial, ISO 14644-1 Class 4 |",
        "| Prihoda Classic | PMS / NMS | 215 / 241 | 100% PES | B-s1, d0 | Standard base fabric, 9 standard RAL colours |",
        "| Prihoda Recycled | PMSre / NMSre | 215 / 236 | 100% recycled PES (REPREVE®) | B-s1, d0 | 13 PET bottles/m², EPD 2026, 20-year warranty |",
        "| Prihoda Economy | PMC / NMC | 170 / 200 | 100% PES | B-s1, d0 | Economy grade, 4 standard colours |",
        "| Prihoda Rigid | PMR / NMR | 320 / 352 | 100% PES | B-s1, d0 | High stiffness and density |",
        "| Prihoda Glass | NHE | 460 | 100% glass + 2× PUR | A | Non-combustible Class A |",
        "| Prihoda Light | PLS / NLS | 77 / 95 | 100% PES | B-s1, d0 | Ultra-lightweight |",
        "| Prihoda Plastic | NMF | 300 | 100% PES + 2× PVC | B-s2, d0 | PVC-coated |",
        "| Prihoda Translucent | NMT | 385 | 90% PVC / 10% PES | C | Translucent |",
        "| Prihoda DefrosTex | NLD | 75 | 100% nylon | F | Freezer evaporator defrosting |",
        "",
        "---",
        "",
    ]

    # Include full English + Latvian FAQ & page abstracts (keep file focused & high-signal)
    for lang, heading in (("en", "English Pages & FAQs"), ("lv", "Latvian Pages & FAQs"), ("ru", "Russian Pages & FAQs")):
        lines.append(f"## {heading}")
        lines.append("")
        for p in sorted((x for x in pages if x["lang"] == lang), key=lambda x: x["url"]):
            lines.append(f"### {p['title']}")
            lines.append(f"URL: {p['url']}")
            if p["desc"]:
                lines.append(f"Summary: {p['desc']}")
            if p["faqs"]:
                lines.append("")
                lines.append("FAQs:")
                for q, a in p["faqs"]:
                    lines.append(f"- **Q:** {q}")
                    lines.append(f"  **A:** {a}")
            if p["pdfs"]:
                lines.append("")
                lines.append("Documents: " + ", ".join(p["pdfs"]).replace("__D__", f"{ORIGIN_TOK}/wp-content/themes/prihoda/assets/docs/"))
            lines.append("")

    return "\n".join(lines).rstrip() + "\n"


def build_sitemap(pages: list[dict]) -> str:
    lines = [
        '<?xml version="1.0" encoding="UTF-8"?>',
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"',
        '        xmlns:xhtml="http://www.w3.org/1999/xhtml">',
    ]
    for p in sorted(pages, key=lambda x: (x["lang"], x["url"])):
        lines.append("  <url>")
        lines.append(f"    <loc>{p['url']}</loc>")
        for hl in ("lv-LV", "ru", "en", "x-default"):
            href = p["alternates"].get(hl)
            if href:
                lines.append(f'    <xhtml:link rel="alternate" hreflang="{hl}" href="{href}"/>')
        lines.append("  </url>")
    lines.append("</urlset>")
    return "\n".join(lines) + "\n"


def main():
    ASSETS_DIR.mkdir(parents=True, exist_ok=True)
    pages = [parse_page(p) for p in sorted(PAGES_DIR.glob("*.html"))]
    OUT_LLMS.write_text(build_llms(pages), encoding="utf-8")
    OUT_LLMS_FULL.write_text(build_llms_full(pages), encoding="utf-8")
    OUT_SITEMAP.write_text(build_sitemap(pages), encoding="utf-8")
    print(f"Generated for {len(pages)} pages:")
    print(f"  {OUT_LLMS} ({OUT_LLMS.stat().st_size} bytes)")
    print(f"  {OUT_LLMS_FULL} ({OUT_LLMS_FULL.stat().st_size} bytes)")
    print(f"  {OUT_SITEMAP} ({OUT_SITEMAP.stat().st_size} bytes)")


if __name__ == "__main__":
    main()
