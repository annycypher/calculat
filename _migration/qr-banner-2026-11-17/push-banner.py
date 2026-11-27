"""Отдельный шаг: баннер iso002 над генератором QR-кода (tool #74).

  py -3 push-banner.py

Заливает media/uploads/qr-generator-banner.webp, применяет /tmp/apply-banner.php
через wp-cli и проверяет результат (sha256 файла, меты, бэкап).
"""
import hashlib
import os
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
REMOTE = "/home/n/novidesiru/public_html"
PHP = "/usr/bin/php8.2"
WPC = "/home/n/novidesiru/wp-cli.phar"
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs"
IMG = "qr-generator-banner.webp"


def connect():
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=25,
                   look_for_keys=False, allow_agent=False)
    return client


def run(client, cmd):
    _in, out, _err = client.exec_command(cmd)
    data = out.read().decode("utf-8", "replace")
    return out.channel.recv_exit_status(), data


def main():
    local = os.path.join(ROOT, "media", "uploads", IMG)
    local_sha = hashlib.sha256(open(local, "rb").read()).hexdigest()
    print("local", IMG, os.path.getsize(local), "B sha", local_sha[:12])

    client = connect()
    try:
        sftp = client.open_sftp()
        try:
            sftp.put(local, REMOTE + "/media/uploads/" + IMG)
            sftp.chmod(REMOTE + "/media/uploads/" + IMG, 0o644)
            sftp.put(os.path.join(HERE, "apply-banner.php"), "/tmp/apply-banner.php")
        finally:
            sftp.close()
        print("uploaded image + apply-banner.php")

        rc, data = run(client, PHP + " " + WPC + " --path=" + REMOTE + " eval-file /tmp/apply-banner.php 2>&1")
        print(data.rstrip())
        if rc != 0:
            print("FAIL: apply-banner.php вернул", rc)
            return 1

        checks = (
            "cd " + REMOTE
            + " && ls -l media/uploads/" + IMG
            + " && sha256sum media/uploads/" + IMG
            + " && " + PHP + " " + WPC + " --path=" + REMOTE
            + " post meta get 74 _cd_body_html | grep -c 'qr-generator-banner.webp'"
            + " && " + PHP + " " + WPC + " --path=" + REMOTE
            + " post meta get 74 _cd_head_html | grep -c 'qr-banner-css'"
            + " && " + PHP + " " + WPC + " --path=" + REMOTE
            + " post meta get 74 _cd_body_html | grep -c 'SLOT:banner-top'"
            + " && ls -l ~/backups/qr-banner-2026-11-17/"
        )
        rc2, data2 = run(client, checks)
        print(data2.rstrip())
        if local_sha not in data2:
            print("FAIL: sha256 файла на сервере не совпал с локальным")
            return 1
        return rc2
    finally:
        client.close()


if __name__ == "__main__":
    sys.exit(main())