"""Деплой канала Одноклассников в «Соцсетях» (отчёт 97).

    py -3 deploy-97.py

Сначала бэкап, потом scp в /tmp, php8.2 -l, только затем подмена в плагине.
"""
import os
import subprocess
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PLUG = ROOT + "/wp-content/plugins/calcdoc-core"
BASE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\ok-2026-11-26"
BACKUP = "/home/n/novidesiru/backups/ok-2026-11-26"

FILES = [
    ("calcdoc-core.php", PLUG + "/calcdoc-core.php"),
    ("inc-social.php", PLUG + "/inc/social.php"),
    ("social-widget.js", PLUG + "/assets/social-widget.js"),
]


def ssh(cmd, timeout=180):
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    stdout, stderr = client.exec_command(cmd, timeout=timeout)[1:]
    out = stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace")
    client.close()

    return out


def put(local, remote):
    res = subprocess.run(["scp", "-q", "-i", KEY, "-o", "BatchMode=yes", local,
                          "%s@%s:%s" % (USER, HOST, remote)], capture_output=True, text=True)

    if res.returncode != 0:
        print("ОШИБКА scp:", res.stderr.strip())
        sys.exit(1)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    backup = ["mkdir -p %s" % BACKUP]

    for name, remote in FILES:
        backup.append("cp %s %s/%s.bak-before-97" % (remote, BACKUP, os.path.basename(remote)))

    print(ssh(" && ".join(backup)).strip() or "бэкап сделан")

    staged = []

    for local_name, remote in FILES:
        local = os.path.join(BASE, local_name)
        tmp = "/tmp/cd97-" + os.path.basename(remote)
        put(local, tmp)

        if remote.endswith(".php"):
            code = ssh("php8.2 -l %s" % tmp).strip()
            print(code)

            if "No syntax errors" not in code:
                print("ОСТАНОВ: синтаксис битый, в плагин не заливаю")
                return 1

        staged.append((tmp, remote))

    for tmp, remote in staged:
        ssh("cp %s %s && chmod 644 %s" % (tmp, remote, remote))
        print("залит:", remote)

    for name, remote in FILES:
        if remote.endswith(".php"):
            print(ssh("php8.2 -l %s" % remote).strip())

    print(ssh("grep -n 'Version' %s/calcdoc-core.php | head -2" % PLUG).strip())
    print(ssh("grep -n \"'ok'\" %s/inc/social.php | head -3" % PLUG).strip())
    print(ssh("grep -n 'ok: ' %s/assets/social-widget.js" % PLUG).strip())
    print(ssh("cd %s && md5sum calcdoc-core.php inc/social.php assets/social-widget.js" % PLUG).strip())

    return 0


if __name__ == "__main__":
    sys.exit(main())
