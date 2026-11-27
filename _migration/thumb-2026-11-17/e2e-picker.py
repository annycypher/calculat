"""Браузерная проверка выбора картинки: мета-бокс и экран «Статья» CalcDoc."""
import base64
import json
import os
import subprocess
import sys
import tempfile
import time
import urllib.request

import paramiko
import websocket

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
PREP = ROOT + "/cd-prepare-thumb.php"
CLEAN = ROOT + "/cd-cleanup-thumb.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
HERE = os.path.dirname(os.path.abspath(__file__))
EDITOR = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17"
SHOTS = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots"
CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"

CREATE = ROOT + "/cd-picker-create.php"
VERIFY = ROOT + "/cd-picker-check.php"
DROP = ROOT + "/cd-picker-cleanup.php"


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=180)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


class CDP:
    def __init__(self, ws_url):
        self.ws = websocket.create_connection(ws_url, timeout=60, suppress_origin=True)
        self.mid = 0
        self.events = []

    def send(self, method, params=None):
        self.mid += 1
        mid = self.mid
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))
        deadline = time.time() + 90

        while time.time() < deadline:
            raw = self.ws.recv()

            if not raw:
                continue

            data = json.loads(raw)

            if data.get("id") == mid:
                return data

            if "method" in data:
                self.events.append(data)

        raise TimeoutError(method)

    def js(self, expression):
        result = self.send("Runtime.evaluate", {
            "expression": expression, "returnByValue": True, "awaitPromise": True,
        })
        return (result.get("result", {}).get("result", {}) or {}).get("value")

    def click(self, selector):
        return self.js(
            "(function(){var e=document.querySelector(%s);if(!e){return 'нет элемента';}"
            "e.scrollIntoView({block:'center'});e.click();return 'ok';})()" % json.dumps(selector))

    def shot(self, name):
        data = (self.send("Page.captureScreenshot", {"format": "png"}).get("result") or {}).get("data")

        if data:
            path = os.path.join(SHOTS, name)
            with open(path, "wb") as fh:
                fh.write(base64.b64decode(data))
            return path

        return ""


def start_chrome(profile):
    subprocess.Popen([
        CHROME, "--headless=new", "--remote-debugging-port=9222", "--remote-allow-origins=*",
        "--user-data-dir=" + profile, "--no-first-run", "--no-default-browser-check",
        "--disable-gpu", "--disable-extensions", "--window-size=1440,1400", "about:blank",
    ], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)

    for _ in range(60):
        try:
            raw = urllib.request.urlopen("http://127.0.0.1:9222/json/version", timeout=2).read()
            return json.loads(raw)["webSocketDebuggerUrl"]
        except Exception:  # noqa: BLE001
            time.sleep(0.5)

    raise RuntimeError("Chrome не поднялся")


def open_target(browser_ws):
    ws = websocket.create_connection(browser_ws, timeout=30, suppress_origin=True)
    ws.send(json.dumps({"id": 1, "method": "Target.createTarget", "params": {"url": "about:blank"}}))

    while True:
        data = json.loads(ws.recv())

        if data.get("id") == 1:
            target_id = data["result"]["targetId"]
            break

    ws.close()

    for _ in range(40):
        for target in json.loads(urllib.request.urlopen("http://127.0.0.1:9222/json/list", timeout=2).read()):
            if target.get("id") == target_id:
                return target["webSocketDebuggerUrl"]

        time.sleep(0.25)

    raise RuntimeError("вкладка не найдена")


def set_cookies(cdp, cookies):
    for chunk in cookies.split("; "):
        if "=" not in chunk:
            continue

        name, value = chunk.split("=", 1)
        cdp.send("Network.setCookie", {
            "name": name, "value": value, "domain": "calc-doc.ru",
            "path": "/", "secure": True, "httpOnly": False,
        })


def wait_thumb(ssh, post_id, expected, seconds=45):
    deadline = time.time() + seconds

    while time.time() < deadline:
        value = run(ssh, WP + " post meta get %d _thumbnail_id 2>&1" % post_id).strip()

        if value == str(expected):
            return value

        time.sleep(3)

    return value


def main():
    sys.stdout.reconfigure(encoding="utf-8")
    problems = []

    def check(name, ok, extra=""):
        print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))

        if not ok:
            problems.append(name)

    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)

    sftp = ssh.open_sftp()

    for local, remote in (("picker-copy-create.php", CREATE), ("picker-check.php", VERIFY),
                          ("picker-cleanup.php", DROP)):
        sftp.put(os.path.join(HERE, local), remote)

    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    sftp.close()

    before = run(ssh, "ls " + ROOT + "/media/uploads | wc -l").strip()
    print("файлов до опыта:", before)

    out = run(ssh, WP + " eval-file " + CREATE + " 2>&1").strip()
    print(out)

    ids = {}

    for part in out.split():
        if "=" in part:
            key, value = part.split("=", 1)
            ids[key] = value

    check("черновики и картинки созданы", ids.get("draft1", "").isdigit() and ids.get("a1", "").isdigit())

    run(ssh, WP + " eval-file " + PREP + " 2>&1")
    cookies = run(ssh, "head -1 " + CHECK).strip()

    cdp = CDP(open_target(start_chrome(tempfile.mkdtemp(prefix="cd-chrome-"))))
    cdp.send("Page.enable")
    cdp.send("Runtime.enable")
    cdp.send("Log.enable")
    set_cookies(cdp, cookies)

    url = "https://calc-doc.ru/wp-admin/post.php?post=%s&action=edit" % ids["draft1"]
    cdp.send("Page.navigate", {"url": url})
    time.sleep(12)

    check("мета-бокс виден в редакторе", cdp.js("!!document.getElementById('calcdoc-thumb')"))
    check("кнопка «Выбрать картинку» есть", cdp.js("!!document.querySelector('#calcdoc-thumb .cd-thumb-pick')"))
    print("   клик:", cdp.click("#calcdoc-thumb .cd-thumb-pick"))
    time.sleep(3)

    check("окно медиатеки открылось", cdp.js("!!document.querySelector('.media-modal')"))
    print("   выбор файла:", cdp.js(
        "(function(){var e=document.querySelector('.media-modal .attachment[data-id=\"%s\"]');"
        "if(!e){return 'нет файла';}e.click();return 'ok';})()" % ids["a1"]))
    time.sleep(2)
    print("   кнопка вставки:", cdp.click(".media-modal .media-button-select"))
    time.sleep(3)

    value = cdp.js("document.querySelector('#calcdoc-thumb input[name=calcdoc_thumb_id]').value")
    check("выбор попал в поле", value == ids["a1"], "поле=" + str(value))
    check("превью показано", cdp.js(
        "(function(){var i=document.querySelector('#calcdoc-thumb .cd-thumb-img');"
        "return !!i && i.style.display !== 'none' && !!i.getAttribute('src');})()"))
    print("   скриншот:", cdp.shot("picker-metabox.png"))

    print("   сохранение:", cdp.js(
        "(function(){try{wp.data.dispatch('core/editor').savePost();return 'запущено';}"
        "catch(e){return 'ошибка: '+e.message;}})()"))
    thumb1 = wait_thumb(ssh, int(ids["draft1"]), int(ids["a1"]))
    check("мета-бокс: картинка сохранилась", thumb1 == ids["a1"], "thumb=" + thumb1)

    url = "https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-article&id=%s" % ids["draft2"]
    cdp.send("Page.navigate", {"url": url})
    time.sleep(8)

    check("блок картинки на экране «Статья»", cdp.js("!!document.querySelector('input[name=cd_thumbnail_id]')"))
    print("   клик:", cdp.click(".cd-thumb-pick"))
    time.sleep(3)

    check("медиатека на экране «Статья»", cdp.js("!!document.querySelector('.media-modal')"))
    print("   выбор файла:", cdp.js(
        "(function(){var e=document.querySelector('.media-modal .attachment[data-id=\"%s\"]');"
        "if(!e){return 'нет файла';}e.click();return 'ok';})()" % ids["a2"]))
    time.sleep(2)
    print("   кнопка вставки:", cdp.click(".media-modal .media-button-select"))
    time.sleep(3)

    value = cdp.js("document.querySelector('input[name=cd_thumbnail_id]').value")
    check("выбор попал в поле экрана «Статья»", value == ids["a2"], "поле=" + str(value))
    print("   скриншот:", cdp.shot("picker-article.png"))

    try:
        cdp.click("p.submit button.button-primary")
    except Exception:  # noqa: BLE001
        print("   (переход на страницу после сохранения)")

    thumb2 = wait_thumb(ssh, int(ids["draft2"]), int(ids["a2"]))
    check("экран «Статья»: картинка сохранилась", thumb2 == ids["a2"], "thumb=" + thumb2)

    print("\nпроверка состояния:\n" + run(ssh, WP + " eval-file " + VERIFY + " 2>&1").strip())

    errors = [e for e in cdp.events if e.get("method") == "Runtime.exceptionThrown"]
    print("\nисключений в консоли:", len(errors))

    for event in errors[:5]:
        print("  ", str(event["params"]["exceptionDetails"].get("text") or "")[:200])

    print("\nуборка:\n" + run(ssh, WP + " eval-file " + DROP + " 2>&1").strip())
    after = run(ssh, "ls " + ROOT + "/media/uploads | wc -l").strip()
    check("файлов столько же, сколько было", after == before, before + " → " + after)

    run(ssh, WP + " eval-file " + CLEAN + " 2>&1")
    run(ssh, "rm -f %s %s %s %s %s" % (CREATE, VERIFY, DROP, PREP, CHECK))
    ssh.close()

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
