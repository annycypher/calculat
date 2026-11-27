"""Подсказки в редакторах: картинка статьи — это «Изображение записи».

inc/admin.php (карточка статьи) и inc/editor.php (вкладка «Код» у статьи).
"""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
PLUGIN = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core"
BACKUP = "/home/n/novidesiru/backups/thumb-2026-11-17"

ADMIN_OLD = "    echo '<form method=\"post\" action=\"' . esc_url(admin_url('admin-post.php')) . '\">';\n    echo '<input type=\"hidden\" name=\"action\" value=\"calcdoc_save_article\" />';"
ADMIN_NEW = (
    "    echo '<p class=\"description\" style=\"max-width:900px\">Картинка статьи — это «Изображение записи» '\n"
    "        . 'в <a href=\"' . esc_url((string) get_edit_post_link($id)) . '\">стандартном редакторе WordPress</a>'\n"
    "        . ' (правая панель → «Изображение записи» → «Установить изображение записи»). Выбранная картинка '\n"
    "        . 'сама встанет в начало текста и в карточку блога.</p>';\n\n"
    "    echo '<form method=\"post\" action=\"' . esc_url(admin_url('admin-post.php')) . '\">';\n"
    "    echo '<input type=\"hidden\" name=\"action\" value=\"calcdoc_save_article\" />';"
)

EDITOR_OLD = "    echo '<h2 class=\"nav-tab-wrapper\">';"
EDITOR_NEW = (
    "    if (!$is_raw && (string) get_post_type((int) $t['id']) === 'post') {\n"
    "        echo '<p class=\"description\" style=\"max-width:1000px\">Картинка статьи — это «Изображение записи» '\n"
    "            . 'в <a href=\"' . esc_url((string) get_edit_post_link((int) $t['id'])) . '\">стандартном редакторе</a>:'\n"
    "            . ' выберите её там, и она встанет в начало текста и в карточку блога.</p>';\n"
    "    }\n\n"
    "    echo '<h2 class=\"nav-tab-wrapper\">';"
)


def run(client, cmd):
    _, out, err = client.exec_command(cmd, timeout=90)
    return out.read().decode("utf-8", "replace") + err.read().decode("utf-8", "replace")


def patch(client, sftp, path, old, new, label):
    with sftp.open(path, "r") as fh:
        fh.prefetch()
        text = fh.read().decode("utf-8")

    if "Изображение записи" in text and label == "admin":
        print(label + ": уже есть")
        return True

    needle = old.replace("\n", "\r\n") if "\r\n" in text else old

    if text.count(needle) != 1:
        print(label + ": ABORT, вхождений " + str(text.count(needle)))
        return False

    replacement = new.replace("\n", "\r\n") if "\r\n" in text else new
    with sftp.open(path, "w") as fh:
        fh.write(text.replace(needle, replacement).encode("utf-8"))

    print(label + ": подсказка добавлена")
    return True


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    admin = PLUGIN + "/inc/admin.php"
    editor = PLUGIN + "/inc/editor.php"

    for path in (admin, editor):
        run(client, "cp -p %s %s/%s.bak-hint" % (path, BACKUP, path.rsplit("/", 1)[-1]))

    ok = patch(client, sftp, admin, ADMIN_OLD, ADMIN_NEW, "admin")
    ok = patch(client, sftp, editor, EDITOR_OLD, EDITOR_NEW, "editor") and ok

    lint = run(client, "php8.2 -l %s; php8.2 -l %s" % (admin, editor))
    print(lint.strip())

    if "Parse error" in lint:
        run(client, "cp -p %s/admin.php.bak-hint %s" % (BACKUP, admin))
        run(client, "cp -p %s/editor.php.bak-hint %s" % (BACKUP, editor))
        print("ROLLBACK")
        return 1

    client.close()
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main())
