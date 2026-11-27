"""Выбор картинки виден на обоих экранах: проверка разметки по HTML."""
import os
import re
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PREP = ROOT + "/cd-prepare-thumb.php"
CLEAN = ROOT + "/cd-cleanup-thumb.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
EDITOR = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17"

PAGES = {
    "post10": "https://calc-doc.ru/wp-admin/post.php?post=10&action=edit",
    "article10": "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-article&id=10",
    "codetab10": "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit&src=post&id=10&tab=code",
    "post41": "https://calc-doc.ru/wp-admin/post.php?post=41&action=edit",
}

problems = []


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))

    if not ok:
        problems.append(name)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    sftp.close()
    run(client, WP + " eval-file " + PREP + " 2>&1")
    cookie = run(client, "head -1 " + CHECK).strip()

    bodies = {}
    codes = {}

    for name, url in PAGES.items():
        codes[name] = run(client, "curl -s -b '%s' -o /tmp/pk-%s.html -w '%%{http_code}' '%s'"
                          % (cookie, name, url)).strip()
        bodies[name] = run(client, "cat /tmp/pk-%s.html" % name)

    for name in PAGES:
        bad = (bodies[name].count("Fatal error") + bodies[name].count("Parse error")
               + len(re.findall(r'(?<!["\\])Warning:', bodies[name]))
               + len(re.findall(r'(?<!["\\])Notice:', bodies[name])))
        check(name + " 200", codes[name] == "200", codes[name])
        check(name + " без PHP-ошибок", bad == 0, str(bad))

    post = bodies["post10"]
    check("мета-бокс в редакторе записи", 'id="calcdoc-thumb"' in post)
    check("заголовок мета-бокса", "CalcDoc: Картинка статьи" in post)
    check("кнопка выбора в редакторе", "cd-thumb-pick" in post)
    check("nonce мета-бокса", "calcdoc_thumb_nonce" in post)
    check("медиатека подключена", "media-editor" in post or "media-views" in post)
    check("подсказка про карточку блога", "карточку блога" in post)

    art = bodies["article10"]
    check("блок картинки на экране «Статья»", "Картинка статьи" in art and "cd_thumbnail_id" in art)
    check("кнопка выбора на экране «Статья»", "cd-thumb-pick" in art)
    check("скрипт wp.media на экране «Статья»", "wp.media" in art)
    check("медиатека на экране «Статья»", "media-editor" in art or "media-views" in art)
    check("подсказка про «Изображение записи»", "Изображение записи" in art)

    code_tab = bodies["codetab10"]
    check("подсказка во вкладке кода", "Картинка статьи" in code_tab and "Изображение записи" in code_tab)

    check("вторая статья тоже с мета-боксом", 'id="calcdoc-thumb"' in bodies["post41"])

    script = re.findall(r'var frame = wp\.media', post + art)
    print("   wp.media-вызовов в разметке:", len(script))

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/pk-*.html" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
