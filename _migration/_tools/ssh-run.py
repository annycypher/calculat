#!/usr/bin/env python3
r"""ssh-run.py — неинтерактивный SSH для SpaceWeb (пароль аккаунта => keyboard-interactive).

Пароль берётся из переменной окружения SWEB_PW и в файлы/логи не пишется.

  py -3 ssh-run.py --host 77.222.61.245 --user novidesiru --cmd "id -un; pwd"
  py -3 ssh-run.py --host 77.222.61.245 --user novidesiru --install-key ..\sweb-migration\id_sweb.pub

Код возврата = код удалённой команды (или 1 при ошибке соединения)
"""
import argparse
import os
import sys

import paramiko


def connect(host: str, user: str, port: int) -> paramiko.SSHClient:
    pwd = os.environ.get("SWEB_PW", "")
    if not pwd:
        sys.exit("SWEB_PW не задан в окружении")
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(
        hostname=host,
        port=port,
        username=user,
        password=pwd,
        look_for_keys=False,
        allow_agent=False,
        timeout=20,
        auth_timeout=30,
        # пароль аккаунта SpaceWeb идёт через keyboard-interactive
        passphrase=None,
    )
    return cli


def run(cli: paramiko.SSHClient, command: str) -> int:
    _in, out, err = cli.exec_command(command, timeout=300)
    o = out.read().decode("utf-8", "replace").strip()
    e = err.read().decode("utf-8", "replace").strip()
    rc = out.channel.recv_exit_status()
    if o:
        print(o)
    if e:
        print("--- stderr:", file=sys.stderr)
        print(e, file=sys.stderr)
    return rc


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--host", required=True)
    ap.add_argument("--user", required=True)
    ap.add_argument("--port", type=int, default=22)
    ap.add_argument("--cmd")
    ap.add_argument("--install-key", metavar="PUB")
    a = ap.parse_args()
    if not a.cmd and not a.install_key:
        ap.error("нужен --cmd или --install-key")

    cli = connect(a.host, a.user, a.port)
    try:
        rc = 0
        if a.install_key:
            with open(a.install_key, "r", encoding="utf-8") as f:
                pub = f.read().strip()
            if not pub:
                sys.exit("пустой публичный ключ")
            q = "'" + pub.replace("'", "'\\''") + "'"
            cmd = (
                "mkdir -p ~/.ssh && chmod 700 ~/.ssh && touch ~/.ssh/authorized_keys && "
                "chmod 600 ~/.ssh/authorized_keys && "
                f"grep -qxF {q} ~/.ssh/authorized_keys || printf '%s\\n' {q} >> ~/.ssh/authorized_keys; "
                "chmod 600 ~/.ssh/authorized_keys; "
                "echo -n 'строк в authorized_keys: '; wc -l < ~/.ssh/authorized_keys; "
                "echo -n 'наш ключ: '; grep -cF " + q + " ~/.ssh/authorized_keys"
            )
            rc = run(cli, cmd)
        if a.cmd:
            rc = run(cli, a.cmd)
        return rc
    finally:
        cli.close()


if __name__ == "__main__":
    sys.exit(main())
