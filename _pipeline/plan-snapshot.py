"""Снимок плана блога calc-doc.ru: все записи со статусами и датами.

    py -3 plan-snapshot.py [YYYY-MM-DD]

Пишет `plan-snapshot-<дата>.md` в `_pipeline/`: таблицу
«ID | Статус | Дата | Заголовок | Slug» по опубликованным, запланированным
(`future`) и черновикам. `check.py` читает эту таблицу и не даёт выбрать тему,
которая уже есть на сайте или стоит в плане.

Зачем: в партии №1 тема НДС пересеклась с уже написанной статьёй 35 —
её не было среди опубликованных, поэтому обычная сверка «с блогом» её пропустила.
"""
import csv
import io
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
BASE = os.path.dirname(os.path.abspath(__file__))

ORDER = {"future": 0, "draft": 1, "publish": 2}
LABELS = {"future": "запланировано", "draft": "черновик", "publish": "опубликовано"}


def posts(status):
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    cmd = (WP + " post list --post_type=post --post_status=" + status
           + " --fields=ID,post_status,post_date,post_name,post_title --format=csv")
    stdout, stderr = cli.exec_command(cmd, timeout=240)[1:]
    out = stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace")
    cli.close()

    return list(csv.DictReader(io.StringIO(out)))


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    day = sys.argv[1] if len(sys.argv) > 1 else "2026-11-18"

    rows = []
    for status in ("future", "draft", "publish"):
        rows += posts(status)

    rows.sort(key=lambda r: (ORDER.get(r["post_status"], 9), r["post_date"]))

    counts = {}
    for r in rows:
        counts[r["post_status"]] = counts.get(r["post_status"], 0) + 1

    label = day[8:10] + "." + day[5:7] + "." + day[0:4]
    out = ["# Снимок плана calc-doc.ru — " + label, "",
           "Снято скриптом `_pipeline/plan-snapshot.py`. В таблице все записи блога:",
           "запланированные, черновики и опубликованные — именно по ней `check.py`",
           "сверяет темы новых статей, чтобы не было дублей.", "",
           "Итог: опубликовано %d, запланировано %d, черновиков %d. Всего %d."
           % (counts.get("publish", 0), counts.get("future", 0), counts.get("draft", 0), len(rows)), "",
           "| ID | Статус | Дата | Заголовок | Slug |",
           "|---|---|---|---|---|"]

    for r in rows:
        title = (r["post_title"] or "").replace("|", "/").strip()
        out.append("| %s | %s | %s | %s | %s |"
                   % (r["ID"], r["post_status"], r["post_date"][:10], title, r["post_name"]))

    path = os.path.join(BASE, "plan-snapshot-" + day + ".md")
    with io.open(path, "w", encoding="utf-8", newline="\n") as fh:
        fh.write("\n".join(out) + "\n")

    print("записано:", path)
    print("опубликовано %d, запланировано %d, черновиков %d, всего %d"
          % (counts.get("publish", 0), counts.get("future", 0), counts.get("draft", 0), len(rows)))

    return 0


if __name__ == "__main__":
    sys.exit(main())
