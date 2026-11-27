"""Показать последние строки документов, чтобы свериться после дописывания."""
import io
import os

BASE = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs"
FILES = ["PROGRESS.md", r"_migration\repair-2026-11-02\GO-LOG.md", "ОТЧЁТ-82-картинка-записи.md"]
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), "out-tails.txt")

chunks = []

for name in FILES:
    path = os.path.join(BASE, name)
    text = io.open(path, encoding="utf-8").read().strip().split("\n")
    chunks.append("=== %s (%d строк) ===\n%s" % (name, len(text), "\n".join(text[-8:])))

io.open(OUT, "w", encoding="utf-8").write("\n\n".join(chunks))
print("готово:", OUT)
