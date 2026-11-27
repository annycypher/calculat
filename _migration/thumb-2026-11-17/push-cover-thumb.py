"""Подключить inc/cover-thumb.php: «изображение записи» → обложка статьи."""
import hashlib
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
PLUGIN = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core"
BACKUP = "/home/n/novidesiru/backups/thumb-2026-11-17"
LOCAL = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\thumb-2026-11-17\inc-cover-thumb.php"

NEEDLE = "require_once CALCDOC_CORE_DIR . '/inc/cover.php';"
LINE = "require_once CALCDOC_CORE_DIR . '/inc/cover-thumb.php';"


def run(client, cmd):
    _, out, err = client.exec_command(cmd, timeout=90)
    return out.read().decode("utf-8", "replace") + err.read().decode("utf-8", "replace")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    core = PLUGIN + "/calcdoc-core.php"
    run(client, "mkdir -p %s && cp -p %s %s/calcdoc-core.php.bak-thumb" % (BACKUP, core, BACKUP))
    sftp.put(LOCAL, PLUGIN + "/inc/cover-thumb.php")
    print("uploaded inc/cover-thumb.php")

    with sftp.open(core, "r") as fh:
        fh.prefetch()
        text = fh.read().decode("utf-8")

    if LINE in text:
        print("core: уже подключено")
    elif text.count(NEEDLE) == 1:
        with sftp.open(core, "w") as fh:
            fh.write(text.replace(NEEDLE, NEEDLE + "\n" + LINE).encode("utf-8"))
        print("core: require добавлен")
    else:
        print("ABORT: не найдено подключение cover.php")
        return 1

    lint = run(client, "php8.2 -l %s/inc/cover-thumb.php; php8.2 -l %s" % (PLUGIN, core))
    print(lint.strip())

    if "Parse error" in lint or "Fatal error" in lint:
        run(client, "cp -p %s/calcdoc-core.php.bak-thumb %s" % (BACKUP, core))
        run(client, "rm -f %s/inc/cover-thumb.php" % PLUGIN)
        print("ROLLBACK")
        return 1

    local = hashlib.md5(open(LOCAL, "rb").read()).hexdigest()
    remote = run(client, "md5sum %s/inc/cover-thumb.php" % PLUGIN).split()[0]
    print("md5 match=" + str(local == remote), local[:8])

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
