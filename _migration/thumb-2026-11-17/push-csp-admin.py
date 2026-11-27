"""CSP: отдельная (чуть мягче) политика для /wp-admin/, строгая — для сайта.

Причина: медиатека WordPress строит шаблоны через new Function(), без
'unsafe-eval' окно «Изображение записи» открывается пустым. На сайте eval
по-прежнему запрещён.
"""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
HT = "/home/n/novidesiru/public_html/.htaccess"
BACKUP = "/home/n/novidesiru/backups/thumb-2026-11-17"

FRONT = (
    "default-src 'self'; script-src 'self' 'wasm-unsafe-eval' 'unsafe-inline' blob: "
    "https://cdn.jsdelivr.net https://mc.yandex.ru https://mc.yandex.com https://yandex.ru "
    "https://an.yandex.ru https://yastatic.net; style-src 'self' 'unsafe-inline' https://yastatic.net; "
    "img-src 'self' data: blob: https://mc.yandex.ru https://mc.yandex.com https://yandex.ru "
    "https://an.yandex.ru https://yastatic.net https://avatars.mds.yandex.net https://secure.gravatar.com; "
    "font-src 'self' data: https://yastatic.net; connect-src 'self' blob: https://cdn.jsdelivr.net "
    "https://tessdata.projectnaptha.com https://mc.yandex.ru https://mc.yandex.com wss://mc.yandex.ru "
    "wss://mc.yandex.com https://yandex.ru https://an.yandex.ru; frame-src 'self' blob: https://mc.yandex.ru "
    "https://mc.yandex.com https://yandex.ru https://an.yandex.ru https://yastatic.net "
    "https://avatars.mds.yandex.net; media-src 'self' blob: data:; worker-src 'self' blob: "
    "https://cdn.jsdelivr.net https://yastatic.net; object-src 'none'; frame-ancestors 'none'; base-uri 'self'"
)

ADMIN = (
    "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' 'wasm-unsafe-eval' blob:; "
    "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://secure.gravatar.com; "
    "font-src 'self' data:; connect-src 'self' blob:; frame-src 'self' blob: data:; "
    "media-src 'self' blob: data:; worker-src 'self' blob:; object-src 'none'; "
    "frame-ancestors 'none'; base-uri 'self'"
)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    client.exec_command("mkdir -p %s && cp -p %s %s/htaccess-before-admin-csp.bak" % (BACKUP, HT, BACKUP))[1].read()

    with sftp.open(HT, "r") as fh:
        fh.prefetch()
        text = fh.read().decode("utf-8")

    if "REQUEST_URI} =~ m#^/wp-admin/#" in text:
        print("уже разделено")
        return 0

    old = '  Header always set Content-Security-Policy "%s"\n' % FRONT

    if text.count(old) != 1:
        print("ABORT: строка CSP не найдена ровно один раз, найдено:", text.count(old))
        return 1

    new = (
        "  # Админка: медиатека и блоки редактора собирают шаблоны через new Function(),\n"
        "  # поэтому здесь разрешён 'unsafe-eval'. На сайте (ниже) он по-прежнему запрещён.\n"
        "  <If \"%{REQUEST_URI} =~ m#^/wp-admin/#\">\n"
        '    Header always set Content-Security-Policy "__ADMIN__"\n'
        "  </If>\n"
        "  <If \"%{REQUEST_URI} !~ m#^/wp-admin/#\">\n"
        '    Header always set Content-Security-Policy "__FRONT__"\n'
        "  </If>\n"
    ).replace("__ADMIN__", ADMIN).replace("__FRONT__", FRONT)

    with sftp.open(HT, "w") as fh:
        fh.write(text.replace(old, new).encode("utf-8"))

    print("разделено: админка отдельно")
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
