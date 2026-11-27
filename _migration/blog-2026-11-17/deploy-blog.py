"""Выложить динамический список статей: inc/blog-list.php + подключение в calcdoc-core.php."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
PLUG = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core"
BAK = "/home/n/novidesiru/backups/blog-2026-11-17"
BASE = os.path.dirname(os.path.abspath(__file__))
ANCHOR = "require_once CALCDOC_CORE_DIR . '/inc/thumb-box.php';"
LINE = "require_once CALCDOC_CORE_DIR . '/inc/blog-list.php';"


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=120)
    return (chan[1].read().decode("utf-8", "replace")
            + chan[2].read().decode("utf-8", "replace"))


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    print(run(client, "mkdir -p " + BAK).strip())
    print(run(client, "cp -p %s/calcdoc-core.php %s/calcdoc-core.php.bak-before-bloglist" % (PLUG, BAK)).strip())

    sftp = client.open_sftp()

    core_path = PLUG + "/calcdoc-core.php"
    with sftp.open(core_path) as fh:
        core = fh.read().decode("utf-8")

    if LINE not in core:
        if ANCHOR not in core:
            print("ОСТАНОВ: не нашёл строку-якорь в calcdoc-core.php")
            return 1
        core = core.replace(ANCHOR, ANCHOR + "\n" + LINE, 1)
        with sftp.open(core_path, "w") as fh:
            fh.write(core.encode("utf-8"))
        print("подключение добавлено")
    else:
        print("подключение уже есть")

    sftp.put(os.path.join(BASE, "inc-blog-list.php"), PLUG + "/inc/blog-list.php")
    sftp.close()

    for path in (PLUG + "/inc/blog-list.php", core_path):
        print(run(client, "php8.2 -l %s 2>&1" % path).strip())

    print(run(client, "grep -n blog-list %s/calcdoc-core.php" % PLUG).strip())
    print(run(client, "md5sum %s/inc/blog-list.php %s/calcdoc-core.php" % (PLUG, PLUG)).strip())
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
