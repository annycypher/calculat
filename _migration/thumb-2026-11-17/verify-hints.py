"""Проверка подсказок и заголовка CSP по HTTP."""
import os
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

ARTICLE = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-article&id=41"
POST_TAB = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit&src=post&id=41&tab=code"
TOOL_TAB = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit&src=post&id=74&tab=code"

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
    run(client, WP + " eval-file " + PREP + " 2>&1")
    cookie = run(client, "head -1 " + CHECK).strip()
    auth = "-b '" + cookie + "'"

    headers = run(client, "curl -sI '%s' -b '%s'" % ("https://calc-doc.ru/", cookie))
    check("CSP: frame-src с blob:", "frame-src 'self' blob:" in headers)
    check("CSP: media-src разрешён", "media-src 'self' blob: data:" in headers)
    check("CSP: аватары разрешены", "secure.gravatar.com" in headers)
    print("   заголовок:", [line for line in headers.splitlines() if "Content-Security-Policy" in line][:1])

    code = run(client, "curl -s %s -o /tmp/h1.html -w '%%{http_code}' '%s'" % (auth, ARTICLE)).strip()
    body = run(client, "cat /tmp/h1.html")
    check("карточка статьи 200", code == "200", code)
    check("подсказка в статье", "Изображение записи" in body and "карточку блога" in body)

    code = run(client, "curl -s %s -o /tmp/h2.html -w '%%{http_code}' '%s'" % (auth, POST_TAB)).strip()
    body = run(client, "cat /tmp/h2.html")
    check("вкладка кода статьи 200", code == "200", code)
    check("подсказка в редакторе статьи", "Изображение записи" in body)

    code = run(client, "curl -s %s -o /tmp/h3.html -w '%%{http_code}' '%s'" % (auth, TOOL_TAB)).strip()
    body = run(client, "cat /tmp/h3.html")
    check("вкладка кода инструмента 200", code == "200", code)
    check("у инструмента подсказки нет", "Изображение записи" not in body)

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/h1.html /tmp/h2.html /tmp/h3.html" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
