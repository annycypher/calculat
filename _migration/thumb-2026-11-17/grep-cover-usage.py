"""Кто на сайте печатает обложку: ищем вызовы и 'post-cover' вне inc/cover.php."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"

CMDS = [
    "cd /home/n/novidesiru/public_html && "
    "grep -rn 'calcdoc_cover_figure(\\|calcdoc_cover_card(\\|calcdoc_cover_data(' "
    "--include=*.php wp-content/plugins wp-content/themes | grep -v 'inc/cover.php'",
    "cd /home/n/novidesiru/public_html && "
    "grep -rn 'post-cover' --include=*.php wp-content/plugins wp-content/themes | grep -v 'inc/cover.php'",
    "cd /home/n/novidesiru/public_html && "
    "grep -rn 'calcdoc_body_html\\|calcdoc_raw_body' --include=*.php wp-content/themes | head -20",
]


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    for cmd in CMDS:
        chan = client.exec_command(cmd, timeout=90)
        out = chan[1].read().decode("utf-8", "replace").strip()
        print("$ " + cmd[:70] + "...\n" + (out if out else "(пусто)") + "\n")

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
