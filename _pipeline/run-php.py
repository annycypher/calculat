"""Запуск PHP-скрипта на сервере с аргументами.

    py -3 run-php.py schedule.php "479=2026-11-26 09:00" "480=2026-12-03 09:00"

Заливает файл в /tmp, проверяет синтаксис (`php -l`) и запускает.
Нужен, чтобы не воевать с кавычками PowerShell при передаче дат и текстов.
"""
import os
import shlex
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    if len(sys.argv) < 2:
        print(__doc__)
        return 1

    local = sys.argv[1]
    args = sys.argv[2:]
    remote = "/tmp/cd-" + os.path.basename(local).replace(" ", "-")

    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)

    cli.open_sftp().put(local, remote)

    cmd = "php8.2 -l %s && php8.2 %s %s" % (remote, remote, " ".join(shlex.quote(a) for a in args))
    stdout, stderr = cli.exec_command(cmd, timeout=300)[1:]
    out = stdout.read().decode("utf-8", "replace")
    err = stderr.read().decode("utf-8", "replace")
    cli.close()

    print(out + err)

    return 0 if err.strip() == "" else 1


if __name__ == "__main__":
    sys.exit(main())
