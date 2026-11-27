"""Состояние блока «Изображение записи» на экране правки записи.

Смотрим, есть ли metabox, подключены ли скрипты медиатеки и нет ли
PHP-ошибок в HTML админки.
"""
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
    "tool": "https://calc-doc.ru/wp-admin/post.php?post=74&action=edit",
    "post": "https://calc-doc.ru/wp-admin/post.php?post=41&action=edit",
    "calcdoc-article": "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-article&id=41",
}


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    run(client, WP + " eval-file " + PREP + " 2>&1")

    cookie = run(client, "head -1 " + CHECK).strip()
    auth = "-b '" + cookie + "'"

    print("поддержка thumbnail:", run(client, WP + " eval \"var_export(post_type_supports('tool','thumbnail'));"
                                             "echo '|'; var_export(post_type_supports('post','thumbnail'));"
                                             "echo '|'; echo get_option('template');\" 2>&1").strip())

    for name, url in PAGES.items():
        code = run(client, "curl -s %s -o /tmp/th-%s.html -w '%%{http_code}' '%s'" % (auth, name, url)).strip()
        body = run(client, "cat /tmp/th-%s.html" % name)

        flags = {
            "http": code,
            "postimagediv": "1" if 'id="postimagediv"' in body else "0",
            "setthumb": "1" if 'id="set-post-thumbnail"' in body else "0",
            "media_js": "1" if "media-editor" in body else "0",
            "media_views": "1" if "media-views" in body else "0",
            "wpmedia": "1" if "wp.media" in body else "0",
            "errors": str(body.count("Fatal error") + body.count("Warning:") + body.count("Notice:")),
        }

        print(name, " ".join("%s=%s" % (k, v) for k, v in flags.items()))

        for script in re.findall(r'<script[^>]+src="([^"]*media[^"]*)"', body)[:10]:
            print("   script:", script)

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/th-*.html" % (PREP, CLEAN, CHECK))
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
