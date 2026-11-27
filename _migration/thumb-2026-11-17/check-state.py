"""Состояние после правок: файлы, CSP, мусор от тестов."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"

COMMANDS = [
    "ls %s/media/uploads | wc -l" % ROOT,
    "ls %s/media/uploads | grep -c '^cd-cover-test' || true" % ROOT,
    "find %s/wp-content/uploads -name 'cd-cover-test*' | wc -l" % ROOT,
    "grep -o \"frame-src 'self' blob:\" %s/.htaccess | head -1" % ROOT,
    "grep -o \"media-src 'self' blob: data:\" %s/.htaccess | head -1" % ROOT,
    "grep -o 'https://secure.gravatar.com' %s/.htaccess | head -1" % ROOT,
    "ls %s/wp-content/plugins/calcdoc-core/inc/cover-thumb.php" % ROOT,
]


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    for cmd in COMMANDS:
        _, out, err = client.exec_command(cmd, timeout=60)
        print(cmd.split("/")[-1][:48].ljust(50), "→", (out.read() + err.read()).decode("utf-8", "replace").strip())

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
