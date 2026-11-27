"""Замер живых страниц до и после деплоя рендера баннеров.

Первый запуск сохраняет md5 в _before.json, второй — сравнивает.
"""
import hashlib
import io
import json
import os
import re
import ssl
import sys
import urllib.request

BASE = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.join(BASE, "_before.json")

URLS = [
    "https://calc-doc.ru/",
    "https://calc-doc.ru/calculators/",
    "https://calc-doc.ru/blog/",
    "https://calc-doc.ru/calculators/finance/dosrochnoe/",
    "https://calc-doc.ru/converters/qr-generator/",
    "https://calc-doc.ru/blog/avto-rashod-topliva/",
]

CTX = ssl.create_default_context()
CTX.check_hostname = False
CTX.verify_mode = ssl.CERT_NONE


def fetch(url):
    req = urllib.request.Request(url, headers={"User-Agent": "calc-doc-verify/1.0"})
    with urllib.request.urlopen(req, context=CTX, timeout=45) as response:
        body = response.read()
        return int(response.status), body


def measure(url):
    status, body = fetch(url)
    text = body.decode("utf-8", "replace")
    return {
        "status": status,
        "size": len(body),
        "md5": hashlib.md5(body).hexdigest(),
        "banners": len(re.findall(r'class="container cd-banner', text)),
        "style": text.count('id="cd-banner-css"'),
        "slots": text.count("<!--SLOT:"),
        "pairs": len(re.findall(r"<!--/SLOT:", text)),
        "errors": len(re.findall(r"(Fatal error|Parse error|Warning:|Notice:)", text)),
    }


def main():
    current = {}

    for url in URLS:
        try:
            current[url] = measure(url)
            row = current[url]
            print("%-58s %s %7d %s banners=%d css=%d slots=%d pairs=%d err=%d"
                  % (url, row["status"], row["size"], row["md5"][:8], row["banners"],
                     row["style"], row["slots"], row["pairs"], row["errors"]))
        except Exception as exc:  # noqa: BLE001
            print("%-58s FAIL %s" % (url, exc))
            current[url] = {"error": str(exc)}

    if not os.path.exists(STATE):
        with io.open(STATE, "w", encoding="utf-8") as fh:
            json.dump(current, fh, ensure_ascii=False, indent=1)
        print("\nsaved _before.json (baseline)")
        return 0

    with io.open(STATE, encoding="utf-8") as fh:
        before = json.load(fh)

    problems = []

    for url, row in current.items():
        old = before.get(url, {})

        if "error" in row:
            problems.append("%s: %s" % (url, row["error"]))
            continue

        if row["status"] != 200:
            problems.append("%s: status %s" % (url, row["status"]))

        if row["errors"]:
            problems.append("%s: PHP-ошибки в выводе (%d)" % (url, row["errors"]))

        if row["banners"] == 0 and row["md5"] != old.get("md5"):
            problems.append("%s: md5 изменился без баннеров" % url)

        if row["banners"] and row["style"] == 0:
            problems.append("%s: баннер без стилей" % url)

    print("\nPROBLEMS:", "none" if not problems else "")
    for line in problems:
        print(" -", line)

    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
