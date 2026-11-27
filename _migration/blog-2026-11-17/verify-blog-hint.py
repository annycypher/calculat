"""Подсказка про <!--ARTICLE-LIST--> видна на вкладке «Код» страницы «Блог» и не видна у статьи."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PREP = ROOT + "/cd-prepare-blog.php"
CLEAN = ROOT + "/cd-cleanup-blog.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
EDITOR = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17"

BLOG_TAB = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit&src=post&id=8&tab=code"
POST_TAB = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-pages&view=edit&src=post&id=41&tab=code"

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

    code = run(client, "curl -s -b '%s' -o /tmp/b1.html -w '%%{http_code}' '%s'" % (cookie, BLOG_TAB)).strip()
    body = run(client, "cat /tmp/b1.html")
    check("вкладка кода «Блог» — 200", code == "200", code)
    check("подсказка про ARTICLE-LIST на месте", "ARTICLE-LIST" in body)
    check("маркер в теле страницы", "&lt;!--ARTICLE-LIST--&gt;" in body)
    check("нет PHP-ошибок", "Fatal error" not in body and "Parse error" not in body)

    code = run(client, "curl -s -b '%s' -o /tmp/b2.html -w '%%{http_code}' '%s'" % (cookie, POST_TAB)).strip()
    body = run(client, "cat /tmp/b2.html")
    check("вкладка кода статьи — 200", code == "200", code)
    check("у статьи этой подсказки нет", "ARTICLE-LIST" not in body)

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/b1.html /tmp/b2.html" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
