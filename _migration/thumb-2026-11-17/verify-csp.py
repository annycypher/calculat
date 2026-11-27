"""Проверка CSP: у сайта строгая, у админки с 'unsafe-eval'."""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PREP = ROOT + "/cd-prepare-thumb.php"
CLEAN = ROOT + "/cd-cleanup-thumb.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
EDITOR = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17"

problems = []


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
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
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    run(client, WP + " eval-file " + PREP + " 2>&1")
    cookie = run(client, "head -1 " + CHECK).strip()

    front = run(client, "curl -sI 'https://calc-doc.ru/blog/'")
    admin = run(client, "curl -sI -b '%s' 'https://calc-doc.ru/wp-admin/post.php?post=41&action=edit'" % cookie)

    front_csp = " ".join(line for line in front.splitlines() if line.lower().startswith("content-security-policy"))
    admin_csp = " ".join(line for line in admin.splitlines() if line.lower().startswith("content-security-policy"))

    check("сайт: CSP есть", "content-security-policy" in front_csp.lower())
    check("сайт: без unsafe-eval", "unsafe-eval" not in front_csp or "wasm-unsafe-eval" in front_csp and "'unsafe-eval'" not in front_csp,
          front_csp[:80])
    check("сайт: frame-src с blob", "frame-src 'self' blob:" in front_csp)

    check("админка: CSP есть", "content-security-policy" in admin_csp.lower())
    check("админка: unsafe-eval разрешён", "'unsafe-eval'" in admin_csp)
    check("админка: frame-src с blob", "frame-src 'self' blob:" in admin_csp)
    check("админка: media-src", "media-src 'self' blob: data:" in admin_csp)
    check("админка: без Метрики", "mc.yandex.ru" not in admin_csp)

    print("\nсайт:", front_csp[:160])
    print("админка:", admin_csp[:160])

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s" % (PREP, CLEAN, CHECK))

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    client.close()
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
