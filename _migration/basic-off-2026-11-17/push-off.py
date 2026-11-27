"""Отключение HTTP Basic-auth на wp-login.php (решение владельца 17.11.2026).

  py -3 push-off.py

Заливает блок-заменитель и off-basic.php, правит .htaccess с бэкапом,
затем проверяет HTTP и при неудаче откатывает файл.
"""
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
REMOTE = "/home/n/novidesiru/public_html"
PHP = "/usr/bin/php8.2"
HERE = os.path.dirname(os.path.abspath(__file__))
BAK = "/home/n/novidesiru/backups/wplogin-off-2026-11-17/htaccess-before-20261117.bak"


def connect():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=25,
                   look_for_keys=False, allow_agent=False)
    return client


def run(client, cmd):
    _in, out, _err = client.exec_command(cmd)
    return out.channel.recv_exit_status(), out.read().decode("utf-8", "replace")


def main():
    client = connect()
    try:
        sftp = client.open_sftp()
        try:
            sftp.put(os.path.join(HERE, "wplogin-block-off.txt"), "/tmp/wplogin-block-off.txt")
            sftp.put(os.path.join(HERE, "off-basic.php"), "/tmp/off-basic.php")
        finally:
            sftp.close()
        print("uploaded block + off-basic.php")

        rc, out = run(client, PHP + " /tmp/off-basic.php 2>&1")
        print(out.rstrip())
        if rc != 0:
            print("FAIL: off-basic.php вернул", rc)
            return 1

        check = (
            "login=$(curl -s -o /dev/null -w '%{http_code}' https://calc-doc.ru/wp-login.php); "
            "home=$(curl -s -o /dev/null -w '%{http_code}' https://calc-doc.ru/); "
            "blog=$(curl -s -o /dev/null -w '%{http_code}' https://calc-doc.ru/blog/); "
            "api=$(curl -s -o /dev/null -w '%{http_code}' https://calc-doc.ru/api/health.php); "
            "readme=$(curl -s -o /dev/null -w '%{http_code}' https://calc-doc.ru/readme.html); "
            "auth=$(curl -sI https://calc-doc.ru/wp-login.php | grep -ci 'www-authenticate'); "
            "form=$(curl -s https://calc-doc.ru/wp-login.php | grep -c 'name=\"log\"'); "
            "echo \"login=$login home=$home blog=$blog api=$api readme=$readme www_auth=$auth login_form=$form\"; "
            "if [ \"$login\" = \"200\" ] && [ \"$home\" = \"200\" ] && [ \"$blog\" = \"200\" ] && [ \"$api\" = \"200\" ] && [ \"$readme\" = \"403\" ] && [ \"$auth\" = \"0\" ]; "
            "then echo VERDICT_OK; else cp " + BAK + " " + REMOTE + "/.htaccess && echo ROLLED_BACK; fi"
        )
        rc2, out2 = run(client, check)
        print(out2.rstrip())
        rc3, out3 = run(client, "sha256sum " + REMOTE + "/.htaccess; ls -l " + BAK)
        print(out3.rstrip())
        return 0 if "VERDICT_OK" in out2 else 1
    finally:
        client.close()


if __name__ == "__main__":
    sys.exit(main())