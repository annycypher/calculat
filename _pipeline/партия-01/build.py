"""Сборка партии №1 (этап 2): main/body HTML по шаблону статьи, WXR, посты, отчёт.

Шаблон берём у статьи 29 (`_cd_main_html` + `_cd_body_html`), поэтому оболочка
(хлебные крошки, слоты, блок отзывов, подвал) совпадает с сайтом до символа.

    py -3 build.py
"""
import io
import json
import os
import re

BASE = os.path.dirname(os.path.abspath(__file__))
CONTENT = os.path.join(BASE, "content")
OUT = os.path.join(BASE, "out")
TPL_DIR = r"C:\Users\krs3d\AppData\Local\Temp\bk85"

PARTY = 1
DATE = "2026-11-18"
DATE_LABEL = "18 ноября 2026"
OLD_SLUG = "/blog/vznosy-ip-2026/"
SITE = "https://calc-doc.ru"


def read(path):
    return io.open(path, encoding="utf-8", newline="").read()


def write(path, text):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with io.open(path, "w", encoding="utf-8", newline="\n") as fh:
        fh.write(text)


def strip_tags(text):
    return re.sub(r"<[^>]+>", " ", text)


def words(text):
    return len([w for w in re.split(r"\s+", strip_tags(text)) if w.strip()])


def utf16_len(text):
    return len(text.encode("utf-16-le")) // 2


tpl_main = read(os.path.join(TPL_DIR, "29_cd_main_html.html"))
tpl_body = read(os.path.join(TPL_DIR, "29_cd_body_html.html"))

# Где main входит в body и насколько: хвост main (обычно перевод строки) в body уже закрыт тегом.
pos = tpl_body.index(tpl_main[:200])
same = 0
while same < len(tpl_main) and pos + same < len(tpl_body) and tpl_body[pos + same] == tpl_main[same]:
    same += 1

BODY_PREFIX = tpl_body[:pos]
BODY_SUFFIX = tpl_body[pos + same:]

print("шаблон: main %d симв., body %d симв., общая часть %d, хвост main %r"
      % (len(tpl_main), len(tpl_body), same, tpl_main[same:]))


def build_main(meta):
    prose = read(os.path.join(CONTENT, meta["file"])).rstrip()
    links = "\n".join('          <a href="%s">%s</a>' % (u, t) for u, t in meta["links"])
    main = tpl_main

    main = re.sub(r'<nav class="breadcrumbs">.*?</nav>',
                  '<nav class="breadcrumbs"><a href="/">Главная</a> / <a href="/blog/">Статьи</a> / '
                  + meta["title"] + '</nav>', main, count=1, flags=re.S)
    main = re.sub(r'<h1>.*?</h1>', '<h1>' + meta["title"] + '</h1>', main, count=1, flags=re.S)
    main = re.sub(r'<p class="tool-meta">.*?</p>',
                  '<p class="tool-meta">Обновлено: ' + DATE_LABEL + '</p>', main, count=1, flags=re.S)
    main = re.sub(r'<span class="eyebrow">[^<]*</span>',
                  '<span class="eyebrow">' + meta["eyebrow"] + '</span>', main, count=1)
    main = re.sub(r'(<span class="eyebrow">' + re.escape(meta["eyebrow"])
                  + r'</span>).*?(\s*<span class="eyebrow">Смотрите также</span>)',
                  lambda m: m.group(1) + "\n" + prose + m.group(2), main, count=1, flags=re.S)
    main = re.sub(r'<div class="seo-links">.*?</div>',
                  '<div class="seo-links">\n' + links + '\n        </div>', main, count=1, flags=re.S)
    main = main.replace(OLD_SLUG, "/blog/" + meta["slug"] + "/")

    return main


def build_body(main):
    core = main[:-1] if main.endswith("\n") else main

    return BODY_PREFIX + core + BODY_SUFFIX


def xml_escape(text):
    return (text.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
                .replace('"', "&quot;"))


def cdata(text):
    return "<![CDATA[" + text.replace("]]>", "]]]]><![CDATA[>") + "]]>"


def main():
    # Статья 3 (НДС из суммы) снята с партии: её тема дублирует статью 35
    # «Как выделить и начислить НДС», которая уже написана и стоит в плане
    # на 24.11.2026. Текст лежит в archive/nds-дубль-статьи-35/, черновик 481
    # удалён в корзину WordPress. См. отчёт 89.
    PARTY_FILES = (1, 2)
    articles = [json.loads(read(os.path.join(CONTENT, "%d.json" % i))) for i in PARTY_FILES]
    items = []
    rows = []

    for meta in articles:
        main_html = build_main(meta)
        body_html = build_body(main_html)
        slug = meta["slug"]

        write(os.path.join(OUT, slug + "-main.html"), main_html)
        write(os.path.join(OUT, slug + "-body.html"), body_html)

        items.append((meta, main_html, body_html))
        rows.append({
            "slug": slug,
            "title": meta["title"],
            "words": words(read(os.path.join(CONTENT, meta["file"]))),
            "tg": utf16_len(meta["tg"]),
            "vk": utf16_len(meta["vk"]),
            "main": len(main_html),
            "body": len(body_html),
        })

    parts = ['<?xml version="1.0" encoding="UTF-8" ?>',
             '<rss version="2.0"',
             '  xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/"',
             '  xmlns:content="http://purl.org/rss/1.0/modules/content/"',
             '  xmlns:wfw="http://wellformedweb.org/CommentAPI/"',
             '  xmlns:dc="http://purl.org/dc/elements/1.1/"',
             '  xmlns:wp="http://wordpress.org/export/1.2/">',
             '<channel>',
             '  <title>CalcDoc</title>',
             '  <link>' + SITE + '</link>',
             '  <description>Партия статей №' + str(PARTY) + ' (черновики)</description>',
             '  <pubDate>' + DATE + ' 10:00:00</pubDate>',
             '  <language>ru-RU</language>',
             '  <wp:wxr_version>1.2</wp:wxr_version>',
             '  <wp:base_site_url>' + SITE + '</wp:base_site_url>',
             '  <wp:base_blog_url>' + SITE + '</wp:base_blog_url>',
             '  <wp:author><wp:author_id>1</wp:author_id><wp:author_login><![CDATA[admin]]></wp:author_login>'
             '<wp:author_email><![CDATA[admin@calc-doc.ru]]></wp:author_email>'
             '<wp:author_display_name><![CDATA[CalcDoc]]></wp:author_display_name></wp:author>']

    for meta, main_html, body_html in items:
        slug = meta["slug"]
        metas = [
            ("_cd_main_html", main_html),
            ("_cd_body_html", body_html),
            ("_cd_legacy_path", "/blog/" + slug + "/"),
            ("_cd_seo_title", meta["seo_title"]),
            ("_cd_seo_description", meta["seo_description"]),
            ("_cd_updated", DATE),
            ("_cd_html_attrs", 'lang="ru" data-theme="light"'),
            ("_cd_tg_post", meta["tg"]),
            ("_cd_vk_post", meta["vk"]),
        ]
        parts.append('  <item>')
        parts.append('    <title>' + xml_escape(meta["title"]) + '</title>')
        parts.append('    <link>' + SITE + '/blog/' + slug + '/</link>')
        parts.append('    <pubDate>' + DATE + ' 10:00:00</pubDate>')
        parts.append('    <dc:creator><![CDATA[admin]]></dc:creator>')
        parts.append('    <guid isPermaLink="false">' + SITE + '/?p=party' + str(PARTY) + '-' + slug + '</guid>')
        parts.append('    <description></description>')
        parts.append('    <content:encoded><![CDATA[]]></content:encoded>')
        parts.append('    <excerpt:encoded><![CDATA[]]></excerpt:encoded>')
        parts.append('    <wp:post_id>0</wp:post_id>')
        parts.append('    <wp:post_date>' + DATE + ' 10:00:00</wp:post_date>')
        parts.append('    <wp:post_date_gmt>' + DATE + ' 07:00:00</wp:post_date_gmt>')
        parts.append('    <wp:comment_status>closed</wp:comment_status>')
        parts.append('    <wp:ping_status>closed</wp:ping_status>')
        parts.append('    <wp:post_name>' + slug + '</wp:post_name>')
        parts.append('    <wp:status>draft</wp:status>')
        parts.append('    <wp:post_parent>0</wp:post_parent>')
        parts.append('    <wp:menu_order>0</wp:menu_order>')
        parts.append('    <wp:post_type>post</wp:post_type>')
        parts.append('    <wp:post_password></wp:post_password>')
        parts.append('    <wp:is_sticky>0</wp:is_sticky>')

        for key, value in metas:
            parts.append('    <wp:postmeta><wp:meta_key>' + key + '</wp:meta_key>'
                         '<wp:meta_value>' + cdata(value) + '</wp:meta_value></wp:postmeta>')

        parts.append('  </item>')

    parts.append('</channel>')
    parts.append('</rss>')
    write(os.path.join(BASE, "articles.wxr"), "\n".join(parts) + "\n")

    posts = ["# Посты партии №1", ""]
    for meta in articles:
        posts += ["## " + meta["title"], "",
                  "Ссылка: " + SITE + "/blog/" + meta["slug"] + "/", "",
                  "Telegram, " + str(utf16_len(meta["tg"])) + " символов:", "",
                  "```", meta["tg"], "```", "",
                  "VK, " + str(utf16_len(meta["vk"])) + " символов:", "",
                  "```", meta["vk"], "```", ""]
    write(os.path.join(BASE, "посты.md"), "\n".join(posts))

    rep = ["# Партия №1 — отчёт", "",
           "Дата сборки: " + DATE_LABEL + ". Плагин: calcdoc-core 1.3.0.", "",
           "| Статья | Слов | ТГ | VK | main, симв. | body, симв. |",
           "|---|---|---|---|---|---|"]
    for r in rows:
        rep.append("| [%s](%s/blog/%s/) | %d | %d | %d | %d | %d |"
                   % (r["title"], SITE, r["slug"], r["words"], r["tg"], r["vk"], r["main"], r["body"]))

    rep += ["", "**Снято с партии:** «Как выделить НДС из суммы и начислить сверху» — тема дублирует",
            "статью 35 «Как выделить и начислить НДС», которая уже написана и стоит в плане на 24.11.2026.",
            "Текст остался в `archive/nds-дубль-статьи-35/`, черновик 481 удалён в корзину WordPress."]

    rep += ["", "## Пометки 【факт】 — проверить перед публикацией", ""]

    for meta in articles:
        prose = read(os.path.join(CONTENT, meta["file"]))
        found = []

        for block in re.findall(r"<p>(.*?)</p>", prose, re.S):
            text = strip_tags(block).strip()

            if "【факт】" in text:
                found.append(text)

        rep.append("**" + meta["title"] + "**")
        rep.append("")

        if found:
            for line in found:
                rep.append("- " + line)
        else:
            rep.append("- нет")

        rep.append("")

    rep += ["## Ссылки внутри статей", ""]
    for meta in articles:
        rep.append("- **" + meta["slug"] + "**: "
                   + ", ".join("[%s](%s)" % (t, SITE + u) for u, t in meta["links"]))
    rep.append("")

    rep += ["## Картинки", "",
            "Картинки не генерировались: их ставит владелец («CalcDoc: Картинка статьи»).",
            "Если картинку не ставить — при публикации сайт нарисует автообложку из заголовка",
            "и карточку для /blog/ автоматически (отчёты 85–86).", ""]

    rep += ["## Файлы", "",
            "- `articles.wxr` — импорт (черновики, статус draft);",
            "- `out/<slug>-main.html`, `out/<slug>-body.html` — тексты для правки;",
            "- `посты.md` — тексты постов для копирования.", ""]

    write(os.path.join(BASE, "отчёт.md"), "\n".join(rep))


    for r in rows:
        print("%-34s слов %4d | ТГ %4d | VK %4d" % (r["slug"], r["words"], r["tg"], r["vk"]))


if __name__ == "__main__":
    main()

