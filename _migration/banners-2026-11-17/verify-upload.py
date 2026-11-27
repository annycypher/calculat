"""Загрузка картинки через форму баннера: файл попадает в media/uploads.

Баннер создаётся без показа на сайте (страница 999999), затем удаляется
вместе с загруженным файлом.
"""
import os
import re
import sys
import tempfile

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
MEDIA = ROOT + "/media/uploads"
PREP = ROOT + "/cd-prepare-banners.php"
CLEAN = ROOT + "/cd-cleanup-banners.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
HERE = os.path.dirname(os.path.abspath(__file__))
EDITOR = os.path.join(os.path.dirname(HERE), "editor-2026-11-17")
BASE = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-banners"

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

    cookie = run(client, "head -1 " + CHECK).strip()
    auth = "-b '" + cookie + "'"

    before = run(client, "ls %s | wc -l" % MEDIA).strip()
    print("файлов в media/uploads до:", before)

    # Готовим файл к загрузке: берём существующий webp с сервера.
    tmp = os.path.join(tempfile.gettempdir(), "cd-upload-test.webp")
    sftp.get(MEDIA + "/qr-generator-banner.webp", tmp)
    size = os.path.getsize(tmp)
    print("тестовый файл:", size, "байт")

    page = run(client, "curl -s %s '%s&view=edit'" % (auth, BASE))
    found = re.search(r'name="_wpnonce" value="([a-z0-9]+)"', page)
    nonce = found.group(1) if found else ""
    check("nonce получен", len(nonce) == 10, nonce)

    sftp.put(tmp, "/tmp/cd-upload-test.webp")
    post = ("curl -s %s -o /dev/null -w '%%{http_code}' "
            "-F 'action=calcdoc_banner_save' -F 'cd_id=0' -F 'title=CD-UPLOAD-BANNER' "
            "-F 'slot=banner-mid' -F 'scope=ids' -F 'pages[]=999999' -F 'alt=загрузка' "
            "-F 'active=1' -F '_wpnonce=%s' -F 'upload=@/tmp/cd-upload-test.webp' "
            "'https://calc-doc.ru/wp-admin/admin-post.php'") % (auth, nonce)
    code = run(client, post).strip()

    if code != "302":
        run(client, "curl -s %s -o /tmp/cd-up.html -F 'action=calcdoc_banner_save' -F 'cd_id=0' "
                    "-F 'title=CD-UPLOAD-BANNER' -F 'slot=banner-mid' -F 'scope=ids' -F 'pages[]=999999' "
                    "-F '_wpnonce=%s' -F 'upload=@/tmp/cd-upload-test.webp' "
                    "'https://calc-doc.ru/wp-admin/admin-post.php'" % (auth, nonce))
        body = run(client, "cat /tmp/cd-up.html")
        print("ответ сервера:", re.sub(r"\s+", " ", body)[:600])

    check("форма с файлом принята", code == "302", code)

    listed = run(client, WP + " post list --post_type=banner --post_status=any --fields=ID,post_title 2>&1")
    new_id = ""

    for line in listed.splitlines():
        if "CD-UPLOAD-BANNER" in line:
            new_id = line.split("\t")[0].strip()

    check("баннер создан", new_id.isdigit(), new_id)

    if not new_id.isdigit():
        return 1

    image = run(client, WP + " post meta get %s _cd_image 2>&1" % new_id).strip()
    check("имя файла сохранено", image.startswith("banner-") and "upload-test" in image, image)

    width = run(client, WP + " post meta get %s _cd_w 2>&1" % new_id).strip()
    height = run(client, WP + " post meta get %s _cd_h 2>&1" % new_id).strip()
    check("размеры прочитаны", width == "1440" and height == "720", width + "x" + height)

    exists = run(client, "test -f %s/%s && echo yes || echo no" % (MEDIA, image)).strip()
    check("файл лежит в media/uploads", exists == "yes")
    check("права файла 644", run(client, "stat -c %%a %s/%s" % (MEDIA, image)).strip() == "644")

    after = run(client, "ls %s | wc -l" % MEDIA).strip()
    check("файлов стало на один больше", int(after) == int(before) + 1, before + " → " + after)

    # Живой сайт не изменился: баннер нацелен на несуществующую страницу.
    live = run(client, "curl -s 'https://calc-doc.ru/calculators/finance/dosrochnoe/'")
    check("на живой странице баннера нет", "CD-" not in live and "banner-upload-test" not in live)

    # Уборка.
    run(client, WP + " post delete %s --force 2>&1" % new_id)
    run(client, "rm -f %s/%s /tmp/cd-upload-test.webp" % (MEDIA, image))
    os.remove(tmp)

    after2 = run(client, "ls %s | wc -l" % MEDIA).strip()
    check("файлов столько же, сколько было", after2 == before, before + " / " + after2)
    check("файла нет", run(client, "test -f %s/%s && echo yes || echo no" % (MEDIA, image)).strip() == "no")

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
