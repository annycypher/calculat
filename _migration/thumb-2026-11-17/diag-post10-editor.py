"""Есть ли на экране правки статьи 10 панель «Изображение записи».

Только смотрим: открываем стандартный редактор под cookie администратора,
перечисляем панели сайдбара, ищем признаки блока картинки и снимаем скриншот.
"""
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
EDITOR = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17"
SHOTS = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots"
CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"
URL = "https://calc-doc.ru/wp-admin/post.php?post=10&action=edit"


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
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
        deadline = time.time() + 60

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

    def eval(self, expression):
        result = self.send("Runtime.evaluate", {
            "expression": expression,
            "returnByValue": True,
            "awaitPromise": True,
        })
        return (result.get("result", {}).get("result", {}) or {}).get("value")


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


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    ssh = paramiko.SSHClient()
    ssh.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    ssh.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)

    sftp = ssh.open_sftp()
    sftp.put(os.path.join(EDITOR, "prepare-check.php"), PREP)
    sftp.put(os.path.join(EDITOR, "cleanup-check.php"), CLEAN)
    sftp.close()
    print("prepare:", run(ssh, WP + " eval-file " + PREP + " 2>&1").strip())
    cookies = run(ssh, "head -1 " + CHECK).strip()

    browser_ws = start_chrome(tempfile.mkdtemp(prefix="cd-chrome-"))
    cdp = CDP(open_target(browser_ws))
    cdp.send("Page.enable")
    cdp.send("Runtime.enable")
    cdp.send("Log.enable")

    for chunk in cookies.split("; "):
        if "=" not in chunk:
            continue

        name, value = chunk.split("=", 1)
        cdp.send("Network.setCookie", {
            "name": name, "value": value, "domain": "calc-doc.ru",
            "path": "/", "secure": True, "httpOnly": False,
        })

    cdp.send("Page.navigate", {"url": URL})
    time.sleep(10)

    report = {}
    report["title"] = cdp.eval("document.title")
    report["url"] = cdp.eval("location.href")
    report["gutenberg"] = cdp.eval(
        "!!document.querySelector('.edit-post-layout, .editor-editor-interface, .block-editor')")
    report["postimagediv"] = cdp.eval("!!document.getElementById('postimagediv')")
    report["featured_block"] = cdp.eval("!!document.querySelector('.editor-post-featured-image')")
    report["text_has_featured"] = cdp.eval("document.body.innerText.indexOf('Изображение записи') >= 0")
    report["sidebar_in_dom"] = cdp.eval(
        "!!document.querySelector('.interface-interface-skeleton__sidebar,"
        " .edit-post-sidebar, .editor-sidebar')")
    report["buttons"] = cdp.eval(
        "JSON.stringify(Array.from(new Set(Array.from(document.querySelectorAll('button'))"
        ".map(e=>e.getAttribute('aria-label')||e.innerText.trim()).filter(Boolean))).slice(0,60))")
    report["has_wp_data"] = cdp.eval("!!(window.wp && wp.data && wp.data.select)")
    report["post_type_supports"] = cdp.eval(
        "(function(){try{var pt=wp.data.select('core').getPostType('post');"
        "return pt&&pt.supports?JSON.stringify(Object.keys(pt.supports).filter(k=>pt.supports[k])):'—';}"
        "catch(e){return 'err:'+e.message;}})()")
    report["featured_media"] = cdp.eval(
        "(function(){try{return String(wp.data.select('core/editor').getEditedPostAttribute('featured_media'));}"
        "catch(e){return 'err:'+e.message;}})()")
    report["sidebar_opened"] = cdp.eval(
        "(function(){try{var s=wp.data.select('core/edit-post');"
        "return s&&s.isEditorSidebarOpened?String(s.isEditorSidebarOpened()):'нет метода';}"
        "catch(e){return 'err:'+e.message;}})()")
    report["preferences_sidebar"] = cdp.eval(
        "(function(){try{var s=wp.data.select('core/preferences');"
        "return JSON.stringify(s.get('core/edit-post'))+'|'+JSON.stringify(s.get('core'));}"
        "catch(e){return 'err:'+e.message;}})()")
    report["body_text"] = " ".join((cdp.eval("document.body.innerText.slice(0, 1500)") or "").split())

    path = os.path.join(os.path.dirname(os.path.abspath(__file__)), "out-a2.json")
    with open(path, "w", encoding="utf-8") as fh:
        json.dump(report, fh, ensure_ascii=False, indent=2)
    print("report:", path)

    shot = cdp.send("Page.captureScreenshot", {"format": "png"})
    data = (shot.get("result") or {}).get("data")

    if data:
        path = os.path.join(SHOTS, "thumb-post10-editor.png")
        with open(path, "wb") as fh:
            fh.write(base64.b64decode(data))
        print("screenshot:", path)

    errors = 0

    for event in cdp.events:
        if event.get("method") == "Runtime.exceptionThrown":
            details = event["params"]["exceptionDetails"]
            errors += 1
            print("  [exception]", str(details.get("text") or "")[:200])

    print("console_errors:", errors)

    run(ssh, WP + " eval-file " + CLEAN + " 2>&1")
    run(ssh, "rm -f %s %s %s" % (PREP, CLEAN, CHECK))
    ssh.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
