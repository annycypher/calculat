"""Показать точный текст calcdoc_cover_file из inc/cover.php на сервере."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
REMOTE = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core/inc/cover.php"


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()
    with sftp.open(REMOTE, "r") as fh:
        text = fh.read().decode("utf-8")
    sftp.close()
    client.close()

    start = text.find("function calcdoc_cover_file")
    print(repr(text[start - 200:start + 700]))
    return 0


if __name__ == "__main__":
    sys.exit(main())
