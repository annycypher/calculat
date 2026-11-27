"""Выгрузка текста статьи с сайта: заголовок, мета и тело.

    py -3 fetch-post.py 35 [папка]

Кладёт рядом (по умолчанию `_pipeline/soc/<ID>/`):
  title.txt, seo-title.txt, seo-description.txt, path.txt, date.txt, main.html
Нужно, чтобы писать соцпосты по реальному тексту статьи, а не по памяти.
"""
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

FIELDS = (("title.txt", " post get %s --field=post_title"),
          ("seo-title.txt", " post meta get %s _cd_seo_title"),
          ("seo-description.txt", " post meta get %s _cd_seo_description"),
          ("path.txt", " post meta get %s _cd_legacy_path"),
          ("date.txt", " post get %s --field=post_date"),
          ("main.html", " post meta get %s _cd_main_html"))


def ssh(cmd, timeout=240):
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    stdout, stderr = cli.exec_command(cmd, timeout=timeout)[1:]
    out = stdout.read().decode("utf-8", "replace")
    err = stderr.read().decode("utf-8", "replace")
    cli.close()

    return out, err


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    if len(sys.argv) < 2:
        print(__doc__)
        return 1

    pid = sys.argv[1]
    out_dir = sys.argv[2] if len(sys.argv) > 2 else os.path.join(BASE, "soc", pid)
    os.makedirs(out_dir, exist_ok=True)

    for name, cmd in FIELDS:
        out, err = ssh(WP + (cmd % pid))

        if err.strip():
            print("  !", name, err.strip()[:120])

        with io.open(os.path.join(out_dir, name), "w", encoding="utf-8", newline="\n") as fh:
            fh.write(out)

        print("%-20s %6d симв." % (name, len(out)))

    print("папка:", out_dir)

    return 0


if __name__ == "__main__":
    sys.exit(main())
