"""Импорт партии на сайт (отчёт 88): WXR + свой импортёр.

    py -3 import.py

Заливает articles.wxr и import-party.php в /tmp, запускает импорт, печатает итог.
Повторный запуск безопасен: статьи находятся по slug и обновляются.
"""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_WXR = "/tmp/cd-party-01.wxr"
REMOTE_PHP = "/tmp/cd-import-party.php"


def client():
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    return cli


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    cli = client()
    sftp = cli.open_sftp()
    sftp.put(os.path.join(BASE, "articles.wxr"), REMOTE_WXR)
    sftp.put(os.path.join(BASE, "import-party.php"), REMOTE_PHP)

    stdout, stderr = cli.exec_command("php8.2 -l %s; php8.2 %s %s" % (REMOTE_PHP, REMOTE_PHP, REMOTE_WXR),
                                      timeout=300)[1:]
    print(stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace"))
    cli.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
