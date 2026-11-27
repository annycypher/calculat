"""Шаг 3: раздел «Баннеры». Загрузка inc/banners-admin.php и подключение.

Правки: require в ядре плагина + подмена экрана в меню (admin-e3.php).
Любая ошибка синтаксиса = откат из бэкапа.
"""
import hashlib
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"

ROOT = "/home/n/novidesiru/public_html"
PLUGIN = ROOT + "/wp-content/plugins/calcdoc-core"
BACKUP = "/home/n/novidesiru/backups/banners-2026-11-17"

LOCAL = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17\inc-banners-admin.php"

CORE_NEEDLE = "require_once CALCDOC_CORE_DIR . '/inc/admin-e3.php';"
CORE_LINE = "require_once CALCDOC_CORE_DIR . '/inc/banners-admin.php';"

MENU_OLD = "'calcdoc-banners', 'calcdoc_e3_screen_banners'"
MENU_NEW = "'calcdoc-banners', 'calcdoc_banners_screen'"


def run(client, command):
    _, out, err = client.exec_command(command, timeout=120)
    return out.read().decode("utf-8", "replace") + err.read().decode("utf-8", "replace")


def read_text(sftp, path):
    with sftp.open(path, "r") as fh:
        fh.prefetch()
        return fh.read().decode("utf-8")


def write_text(sftp, path, text):
    with sftp.open(path, "w") as fh:
        fh.write(text.encode("utf-8"))


def main():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    run(client, "mkdir -p " + BACKUP)
    core = PLUGIN + "/calcdoc-core.php"
    e3 = PLUGIN + "/inc/admin-e3.php"

    for path in (core, e3):
        run(client, "cp -p %s %s/%s" % (path, BACKUP, path.rsplit("/", 1)[-1]))
    print(run(client, "ls -la " + BACKUP).strip())

    sftp.put(LOCAL, PLUGIN + "/inc/banners-admin.php")
    print("uploaded inc/banners-admin.php")

    text = read_text(sftp, core)
    if CORE_LINE in text:
        print("core: already patched")
    elif text.count(CORE_NEEDLE) == 1:
        write_text(sftp, core, text.replace(CORE_NEEDLE, CORE_NEEDLE + "\n" + CORE_LINE))
        print("core: require added")
    else:
        print("ABORT: require needle not found")
        return 1

    text = read_text(sftp, e3)
    if MENU_NEW in text:
        print("menu: already patched")
    elif text.count(MENU_OLD) == 1:
        write_text(sftp, e3, text.replace(MENU_OLD, MENU_NEW))
        print("menu: screen replaced")
    else:
        print("ABORT: menu needle not found")
        return 1

    lint = run(client, "php8.2 -l %s/inc/banners-admin.php; php8.2 -l %s; php8.2 -l %s"
               % (PLUGIN, core, e3))
    print(lint.strip())

    if "Parse error" in lint or "Fatal error" in lint:
        for name in ("calcdoc-core.php", "admin-e3.php"):
            run(client, "cp -p %s/%s %s/inc/%s" % (BACKUP, name, PLUGIN, name) if name != "calcdoc-core.php"
                else "cp -p %s/%s %s/%s" % (BACKUP, name, PLUGIN, name))
        run(client, "rm -f %s/inc/banners-admin.php" % PLUGIN)
        print("ROLLBACK: restored files from backup")
        return 1

    local_md5 = hashlib.md5(open(LOCAL, "rb").read()).hexdigest()
    remote = run(client, "md5sum %s/inc/banners-admin.php" % PLUGIN).split()[0]
    print("md5 local=%s remote=%s match=%s" % (local_md5, remote, local_md5 == remote))
    print("lines:", run(client, "wc -l < %s/inc/banners-admin.php" % PLUGIN).strip())

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
