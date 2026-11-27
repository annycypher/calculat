"""Что именно находится по словам Warning/Notice на экране записи."""
import os
import re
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
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "out-warn.txt")
URL = "https://calc-doc.ru/wp-admin/post.php?post=41&action=edit"


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    sftp.close()
    run(client, WP + " eval-file " + PREP + " 2>&1")
    cookie = run(client, "head -1 " + CHECK).strip()
    run(client, "curl -s -b '%s' -o /tmp/w.html '%s'" % (cookie, URL))
    body = run(client, "cat /tmp/w.html")

    lines = []

    for word in ("Fatal error", "Warning:", "Notice:", "Deprecated:", "Parse error"):
        hits = [m.start() for m in re.finditer(re.escape(word), body)]
        lines.append("%s: %d" % (word, len(hits)))

        for pos in hits[:3]:
            lines.append("   ..." + " ".join(body[max(0, pos - 90):pos + 90].split()))

    open(OUT, "w", encoding="utf-8").write("\n".join(lines))

    run(client, WP + " eval-file " + CLEAN + " 2>&1")
    run(client, "rm -f %s %s %s /tmp/w.html" % (PREP, CLEAN, CHECK))
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
