"""Загружать inc/banners-admin.php всегда: функции нужны и в WP-CLI, и в админке."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
CORE = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core/calcdoc-core.php"
BACKUP = "/home/n/novidesiru/backups/banners-2026-11-17"

LOAD = "require_once CALCDOC_CORE_DIR . '/inc/banners.php';"
ADMIN = "require_once CALCDOC_CORE_DIR . '/inc/banners-admin.php';"


def main():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    client.exec_command("cp -p %s %s/calcdoc-core.php.bak-load" % (CORE, BACKUP))[1].read()

    with sftp.open(CORE, "r") as fh:
        fh.prefetch()
        text = fh.read().decode("utf-8")

    if text.count(LOAD) != 1:
        print("ABORT: banners.php require not found")
        return 1

    if not text.startswith("<?php"):
        print("ABORT: unexpected file head")
        return 1

    # Убрать строку из блока is_admin и поставить рядом с banners.php.
    text = text.replace("    " + ADMIN + "\n", "")
    text = text.replace(LOAD, LOAD + "\n" + ADMIN, 1)

    with sftp.open(CORE, "w") as fh:
        fh.write(text.encode("utf-8"))

    _, out, err = client.exec_command("php8.2 -l " + CORE + " 2>&1", timeout=60)
    print(out.read().decode("utf-8", "replace") + err.read().decode("utf-8", "replace"))

    _, out, _ = client.exec_command("grep -n 'banners' " + CORE + " 2>&1", timeout=30)
    print(out.read().decode("utf-8", "replace"))

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
