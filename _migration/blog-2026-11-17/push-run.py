"""Загрузить PHP-файл на сервер и выполнить его через wp eval-file.

    py -3 push-run.py blog-probe.php
"""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
WP = "cd /home/n/novidesiru && php8.2 wp-cli.phar --path=public_html"
BASE = os.path.dirname(os.path.abspath(__file__))


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=180)
    return (chan[1].read().decode("utf-8", "replace")
            + chan[2].read().decode("utf-8", "replace"))


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    name = sys.argv[1]
    remote = "/tmp/" + name

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    sftp.put(os.path.join(BASE, name), remote)
    sftp.close()

    print(run(client, "php8.2 -l %s 2>&1" % remote).strip())
    print(run(client, "%s eval-file %s 2>&1" % (WP, remote)))
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
