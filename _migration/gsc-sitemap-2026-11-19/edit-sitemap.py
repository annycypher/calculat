"""Правка sitemap.xml: lastmod только у изменившихся адресов.

    py -3 edit-sitemap.py [--write]

Без --write — только показывает diff и новые lastmod.
Меняет исключительно текст <lastmod> внутри нужного <url>, остальное байт-в-байт.
"""
import difflib
import io
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
SRC = os.path.join(HERE, "sitemap-before.xml")
DST = os.path.join(HERE, "sitemap-after.xml")

# что на что меняем: адрес -> новая дата
TARGETS = {
    "https://calc-doc.ru/converters/image-converter/": "2026-11-19",
    "https://calc-doc.ru/blog/vychet-lechenie-obuchenie/": "2026-11-17",
    "https://calc-doc.ru/blog/nalog-samozanyatogo-2026/": "2026-11-17",
    "https://calc-doc.ru/blog/kak-oplachivaetsya-bolnichnyy/": "2026-11-17",
}

BLOCK = re.compile(r"<url>\s*<loc>(?P<loc>.*?)</loc>\s*<lastmod>(?P<lm>.*?)</lastmod>", re.S)


def patch(text):
    changed = []

    def repl(m):
        loc = m.group("loc")
        if loc in TARGETS and m.group("lm") != TARGETS[loc]:
            changed.append((loc, m.group("lm"), TARGETS[loc]))
            new = m.group(0).replace("<lastmod>%s</lastmod>" % m.group("lm"),
                                     "<lastmod>%s</lastmod>" % TARGETS[loc], 1)
            return new
        return m.group(0)

    out = BLOCK.sub(repl, text)
    return out, changed


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    write = "--write" in sys.argv
    with io.open(SRC, "r", encoding="utf-8", newline="") as fh:
        before = fh.read()

    after, changed = patch(before)
    locs_before = before.count("<loc>")
    locs_after = after.count("<loc>")

    print("адресов: было %d, стало %d" % (locs_before, locs_after))
    print("правок lastmod: %d" % len(changed))
    for loc, old, new in changed:
        print("  %s: %s -> %s" % (loc, old, new))
    missing = [u for u in TARGETS if u not in before]
    if missing:
        print("НЕ НАЙДЕНЫ в карте: %s" % missing)
        return 2
    if locs_before != locs_after:
        print("ОШИБКА: изменилось число адресов — правку не пишу")
        return 3

    diff = list(difflib.unified_diff(before.splitlines(), after.splitlines(),
                                     "sitemap-before.xml", "sitemap-after.xml", lineterm="", n=2))
    print("строк diff: %d" % len(diff))
    for line in diff[:40]:
        print(line)

    if write:
        with io.open(DST, "w", encoding="utf-8", newline="") as fh:
            fh.write(after)
        print("записано: %s (%d Б)" % (DST, os.path.getsize(DST)))
    else:
        print("(без --write: файл не записан)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
