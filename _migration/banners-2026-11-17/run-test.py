"""Загрузить PHP-скрипт на сервер, выполнить через wp eval-file, убрать за собой.

Использование: py -3 run-test.py test-banners.php
"""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"

ROOT = "/home/n/novidesiru/public_html"
BASE = os.path.dirname(os.path.abspath(__file__))

if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")

    name = sys.argv[1] if len(sys.argv) > 1 else "test-banners.php"
    local = os.path.join(BASE, name)
    remote = ROOT + "/cd-run-" + name

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    sftp.put(local, remote)
    sftp.close()

    command = "cd /home/n/novidesiru && php8.2 wp-cli.phar --path=public_html eval-file %s 2>&1" % remote
    _, out, err = client.exec_command(command, timeout=120)
    print(out.read().decode("utf-8", "replace"))
    tail = err.read().decode("utf-8", "replace")

    if tail.strip():
        print("STDERR:", tail)

    client.exec_command("rm -f " + remote)
    client.close()
