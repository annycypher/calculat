"""Проверка раздела «Баннеры»: экраны, создание формой, показ на сайте, снятие.

Сценарий как у владельца: открыть список → открыть старый баннер 206 →
создать новый на страницу 85 → увидеть на живой странице → выключить →
убедиться, что исчез → убрать в корзину.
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

BASE = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-banners"
LIVE = "https://calc-doc.ru/calculators/finance/dosrochnoe/"
IMAGE = "avto1-calc-doc-a358.jpg"

problems = []


def connect():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    return client


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    rc = chan[1].channel.recv_exit_status()
    return rc, chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def clean_leftovers(client):
    """Убрать баннеры, оставшиеся от прошлых прогонов проверки."""
    _, out = run(client, WP + " post list --post_type=banner --post_status=any --fields=ID,post_title 2>&1")

    for line in out.splitlines():
        if "CD-NEW-BANNER" in line or "CD-TEST" in line:
            pid = line.split("\t")[0].strip()
            if pid.isdigit():
                run(client, WP + " post delete %s --force 2>&1" % pid)
                print("cleaned leftover banner", pid)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = connect()
    sftp = client.open_sftp()
    clean_leftovers(client)
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    run(client, WP + " eval-file " + PREP + " 2>&1")

    _, cookie = run(client, "head -1 " + CHECK)
    auth = "-b '" + cookie.strip() + "'"

    # 1. Список.
    _, code = run(client, "curl -s %s -o /tmp/bn-list.html -w '%%{http_code}' '%s'" % (auth, BASE))
    _, body = run(client, "cat /tmp/bn-list.html")
    check("список открывается", code.strip() == "200", code.strip())
    check("нет PHP-ошибок в списке",
          body.count("Fatal error") + body.count("Warning:") + body.count("Notice:") == 0)
    check("кнопка добавления", "Добавить баннер" in body)
    check("старые баннеры в списке", "Авто калькуляторы в шапке" in body and "Авто_над подвалом" in body)
    check("подсказка «не выбрано»", "Не выбрано — баннер не показывается" in body)
    check("превью старых баннеров", body.count("cd-bn-thumb") >= 2)

    # 2. Правка старого баннера.
    _, code = run(client, "curl -s %s -o /tmp/bn-edit.html -w '%%{http_code}' '%s&view=edit&id=206'"
                  % (auth, BASE))
    _, body = run(client, "cat /tmp/bn-edit.html")
    check("карточка баннера 206", code.strip() == "200")
    check("форма с файлами", 'name="image"' in body and "cd-bn-file" in body)
    check("выбор места", 'name="slot"' in body and "Сверху страницы" in body)
    check("выбор страниц", 'name="pages[]"' in body and 'name="scope"' in body)
    check("текущая картинка отмечена", 'value="avto2-calc-doc-7106.jpg" checked' in body)
    check("нет PHP-ошибок в карточке",
          body.count("Fatal error") + body.count("Warning:") + body.count("Notice:") == 0)

    # 3. Новый баннер.
    _, code = run(client, "curl -s %s -o /tmp/bn-new.html -w '%%{http_code}' '%s&view=edit'" % (auth, BASE))
    _, body = run(client, "cat /tmp/bn-new.html")
    check("новая карточка", code.strip() == "200" and "Новый баннер" in body)

    # 4. Создание настоящей формой с nonce.
    _, nonce = run(client, "grep -o 'name=\"_wpnonce\" value=\"[^\"]*\"' /tmp/bn-new.html | head -1"
                          " | sed 's/.*value=\"//;s/\"//'")
    nonce = nonce.strip()
    check("nonce получен", len(nonce) == 10, nonce)

    post = ("curl -s %s -D /tmp/bn-post.h -o /tmp/bn-post.html -w '%%{http_code}' "
            "-F 'action=calcdoc_banner_save' -F 'cd_id=0' -F 'title=CD-NEW-BANNER' "
            "-F 'slot=banner-footer' -F 'image=%s' -F 'scope=ids' -F 'pages[]=85' "
            "-F 'alt=проверка формы' -F 'active=1' -F '_wpnonce=%s' "
            "'https://calc-doc.ru/wp-admin/admin-post.php'") % (auth, IMAGE, nonce)
    _, code = run(client, post)
    _, headers = run(client, "cat /tmp/bn-post.h")
    check("форма принята", code.strip() in ("302", "200"), code.strip())
    check("редирект на карточку", "view=edit" in headers and "id=" in headers)

    _, new_id = run(client, "grep -io 'id=[0-9]*' /tmp/bn-post.h | head -1 | cut -d= -f2")
    new_id = new_id.strip()
    check("баннер создан", new_id.isdigit() and int(new_id) > 0, new_id)

    if not new_id.isdigit():
        return 1

    # 5. Показ на живой странице.
    _, code = run(client, "curl -s -o /tmp/bn-live.html -w '%%{http_code}' '%s'" % LIVE)
    _, body = run(client, "cat /tmp/bn-live.html")
    check("страница 200", code.strip() == "200", code.strip())
    check("баннер на странице", body.count('data-banner="' + new_id + '"') == 1,
          str(body.count('data-banner="' + new_id + '"')))
    check("стили баннера", body.count('id="cd-banner-css"') == 1)
    check("картинка на месте", "/media/uploads/" + IMAGE in body)
    check("нет PHP-ошибок на живой", body.count("Fatal error") + body.count("Warning:") == 0)

    # 6. Выключение из списка.
    _, list_html = run(client, "curl -s %s '%s'" % (auth, BASE))
    toggle = ""
    found = re.search(r"calcdoc_banner_toggle(?:&#038;|&amp;|&)id=" + new_id + r"(?:&#038;|&amp;|&)_wpnonce=[a-z0-9]+", list_html)

    if found:
        toggle = found.group(0).replace("&#038;", "&").replace("&amp;", "&")

    if toggle:
        run(client, "curl -s -o /dev/null %s 'https://calc-doc.ru/wp-admin/admin-post.php?action=%s'" % (auth, toggle))
        _, body = run(client, "curl -s '%s'" % LIVE)
        check("после выключения баннера нет", 'data-banner="' + new_id + '"' not in body)
    else:
        check("ссылка выключения найдена", False)

    # 7. Корзина.
    _, card_html = run(client, "curl -s %s '%s&view=edit&id=%s'" % (auth, BASE, new_id))
    remove = ""
    found = re.search(r"calcdoc_banner_delete(?:&#038;|&amp;|&)id=" + new_id + r"(?:&#038;|&amp;|&)_wpnonce=[a-z0-9]+", card_html)

    if found:
        remove = found.group(0).replace("&#038;", "&").replace("&amp;", "&")

    if remove:
        run(client, "curl -s -o /dev/null %s 'https://calc-doc.ru/wp-admin/admin-post.php?action=%s'" % (auth, remove))
        _, gone = run(client, WP + " post get %s --field=post_status 2>&1" % new_id)
        check("баннер в корзине", "trash" in gone, gone.strip())
    else:
        check("ссылка удаления найдена", False)

    # 8. Живая страница вернулась к прежнему виду.
    _, body = run(client, "curl -s '%s'" % LIVE)
    check("на странице баннера нет", "data-banner=" not in body and 'id="cd-banner-css"' not in body)
    check("маркеры слотов на месте", body.count("<!--SLOT:") >= 9)

    # Уборка.
    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/bn-*.html /tmp/bn-post.h" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
