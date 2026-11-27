"""Проверка /blog/: 25 карточек, 3 новые сверху, старые 22 совпадают с бэкапом."""
import re
import sys
import urllib.request

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
BAK = "/home/n/novidesiru/backups/blog-2026-11-17/_cd_main_html.bak"
LIVE = "https://calc-doc.ru/blog/"
RE = re.compile(r'<a class="card" href="/blog/([a-z0-9-]+)/">.*?</a>', re.S)
EXPECTED_NEW = ["vychet-lechenie-obuchenie", "nalog-samozanyatogo-2026", "kak-oplachivaetsya-bolnichnyy"]

problems = []


def norm(html):
    return " ".join(html.split())


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()
    with sftp.open(BAK) as fh:
        old_body = fh.read().decode("utf-8")
    sftp.close()
    client.close()

    live = urllib.request.urlopen(LIVE, timeout=30).read().decode("utf-8")

    old_pairs = [(m.group(1), m.group(0)) for m in RE.finditer(old_body)]
    live_matches = [m for m in RE.finditer(live)]

    print("бэкап: карточек", len(old_pairs))
    print("живая страница: карточек", len(live_matches))

    if len(live_matches) != 25:
        problems.append("ожидалось 25 карточек, на странице %d" % len(live_matches))

    live_pairs = [(m.group(1), m.group(0)) for m in live_matches]

    if [slug for slug, _ in live_pairs[:3]] != EXPECTED_NEW:
        problems.append("сверху не те три статьи: %s" % [s for s, _ in live_pairs[:3]])
    else:
        print("сверху: " + ", ".join(EXPECTED_NEW))

    if len(set(slug for slug, _ in live_pairs)) != len(live_pairs):
        problems.append("есть дубли карточек")

    tail = live_pairs[3:]
    if len(tail) != len(old_pairs):
        problems.append("старых карточек %d, а в бэкапе %d" % (len(tail), len(old_pairs)))
    else:
        diff = 0
        for (slug_a, html_a), (slug_b, html_b) in zip(tail, old_pairs):
            if slug_a != slug_b:
                problems.append("порядок разошёлся: %s <> %s" % (slug_a, slug_b))
                break
            if norm(html_a) != norm(html_b):
                diff += 1
                print("  отличается разметка:", slug_a)
        if diff == 0 and not any("порядок" in p for p in problems):
            print("старые 22 карточки: порядок и разметка совпадают с бэкапом")

    if "<!--ARTICLE-LIST-->" in live:
        problems.append("маркер остался в выводе")
    if re.search(r"Fatal error|Parse error|Warning:|Notice:", live):
        problems.append("в выводе есть PHP-ошибки")

    for slug, html in live_pairs[:3]:
        url = LIVE + slug + "/"
        try:
            code = urllib.request.urlopen(url, timeout=30).getcode()
        except Exception as exc:  # noqa: BLE001
            code = repr(exc)
        cover = "с картинкой" if "card-cover" in html else "без картинки"
        print("  новая %s -> %s, %s" % (slug, code, cover))
        if code != 200:
            problems.append("ссылка %s не открывается: %s" % (url, code))

    print()
    print("PROBLEMS:", "; ".join(problems) if problems else "none")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
