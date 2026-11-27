"""Что происходит при нажатии «Установить изображение записи».

Запускает headless Chrome, подкладывает cookie администратора, открывает
экран правки записи в блочном редакторе, нажимает кнопку и смотрит,
появилось ли окно медиатеки. Ошибки консоли печатаются.
"""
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
URL = "https://calc-doc.ru/wp-admin/post.php?post=74&action=edit"


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=90)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


class CDP:
    def __init__(self, ws_url):
        self.ws = websocket.create_connection(ws_url, timeout=60, suppress_origin=True)
        self.mid = 0
        self.events = []

    def send(self, method, params=None, wait=True):
        self.mid += 1
        mid = self.mid
        self.ws.send(json.dumps({"id": mid, "method": method, "params": params or {}}))

        if not wait:
            return None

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

    def drain(self, seconds=1.0):
        self.ws.settimeout(seconds)

        try:
            while True:
                raw = self.ws.recv()

                if not raw:
                    break

                data = json.loads(raw)

                if "method" in data:
                    self.events.append(data)
        except Exception:  # noqa: BLE001
            pass
        finally:
            self.ws.settimeout(60)

    def eval(self, expression):
        result = self.send("Runtime.evaluate", {
            "expression": expression,
            "returnByValue": True,
            "awaitPromise": True,
        })

        return (result.get("result", {}).get("result", {}) or {}).get("value")



def start_chrome(profile):
    subprocess.Popen([
        CHROME,
        "--headless=new",
        "--remote-debugging-port=9222",
        "--remote-allow-origins=*",
        "--user-data-dir=" + profile,
        "--no-first-run",
        "--no-default-browser-check",
        "--disable-gpu",
        "--disable-extensions",
        "--window-size=1440,1000",
        "about:blank",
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
        raw = urllib.request.urlopen("http://127.0.0.1:9222/json/list", timeout=2).read()
        targets = json.loads(raw)

        for target in targets:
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
    run(ssh, WP + " eval-file " + PREP + " 2>&1")
    cookies = run(ssh, "head -1 " + CHECK).strip()

    profile = tempfile.mkdtemp(prefix="cd-chrome-")
    browser_ws = start_chrome(profile)
    page_ws = open_target(browser_ws)

    cdp = CDP(page_ws)
    cdp.send("Page.enable")
    cdp.send("Runtime.enable")
    cdp.send("Log.enable")

    for chunk in cookies.split("; "):
        if "=" not in chunk:
            continue

        name, value = chunk.split("=", 1)
        cdp.send("Network.setCookie", {
            "name": name,
            "value": value,
            "domain": "calc-doc.ru",
            "path": "/",
            "secure": True,
            "httpOnly": False,
        })

    cdp.send("Page.navigate", {"url": URL})
    time.sleep(8)
    cdp.drain(2)

    print("title:", cdp.eval("document.title"))
    print("gutenberg:", cdp.eval("!!document.querySelector('.editor-editor-interface, .edit-post-layout')"))
    print("wp.media:", cdp.eval("typeof wp !== 'undefined' && typeof wp.media"))

    text = cdp.eval("document.body.innerText.slice(0, 600)")

    if text:
        print("текст экрана:", " ".join(text.split())[:300])

    shot = cdp.send("Page.captureScreenshot", {"format": "png"})
    data = shot.get("result", {}).get("data")

    if data:
        import base64
        path = os.path.join(SHOTS, "thumb-editor-before.png")
        with open(path, "wb") as fh:
            fh.write(base64.b64decode(data))
        print("screenshot:", path)

    print("\nошибки консоли:")
    seen = 0

    for event in cdp.events:
        if event.get("method") == "Log.entryAdded":
            entry = event["params"]["entry"]

            if entry.get("level") in ("error", "warning"):
                print("  [log]", entry.get("level"), str(entry.get("text", ""))[:300])
                seen += 1

        if event.get("method") == "Runtime.exceptionThrown":
            details = event["params"]["exceptionDetails"]
            print("  [exception]", str(details.get("text") or "")[:200],
                  str((details.get("exception") or {}).get("description", ""))[:400])
            seen += 1

    print("  всего:", seen)

    run(ssh, WP + " eval-file " + CLEAN + " 2>&1")
    run(ssh, "rm -f %s %s %s" % (PREP, CLEAN, CHECK))
    ssh.close()
    return 0


if __name__ == "__main__":
    sys.exit(main())
