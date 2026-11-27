"""Выжимка статьи для написания соцпоста.

    py -3 post-brief.py <ID> [...]

Берёт `soc/<ID>/main.html` (см. fetch-post.py) и пишет `soc/<ID>/brief.txt`:
заголовки разделов, вводный абзац, предложения с числами/процентами и пункты списков.
Этого хватает, чтобы пост опирался на реальные цифры статьи, а не на догадки.
"""
import html
import io
import os
import re
import sys

BASE = os.path.dirname(os.path.abspath(__file__))
SENT = re.compile(r"[^.!?]+[.!?]")


def clean(text):
    text = re.sub(r"<(script|style)[^>]*>.*?</\1>", " ", text, flags=re.S | re.I)
    text = re.sub(r"<[^>]+>", " ", text)

    return re.sub(r"\s+", " ", html.unescape(text)).strip()


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    if len(sys.argv) < 2:
        print(__doc__)
        return 1

    for pid in sys.argv[1:]:
        folder = os.path.join(BASE, "soc", pid)
        raw = io.open(os.path.join(folder, "main.html"), encoding="utf-8").read()
        title = io.open(os.path.join(folder, "title.txt"), encoding="utf-8").read().strip()
        desc = io.open(os.path.join(folder, "seo-description.txt"), encoding="utf-8").read().strip()

        # Отрезаем оболочку: крошки, слоты баннеров, блок отзывов и подпись про расчёты.
        core = raw.split('<div class="prose">')[-1]
        core = core.split('<span class="eyebrow">Смотрите также</span>')[0]
        core = re.sub(r"<!--/?SLOT:[^>]*-->", " ", core)

        heads = [clean(h) for h in re.findall(r"<h[23][^>]*>(.*?)</h[23]>", core, flags=re.S)]
        paras = [clean(p) for p in re.findall(r"<p[^>]*>(.*?)</p>", core, flags=re.S)]
        items = [clean(li) for li in re.findall(r"<li[^>]*>(.*?)</li>", core, flags=re.S)]
        intro = paras[0] if paras else ""

        numeric = []
        for para in paras[1:]:
            for s in SENT.findall(para):
                s = s.strip()
                if len(s) > 25 and re.search(r"\d", s) and s not in numeric:
                    numeric.append(s[:220])

        numeric = numeric[:10]

        out = ["# " + title, "", "SEO: " + desc, "", "## Разделы"]
        out += ["- " + h for h in heads]
        out += ["", "## Вступление", intro, "", "## Предложения с числами"]
        out += ["- " + s for s in numeric]
        out += ["", "## Пункты списков"]
        out += ["- " + i for i in items[:12]]

        path = os.path.join(folder, "brief.txt")
        with io.open(path, "w", encoding="utf-8", newline="\n") as fh:
            fh.write("\n".join(out) + "\n")

        print("%s: разделов %d, чисел %d, пунктов %d → %s"
              % (pid, len(heads), len(numeric), len(items[:12]), os.path.basename(path)))

    return 0


if __name__ == "__main__":
    sys.exit(main())
