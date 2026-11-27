"""Блок «Баннеры» в редакторе страницы и в статье: экраны и действия.

Проверяет: вкладку в редакторе страницы (инструмент и главная), блок в
карточке статьи, создание баннера «здесь», показ на живой странице,
снятие со страницы. Живая страница после проверки — как была.
"""
import os
import re
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PREP = ROOT + "/cd-prepare-banners.php"
CLEAN = ROOT + "/cd-cleanup-banners.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
HERE = os.path.dirname(os.path.abspath(__file__))
EDITOR = os.path.join(os.path.dirname(HERE), "editor-2026-11-17")

EDITOR_TAB = ("https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit"
              "&src=post&id=85&tab=banners")
RAW_TAB = ("https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit"
           "&src=raw&key=home&tab=banners")
ARTICLE = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-article&id=31"
LIVE = "https://calc-doc.ru/calculators/finance/dosrochnoe/"

problems = []


def connect():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    return client


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = connect()
    sftp = client.open_sftp()
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    run(client, WP + " eval-file " + PREP + " 2>&1")

    cookie = run(client, "head -1 " + CHECK)
    auth = "-b '" + cookie.strip() + "'"

    # 1. Вкладка в редакторе страницы.
    code = run(client, "curl -s %s -o /tmp/pb-edit.html -w '%%{http_code}' '%s'" % (auth, EDITOR_TAB))
    body = run(client, "cat /tmp/pb-edit.html")
    check("вкладка «Баннеры» у инструмента", code.strip() == "200", code.strip())
    check("нет PHP-ошибок", body.count("Fatal error") + body.count("Warning:") + body.count("Notice:") == 0)
    check("блок на месте", "Баннеры на этой странице" in body)
    check("четыре места", all(x in body for x in ("Сверху страницы", "В середине текста",
                                                  "Под инструментом", "Перед подвалом")))
    check("форма создания", "Создать баннер для этой страницы" in body)
    check("выбор готового", "Поставить готовый баннер" in body)
    check("код-вкладка не пропала", "История" in body and "Код" in body)

    # 2. Главная.
    code = run(client, "curl -s %s -o /tmp/pb-raw.html -w '%%{http_code}' '%s'" % (auth, RAW_TAB))
    body = run(client, "cat /tmp/pb-raw.html")
    check("вкладка у главной", code.strip() == "200" and "Баннеры на этой странице" in body, code.strip())

    # 3. Карточка статьи.
    code = run(client, "curl -s %s -o /tmp/pb-art.html -w '%%{http_code}' '%s'" % (auth, ARTICLE))
    body = run(client, "cat /tmp/pb-art.html")
    check("карточка статьи", code.strip() == "200", code.strip())
    check("блок в статье", "Баннеры на этой странице" in body)
    check("текст статьи на месте", 'id="cd_body"' in body)
    check("нет PHP-ошибок в статье",
          body.count("Fatal error") + body.count("Warning:") + body.count("Notice:") == 0)

    # 4. Создание баннера прямо на странице инструмента.
    page = run(client, "curl -s %s '%s'" % (auth, EDITOR_TAB))
    found = re.search(r'name="_wpnonce" value="([a-z0-9]+)"', page)
    nonce = found.group(1) if found else ""
    check("nonce формы найден", len(nonce) == 10, nonce)

    post = ("curl -s %s -D /tmp/pb-post.h -o /dev/null -w '%%{http_code}' "
            "-F 'action=calcdoc_banner_here' -F 'ctx=post:85' -F '%s' "
            "-F 'slot=banner-top' -F 'image=avto1-calc-doc-a358.jpg' "
            "-F 'title=CD-HERE-BANNER' -F 'url=' -F 'alt=проверка блока' "
            "'https://calc-doc.ru/wp-admin/admin-post.php'") % (auth, "_wpnonce=" + nonce)
    code = run(client, post)
    check("форма создания принята", code.strip() == "302", code.strip())

    listed = run(client, WP + " post list --post_type=banner --post_status=any --fields=ID,post_title 2>&1")
    new_id = ""

    for line in listed.splitlines():
        if "CD-HERE-BANNER" in line:
            new_id = line.split("\t")[0].strip()

    check("баннер создан", new_id.isdigit(), new_id)

    if not new_id.isdigit():
        return 1

    # 5. Показ на живой странице.
    body = run(client, "curl -s '%s'" % LIVE)
    check("баннер сверху страницы", 'data-banner="' + new_id + '"' in body
          and "cd-banner--banner-top" in body)
    check("ровно один баннер", body.count('class="container cd-banner') == 1)
    check("картинка загружена", "/media/uploads/avto1-calc-doc-a358.jpg" in body)

    # 6. Снятие со страницы.
    post = ("curl -s %s -o /dev/null -w '%%{http_code}' -F 'action=calcdoc_banner_detach' "
            "-F 'ctx=post:85' -F '%s' -F 'banner=%s' "
            "'https://calc-doc.ru/wp-admin/admin-post.php'") % (auth, "_wpnonce=" + nonce, new_id)
    code = run(client, post)
    check("снятие принято", code.strip() == "302", code.strip())

    body = run(client, "curl -s '%s'" % LIVE)
    check("на странице баннера нет", 'data-banner="' + new_id + '"' not in body)
    check("маркеры слотов целы", body.count("<!--SLOT:") >= 9)

    # 7. Уборка.
    sftp.put(os.path.join(HERE, "cleanup-banners.php"), ROOT + "/cd-cleanup-banners-all.php")
    out = run(client, WP + " eval-file " + ROOT + "/cd-cleanup-banners-all.php 2>&1")
    print("cleanup:", out.strip())

    left = run(client, WP + " post list --post_type=banner --post_status=any --fields=ID,post_title 2>&1")
    check("тестовых баннеров не осталось", "CD-" not in left)

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s %s/cd-cleanup-banners-all.php /tmp/pb-*.html /tmp/pb-post.h"
        % (PREP, CLEAN, CHECK, ROOT))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
