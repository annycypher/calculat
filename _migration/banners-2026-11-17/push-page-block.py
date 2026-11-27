"""Шаг 4–5: блок «Баннеры» в редакторе страницы и в редакторе статьи.

Загружает inc/banners-admin.php и inc/editor.php, вставляет вызов блока
в карточку статьи (inc/admin.php). Ошибка синтаксиса = откат.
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
HERE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17"

NEEDLE_TAIL = "add_action('add_meta_boxes', 'calcdoc_admin_add_meta_box');"
BLOCK = (
    "    /* Баннеры на этой странице — тот же блок, что в редакторе страниц. */\n"
    "    if (function_exists('calcdoc_banner_box')) {\n"
    "        calcdoc_banner_box(\n"
    "            calcdoc_banner_ctx_from_target(array('kind' => 'post', 'id' => $id)),\n"
    "            (string) add_query_arg(array('page' => 'calcdoc-article', 'id' => $id), admin_url('admin.php'))\n"
    "        );\n"
    "    }\n\n"
)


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
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    admin = PLUGIN + "/inc/admin.php"

    run(client, "cp -p %s %s/admin.php.bak-step4" % (admin, BACKUP))
    run(client, "cp -p %s/inc/editor.php %s/editor.php.bak-step4" % (PLUGIN, BACKUP))

    sources = {
        "inc-banners-admin.php": HERE + "\\inc-banners-admin.php",
        "inc-editor.php": r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17\inc-editor.php",
    }

    for name, local in sources.items():
        remote = PLUGIN + "/inc/" + name.replace("inc-", "", 1)
        sftp.put(local, remote)
        print("uploaded", remote.rsplit("/", 1)[-1])

    text = read_text(sftp, admin)

    if "calcdoc_banner_box(" in text:
        print("admin: already patched")
    else:
        newline = "\r\n" if "\r\n" in text else "\n"
        needle = "    echo '</form>';" + newline + "    echo '</div>';" + newline + "}" + newline + newline

        if text.count(needle) != 1:
            print("ABORT: article form tail not found (%d)" % text.count(needle))
            return 1

        insert = "    echo '</form>';" + newline + newline + BLOCK.replace("\n", newline) + "    echo '</div>';" + newline + "}" + newline + newline
        write_text(sftp, admin, text.replace(needle, insert))
        print("admin: banner box added")

    lint = run(client, "php8.2 -l %s/inc/banners-admin.php; php8.2 -l %s/inc/editor.php; php8.2 -l %s" %
               (PLUGIN, PLUGIN, admin))
    print(lint.strip())

    if "Parse error" in lint or "Fatal error" in lint:
        run(client, "cp -p %s/admin.php.bak-step4 %s" % (BACKUP, admin))
        run(client, "cp -p %s/editor.php.bak-step4 %s/inc/editor.php" % (BACKUP, PLUGIN))
        print("ROLLBACK: restored admin.php and editor.php")
        return 1

    for name, path in (("inc-banners-admin.php", PLUGIN + "/inc/banners-admin.php"),):
        local = hashlib.md5(open(HERE + "\\" + name, "rb").read()).hexdigest()
        remote = run(client, "md5sum %s" % path).split()[0]
        print(name, "match=" + str(local == remote), local[:8], remote[:8])

    local = hashlib.md5(open(sources["inc-editor.php"], "rb").read()).hexdigest()
    remote = run(client, "md5sum %s/inc/editor.php" % PLUGIN).split()[0]
    print("inc-editor.php", "match=" + str(local == remote), local[:8], remote[:8])

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
