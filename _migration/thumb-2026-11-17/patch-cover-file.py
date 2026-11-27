"""Добавить в inc/cover.php запасной поиск файлов post-<id> (черновики без slug)."""
import sys
import time

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
REMOTE = ROOT + "/wp-content/plugins/calcdoc-core/inc/cover.php"
BACKUP = "/home/n/novidesiru/backups/thumb-2026-11-17/cover.php.bak-before-postid"

OLD = """    $files = glob(calcdoc_cover_dir() . $mask);
    if (!$files) {
        return '';
    }
"""

NEW = """    $files = glob(calcdoc_cover_dir() . $mask);

    /* Черновики и статьи, которым картинку ставили до публикации, хранят файлы как post-<id>. */
    if (!$files) {
        $post_mask = $kind === 'card'
            ? 'post-' . $post_id . '-card-calc-doc-*.jpg'
            : 'post-' . $post_id . '-calc-doc-*.jpg';
        $files     = glob(calcdoc_cover_dir() . $post_mask);
    }

    if (!$files) {
        return '';
    }
"""


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    sftp = client.open_sftp()

    with sftp.open(REMOTE, "r") as fh:
        original = fh.read().decode("utf-8")

    nl = "\r\n" if "\r\n" in original else "\n"
    old = OLD.replace("\n", nl)
    new = NEW.replace("\n", nl)
    backup = BACKUP

    if new in original:
        print("уже пропатчено")
        return 0

    if old not in original:
        print("ОШИБКА: не нашёл ожидаемый фрагмент в cover.php")
        return 1

    with sftp.open(backup, "w") as fh:
        fh.write(original)

    patched = original.replace(old, new, 1)

    with sftp.open(REMOTE, "w") as fh:
        fh.write(patched)

    sftp.close()

    chan = client.exec_command("php8.2 -l " + REMOTE, timeout=60)
    print(chan[1].read().decode("utf-8", "replace").strip())
    print(chan[2].read().decode("utf-8", "replace").strip())

    local_md5 = __import__("hashlib").md5(patched.encode("utf-8")).hexdigest()[:8]
    print("новая md5 (локально):", local_md5, "бэкап:", BACKUP)

    client.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
