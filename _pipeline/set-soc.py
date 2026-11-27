"""Отправка соцпостов на сайт: файлы папки → мета записи.

    py -3 set-soc.py 35 [_pipeline/soc/35]

Заливает `set-soc.php`, `tg.txt` и `vk.txt` в /tmp, проверяет синтаксис PHP,
затем пишет мету `_cd_tg_post` / `_cd_vk_post` у указанной записи.
Повторный запуск безопасен: мета просто перезаписывается.
"""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
BASE = os.path.dirname(os.path.abspath(__file__))
REMOTE_PHP = "/tmp/cd-set-soc.php"
REMOTE_TG = "/tmp/cd-set-soc-tg.txt"
REMOTE_VK = "/tmp/cd-set-soc-vk.txt"


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    if len(sys.argv) < 2:
        print(__doc__)
        return 1

    pid = sys.argv[1]
    folder = sys.argv[2] if len(sys.argv) > 2 else os.path.join(BASE, "soc", pid)

    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)

    sftp = cli.open_sftp()
    sftp.put(os.path.join(BASE, "set-soc.php"), REMOTE_PHP)
    sftp.put(os.path.join(folder, "tg.txt"), REMOTE_TG)
    sftp.put(os.path.join(folder, "vk.txt"), REMOTE_VK)

    cmd = "php8.2 -l %s && php8.2 %s %s %s %s" % (REMOTE_PHP, REMOTE_PHP, pid, REMOTE_TG, REMOTE_VK)
    stdout, stderr = cli.exec_command(cmd, timeout=240)[1:]

    print(stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace"))
    cli.close()

    return 0


if __name__ == "__main__":
    sys.exit(main())
