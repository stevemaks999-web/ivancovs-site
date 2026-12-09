#!/usr/bin/env python3
"""Цены Дмитрия от 4.12.2026: «первый день / каждый следующий день», без PVN.

Единый источник: словарь PRICES ниже. Скрипт:
  1. пишет src/wp-content/themes/ivancovs/data/instrument-prices.json (его читает тема и один раз
     применяет к товарам на сайте, см. inc/prices.php);
  2. обновляет файлы импорта data/woocommerce-import-*.csv (цена, неделя, месяц, новое поле _ivs_price_next, снятые приборы в черновик).

Правила: недели и месяца в расчёте больше нет (решение Дмитрия 9.12.2026, сутки календарные); поля week/month остаются в файле только для совместимости со старыми импортами.
Комплект = сумма цен приборов − 10 %, с округлением до 0,5 €. Комплект, где выбыл прибор, снимается.
"""
import csv, json
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "data"
OUT = ROOT / "src/wp-content/themes/ivancovs/data/instrument-prices.json"

# SKU: (первый день, следующий день) или None, если прибор снят с сайта
PRICES = {
    "IVS-01": (70, 40), "IVS-02": (40, 25), "IVS-03": (50, 25), "IVS-04": (30, 15),
    "IVS-05": (15, 10), "IVS-06": (20, 10), "IVS-07": (20, 10), "IVS-08": (20, 10),
    "IVS-09": (10, 7), "IVS-10": (20, 10), "IVS-11": (10, 7), "IVS-12": (20, 10),
    "IVS-13": (40, 25), "IVS-14": (30, 20), "IVS-15": (30, 15), "IVS-16": (25, 15),
    "IVS-17": (20, 15), "IVS-18": (30, 20), "IVS-19": (25, 15), "IVS-20": (10, 5),
    "IVS-21": (20, 15), "IVS-22": (30, 15), "IVS-23": (20, 10), "IVS-24": (15, 7),
    "IVS-25": (15, 7), "IVS-26": (15, 7), "IVS-27": None, "IVS-28": None,
    "IVS-29": None, "IVS-30": (15, 10), "IVS-31": (7, 5), "IVS-32": None,
    "IVS-33": (15, 7), "IVS-34": (10, 5), "IVS-35": (30, 15), "IVS-36": (10, 5),
    "IVS-37": (10, 5), "IVS-38": (80, 50), "IVS-39": (10, 5), "IVS-40": (40, 25),
    "IVS-41": (15, 10), "IVS-42": (25, 18), "IVS-43": (20, 10), "IVS-44": (20, 10),
    "IVS-45": (15, 7), "IVS-46": (30, 20),
}


def half(x):
    return round(x * 2) / 2


def num(x):
    return int(x) if float(x) == int(x) else float(x)


def read(p):
    with open(p, newline="", encoding="utf-8") as f:
        r = csv.DictReader(f)
        return r.fieldnames, list(r)


def main():
    _, inst = read(DATA / "woocommerce-import-lv.csv")
    by_name = {r["Name"].strip().lower(): r["SKU"] for r in inst}
    table = {}
    for sku, p in PRICES.items():
        if p is None:
            table[sku] = {"active": False}
        else:
            first, nxt = p
            table[sku] = {"active": True, "first": num(first), "next": num(nxt), "week": num(4 * nxt), "month": num(16 * nxt)}

    _, kits = read(DATA / "woocommerce-import-kits-lv.csv")
    for k in kits:
        total_f = total_n = 0.0
        ok = True
        for part in k["Meta: _ivs_kit_items"].split(","):
            part = part.strip()
            n = 1
            if "×" in part:
                a, b = part.split("×", 1)
                n, part = int(a), b.strip()
            sku = by_name.get(part.lower())
            if not sku or not table[sku]["active"]:
                ok = False
                break
            total_f += n * table[sku]["first"]
            total_n += n * table[sku]["next"]
        if not ok:
            table[k["SKU"]] = {"active": False}
            continue
        first, nxt = half(total_f * 0.9), half(total_n * 0.9)
        table[k["SKU"]] = {"active": True, "first": num(first), "next": num(nxt), "week": num(4 * nxt),
                           "month": num(16 * nxt), "discount": num(round(total_f - first, 2))}

    OUT.write_text(json.dumps({"vat": "excl", "version": 2, "prices": table}, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")

    for fn in ["woocommerce-import-lv.csv", "woocommerce-import-ru.csv", "woocommerce-import-en.csv",
               "woocommerce-import-kits-lv.csv", "woocommerce-import-kits-ru.csv", "woocommerce-import-kits-en.csv"]:
        names, rows = read(DATA / fn)
        if "Meta: _ivs_price_next" not in names:
            i = names.index("Meta: _ivs_price_week")
            names.insert(i, "Meta: _ivs_price_next")
        for r in rows:
            t = table.get(r["SKU"])
            if not t:
                continue
            if not t["active"]:
                r["Published"] = "0"
                r["Meta: _ivs_price_next"] = ""
                continue
            r["Regular price"] = str(t["first"])
            r["Meta: _ivs_price_next"] = str(t["next"])
            r["Meta: _ivs_price_week"] = str(t["week"])
            r["Meta: _ivs_price_month"] = str(t["month"])
            if "discount" in t and "Meta: _ivs_kit_discount" in r:
                r["Meta: _ivs_kit_discount"] = str(t["discount"])
        with open(DATA / fn, "w", newline="", encoding="utf-8") as f:
            w = csv.DictWriter(f, fieldnames=names, lineterminator="\n")
            w.writeheader()
            w.writerows(rows)
    act = sum(1 for v in table.values() if v["active"])
    print("активных:", act, "снято:", [k for k, v in table.items() if not v["active"]])


if __name__ == "__main__":
    main()
