"""Убрать служебные out-*.txt после проверок."""
import glob
import os

BASE = os.path.dirname(os.path.abspath(__file__))
removed = []

for path in glob.glob(os.path.join(BASE, "out-*.txt")):
    os.remove(path)
    removed.append(os.path.basename(path))

print("удалено:", ", ".join(removed) if removed else "нечего")
