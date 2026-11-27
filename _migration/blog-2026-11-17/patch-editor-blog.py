"""Подсказка на вкладке «Код» для страницы «Блог»: маркер ARTICLE-LIST не удалять."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
PLUG = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core"
BAK = "/home/n/novidesiru/backups/blog-2026-11-17"

ANCHOR = ("        . '<code>&lt;!--EDIT:hero--&gt;</code> — это места, которые потом можно будет править визуально.</p>';\n")

ADD = """
    if ($t['kind'] === 'post' && trim((string) $t['path'], '/') === 'blog') {
        echo '<p class="description" style="max-width:1000px">Список статей собирается автоматически: '
            . 'на месте карточек стоит <code>&lt;!--ARTICLE-LIST--&gt;</code>. Маркер не удаляйте — без него '
            . 'список пропадёт. Новая статья появляется в начале списка сама, снятая с публикации — исчезает.</p>';
    }
"""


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

    print(run(client, "mkdir -p %s && cp -p %s/inc/editor.php %s/editor.php.bak-before-bloglist"
               % (BAK, PLUG, BAK)).strip())

    sftp = client.open_sftp()
    path = PLUG + "/inc/editor.php"

    with sftp.open(path) as fh:
        src = fh.read().decode("utf-8")

    if "ARTICLE-LIST" in src:
        print("подсказка уже есть")
    else:
        lines = src.split("\n")
        idx = [i for i, line in enumerate(lines) if "EDIT:hero" in line and "визуально" in line]
        if len(idx) != 1:
            print("ОСТАНОВ: подходящих строк — %d, ждал одну" % len(idx))
            return 1
        print("якорь: " + repr(lines[idx[0]]))
        lines.insert(idx[0] + 1, ADD.rstrip("\n"))
        src = "\n".join(lines)
        with sftp.open(path, "w") as fh:
            fh.write(src.encode("utf-8"))
        print("подсказка добавлена")

    sftp.close()

    print(run(client, "php8.2 -l " + path + " 2>&1").strip())
    print(run(client, "grep -n ARTICLE-LIST " + path).strip())
    print(run(client, "md5sum " + path).strip())
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
