"""Проверка соцпостов перед отправкой на сайт.

    py -3 check-soc.py <папка>

В папке должны лежать `tg.txt` и `vk.txt`. Считает длину в единицах UTF-16
(как Telegram: эмодзи = 2), проверяет ссылки и хештеги.
"""
import io
import os
import re
import sys

TG_MAX = 1000
VK_MAX = 2500


def utf16(text):
    return len(text.encode("utf-16-le")) // 2


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    folder = sys.argv[1] if len(sys.argv) > 1 else os.path.join("soc", "35")
    problems = []

    for name, limit in (("tg.txt", TG_MAX), ("vk.txt", VK_MAX)):
        path = os.path.join(folder, name)
        text = io.open(path, encoding="utf-8", newline="").read().strip()
        length = utf16(text)
        links = re.findall(r"https://calc-doc\.ru/[^\s)]+", text)
        tags = re.findall(r"#\w+", text)
        ok_len = length <= limit
        ok_links = len(links) >= 2
        ok_tags = 4 <= len(tags) <= 8

        print("%-7s %4d / %d симв. | ссылок %d | хештегов %d | %s"
              % (name, length, limit, len(links), len(tags),
                 "OK" if ok_len and ok_links and ok_tags else "ПРОБЛЕМА"))

        for link in links:
            print("        ", link)

        if not ok_len:
            problems.append(name + ": длина " + str(length))

        if not ok_links:
            problems.append(name + ": ссылок " + str(len(links)))

        if not ok_tags:
            problems.append(name + ": хештегов " + str(len(tags)))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")

    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
