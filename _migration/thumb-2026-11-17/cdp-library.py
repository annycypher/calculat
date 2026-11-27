"""Окно «Изображение записи»: видно ли картинку из библиотеки и применяется ли выбор.

Создаёт тестовое вложение, открывает редактор записи, нажимает
«Установить изображение записи», переключается на «Библиотеку файлов»,
выбирает картинку и проверяет, что плагин сделал из неё обложку.
В конце всё убирает.
"""
import base64
import importlib.util
import os
import sys
import tempfile
import time

import paramiko

LIB = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\thumb-2026-11-17\cdp-thumb.py"
spec = importlib.util.spec_from_file_location("cdpthumb", LIB)
lib = importlib.util.module_from_spec(spec)
spec.loader.exec_module(lib)

HERE = os.path.dirname(os.path.abspath(__file__))
SHOTS = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots"


def php(ssh, name):
    sftp = ssh.open_sftp()
    sftp.put(os.path.join(HERE, name), lib.ROOT + "/" + name)
    sftp.close()
    return lib.run(ssh, lib.WP + " eval-file " + lib.ROOT + "/" + name + " 2>&1")


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(lib.HOST, username=lib.USER, key_filename=lib.KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    sftp = ssh.open_sftp()
    sftp.put(os.path.join(lib.EDITOR, "prepare-check.php"), lib.PREP)
    sftp.put(os.path.join(lib.EDITOR, "cleanup-check.php"), lib.CLEAN)
    lib.run(ssh, lib.WP + " eval-file " + lib.PREP + " 2>&1")
    cookies = lib.run(ssh, "head -1 " + lib.CHECK).strip()

    made = php(ssh, "make-attachment.php")
    print(made.strip())

    attach_id = ""
    post_id = ""

    for line in made.splitlines():
        if line.startswith("attach_id="):
            attach_id = line.split("=", 1)[1].strip()
        if line.startswith("post_id="):
            post_id = line.split("=", 1)[1].strip()

    cdp = lib.CDP(lib.open_target(lib.start_chrome(tempfile.mkdtemp(prefix="cd-chrome-"))))

    for domain in ("Page", "Runtime", "Log"):
        cdp.send(domain + ".enable")

    for chunk in cookies.split("; "):
        if "=" not in chunk:
            continue

        name, value = chunk.split("=", 1)
        cdp.send("Network.setCookie", {
            "name": name, "value": value, "domain": "calc-doc.ru",
            "path": "/", "secure": True, "httpOnly": False,
        })

    cdp.send("Page.navigate", {"url": "https://calc-doc.ru/wp-admin/post.php?post=%s&action=edit" % post_id})
    time.sleep(9)

    cdp.eval("wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/document')")
    time.sleep(1.2)

    print("клик по «Установить изображение записи»:", cdp.eval(
        "(function(){var b=[].slice.call(document.querySelectorAll('button,a')).filter(function(x){"
        "return /Установить изображение записи|Set featured image/i.test(x.textContent||'')});"
        "if(!b.length)return 'no-button';b[0].click();return 'clicked';})()"))
    time.sleep(2.0)

    print("переключаю на «Библиотеку файлов»:", cdp.eval(
        "(function(){var b=[].slice.call(document.querySelectorAll('.media-frame-router button, .media-menu-item'))"
        ".filter(function(x){return /Библиотека файлов|Media Library/i.test(x.textContent||'')});"
        "if(!b.length)return 'no-tab';b[0].click();return 'ok';})()"))
    time.sleep(2.5)

    print("картинок в окне:", cdp.eval(
        "document.querySelectorAll('.media-frame .attachment, .media-frame .attachment-preview').length"))

    shot = cdp.send("Page.captureScreenshot", {"format": "png"}).get("result", {}).get("data")

    if shot:
        path = os.path.join(SHOTS, "thumb-library.png")
        with open(path, "wb") as fh:
            fh.write(base64.b64decode(shot))
        print("screenshot:", path)

    errors = 0

    for event in cdp.events:
        if event.get("method") == "Runtime.exceptionThrown":
            details = event["params"]["exceptionDetails"]
            errors += 1
            print("  [exception]", str(details.get("text"))[:200],
                  "|", str((details.get("exception") or {}).get("description", ""))[:600])

        if event.get("method") == "Log.entryAdded":
            entry = event["params"]["entry"]

            if entry.get("level") == "error":
                print("  [log]", str(entry.get("text", ""))[:300], "|", str(entry.get("url", ""))[:120])

    print("исключений в консоли:", errors)

    print("\nвыбираю картинку вручную (как кнопкой «Установить изображение записи»):",
          cdp.eval(
              "(function(){var btn=[].slice.call(document.querySelectorAll('.media-button-select, "
              ".media-toolbar-primary button')).filter(function(x){"
              "return /Установить изображение записи|Set featured image/i.test(x.textContent||'')});"
              "var item=document.querySelector('.media-frame .attachment');"
              "if(!item)return 'no-item';item.click();"
              "if(!btn.length)return 'no-select-button';btn[0].click();return 'selected';})()"))
    time.sleep(3.0)

    print("сохраняю запись:", cdp.eval(
        "(async function(){try{await wp.data.dispatch('core/editor').savePost();"
        "return 'saved';}catch(e){return 'err:'+e.message;}})()"))
    time.sleep(4.0)

    print("featured_media в редакторе:", cdp.eval(
        "wp.data.select('core/editor').getEditedPostAttribute('featured_media')"))

    print("плагин сделал обложку:", php(ssh, "check-cover-made.php").strip())
    print("сообщение в базе:", php(ssh, "check-notice.php").strip())
    print("лог хука:", lib.run(ssh, "cat /home/n/novidesiru/cd-thumb-log.txt 2>&1 | tail -4").strip())

    time.sleep(8)
    print("сообщение в базе:", php(ssh, "check-notice.php").strip())
    print("лог хука:", lib.run(ssh, "cat /home/n/novidesiru/cd-thumb-log.txt 2>&1 | tail -4").strip())

    print("\nпоказ сообщения в админке (ставим вручную и открываем редактор):")
    print(" ", php(ssh, "set-notice.php").strip())
    cdp.send("Page.navigate", {"url": "https://calc-doc.ru/wp-admin/post.php?post=%s&action=edit" % post_id})
    time.sleep(9)
    print("  сообщение:", cdp.eval(
        "(function(){var n=document.querySelector('.notice-success p');"
        "return n?(n.textContent||'').trim().slice(0,140):'нет сообщения';})()"))
    print("  всего .notice:", cdp.eval(
        "(function(){var ns=[].slice.call(document.querySelectorAll('.notice'));"
        "return ns.length?ns.map(function(n){return (n.className||'')+' :: '+((n.innerText||'').trim().slice(0,60));}).join(' | '):'нет .notice';})()"))
    print("  после показа в базе:", php(ssh, "check-notice.php").strip())

    php(ssh, "cleanup-attachment.php")

    lib.run(ssh, lib.WP + " eval-file " + lib.CLEAN + " 2>&1")
    lib.run(ssh, "rm -f %s %s %s %s/make-attachment.php %s/check-cover-made.php %s/cleanup-attachment.php"
            % (lib.PREP, lib.CLEAN, lib.CHECK, lib.ROOT, lib.ROOT, lib.ROOT))
    ssh.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
