"""Шаг 1 «Баннеры»: рендер слотов. Загрузка inc/banners.php, правка ядра и темы.

Порядок: бэкап → загрузка файла → правки → php -l; любая ошибка = откат.
"""
import hashlib
import posixpath
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"

ROOT = "/home/n/novidesiru/public_html"
PLUGIN = ROOT + "/wp-content/plugins/calcdoc-core"
THEME = ROOT + "/wp-content/themes/calcdoc"
BACKUP = "/home/n/novidesiru/backups/banners-2026-11-17"

LOCAL = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17\inc-banners.php"

CORE_NEEDLE = "require_once CALCDOC_CORE_DIR . '/inc/slots.php';"
CORE_LINE = "require_once CALCDOC_CORE_DIR . '/inc/banners.php';"

THEME_BASE = (
    "    if (calcdoc_is_reviews_page()) {<NL>"
    "        $body = calcdoc_reviews_body_html($body);<NL>"
    "    }<NL>"
)
THEME_ADD = (
    "<NL>"
    "    /* Пустые места под баннеры заполняет плагин: inc/banners.php. */<NL>"
    "    $body = (string) apply_filters('calcdoc_body_html', $body, (string) $shell['key']);<NL>"
)


def run(client, command):
    _, out, err = client.exec_command(command, timeout=90)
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

    print(run(client, "mkdir -p " + BACKUP + " && echo backup-ok").strip())

    core = PLUGIN + "/calcdoc-core.php"
    theme = THEME + "/functions.php"

    for path in (core, theme):
        run(client, "cp -p %s %s/" % (path, BACKUP))
    print(run(client, "ls -la " + BACKUP).strip())

    # 1. Сам файл рендера.
    sftp.put(LOCAL, PLUGIN + "/inc/banners.php")
    print("uploaded inc/banners.php")

    # 2. Подключение в ядре плагина.
    text = read_text(sftp, core)
    if CORE_LINE in text:
        print("core: already patched")
    else:
        if text.count(CORE_NEEDLE) != 1:
            print("ABORT: needle not found in calcdoc-core.php")
            return 1
        write_text(sftp, core, text.replace(CORE_NEEDLE, CORE_NEEDLE + "\n" + CORE_LINE))
        print("core: require added")

    # 3. Фильтр в теме. Файл темы в CRLF, ядро — в LF: пробуем оба варианта.
    text = read_text(sftp, theme)
    if "apply_filters('calcdoc_body_html'" in text:
        print("theme: already patched")
    else:
        patched = False

        for newline in ("\r\n", "\n"):
            old = THEME_BASE.replace("<NL>", newline)
            new = old + THEME_ADD.replace("<NL>", newline)

            if text.count(old) == 1:
                write_text(sftp, theme, text.replace(old, new))
                patched = True
                print("theme: filter added (%s)" % ("crlf" if newline == "\r\n" else "lf"))
                break

        if not patched:
            print("ABORT: needle not found in functions.php")
            return 1

    # 4. Синтаксис.
    lint = run(client, "php8.2 -l %s/inc/banners.php; php8.2 -l %s; php8.2 -l %s"
               % (PLUGIN, core, theme))
    print(lint.strip())

    if "Parse error" in lint or "Fatal error" in lint:
        run(client, "cp -p %s/calcdoc-core.php %s" % (BACKUP, core))
        run(client, "cp -p %s/functions.php %s" % (BACKUP, theme))
        run(client, "rm -f %s/inc/banners.php" % PLUGIN)
        print("ROLLBACK: restored from backup")
        return 1

    head = hashlib.md5(open(LOCAL, "rb").read()).hexdigest()
    remote = run(client, "md5sum %s/inc/banners.php" % PLUGIN).split()[0]
    print("md5 local=%s remote=%s match=%s" % (head, remote, head == remote))
    print("size:", run(client, "wc -c < %s/inc/banners.php" % PLUGIN).strip())

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
