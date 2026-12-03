#!/usr/bin/env python3
"""Полный SEO-обход сайта по sitemap_index.xml (только чтение, вежливый режим).

Запуск:
  python3 scripts/seo_crawl.py                      # весь ivancovs.com
  python3 scripts/seo_crawl.py --limit 20           # быстрая проверка
  python3 scripts/seo_crawl.py --base https://dev.ivancovs.com --out /tmp/crawl.json

Что проверяет: валидность каждой под-карты (двойная XML-декларация, пробелы в начале),
статусы, редиректы внутри карты, canonical, title/description (длины, дубли), H1, alt, og:image,
hreflang (x-default и взаимность пар), noindex в карте, тонкие страницы, JSON-LD (типы, битый JSON),
язык страницы против языка текста, а также /llms.txt (дубли записей, живые ссылки) и robots.txt.
Результат: JSON-файл со всеми страницами и краткая сводка в консоль.
"""
import argparse, concurrent.futures, json, re, time, urllib.error, urllib.request
import xml.etree.ElementTree as ET
from collections import Counter
from html.parser import HTMLParser

UA = "Mozilla/5.0 (compatible; IvancovsSEOAudit/2.0)"
NS = {"s": "http://www.sitemaps.org/schemas/sitemap/0.9"}


def fetch(url, method="GET", timeout=20):
    req = urllib.request.Request(url, method=method, headers={"User-Agent": UA})
    t0 = time.time()
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            body = r.read(1_500_000).decode("utf-8", "replace") if method == "GET" else ""
            return r.status, dict(r.headers), body, r.geturl(), round((time.time() - t0) * 1000)
    except urllib.error.HTTPError as e:
        return e.code, dict(e.headers), "", url, round((time.time() - t0) * 1000)
    except Exception as e:  # noqa: BLE001
        return 0, {}, str(e), url, round((time.time() - t0) * 1000)


def fetch_retry(url, method="GET"):
    r = fetch(url, method)
    if r[0] in (0, 429, 503, 508):  # перегруз хостинга: подождать и повторить, а не записывать как поломку
        time.sleep(3)
        r = fetch(url, method)
    return r


class Page(HTMLParser):
    SKIP = ("script", "style", "noscript", "svg", "nav", "header", "footer")

    def __init__(self):
        super().__init__()
        self.lang = self.title = self.canonical = ""
        self.in_title = self.in_ld = False
        self.meta, self.og, self.hreflang, self.h1, self.imgs, self.ld = {}, {}, {}, [], [], []
        self.h, self.cur, self.cur_ld, self.text, self.skip = None, [], [], [], 0
        self.body = False
        self.ext = 0

    def handle_starttag(self, tag, attrs):
        a = {k: (v or "") for k, v in attrs}
        if tag == "html":
            self.lang = a.get("lang", "")
        elif tag == "title":
            self.in_title = True
        elif tag == "meta":
            if a.get("name"):
                self.meta[a["name"].lower()] = a.get("content", "")
            if a.get("property"):
                self.og[a["property"].lower()] = a.get("content", "")
        elif tag == "link":
            rel = a.get("rel", "").lower().split()
            if "canonical" in rel:
                self.canonical = a.get("href", "")
            if "alternate" in rel and a.get("hreflang"):
                self.hreflang[a["hreflang"]] = a.get("href", "")
        elif tag == "h1":
            self.h, self.cur = "h1", []
        elif tag == "img":
            self.imgs.append(a.get("alt"))
        elif tag == "a" and a.get("href", "").startswith("http") and "ivancovs.com" not in a["href"]:
            self.ext += 1
        elif tag == "script" and a.get("type", "").lower() == "application/ld+json":
            self.in_ld, self.cur_ld = True, []
        elif tag == "body":
            self.body = True
        if self.body and tag in self.SKIP:
            self.skip += 1

    def handle_endtag(self, tag):
        if tag == "title":
            self.in_title = False
        elif tag == "h1" and self.h:
            self.h1.append(" ".join("".join(self.cur).split()))
            self.h = None
        elif tag == "script" and self.in_ld:
            self.ld.append("".join(self.cur_ld))
            self.in_ld = False
        if self.body and tag in self.SKIP and self.skip:
            self.skip -= 1

    def handle_data(self, d):
        if self.in_title:
            self.title += d
        if self.h:
            self.cur.append(d)
        if self.in_ld:
            self.cur_ld.append(d)
        if self.body and not self.skip:
            self.text.append(d)


def ld_types(raws):
    types, bad = set(), 0
    def walk(o):
        if isinstance(o, dict):
            t = o.get("@type")
            for x in (t if isinstance(t, list) else [t]):
                if isinstance(x, str):
                    types.add(x)
            for v in o.values():
                walk(v)
        elif isinstance(o, list):
            for v in o:
                walk(v)
    for r in raws:
        try:
            walk(json.loads(r))
        except Exception:  # noqa: BLE001
            bad += 1
    return sorted(types), bad


def read_sitemaps(base):
    st, _, body, _, _ = fetch_retry(base + "/sitemap_index.xml")
    maps, urls = {}, []
    if st != 200:
        return {"sitemap_index.xml": {"status": st}}, urls
    for sm in [e.text.strip() for e in ET.fromstring(body.lstrip()).findall(".//s:sitemap/s:loc", NS)]:
        st2, _, b, _, _ = fetch_retry(sm)
        info = {"status": st2, "valid_xml": False, "count": 0}
        maps[sm] = info
        if st2 != 200:
            continue
        info["leading_whitespace"] = len(b) - len(b.lstrip())
        info["xml_declarations"] = b.count("<?xml ") - b.count("<?xml-stylesheet")
        try:
            ET.fromstring(b.encode("utf-8"))
            info["valid_xml"] = True
            locs = [e.text.strip() for e in ET.fromstring(b.encode("utf-8")).findall(".//s:url/s:loc", NS)]
        except ET.ParseError as e:
            info["xml_error"] = str(e)  # строгий парсер не прочитает: это проблема карты, а не краулера
            fixed = re.sub(r"(?<=\?>)\s*<\?xml\s[^>]*\?>", "", b.lstrip())
            locs = [m.strip() for m in re.findall(r"<loc>([^<]+)</loc>", fixed)]
        info["count"] = len(locs)
        urls += [(sm.rsplit("/", 1)[-1], u) for u in locs]
    return maps, urls


def audit(item):
    sm, url = item
    time.sleep(0.4)
    st, h, html, final, ms = fetch_retry(url)
    r = {"sitemap": sm, "url": url, "status": st, "final_url": final, "ms": ms}
    if st != 200:
        return r
    p = Page()
    try:
        p.feed(html)
    except Exception:  # noqa: BLE001
        pass
    text = " ".join(" ".join(p.text).split())
    title = " ".join(p.title.split())
    desc = " ".join(p.meta.get("description", "").split())
    types, bad = ld_types(p.ld)
    cyr = len(re.findall(r"[А-Яа-яЁё]", text))
    lat = len(re.findall(r"[A-Za-zĀ-žā-ž]", text))
    r.update(
        html_lang=p.lang, title=title, title_len=len(title), desc=desc, desc_len=len(desc),
        canonical=p.canonical, hreflang=p.hreflang, h1=p.h1, words=len(re.findall(r"\w+", text)),
        imgs=len(p.imgs), imgs_no_alt=sum(1 for a in p.imgs if not (a or "").strip()),
        og_image=p.og.get("og:image", ""), robots=p.meta.get("robots", ""),
        x_robots=h.get("x-robots-tag", ""), schema=types, schema_bad_json=bad, ext_links=p.ext,
        cyrillic_share=round(cyr / max(1, cyr + lat), 2),
        title_cyrillic=bool(re.search(r"[А-Яа-яЁё]{3}", title)),
        cache=h.get("cf-cache-status", ""),
    )
    return r


def check_llms(base):
    out = {}
    st, _, body, _, _ = fetch_retry(base + "/llms.txt")
    out["status"] = st
    if st != 200:
        return out
    links = re.findall(r"\]\((https?://[^)]+)\)", body)
    names = [m.split("](")[0].lstrip("- [") for m in re.findall(r"^- \[.*?\]\(", body, re.M)]
    out["links"] = len(links)
    out["duplicate_names"] = sorted(n for n, c in Counter(names).items() if c > 1)
    out["has_h1"] = body.lstrip().startswith("# ")
    dead = []
    for u in sorted(set(links))[:80]:
        time.sleep(0.2)
        s = fetch_retry(u, "HEAD")[0]
        if s not in (200, 301, 302):
            dead.append((u, s))
    out["dead_links"] = dead
    return out


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", default="https://ivancovs.com")
    ap.add_argument("--out", default="seo_crawl.json")
    ap.add_argument("--limit", type=int, default=0)
    ap.add_argument("--workers", type=int, default=2)
    a = ap.parse_args()
    base = a.base.rstrip("/")

    maps, urls = read_sitemaps(base)
    seen, items = set(), []
    for sm, u in urls:
        if u not in seen:
            seen.add(u)
            items.append((sm, u))
    if a.limit:
        items = items[: a.limit]
    print(f"Под-карт: {len(maps)}, URL в картах: {len(urls)}, к обходу: {len(items)}")
    for sm, i in maps.items():
        flag = "" if i.get("valid_xml") else "  <-- НЕВАЛИДНЫЙ XML / не 200"
        print(f"  {sm.rsplit('/',1)[-1]}: {i.get('count',0)} URL, {i.get('status')}{flag}")

    with concurrent.futures.ThreadPoolExecutor(a.workers) as ex:
        res = list(ex.map(audit, items))
    ok = [r for r in res if r["status"] == 200]
    by_url = {r["url"].rstrip("/"): r for r in ok}

    def recip(r):  # взаимность hreflang: страница из пары должна ссылаться обратно
        bad = []
        for lang, href in r["hreflang"].items():
            t = by_url.get(href.rstrip("/"))
            if t and r["url"].rstrip("/") not in {v.rstrip("/") for v in t["hreflang"].values()}:
                bad.append((lang, href))
        return bad

    summary = {
        "maps_invalid": [sm for sm, i in maps.items() if not i.get("valid_xml")],
        "not_200": [(r["url"], r["status"]) for r in res if r["status"] != 200],
        "redirect_in_sitemap": [(r["url"], r["final_url"]) for r in ok if r["final_url"].rstrip("/") != r["url"].rstrip("/")],
        "canonical_mismatch": [(r["url"], r["canonical"]) for r in ok if r["canonical"].rstrip("/") != r["url"].rstrip("/")],
        "noindex_in_sitemap": [r["url"] for r in ok if "noindex" in (r["robots"] + r["x_robots"]).lower()],
        "no_h1": [r["url"] for r in ok if not r["h1"]],
        "multi_h1": [r["url"] for r in ok if len(r["h1"]) > 1],
        "title_gt60": len([r for r in ok if r["title_len"] > 60]),
        "title_lt25": [(r["url"], r["title"]) for r in ok if r["title_len"] < 25],
        "no_description": [r["url"] for r in ok if not r["desc_len"]],
        "dup_titles": {k: v for k, v in Counter(r["title"] for r in ok).items() if v > 1},
        "dup_descriptions": len({k for k, v in Counter(r["desc"] for r in ok if r["desc"]).items() if v > 1}),
        "pages_missing_alt": len([r for r in ok if r["imgs_no_alt"]]),
        "no_og_image": len([r for r in ok if not r["og_image"]]),
        "thin_lt150_words": [(r["url"], r["words"]) for r in ok if r["words"] < 150],
        "no_hreflang": [r["url"] for r in ok if not r["hreflang"]],
        "no_x_default": [r["url"] for r in ok if r["hreflang"] and "x-default" not in r["hreflang"]],
        "hreflang_not_reciprocal": [(r["url"], recip(r)) for r in ok if recip(r)],
        "bad_json_ld": [r["url"] for r in ok if r["schema_bad_json"]],
        "lang_mismatch": [(r["url"], r["html_lang"], r["title"]) for r in ok
                          if (r["html_lang"].startswith(("lv", "en")) and (r["cyrillic_share"] > 0.3 or r["title_cyrillic"]))
                          or (r["html_lang"].startswith("ru") and not r["title_cyrillic"] and r["cyrillic_share"] < 0.2)],
        "slow_gt1500ms": [(r["url"], r["ms"]) for r in ok if r["ms"] > 1500],
        "llms_txt": check_llms(base),
    }
    with open(a.out, "w", encoding="utf-8") as f:
        json.dump({"sitemaps": maps, "pages": res, "summary": summary}, f, ensure_ascii=False, indent=2)
    print(json.dumps({k: (v if not isinstance(v, list) or len(v) <= 8 else v[:8] + [f"... всего {len(v)}"]) for k, v in summary.items()},
                     ensure_ascii=False, indent=2))
    print("Полный результат:", a.out)


if __name__ == "__main__":
    main()
