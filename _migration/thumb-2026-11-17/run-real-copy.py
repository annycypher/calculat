"""Проверка обложки на копии живой статьи 41: создать, проверить, убрать."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
HERE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\thumb-2026-11-17"

problems = []


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=180)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    create = ROOT + "/cd-real-copy-create.php"
    clean = ROOT + "/cd-real-copy-cleanup.php"
    sftp.put(os.path.join(HERE, "real-copy-create.php"), create)
    sftp.put(os.path.join(HERE, "real-copy-cleanup.php"), clean)

    before = run(client, "ls " + ROOT + "/media/uploads | wc -l").strip()
    print("файлов до опыта:", before, "\n")

    out = run(client, WP + " eval-file " + create + " 2>&1")
    print(out.strip(), "\n")

    def field(key):
        for line in out.splitlines():
            for part in line.split():
                if part.startswith(key + "="):
                    return part.split("=", 1)[1]
        return ""

    check("черновик создан", field("draft").isdigit(), "draft=" + field("draft"))
    check("выбранная картинка привязана", field("attach").isdigit(), "attach=" + field("attach"))
    check("одна обложка jpg, webp 480/768, карточка с малым webp",
          "jpg=1 webp480=1 webp768=1 карточка=1 карточка480=1" in out)
    check("пропорция 1200:630, без растягивания", "размер=1200x630" in out or "размер=1080x567" in out,
          field("размер"))
    check("в тексте ровно одна фигура, старой нет",
          "всего=1 новая=1 старая=0" in out)
    check("main-html пересобран", "в main-html: фигур=1 новая=1" in out)
    check("остальной текст не пострадал", "текст сохранён=1 main сохранён=1" in out)
    check("живая обложка не тронута", "на месте=1" in out)
    check("сообщение владельцу выставлено", "владельцу=1" in out)

    live = run(client, "curl -s 'https://calc-doc.ru/blog/avto-rashod-topliva/' | "
                       "grep -c '<figure class=\"post-cover\"'").strip()
    check("живая страница по-прежнему с одной фигурой", live == "1", "фигур=" + live)

    print("\nуборка:\n" + run(client, WP + " eval-file " + clean + " 2>&1").strip())

    after = run(client, "ls " + ROOT + "/media/uploads | wc -l").strip()
    check("файлов столько же, сколько было", after == before, before + " → " + after)

    run(client, "rm -f %s %s" % (create, clean))
    sftp.close()
    client.close()

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
