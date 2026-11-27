"""Убрать распаковку кортежа: run() в этом скрипте возвращает строку."""
import io

PATH = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17\verify-page-block.py"

with io.open(PATH, encoding="utf-8") as fh:
    text = fh.read()

for name in ("code", "body", "page", "listed", "left", "cookie"):
    text = text.replace("_, " + name + " = run(", name + " = run(")

with io.open(PATH, "w", encoding="utf-8", newline="\n") as fh:
    fh.write(text)

print("fixed")
