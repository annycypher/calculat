"""E2E: публикуем тестовую статью — карточка появляется сверху; убираем в черновик — исчезает."""
import re
import sys
import time
import urllib.request

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"
BLOG = "https://calc-doc.ru/blog/"
SLUG = "cd-blog-check-temp"
RE = re.compile(r'<a class="card" href="/blog/([a-z0-9-]+)/">')

problems = []


def run(client, cmd):
    chan = client.exec_command(cmd, timeout=120)
    return chan[1].read().decode("utf-8", "replace") + chan[2].read().decode("utf-8", "replace")


def cards():
    url = BLOG + "?cdcheck=" + str(int(time.time()))
    html = urllib.request.urlopen(url, timeout=30).read().decode("utf-8")
    return RE.findall(html), html


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    client.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                   look_for_keys=False, allow_agent=False)

    before, _ = cards()
    check("до опыта карточек 25", len(before) == 25, str(len(before)))

    make = ("%s post create --post_type=post --post_status=draft --post_title='Тестовая статья списка' "
            "--post_name=%s --post_excerpt='Проверка динамического списка статей.' --porcelain"
            % (WP, SLUG))
    pid = run(client, make).strip().splitlines()[-1].strip()
    print("тестовая статья:", pid)

    try:
        run(client, "%s post update %s --post_status=publish --post_date='%s'"
            % (WP, pid, time.strftime("%Y-%m-%d %H:%M:%S")))
        after, html = cards()
        check("карточек стало 26", len(after) == 26, str(len(after)))
        check("новая карточка первая", after[:1] == [SLUG], str(after[:1]))
        check("карточка с текстом статьи", "Проверка динамического списка статей." in html)
        check("старые карточки не сдвинулись", after[1:4] == before[:3], str(after[1:4]))

        run(client, "%s post update %s --post_status=draft" % (WP, pid))
        back, html = cards()
        check("после снятия с публикации карточек 25", len(back) == 25, str(len(back)))
        check("тестовой карточки нет", SLUG not in html)
        check("порядок прежний", back[:3] == before[:3], str(back[:3]))
    finally:
        run(client, "%s post delete %s --force" % (WP, pid))
        time.sleep(1)
        final, _ = cards()
        check("после удаления карточек 25", len(final) == 25, str(len(final)))

    client.close()
    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
