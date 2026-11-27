"""CSP: разрешить блочному редактору WordPress его blob-холст и аватары.

Правит одну строку Content-Security-Policy в корневом .htaccess.
"""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
HT = "/home/n/novidesiru/public_html/.htaccess"
BACKUP = "/home/n/novidesiru/backups/thumb-2026-11-17"

OLD_FRAME = "frame-src 'self' https://mc.yandex.ru"
NEW_FRAME = "frame-src 'self' blob: https://mc.yandex.ru"

OLD_IMG = "https://yastatic.net https://avatars.mds.yandex.net; font-src"
NEW_IMG = "https://yastatic.net https://avatars.mds.yandex.net https://secure.gravatar.com; font-src"

OLD_WORKER = "worker-src 'self' blob:"
NEW_WORKER = "media-src 'self' blob: data:; worker-src 'self' blob:"


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    client.exec_command("mkdir -p %s && cp -p %s %s/htaccess-before-csp.bak" % (BACKUP, HT, BACKUP))[1].read()

    with sftp.open(HT, "r") as fh:
        fh.prefetch()
        text = fh.read().decode("utf-8")

    if NEW_FRAME in text:
        print("уже исправлено")
        return 0

    for old, new in ((OLD_FRAME, NEW_FRAME), (OLD_IMG, NEW_IMG), (OLD_WORKER, NEW_WORKER)):
        if text.count(old) != 1:
            print("ABORT: не найдено ровно одно вхождение:", old[:40], "→", text.count(old))
            return 1
        text = text.replace(old, new)

    with sftp.open(HT, "w") as fh:
        fh.write(text.encode("utf-8"))

    _, out, err = client.exec_command("grep -c 'Content-Security-Policy' %s" % HT, timeout=30)
    print("правил CSP в файле:", out.read().decode().strip() + err.read().decode().strip())

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
