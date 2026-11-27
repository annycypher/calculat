"""Живая статья: обложка на месте и не задвоилась."""
import re
import ssl
import sys
import urllib.request

URL = "https://calc-doc.ru/blog/avto-rashod-topliva/"


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    ctx = ssl.create_default_context()
    ctx.check_hostname = False
    ctx.verify_mode = ssl.CERT_NONE

    with urllib.request.urlopen(URL, context=ctx, timeout=45) as response:
        html = response.read().decode("utf-8", "replace")

    figures = re.findall(r'<figure class="post-cover"', html)
    files = re.findall(r"/media/uploads/[a-z0-9-]+-calc-doc-[a-f0-9]+\.jpg", html)

    print("фигур обложки:", len(figures))
    print("файлов обложки:", sorted(set(files)))
    print("картинка отдаётся:", end=" ")

    if files:
        with urllib.request.urlopen("https://calc-doc.ru" + files[0], context=ctx, timeout=30) as img:
            print(img.status, img.headers.get("content-type"), len(img.read()), "байт")
    else:
        print("файл не найден")

    return 0 if len(figures) == 1 else 1


if __name__ == "__main__":
    sys.exit(main())
