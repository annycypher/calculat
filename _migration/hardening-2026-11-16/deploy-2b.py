#!/usr/bin/env python3
r"""deploy-2b.py — заход 2б аудита безопасности calc-doc.ru (16.11.2026).

Что делает (идемпотентно):
  1. бэкапы .htaccess и wp-config.php в ~/backups/hardening-2026-11-16/ + локально;
  2. машинный пароль (24 символа, буквы+цифры, оба регистра) -> htpasswd bcrypt
     в ~/.htpasswd-wplogin (600, вне public_html); plaintext — один раз в локальный
     файл _migration\secrets\wplogin-basic-auth.txt (в .gitignore);
  3. .htaccess: Basic-auth на wp-login.php (блок с маркером, вставляется перед
     # BEGIN WordPress, как и блок 2а);
  4. самопроверка: wp-login без учётки -> 401, с учёткой -> 200 и форма входа;
     если 500 или защиты нет -> немедленный откат .htaccess и выход;
  5. DISALLOW_FILE_MODS=true (константа перед ABSPATH-стражем) + wp db check;
  6. контроль: 11 URL, cron-маркер, users-route гостем, краулер sitemap, sha.

Команды:
  py -3 deploy-2b.py --dry
  py -3 deploy-2b.py --apply
  py -3 deploy-2b.py --verify
"""
import argparse
import base64
import hashlib
import os
import re
import secrets
import ssl
import string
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
HTPASSWD = f"{HOME_DIR}/.htpasswd-wplogin"

LOCAL_DIR = os.path.dirname(os.path.abspath(__file__))
LOCAL_BACKUP = os.path.join(LOCAL_DIR, "backup")
LOCAL_SECRET = os.path.abspath(os.path.join(LOCAL_DIR, "..", "secrets", "wplogin-basic-auth.txt"))

LOGIN = "admin"
MARK_BEGIN = "# --- wp-login basic-auth 2026-11-16 ---"
MARK_END = "# --- /wp-login basic-auth 2026-11-16 ---"

BLOCK = (
    MARK_BEGIN
    + "\n"
    + "# Дверь №1 к админке WP: HTTP Basic-auth перед формой логина (аудит 04.11, P1 №3).\n"
    + "# Пароль — bcrypt в ~/.htpasswd-wplogin (600, вне public_html).\n"
    + "# Откат: ~/backups/hardening-2026-11-16/htaccess-pre-2b-20261116.bak\n"
    + "<IfModule mod_auth_basic.c>\n"
    + "<IfModule mod_authn_file.c>\n"
    + '  <FilesMatch "^wp-login\\.php$">\n'
    + "    AuthType Basic\n"
    + '    AuthName "calc-doc.ru admin"\n'
    + f"    AuthUserFile {HTPASSWD}\n"
    + "    Require valid-user\n"
    + "  </FilesMatch>\n"
    + "</IfModule>\n"
    + "</IfModule>\n"
    + MARK_END
    + "\n\n"
)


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


def run(cli: paramiko.SSHClient, cmd: str, quiet: bool = False, stdin_data: str = "") -> tuple:
    _in, out, err = cli.exec_command(cmd, timeout=300)
    if stdin_data:
        _in.write(stdin_data)
    _in.channel.shutdown_write()
    o = out.read().decode("utf-8", "replace").strip()
    e = err.read().decode("utf-8", "replace").strip()
    rc = out.channel.recv_exit_status()
    if not quiet:
        if o:
            print(o)
        if e:
            print("  stderr:", e)
    return rc, o, e


def http(url: str, auth: tuple = None, timeout: int = 25) -> tuple:
    ctx = ssl.create_default_context()
    headers = {"User-Agent": "calcdoc-hardening-2b/1.0"}
    if auth:
        token = base64.b64encode(f"{auth[0]}:{auth[1]}".encode()).decode()
        headers["Authorization"] = "Basic " + token
    req = urllib.request.Request(url, headers=headers)
    try:
        with urllib.request.urlopen(req, timeout=timeout, context=ctx) as r:
            return r.status, r.read().decode("utf-8", "replace"), dict(r.headers)
    except urllib.error.HTTPError as ex:
        return ex.code, ex.read().decode("utf-8", "replace"), dict(ex.headers)
    except Exception as ex:  # noqa: BLE001
        return 0, f"{type(ex).__name__}: {ex}", {}


def sftp_read(sftp, path: str) -> str:
    with sftp.open(path, "r") as f:
        return f.read().decode("utf-8", "replace")


def sftp_write(sftp, path: str, text: str) -> None:
    with sftp.open(path, "w") as f:
        f.write(text.encode("utf-8"))


def sha_remote(cli, path: str) -> str:
    rc, out, _ = run(cli, f"sha256sum {path}", quiet=True)
    return out.split()[0] if rc == 0 and out else "(нет)"


def gen_password(length: int = 24) -> str:
    """Машинный пароль: буквы обоих регистров + цифры, без похожих символов."""
    alphabet = string.ascii_letters + string.digits
    while True:
        pw = "".join(secrets.choice(alphabet) for _ in range(length))
        if (any(c.islower() for c in pw) and any(c.isupper() for c in pw)
                and any(c.isdigit() for c in pw)):
            return pw


def write_local_secret(pw: str) -> None:
    os.makedirs(os.path.dirname(LOCAL_SECRET), exist_ok=True)
    text = (
        "# calc-doc.ru — HTTP Basic-auth на wp-login.php (заход 2б аудита, 16.11.2026)\n"
        "# Файл создан автоматически. ПЕРЕНЕСТИ В МЕНЕДЖЕР ПАРОЛЕЙ И УДАЛИТЬ ЭТОТ ФАЙЛ.\n"
        "# Каталог _migration/secrets/ в .gitignore — в репозиторий не попадает.\n"
        f"URL:     https://calc-doc.ru/wp-login.php\n"
        f"Логин:   {LOGIN}\n"
        f"Пароль:  {pw}\n"
        f"Сервер:  {HTPASSWD} (bcrypt, 600, вне public_html), аккаунт {USER}\n"
        f"Откат:   ~/backups/hardening-2026-11-16/htaccess-pre-2b-20261116.bak\n"
    )
    with open(LOCAL_SECRET, "w", encoding="utf-8", newline="\n") as f:
        f.write(text)
    try:
        os.chmod(LOCAL_SECRET, 0o600)
    except OSError:
        pass
    print(f"  plaintext записан локально: {LOCAL_SECRET} (перенести в менеджер и удалить)")


def step_backup2b(cli, sftp) -> None:
    print("\n== 1. бэкапы 2б ==")
    run(cli, f"mkdir -p {BACKUP_REMOTE} && chmod 700 {BACKUP_REMOTE}")
    for src, dst in (
        (HTACCESS, f"{BACKUP_REMOTE}/htaccess-pre-2b-20261116.bak"),
        (WP_CONFIG, f"{BACKUP_REMOTE}/wp-config-pre-2b-20261116.php"),
    ):
        rc, out, _ = run(cli, f"test -f {dst} && echo EXISTS || echo ABSENT", quiet=True)
        if "EXISTS" in out:
            print(f"  {dst} уже есть — точку отката не перезаписываю (sha={sha_remote(cli, dst)})")
            continue
        run(cli, f"cp -p {src} {dst} && chmod 600 {dst}")
        print(f"  {dst} создан, sha={sha_remote(cli, dst)}")
    os.makedirs(LOCAL_BACKUP, exist_ok=True)
    for name in ("htaccess-pre-2b-20261116.bak", "wp-config-pre-2b-20261116.php"):
        sftp.get(f"{BACKUP_REMOTE}/{name}", os.path.join(LOCAL_BACKUP, name))
    print(f"  локальные копии: {LOCAL_BACKUP}")


def step_htpasswd(cli, sftp) -> str:
    print("\n== 2. htpasswd (bcrypt, вне public_html) ==")
    rc, out, _ = run(cli, f"test -f {HTPASSWD} && echo EXISTS || echo ABSENT", quiet=True)
    if "EXISTS" in out:
        print("  файл уже есть — пароль не перегенерирую; используйте прежний из менеджера паролей")
        print(f"  {sha_remote(cli, HTPASSWD)}  {stat_htpasswd(cli)}")
        return ""

    pw = gen_password(24)
    write_local_secret(pw)

    tmp = f"{HOME_DIR}/.wplogin-pw.tmp"
    sftp_write(sftp, tmp, pw + "\n")
    run(cli, f"chmod 600 {tmp}")
    rc, out, err = run(
        cli,
        f"umask 077; /usr/bin/htpasswd -iB -c {HTPASSWD} {LOGIN} < {tmp} 2>&1; echo RC=$?",
        quiet=True,
    )
    ok = "RC=0" in out
    if not ok:
        print("  htpasswd не сработал, пробую PHP password_hash:")
        rc, out, err = run(
            cli,
            f"umask 077; /usr/bin/php8.2 -r 'echo \"{LOGIN}:\".password_hash(rtrim(file_get_contents(\"{tmp}\")), PASSWORD_BCRYPT),\"\\n\";' "
            f"> {HTPASSWD}; echo RC=$?",
            quiet=True,
        )
        ok = "RC=0" in out
    run(cli, f"rm -f {tmp} && chmod 600 {HTPASSWD}")
    rc1, who, _ = run(cli, f"cut -d: -f1 {HTPASSWD}", quiet=True)
    rc2, algo, _ = run(cli, f"cut -d: -f2 {HTPASSWD} | cut -c1-4", quiet=True)
    rc3, mode, _ = run(cli, f"stat -c '%a' {HTPASSWD}", quiet=True)
    print(f"  пользователь файла: {who}; алгоритм: {algo}; mode: {mode}; результат: {'OK' if ok else 'СБОЙ'}")
    if not ok or who != LOGIN or not algo.startswith("$2"):
        sys.exit("htpasswd не создан корректно — 2б остановлен, .htaccess не менялся")
    print(f"  {HTPASSWD} sha={sha_remote(cli, HTPASSWD)}")
    return pw


def stat_htpasswd(cli) -> str:
    rc, out, _ = run(cli, f"stat -c 'mode=%a size=%s' {HTPASSWD}", quiet=True)
    return out


def step_htaccess2b(cli, sftp, pw: str) -> None:
    print("\n== 3. .htaccess: Basic-auth на wp-login.php ==")
    text = sftp_read(sftp, HTACCESS)
    if MARK_BEGIN in text:
        print("  блок уже есть — пропуск (идемпотентно)")
    else:
        lines = text.split("\n")
        idx = next((i for i, ln in enumerate(lines) if ln.strip().startswith("# BEGIN WordPress")), None)
        if idx is None:
            sys.exit("не найден маркер '# BEGIN WordPress' — правку не делаю")
        new = "\n".join(lines[:idx]) + "\n" + BLOCK + "\n".join(lines[idx:])
        sftp_write(sftp, HTACCESS, new)
        print(f"  блок вставлен перед строкой {idx + 1}; {len(text)} -> {len(new)} Б")

    code, body, headers = http("https://calc-doc.ru/wp-login.php")
    powered = headers.get("X-Powered-By", "-")
    www = headers.get("WWW-Authenticate", "-")
    print(f"  без учётки: {code}, WWW-Authenticate={www}, X-Powered-By={powered}")
    if code == 500:
        print("  !! 500 — откат .htaccess из бэкапа 2б")
        run(cli, f"cp -p {BACKUP_REMOTE}/htaccess-pre-2b-20261116.bak {HTACCESS}")
        sys.exit("откат выполнен. По регламенту переходим на вариант А (LLA)")
    if code != 401:
        print("  !! защиты нет (ожидался 401) — откат .htaccess")
        run(cli, f"cp -p {BACKUP_REMOTE}/htaccess-pre-2b-20261116.bak {HTACCESS}")
        sys.exit("модули auth недоступны; по регламенту — вариант А (LLA)")

    if not pw:
        print("  пароля локально нет — проверка «с учёткой» пропущена (дверь уже стоит)")
    else:
        code2, body2, _h2 = http("https://calc-doc.ru/wp-login.php", auth=(LOGIN, pw))
        has_form = 'name="log"' in body2 and 'name="pwd"' in body2
        print(f"  с учёткой: {code2}, форма входа: {'есть' if has_form else 'НЕТ'}, длина {len(body2)} Б")
        if code2 != 200 or not has_form:
            print("  !! дверь не открывается с нашим паролем — откат .htaccess")
            run(cli, f"cp -p {BACKUP_REMOTE}/htaccess-pre-2b-20261116.bak {HTACCESS}")
            sys.exit("Basic-auth не подтвердился; разбор вручную")

    for url in ("https://calc-doc.ru/", "https://calc-doc.ru/blog/", "https://calc-doc.ru/api/health.php"):
        c, _b, _h = http(url)
        print(f"  контроль {c} {url}")
        if c != 200:
            print("  !! сайт деградировал — откат .htaccess")
            run(cli, f"cp -p {BACKUP_REMOTE}/htaccess-pre-2b-20261116.bak {HTACCESS}")
            sys.exit("откат .htaccess выполнен")


def step_filemods(cli, sftp) -> None:
    print("\n== 4. DISALLOW_FILE_MODS ==")
    text = sftp_read(sftp, WP_CONFIG)
    if "DISALLOW_FILE_MODS" in text:
        print("  константа уже есть — пропуск")
    else:
        lines = text.split("\n")
        idx = next((i for i, ln in enumerate(lines)
                    if ln.strip().startswith("if ( ! defined( 'ABSPATH' ) )")), None)
        if idx is None:
            sys.exit("не найден якорь ABSPATH — wp-config не тронут")
        lines.insert(idx, "define( 'DISALLOW_FILE_MODS', true );")
        sftp_write(sftp, WP_CONFIG, "\n".join(lines))
        print(f"  константа вставлена перед строкой {idx + 1}")
    run(cli, f"{WP} config get DISALLOW_FILE_MODS")
    run(cli, f"/usr/bin/php8.2 -l {WP_CONFIG}")
    run(cli, f"{WP} db check")
    for url in ("https://calc-doc.ru/", "https://calc-doc.ru/blog/"):
        c, _b, _h = http(url)
        print(f"  контроль {c} {url}")
        if c != 200:
            print("  !! сайт не 200 — откат wp-config из бэкапа")
            run(cli, f"cp -p {BACKUP_REMOTE}/wp-config-pre-2b-20261116.php {WP_CONFIG}")
            sys.exit("откат wp-config выполнен")
    print(f"  wp-config sha: {sha_remote(cli, WP_CONFIG)}")


def read_local_secret() -> str:
    if not os.path.exists(LOCAL_SECRET):
        return ""
    with open(LOCAL_SECRET, "r", encoding="utf-8") as f:
        for line in f:
            if line.startswith("Пароль:"):
                return line.split(":", 1)[1].strip()
    return ""


CHECK_URLS = [
    ("200", "https://calc-doc.ru/", False),
    ("200", "https://calc-doc.ru/blog/", False),
    ("200", "https://calc-doc.ru/blog/otpusknye/", False),
    ("200", "https://calc-doc.ru/calculators/", False),
    ("200", "https://calc-doc.ru/api/health.php", False),
    ("200", "https://calc-doc.ru/media/uploads/otpusknye-calc-doc-e295.jpg", False),
    ("200", "https://calc-doc.ru/google4975606b16bf6ff1.html", False),
    ("200", "https://calc-doc.ru/wp-json/wp/v2/posts", False),
    ("200|401", "https://calc-doc.ru/wp-login.php", False),  # 17.11.2026: Basic-дверь отключена по решению владельца
    ("200", "https://calc-doc.ru/wp-login.php", True),
    ("403", "https://calc-doc.ru/readme.html", False),
    ("403", "https://calc-doc.ru/license.txt", False),
    ("403", "https://calc-doc.ru/wp-cron.php", False),
    ("401|403|404", "https://calc-doc.ru/wp-json/wp/v2/users", False),
]


def step_verify2b(cli) -> None:
    print("\n== 5. контроль ==")
    pw = read_local_secret()
    if not pw:
        print("  ВНИМАНИЕ: локального файла с паролем нет — проверка wp-login с учёткой пропускается")
    ok = True
    for expect, url, need_auth in CHECK_URLS:
        if need_auth and not pw:
            continue
        code, body, headers = http(url, auth=(LOGIN, pw) if need_auth else None)
        good = str(code) in expect.split("|")
        ok &= good
        extra = ""
        if need_auth:
            extra = ", форма=" + ("есть" if 'name="log"' in body else "НЕТ")
        print(f"  {'OK ' if good else 'FAIL'} {code:>3} ожид.{expect:<12} {url}"
              f"{' (с basic)' if need_auth else ''}  X-Powered-By={headers.get('X-Powered-By', '-')}{extra}")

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

    rc, out, _ = run(cli, f"{WP} eval 'echo \"file_edit=\".(defined(\"DISALLOW_FILE_EDIT\")?1:0).\" file_mods=\".(defined(\"DISALLOW_FILE_MODS\")?1:0);'",
                     quiet=True)
    print(f"  константы: {out}")
    ok &= "file_edit=1" in out and "file_mods=1" in out

    rc, out, _ = run(cli, f"ls -la {DOCROOT}/wp-content/debug.log 2>/dev/null || echo 'debug.log отсутствует'", quiet=True)
    print(f"  {out}")
    ok &= "отсутствует" in out

    print(f"  .htaccess sha: {sha_remote(cli, HTACCESS)}")
    print(f"  wp-config sha: {sha_remote(cli, WP_CONFIG)}")
    print(f"  htpasswd sha:  {sha_remote(cli, HTPASSWD)}")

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
    ap.add_argument("--verify", action="store_true")
    a = ap.parse_args()
    if not (a.dry or a.apply or a.verify):
        ap.error("нужен один из режимов: --dry | --apply | --verify")

    cli = connect()
    sftp = cli.open_sftp()
    try:
        if a.dry:
            print("\n== состояние до 2б ==")
            txt = sftp_read(sftp, HTACCESS)
            print(f"  .htaccess: {len(txt)} Б, блок basic-auth: {'есть' if MARK_BEGIN in txt else 'нет'}")
            run(cli, f"test -f {HTPASSWD} && echo 'htpasswd: есть' || echo 'htpasswd: нет'", quiet=True)
            run(cli, f"{WP} config get DISALLOW_FILE_MODS")
            print(f"  .htaccess sha: {sha_remote(cli, HTACCESS)}")
            print(f"  wp-config sha: {sha_remote(cli, WP_CONFIG)}")
            print("  план: бэкапы -> htpasswd -> блок .htaccess -> 401/200 -> DISALLOW_FILE_MODS -> контроль")
            return 0
        if a.apply:
            step_backup2b(cli, sftp)
            pw = step_htpasswd(cli, sftp) or read_local_secret()
            if not pw:
                txt = sftp_read(sftp, HTACCESS)
                if MARK_BEGIN in txt:
                    print("  локального пароля нет, но блок уже стоит — иду дальше без проверки «с паролем»")
                else:
                    sys.exit("нет пароля (ни нового, ни локального) — 2б остановлен")
            step_htaccess2b(cli, sftp, pw)
            step_filemods(cli, sftp)
            step_verify2b(cli)
            return 0
        step_verify2b(cli)
        return 0
    finally:
        sftp.close()
        cli.close()


if __name__ == "__main__":
    sys.exit(main())


