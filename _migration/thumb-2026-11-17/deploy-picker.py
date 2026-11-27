"""Выложить выбор картинки статьи: новый файл + три правки, с бэкапами."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PLUG = ROOT + "/wp-content/plugins/calcdoc-core"
BAK = "/home/n/novidesiru/backups/thumb-2026-11-17"
BASE = os.path.dirname(os.path.abspath(__file__))

FILES = [
    ("inc-thumb-box.php", PLUG + "/inc/thumb-box.php"),
    ("srv-admin.php", PLUG + "/inc/admin.php"),
    ("srv-editor.php", PLUG + "/inc/editor.php"),
    ("srv-core.php", PLUG + "/calcdoc-core.php"),
]


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=120)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    print(run(client, "mkdir -p " + BAK).strip())

    for name, remote in FILES[1:]:
        print(run(client, "cp -p %s %s/%s.bak-before-picker" % (remote, BAK, os.path.basename(remote))).strip())

    sftp = client.open_sftp()

    for local, remote in FILES:
        sftp.put(os.path.join(BASE, local), remote)
        print("uploaded", local, "->", remote)

    sftp.close()

    for _, remote in FILES:
        out = run(client, "php8.2 -l " + remote + " 2>&1").strip()
        print("lint:", out)

    print(run(client, "md5sum %s 2>&1" % " ".join(remote for _, remote in FILES)).strip())
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
