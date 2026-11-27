"""Убрать временные файлы вывода (когда терминал не отдаёт вывод, пишем в файлы)."""
import glob
import os

BASE = os.path.dirname(os.path.abspath(__file__))
removed = []

for name in ("probe.txt", "out-clean.txt", "out-state.txt", "out-docs2.txt", "cdp-out.txt", "out-tmp-list.txt"):
    path = os.path.join(BASE, name)

    if os.path.exists(path):
        os.remove(path)
        removed.append(name)

print("удалено:", ", ".join(removed) if removed else "нечего")
print("осталось txt:", ", ".join(os.path.basename(p) for p in glob.glob(os.path.join(BASE, "*.txt"))))
