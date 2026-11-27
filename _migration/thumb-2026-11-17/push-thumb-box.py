"""Обновить только inc/thumb-box.php (без перезаписи бэкапов)."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
REMOTE = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core/inc/thumb-box.php"
BASE = os.path.dirname(os.path.abspath(__file__))


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=120)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    sftp.put(os.path.join(BASE, "inc-thumb-box.php"), REMOTE)
    sftp.close()

    print(run(client, "php8.2 -l " + REMOTE + " 2>&1").strip())
    print(run(client, "md5sum " + REMOTE).strip())
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
