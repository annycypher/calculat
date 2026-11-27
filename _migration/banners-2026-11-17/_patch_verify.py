"""Заменить блок выключения/удаления в verify-banners-admin.py на разбор через re."""
import io

PATH = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\banners-2026-11-17\verify-banners-admin.py"

BLOCK = '''    # 6. Выключение из списка.
    _, list_html = run(client, "curl -s %s '%s'" % (auth, BASE))
    toggle = ""
    found = re.search(r"calcdoc_banner_toggle(?:&#038;|&amp;|&)id=" + new_id + r"(?:&#038;|&amp;|&)_wpnonce=[a-z0-9]+", list_html)

    if found:
        toggle = found.group(0).replace("&#038;", "&").replace("&amp;", "&")

    if toggle:
        run(client, "curl -s -o /dev/null %s 'https://calc-doc.ru/wp-admin/admin-post.php?action=%s'" % (auth, toggle))
        _, body = run(client, "curl -s '%s'" % LIVE)
        check("после выключения баннера нет", 'data-banner="' + new_id + '"' not in body)
    else:
        check("ссылка выключения найдена", False)

    # 7. Корзина.
    _, card_html = run(client, "curl -s %s '%s&view=edit&id=%s'" % (auth, BASE, new_id))
    remove = ""
    found = re.search(r"calcdoc_banner_delete(?:&#038;|&amp;|&)id=" + new_id + r"(?:&#038;|&amp;|&)_wpnonce=[a-z0-9]+", card_html)

    if found:
        remove = found.group(0).replace("&#038;", "&").replace("&amp;", "&")
'''

with io.open(PATH, encoding="utf-8") as fh:
    lines = fh.read().splitlines()

start = next(i for i, line in enumerate(lines) if "6. Выключение из списка" in line)
end = next(i for i, line in enumerate(lines) if "remove = remove.strip()" in line)

new_lines = lines[:start] + BLOCK.rstrip("\n").split("\n") + lines[end + 1:]

text = "\n".join(new_lines) + "\n"

if "import re" not in text:
    text = text.replace("import os\nimport sys", "import os\nimport re\nimport sys")

with io.open(PATH, "w", encoding="utf-8", newline="\n") as fh:
    fh.write(text)

print("patched lines", start + 1, "-", end + 1)
