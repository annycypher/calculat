"""Шаг 0 отчёта 97: снять актуальные файлы плагина с сервера.

    py -3 pull.py

Делает бэкап на сервере (~/backups/ok-2026-11-26/), печатает md5
и кладёт копии в эту же папку. Ничего на сайте не меняет.
"""
import os

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
PLUG = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core"
BASE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\ok-2026-11-26"
BACKUP = "/home/n/novidesiru/backups/ok-2026-11-26"

FILES = [
    "inc/social.php",
    "calcdoc-core.php",
]


def main():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    copies = " && ".join('cp %s/%s %s/%s.bak' % (PLUG, f, BACKUP, f.replace("/", "-"))
                         for f in FILES)
    cmd = "mkdir -p %s && %s && md5sum %s" % (
        BACKUP, copies, " ".join("%s/%s" % (PLUG, f) for f in FILES))
    out = client.exec_command(cmd, timeout=120)[1].read().decode("utf-8", "replace")
    print(out.strip())

    sftp = client.open_sftp()
    for name in FILES:
        local = os.path.join(BASE, name.replace("/", "-"))
        sftp.get("%s/%s" % (PLUG, name), local)
        print("скачан %-24s %7d Б" % (name, os.path.getsize(local)))
    sftp.close()
    client.close()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
