"""Проверка собранной партии №1: WXR, тексты, длины постов, ссылки.

    py -3 check.py
"""
import io
import os
import re
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET

BASE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_pipeline\партия-01"
PLAN = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_pipeline\plan-snapshot-2026-11-18.md"
NS = {"wp": "http://wordpress.org/export/1.2/", "content": "http://purl.org/rss/1.0/modules/content/"}
problems = []



def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def utf16(text):
    return len(text.encode("utf-16-le")) // 2


def http(url):
    try:
        with urllib.request.urlopen(url, timeout=30) as r:
            return r.getcode()
    except urllib.error.HTTPError as exc:
        return exc.code
    except Exception as exc:                                    # noqa: BLE001
        return str(exc)[:40]


STOP = set("""как что для или при это если надо более менее когда чем его она они все всё
сколько нужно нужен нужна нужны расчёт расчет формулы формула примеры пример можно
который которые считать считаем""".split())


def stems(text):
    """Значимые слова заголовка: без служебных, обрезаны до 6 букв (грубая основа)."""
    out = set()

    for w in re.findall(r"[а-яёa-z0-9]+", text.lower()):
        if len(w) < 5 or w in STOP:
            continue

        out.add(w[:6])

    return out



def plan_rows():
    """Строки снимка плана: (статус, заголовок, slug). Формат — таблица markdown."""
    rows = []

    if not os.path.exists(PLAN):
        return rows

    for line in io.open(PLAN, encoding="utf-8"):
        cells = [c.strip() for c in line.strip().strip("|").split("|")]

        if len(cells) == 5 and cells[0].isdigit():
            rows.append((cells[1], cells[3], cells[4]))

    return rows



def main():
    sys.stdout.reconfigure(encoding="utf-8")

    tree = ET.parse(BASE + r"\articles.wxr")
    channel = tree.getroot().find("channel")
    items = channel.findall("item")

    check("WXR разбирается, статей в партии", len(items) == 2, str(len(items)))

    links = set()

    for item in items:
        slug = item.find("wp:post_name", NS).text
        status = item.find("wp:status", NS).text
        title = item.find("title").text
        metas = {m.find("wp:meta_key", NS).text: m.find("wp:meta_value", NS).text
                 for m in item.findall("wp:postmeta", NS)}

        check(slug + ": статус draft", status == "draft", status)
        check(slug + ": все меты на месте",
              all(k in metas for k in ("_cd_main_html", "_cd_body_html", "_cd_legacy_path",
                                       "_cd_seo_title", "_cd_seo_description", "_cd_updated",
                                       "_cd_tg_post", "_cd_vk_post")),
              ", ".join(sorted(metas)))

        main_html = metas["_cd_main_html"]
        body_html = metas["_cd_body_html"]

        check(slug + ": h1 совпадает с заголовком", "<h1>" + title + "</h1>" in main_html)
        check(slug + ": разделов h2 не меньше 5", main_html.count("<h2>") >= 5, str(main_html.count("<h2>")))
        check(slug + ": FAQ есть", "Частые вопросы" in main_html)
        check(slug + ": шаблон не остался", "vznosy-ip-2026" not in main_html and "vznosy-ip-9973" not in main_html)
        check(slug + ": ссылка на калькулятор в тексте", "/calculators/" in main_html)
        check(slug + ": main входит в body", main_html.rstrip("\n") in body_html)

        words = len(re.sub(r"<[^>]+>", " ", metas["_cd_main_html"].split('<p class="calc-note">')[0]).split())
        check(slug + ": объём 800–1200 слов", 800 <= words <= 1200, str(words))

        check(slug + ": ТГ ≤ 1000", utf16(metas["_cd_tg_post"]) <= 1000, str(utf16(metas["_cd_tg_post"])))
        check(slug + ": VK ≤ 2500", utf16(metas["_cd_vk_post"]) <= 2500, str(utf16(metas["_cd_vk_post"])))
        check(slug + ": в ТГ две ссылки",
              metas["_cd_tg_post"].count("https://calc-doc.ru") == 2,
              str(metas["_cd_tg_post"].count("https://calc-doc.ru")))
        check(slug + ": хештеги в ТГ", len(re.findall(r"#\w", metas["_cd_tg_post"])) >= 4)

        for href in re.findall(r'href="(/[^"]+)"', main_html):
            links.add(href)

    for href in sorted(links):
        code = http("https://calc-doc.ru" + href)
        check("ссылка " + href, code == 200, str(code))

    plan = plan_rows()

    if plan:
        check("снимок плана прочитан", len(plan) >= 30, str(len(plan)) + " записей")

        for item in items:
            title = item.find("title").text
            slug = item.find("wp:post_name", NS).text
            mine = stems(title)
            best, where = 0.0, ""

            for status, ptitle, pslug in plan:
                if pslug == slug:                       # своя же запись в плане — не дубль
                    continue

                other = stems(ptitle)

                if not mine or not other:
                    continue

                ratio = len(mine & other) / min(len(mine), len(other))

                if ratio > best:
                    best, where = ratio, status + " /blog/" + pslug + "/"

            check("тема не дублирует план: " + title[:40], best < 0.5,
                  "ближайшее «%s» — %.0f%%" % (where, best * 100))
    else:
        print("SKIP снимок плана не найден:", PLAN)

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
