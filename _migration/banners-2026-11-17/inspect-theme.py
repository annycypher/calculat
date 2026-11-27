"""Посмотреть кусок файла темы как есть (repr), чтобы точно попасть заменой."""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"

PATH = "/home/n/novidesiru/public_html/wp-content/themes/calcdoc/functions.php"

THEME_BASE_LOCAL = (
    "    if (calcdoc_is_reviews_page()) {NL}"
    "        $body = calcdoc_reviews_body_html($body);{NL}"
    "    }{NL}"
)

if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)
    sftp = client.open_sftp()
    with sftp.open(PATH, "r") as fh:
        fh.prefetch()
        data = fh.read().decode("utf-8")

    needle = "calcdoc_is_reviews_page"
    index = data.find(needle)
    print("found at", index, "crlf" if "\r\n" in data else "lf")
    print("count needle:", data.count(needle))

    for newline in ("\r\n", "\n"):
        old = THEME_BASE_LOCAL.replace("{NL}", newline)
        print(repr(newline), "count:", data.count(old), "len:", len(old))
        print("  block:", repr(old))
    client.close()
