"""Обновить в _before.json только строку /blog/ — страница намеренно изменилась (карточки статей).

Остальные страницы-эталоны не трогаем: они остаются контролем регрессии.
"""
import hashlib
import io
import json
import os
import re
import ssl
import sys
import urllib.request

BASE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17"
STATE = os.path.join(BASE, "_before.json")
URL = "https://calc-doc.ru/blog/"

CTX = ssl.create_default_context()
CTX.check_hostname = False
CTX.verify_mode = ssl.CERT_NONE


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    req = urllib.request.Request(URL, headers={"User-Agent": "calc-doc-verify/1.0"})
    with urllib.request.urlopen(req, context=CTX, timeout=45) as response:
        body = response.read()
        status = int(response.status)

    text = body.decode("utf-8", "replace")
    row = {
        "status": status,
        "size": len(body),
        "md5": hashlib.md5(body).hexdigest(),
        "banners": len(re.findall(r'class="container cd-banner', text)),
        "style": text.count('id="cd-banner-css"'),
        "slots": text.count("<!--SLOT:"),
        "pairs": len(re.findall(r"<!--/SLOT:", text)),
        "errors": len(re.findall(r"(Fatal error|Parse error|Warning:|Notice:)", text)),
    }

    with io.open(STATE, encoding="utf-8") as fh:
        state = json.load(fh)

    old = state.get(URL, {})
    state[URL] = row

    with io.open(STATE, "w", encoding="utf-8") as fh:
        json.dump(state, fh, ensure_ascii=False, indent=1)

    print("эталон /blog/ обновлён")
    print("  было:  size=%s md5=%s" % (old.get("size"), str(old.get("md5"))[:8]))
    print("  стало: size=%s md5=%s banners=%d err=%d"
          % (row["size"], row["md5"][:8], row["banners"], row["errors"]))
    return 0


if __name__ == "__main__":
    sys.exit(main())
