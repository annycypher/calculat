"""Убрать дубль require для banners-admin.php (оставить первый)."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
CORE = "/home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core/calcdoc-core.php"
ADMIN = "require_once CALCDOC_CORE_DIR . '/inc/banners-admin.php';"


def main():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()

    with sftp.open(CORE, "r") as fh:
        fh.prefetch()
        lines = fh.read().decode("utf-8").splitlines(keepends=True)

    seen = False
    out = []

    for line in lines:
        if line.strip() == ADMIN:
            if seen:
                print("removed duplicate:", repr(line))
                continue
            seen = True
        out.append(line)

    with sftp.open(CORE, "w") as fh:
        fh.write("".join(out).encode("utf-8"))

    _, stdout, stderr = client.exec_command("php8.2 -l %s; grep -n banners %s" % (CORE, CORE), timeout=60)
    print(stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace"))
    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
