"""Клик по «Установить изображение записи» в блочном редакторе.

Показывает: находится ли кнопка, что происходит после клика, появляется ли
окно медиатеки, какие ошибки пишет консоль.
"""
import base64
import importlib.util
import json
import os
import sys
import tempfile
import time

import paramiko

LIB = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\thumb-2026-11-17\cdp-thumb.py"
spec = importlib.util.spec_from_file_location("cdpthumb", LIB)
lib = importlib.util.module_from_spec(spec)
spec.loader.exec_module(lib)

SHOTS = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots"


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

    browser_ws = lib.start_chrome(tempfile.mkdtemp(prefix="cd-chrome-"))
    cdp = lib.CDP(lib.open_target(browser_ws))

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

    cdp.send("Page.navigate", {"url": lib.URL})
    time.sleep(9)

    print("title:", cdp.eval("document.title"))
    print("ошибок до клика:", len(cdp.events))
    before = len(cdp.events)

    print("открываю боковую панель «Запись»:",
          cdp.eval("(function(){try{wp.data.dispatch('core/edit-post')"
                   ".openGeneralSidebar('edit-post/document');return 'ok';}"
                   "catch(e){return 'err:'+e.message;}})()"))
    time.sleep(1.2)

    print("панели в сайдбаре:", cdp.eval(
        "[].slice.call(document.querySelectorAll('.components-panel__body-toggle'))"
        ".map(function(b){return (b.textContent||'').trim().slice(0,40)}).join(' | ')"))

    print("раскрываю «Изображение записи»:", cdp.eval(
        "(function(){var b=[].slice.call(document.querySelectorAll('.components-panel__body-toggle'))"
        ".filter(function(x){return /Изображение записи|Featured image/.test(x.textContent)});"
        "if(!b.length)return 'no-panel';if(b[0].getAttribute('aria-expanded')==='true')return 'already';"
        "b[0].click();return 'opened';})()"))
    time.sleep(1.0)

    print("кнопки в панели:", cdp.eval(
        "[].slice.call(document.querySelectorAll('.editor-post-featured-image button, "
        ".editor-post-featured-image a, .components-panel__body button'))"
        ".map(function(b){return (b.textContent||'').trim().slice(0,40)}).filter(Boolean).join(' | ')"))

    print("клик:", cdp.eval(
        "(function(){var b=[].slice.call(document.querySelectorAll('button,a')).filter(function(x){"
        "return /Установить изображение записи|Set featured image/i.test(x.textContent||'')});"
        "if(!b.length)return 'no-button';b[0].click();"
        "return 'clicked:'+(b[0].className||b[0].tagName);})()"))
    time.sleep(2.0)

    print("окно медиатеки:", cdp.eval(
        "(function(){var m=document.querySelector('.media-modal');"
        "if(!m)return 'нет .media-modal';"
        "var s=getComputedStyle(m),r=m.getBoundingClientRect();"
        "return 'display='+s.display+' vis='+s.visibility+' z='+s.zIndex"
        " + ' rect='+Math.round(r.left)+','+Math.round(r.top)+','+Math.round(r.width)+'x'+Math.round(r.height);})()"))

    print("внутри окна:", cdp.eval(
        "(function(){var m=document.querySelector('.media-modal');if(!m)return '-';"
        "var t=(m.innerText||'').replace(/\\s+/g,' ').trim();"
        "return t.slice(0,220);})()"))

    print("вкладки медиатеки:", cdp.eval(
        "[].slice.call(document.querySelectorAll('.media-frame-router button, .media-menu-item'))"
        ".map(function(b){return (b.textContent||'').trim().slice(0,24)}).join(' | ')"))

    print("холст редактора:", cdp.eval(
        "(function(){var f=document.querySelector('iframe[name=editor-canvas], iframe.edit-post-visual-editor__content-area');"
        "if(!f)return 'нет iframe';var doc=null;try{doc=f.contentDocument}catch(e){return 'доступ закрыт:'+e.message}"
        "return 'src='+String(f.getAttribute('src')).slice(0,30)+' doc='+(doc?'есть':'null');})()"))

    shot = cdp.send("Page.captureScreenshot", {"format": "png"}).get("result", {}).get("data")

    if shot:
        path = os.path.join(SHOTS, "thumb-after-click.png")
        with open(path, "wb") as fh:
            fh.write(base64.b64decode(shot))
        print("screenshot:", path)

    print("\nновые ошибки консоли после клика:")

    for event in cdp.events[before:]:
        if event.get("method") == "Log.entryAdded":
            entry = event["params"]["entry"]

            if entry.get("level") == "error":
                print("  [log]", str(entry.get("text", ""))[:260])

        if event.get("method") == "Runtime.exceptionThrown":
            details = event["params"]["exceptionDetails"]
            print("  [exception]", str(details.get("text") or "")[:160],
                  str((details.get("exception") or {}).get("description", ""))[:300])

    lib.run(ssh, lib.WP + " eval-file " + lib.CLEAN + " 2>&1")
    lib.run(ssh, "rm -f %s %s %s" % (lib.PREP, lib.CLEAN, lib.CHECK))
    ssh.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
