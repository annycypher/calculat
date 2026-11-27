"""Убрать с сервера временные файлы проверок и показать, что осталось."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"

CMD = (
    "rm -f /home/n/novidesiru/cd-thumb-log.txt /home/n/novidesiru/cd-thumb-state.json "
    "/home/n/novidesiru/cd-real-copy-state.json "
    + ROOT + "/cd-run-*.php " + ROOT + "/cd-*.php; "
    "echo '--- public_html:'; ls " + ROOT + " | grep -c '^cd-'; "
    "echo '--- home:'; ls /home/n/novidesiru | grep -c '^cd-'; "
    "echo '--- uploads:'; ls " + ROOT + "/media/uploads | wc -l; "
    "echo '--- бэкапы:'; ls /home/n/novidesiru/backups/thumb-2026-11-17"
)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    chan = client.exec_command(CMD, timeout=90)
    print(chan[1].read().decode("utf-8", "replace").strip())
    err = chan[2].read().decode("utf-8", "replace").strip()

    if err:
        print("stderr:", err)

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
