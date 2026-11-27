"""Проверка канала Одноклассников снаружи после отчёта 97.

    py -3 verify-ok.py

Смотрит экран «Соцсети» с cookie владельца, ответ виджета и главную страницу:
есть ли площадка ОК, канал с ссылкой на группу, отдаёт ли виджет ОК.
"""
import json
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
HERE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\ok-2026-11-26"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=%s " % ROOT

GROUP = "https://ok.ru/group/70000061728552"
PAGES = {
    "social": "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-social",
    "home": "https://calc-doc.ru/",
    "rest": "https://calc-doc.ru/wp-json/calcdoc/v1/social",
}


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    problems = []

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    for name in ("prepare-97.php", "cleanup-97.php"):
        sftp.put(os.path.join(HERE, name), "/tmp/cd97-" + name)

    sftp.close()

    def run(cmd, timeout=240):
        out = client.exec_command(cmd, timeout=timeout)

        return out[1].read().decode("utf-8", "replace") + out[2].read().decode("utf-8", "replace")

    print(run(WP + "eval-file /tmp/cd97-prepare-97.php 2>&1").strip())
    lines = run("cat /home/n/novidesiru/cd-check-97.txt").splitlines()

    if len(lines) < 2:
        print("нет файла подготовки")
        client.close()

        return 1

    cookie = lines[0].strip()

    for name, url in PAGES.items():
        code = run("curl -s -b \"%s\" -o /tmp/cd97-%s.html -w '%%{http_code}' '%s'"
                   % (cookie, name, url)).strip()
        body = run("cat /tmp/cd97-%s.html" % name)

        flags = {
            "code": code,
            "bytes": len(body),
            "fatal": (body.count("<b>Fatal error</b>") + body.count("<b>Warning</b>")
                      + body.count("<b>Notice</b>") + body.count("Fatal error:")),
            "ok_platform": body.count("Одноклассники"),
            "ok_group": body.count(GROUP),
            "manual_badge": body.count("РУЧНОЙ"),
            "widget": body.count("social-widget.js"),
        }

        print(name, flags)

        if code != "200" or flags["fatal"]:
            problems.append(name)

        if name == "social":
            if flags["ok_platform"] < 2:
                problems.append("social-platform-option")

            if flags["ok_group"] < 1:
                problems.append("social-channel-link")

            if flags["manual_badge"] < 1:
                problems.append("social-manual-badge")

        if name == "home" and flags["widget"] < 1:
            problems.append("home-widget")

        if name == "rest":
            try:
                data = json.loads(body)
                chans = data.get("channels") or []
            except Exception as exc:  # noqa: BLE001
                print("REST не разобрал JSON:", exc)
                problems.append("rest-json")
                chans = []

            hit = [c for c in chans if c.get("platform") == "ok" and c.get("url") == GROUP]
            print("rest channels:", len(chans), "ok hits:", len(hit))

            if len(hit) != 1:
                problems.append("rest-ok-channel")

    print(run(WP + "eval-file /tmp/cd97-cleanup-97.php 2>&1").strip())
    print(run("rm -f /tmp/cd97-*; echo cleaned").strip())
    client.close()

    print("PROBLEMS:", ", ".join(problems) if problems else "none")

    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
