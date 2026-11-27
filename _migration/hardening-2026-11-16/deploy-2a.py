#!/usr/bin/env python3
r"""deploy-2a.py — заход 2а аудита безопасности calc-doc.ru (16.11.2026).

Что делает (каждый шаг идемпотентен):
  1. бэкапы wp-config.php и .htaccess в ~/backups/hardening-2026-11-16/ (700) + локально;
  2. mu-plugin wp-content/mu-plugins/calcdoc-hardening.php (закрывает /wp/v2/users гостям);
  3. .htaccess: блок readme.html/license.txt/wp-cron.php => deny + unset X-Powered-By,
     вставляется перед "# BEGIN WordPress" (RewriteRule/RewriteCond не трогаются);
  4. wp config set DISALLOW_FILE_EDIT true --raw + wp db check;
  5. самопроверка: сайт и /blog/ должны отвечать 200, иначе автоматический откат шага.

Команды:
  py -3 deploy-2a.py --dry      # ничего не менять, показать текущее состояние
  py -3 deploy-2a.py --apply    # выполнить 2а
  py -3 deploy-2a.py --verify   # только контроль

Отпечаток хоста сверяется при каждом коннекте (EXPECTED_FP).
"""
import argparse
import base64
import hashlib
import os
import re
import ssl
import sys
import time
import urllib.error
import urllib.request

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
EXPECTED_FP = "SHA256:1TaqtBVABiBA1890HrPjDDKooK933ChH8/c12rOyUPs"
HOME_DIR = "/home/n/novidesiru"
DOCROOT = f"{HOME_DIR}/public_html"
WP = f"/usr/bin/php8.2 {HOME_DIR}/wp-cli.phar --path={DOCROOT}"
BACKUP_REMOTE = f"{HOME_DIR}/backups/hardening-2026-11-16"
HTACCESS = f"{DOCROOT}/.htaccess"
WP_CONFIG = f"{DOCROOT}/wp-config.php"
MU_REMOTE = f"{DOCROOT}/wp-content/mu-plugins/calcdoc-hardening.php"

LOCAL_DIR = os.path.dirname(os.path.abspath(__file__))
LOCAL_BACKUP = os.path.join(LOCAL_DIR, "backup")
LOCAL_MU = os.path.abspath(os.path.join(
    LOCAL_DIR, "..", "wp-root", "wp-content", "mu-plugins", "calcdoc-hardening.php"))

MARK_BEGIN = "# --- hardening 2026-11-16 ---"
MARK_END = "# --- /hardening 2026-11-16 ---"

HTACCESS_BLOCK = (
    MARK_BEGIN
    + "\n"
    + "# readme.html / license.txt светят точную версию WordPress, wp-cron.php снаружи не нужен\n"
    + "# (DISABLE_WP_CRON=1, cron гоняется обёрткой через wp-cli).\n"
    + "# Откат: ~/backups/hardening-2026-11-16/htaccess-pre-hardening-20261116.bak\n"
    + "<IfModule mod_authz_core.c>\n"
    + '  <FilesMatch "^(readme\\.html|license\\.txt|wp-cron\\.php)$">\n'
    + "    Require all denied\n"
    + "  </FilesMatch>\n"
    + "</IfModule>\n"
    + "<IfModule mod_headers.c>\n"
    + "  Header unset X-Powered-By\n"
    + "  Header always unset X-Powered-By\n"
    + "</IfModule>\n"
    + MARK_END
    + "\n\n"
)

CHECK_URLS = [
    ("200", "https://calc-doc.ru/"),
    ("200", "https://calc-doc.ru/blog/"),
    ("200", "https://calc-doc.ru/blog/otpusknye/"),
    ("200", "https://calc-doc.ru/calculators/"),
    ("200", "https://calc-doc.ru/api/health.php"),
    ("200", "https://calc-doc.ru/media/uploads/otpusknye-calc-doc-e295.jpg"),
    ("200", "https://calc-doc.ru/google4975606b16bf6ff1.html"),
    ("200|401", "https://calc-doc.ru/wp-login.php"),
    ("200", "https://calc-doc.ru/wp-json/wp/v2/posts"),
    ("403", "https://calc-doc.ru/readme.html"),
    ("403", "https://calc-doc.ru/license.txt"),
    ("403", "https://calc-doc.ru/wp-cron.php"),
    ("401|403|404", "https://calc-doc.ru/wp-json/wp/v2/users"),
]


def fingerprint(key: paramiko.PKey) -> str:
    return "SHA256:" + base64.b64encode(hashlib.sha256(key.asbytes()).digest()).decode().rstrip("=")


def connect() -> paramiko.SSHClient:
    pkey = paramiko.Ed25519Key.from_private_key_file(KEY)
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, port=22, username=USER, pkey=pkey,
                look_for_keys=False, allow_agent=False, timeout=20, auth_timeout=30)
    got = fingerprint(cli.get_transport().get_remote_server_key())
    if got != EXPECTED_FP:
        cli.close()
        sys.exit(f"SSH_ERROR: host key mismatch: {got}")
    print(f"hostkey OK {got}")
    return cli


def run(cli: paramiko.SSHClient, cmd: str, quiet: bool = False) -> tuple:
    _in, out, err = cli.exec_command(cmd, timeout=300)
    o = out.read().decode("utf-8", "replace").strip()
    e = err.read().decode("utf-8", "replace").strip()
    rc = out.channel.recv_exit_status()
    if not quiet:
        if o:
            print(o)
        if e:
            print("  stderr:", e)
    return rc, o, e


def http(url: str, timeout: int = 25) -> tuple:
    ctx = ssl.create_default_context()
    req = urllib.request.Request(url, headers={"User-Agent": "calcdoc-hardening-2a/1.0"})
    try:
        with urllib.request.urlopen(req, timeout=timeout, context=ctx) as r:
            return r.status, r.read().decode("utf-8", "replace"), dict(r.headers)
    except urllib.error.HTTPError as ex:
        return ex.code, ex.read().decode("utf-8", "replace"), dict(ex.headers)
    except Exception as ex:  # noqa: BLE001 — сеть, таймауты
        return 0, f"{type(ex).__name__}: {ex}", {}


def site_ok() -> bool:
    for url in ("https://calc-doc.ru/", "https://calc-doc.ru/blog/"):
        code, _body, _h = http(url)
        print(f"  self-check {code} {url}")
        if code != 200:
            return False
    return True


def sha_remote(cli: paramiko.SSHClient, path: str) -> str:
    rc, out, _ = run(cli, f"sha256sum {path}", quiet=True)
    return out.split()[0] if rc == 0 and out else "(нет)"


def sftp_read(sftp: paramiko.SFTPClient, path: str) -> str:
    with sftp.open(path, "r") as f:
        return f.read().decode("utf-8", "replace")


def sftp_write(sftp: paramiko.SFTPClient, path: str, text: str) -> None:
    with sftp.open(path, "w") as f:
        f.write(text.encode("utf-8"))


def sftp_exists(sftp: paramiko.SFTPClient, path: str) -> bool:
    try:
        sftp.stat(path)
        return True
    except IOError:
        return False


def step_backup(cli, sftp) -> None:
    print("\n== 1. бэкапы ==")
    run(cli, f"mkdir -p {BACKUP_REMOTE} && chmod 700 {BACKUP_REMOTE}")
    for src, dst in (
        (WP_CONFIG, f"{BACKUP_REMOTE}/wp-config-pre-hardening-20261116.php"),
        (HTACCESS, f"{BACKUP_REMOTE}/htaccess-pre-hardening-20261116.bak"),
    ):
        run(cli, f"cp -p {src} {dst} && chmod 600 {dst}")
        print(f"  {dst}  sha={sha_remote(cli, dst)}")
    os.makedirs(LOCAL_BACKUP, exist_ok=True)
    for name in ("wp-config-pre-hardening-20261116.php", "htaccess-pre-hardening-20261116.bak"):
        sftp.get(f"{BACKUP_REMOTE}/{name}", os.path.join(LOCAL_BACKUP, name))
    print(f"  локальные копии: {LOCAL_BACKUP}")
    print(f"  .htaccess до правки: {sha_remote(cli, HTACCESS)}")
    print(f"  wp-config до правки: {sha_remote(cli, WP_CONFIG)}")


def step_muplugin(cli, sftp) -> None:
    print("\n== 2. mu-plugin ==")
    if not os.path.exists(LOCAL_MU):
        sys.exit(f"нет локального файла {LOCAL_MU}")
    rc, out, _ = run(cli, f"test -d {DOCROOT}/wp-content/mu-plugins && echo DIR || echo NO_DIR", quiet=True)
    created = "NO_DIR" in out and "DIR" not in out.replace("NO_DIR", "")
    if created:
        run(cli, f"mkdir -m 755 {DOCROOT}/wp-content/mu-plugins")
        print("  каталог mu-plugins создан (755)")
    sftp.put(LOCAL_MU, MU_REMOTE, confirm=True)
    run(cli, f"chmod 644 {MU_REMOTE}")
    run(cli, f"/usr/bin/php8.2 -l {MU_REMOTE}")
    print(f"  залит {MU_REMOTE} ({os.path.getsize(LOCAL_MU)} B) sha={sha_remote(cli, MU_REMOTE)}")
    if created:
        print("  ОТКАТ шага: rm mu-plugins/calcdoc-hardening.php && rmdir mu-plugins")


def step_htaccess(cli, sftp) -> None:
    print("\n== 3. .htaccess ==")
    text = sftp_read(sftp, HTACCESS)
    if MARK_BEGIN in text:
        print("  блок уже есть — пропуск (идемпотентно)")
        return
    lines = text.split("\n")
    idx = next((i for i, ln in enumerate(lines) if ln.strip().startswith("# BEGIN WordPress")), None)
    if idx is None:
        sys.exit("не найден маркер '# BEGIN WordPress' — правку не делаю")
    new = "\n".join(lines[:idx]) + "\n" + HTACCESS_BLOCK + "\n".join(lines[idx:])
    sftp_write(sftp, HTACCESS, new)
    print(f"  блок вставлен перед строкой {idx + 1}; длина {len(text)} -> {len(new)} Б")
    if not site_ok():
        print("  !! сайт не 200 — откат .htaccess из бэкапа")
        run(cli, f"cp -p {BACKUP_REMOTE}/htaccess-pre-hardening-20261116.bak {HTACCESS}")
        sys.exit("откат .htaccess выполнен, разбор — в отчёте")


def step_config(cli, sftp) -> None:
    print("\n== 4. DISALLOW_FILE_EDIT ==")
    rc, out, _ = run(cli, f"{WP} config get DISALLOW_FILE_EDIT", quiet=True)
    if out.strip().lower() == "true":
        print("  уже true — пропуск")
    else:
        rc, out, err = run(cli, f"{WP} config set DISALLOW_FILE_EDIT true --raw")
        if rc != 0:
            print("  wp config set не нашёл стандартный якорь — вставляю константу вручную")
            text = sftp_read(sftp, WP_CONFIG)
            if "DISALLOW_FILE_EDIT" in text:
                print("  константа уже присутствует — правку не делаю")
            else:
                lines = text.split("\n")
                idx = next((i for i, ln in enumerate(lines)
                            if ln.strip().startswith("if ( ! defined( 'ABSPATH' ) )")), None)
                if idx is None:
                    print("  !! не найден якорь ABSPATH — wp-config не тронут")
                    return
                lines.insert(idx, "define( 'DISALLOW_FILE_EDIT', true );")
                sftp_write(sftp, WP_CONFIG, "\n".join(lines))
                print(f"  константа вставлена перед строкой {idx + 1}")
    run(cli, f"{WP} config get DISALLOW_FILE_EDIT")
    run(cli, f"{WP} db check")
    run(cli, f"/usr/bin/php8.2 -l {WP_CONFIG}")
    if not site_ok():
        print("  !! сайт не 200 — откат wp-config из бэкапа")
        run(cli, f"cp -p {BACKUP_REMOTE}/wp-config-pre-hardening-20261116.php {WP_CONFIG}")
        sys.exit("откат wp-config выполнен")
    print(f"  wp-config после правки: {sha_remote(cli, WP_CONFIG)}")



def step_verify(cli) -> None:
    print("\n== 5. контроль ==")
    ok = True
    for expect, url in CHECK_URLS:
        code, _body, headers = http(url)
        good = str(code) in expect.split("|")
        ok &= good
        powered = headers.get("X-Powered-By", "-")
        print(f"  {'OK ' if good else 'FAIL'} {code:>3} ожид.{expect:<12} {url}  X-Powered-By={powered}")

    age = None
    rc, out, _ = run(cli, f"{WP} option get cd_last_cron_run", quiet=True)
    try:
        age = int(time.time()) - int(out.strip())
    except ValueError:
        pass
    if age is None:
        print(f"  FAIL cron-маркер не прочитан: {out!r}")
        ok = False
    else:
        print(f"  {'OK ' if age < 1800 else 'FAIL'} cron-маркер возраст {age} c (лимит 1800)")
        ok &= age < 1800

    rc, out, _ = run(cli, f"{WP} eval 'wp_set_current_user(1); $r = rest_get_server()->get_routes(); "
                          f"echo isset($r[\"/wp/v2/users\"]) ? \"admin_users_route=yes\" : \"admin_users_route=no\";'",
                     quiet=True)
    print(f"  админ видит users-route: {out}")
    ok &= out.endswith("=yes")

    rc, out, _ = run(cli, f"ls -la {DOCROOT}/wp-content/debug.log 2>/dev/null || echo 'debug.log отсутствует'",
                     quiet=True)
    print(f"  {out}")
    ok &= "отсутствует" in out

    rc, out, _ = run(cli, f"{WP} eval 'echo \"posts=\".wp_count_posts()->publish;'", quiet=True)
    print(f"  {out}")

    print(f"  .htaccess sha: {sha_remote(cli, HTACCESS)}")
    print(f"  wp-config sha: {sha_remote(cli, WP_CONFIG)}")
    print(f"  mu-plugin sha: {sha_remote(cli, MU_REMOTE)}")

    print("  краулер sitemap:")
    code, body, _ = http("https://calc-doc.ru/wp-sitemap.xml")
    locs = []
    if code == 200:
        for sub in re.findall(r"<loc>([^<]+)</loc>", body):
            c2, b2, _h2 = http(sub)
            if c2 == 200:
                locs.extend(re.findall(r"<loc>([^<]+)</loc>", b2))
    locs = sorted(set(locs))
    bad = []
    for url in locs:
        c3, _b3, _h3 = http(url)
        if c3 != 200:
            bad.append((c3, url))
    print(f"    URL в sitemap: {len(locs)}, не-200: {len(bad)}")
    for c4, u4 in bad[:15]:
        print(f"    FAIL {c4} {u4}")
    ok &= bool(locs) and not bad

    print("\nИТОГ:", "OK" if ok else "ЕСТЬ ЗАМЕЧАНИЯ (см. FAIL выше)")


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--dry", action="store_true")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--config", action="store_true")
    ap.add_argument("--verify", action="store_true")
    ap.add_argument("--php", metavar="FILE", help="залить PHP в ~, выполнить php8.2, удалить")
    a = ap.parse_args()
    if not (a.dry or a.apply or a.config or a.verify or a.php):
        ap.error("нужен один из режимов: --dry | --apply | --config | --verify | --php FILE")

    cli = connect()
    sftp = cli.open_sftp()
    try:
        if a.php:
            local = os.path.abspath(a.php)
            remote = f"{HOME_DIR}/{os.path.basename(local)}"
            sftp.put(local, remote, confirm=True)
            run(cli, f"/usr/bin/php8.2 -l {remote}")
            rc, out, err = run(cli, f"/usr/bin/php8.2 {remote}")
            sftp.remove(remote)
            print(f"скрипт {remote} удалён с сервера")
            return rc
        if a.dry:
            print("\n== состояние до правок ==")
            run(cli, f"{WP} config get DISALLOW_FILE_EDIT")
            run(cli, f"ls -d {DOCROOT}/wp-content/mu-plugins 2>/dev/null || echo 'mu-plugins: нет'")
            txt = sftp_read(sftp, HTACCESS)
            print(f"  .htaccess: {len(txt)} Б, строк {txt.count(chr(10)) + 1}, "
                  f"блок hardening: {'есть' if MARK_BEGIN in txt else 'нет'}")
            print(f"  .htaccess sha: {sha_remote(cli, HTACCESS)}")
            print(f"  wp-config sha: {sha_remote(cli, WP_CONFIG)}")
            print("  план: бэкапы -> mu-plugin -> блок .htaccess -> DISALLOW_FILE_EDIT -> контроль")
            return 0
        if a.apply:
            step_backup(cli, sftp)
            step_muplugin(cli, sftp)
            if not site_ok():
                sys.exit("сайт не 200 после mu-plugin — разбор вручную")
            step_htaccess(cli, sftp)
            step_config(cli, sftp)
            step_verify(cli)
            return 0
        if a.config:
            step_config(cli, sftp)
            step_verify(cli)
            return 0
        step_verify(cli)
        return 0
    finally:
        sftp.close()
        cli.close()


if __name__ == "__main__":
    sys.exit(main())

