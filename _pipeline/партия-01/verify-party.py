"""Проверка импорта партии №1 (отчёт 88).

    py -3 verify-party.py

Смотрит черновики глазами администратора (cookie + curl), список статей,
страницу «Партии» и то, что /blog/ не изменился.
"""
import sys

import paramiko

HOST = "77.222.61.245"
USER = "novidesiru"
KEY = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\sweb-migration\id_sweb"
ROOT = "/home/n/novidesiru/public_html"
WP = "php8.2 /home/n/novidesiru/wp-cli.phar --path=" + ROOT
PREP = ROOT + "/cd-prepare-check.php"
CHECK = "/home/n/novidesiru/cd-check.txt"
PREP_SRC = r"C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\editor-2026-11-17\prepare-check.php"

SLUGS = ["peni-za-prosrochku-nalogov", "skolko-laminata-nuzhno-raschet"]
problems = []


def ssh(cmd, timeout=240):
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    stdout, stderr = cli.exec_command(cmd, timeout=timeout)[1:]
    out = stdout.read().decode("utf-8", "replace") + stderr.read().decode("utf-8", "replace")
    cli.close()
    return out


def put(local, remote):
    cli = paramiko.SSHClient()
    cli.set_missing_host_key_policy(paramiko.AutoAddPolicy())
    cli.connect(HOST, username=USER, key_filename=KEY, timeout=30,
                look_for_keys=False, allow_agent=False)
    cli.open_sftp().put(local, remote)
    cli.close()


def check(name, ok, extra=""):
    print(("PASS " if ok else "FAIL ") + name + (" — " + extra if extra else ""))
    if not ok:
        problems.append(name)


def main():
    sys.stdout.reconfigure(encoding="utf-8")

    put(PREP_SRC, PREP)
    ssh(WP + " eval-file " + PREP)
    cookie = ssh("head -1 " + CHECK).strip().split("\n")[0].strip()

    for slug in SLUGS:
        pid = (ssh(WP + " post list --post_type=post --name=" + slug + " --post_status=future --field=ID").strip()
               or ssh(WP + " post list --post_type=post --name=" + slug + " --post_status=draft --field=ID").strip())
        url = "https://calc-doc.ru/?p=%s&preview=true" % pid
        code = ssh("curl -s -b '%s' -o /tmp/cd88-%s.html -w '%%{http_code}' '%s'" % (cookie, slug, url)).strip()
        body = ssh("cat /tmp/cd88-%s.html" % slug)

        errors = (body.count("Fatal error") + body.count("Parse error")
                  + body.count("<b>Warning</b>") + body.count("<b>Notice</b>"))
        parts = {
            "h1": "<h1>" in body,
            "prose": '<div class="prose">' in body,
            "calc-note": 'class="calc-note"' in body,
            "reviews": "reviews-form" in body,
            "tool-link": "/calculators/" in body,
            "meta-ok": "Обновлено: 18 ноября 2026" in body,
        }
        ok = code == "200" and not errors and all(parts.values())

        print(("PASS " if ok else "FAIL ") + slug,
              "| id", pid, "| http", code, "| байт", len(body),
              "| ошибок", errors, "|", ",".join(k for k, v in parts.items() if not v) or "всё на месте")

        if not ok:
            problems.append(slug)

    blog = ssh("curl -s https://calc-doc.ru/blog/")
    check("в /blog/ по-прежнему 25 карточек", blog.count('<a class="card"') == 25, str(blog.count('<a class="card"')))

    drafts = ssh(WP + " post list --post_type=post --post_status=draft --format=count").strip()
    check("черновиков на сайте 2 (старые 36 и 40)", drafts == "2", drafts)

    future = ssh(WP + " post list --post_type=post --post_status=future --format=count").strip()
    check("запланированных 8 (6 из плана + наши 479 и 480)", future == "8", future)

    sched = ssh(WP + " post list --post_type=post --post_status=future --name=peni-za-prosrochku-nalogov"
                " --fields=post_date --format=csv")
    check("пени запланированы на 26.11.2026 09:00", "2026-11-26 09:00" in sched,
          sched.strip().splitlines()[-1] if sched.strip() else "пусто")

    sched = ssh(WP + " post list --post_type=post --post_status=future --name=skolko-laminata-nuzhno-raschet"
                " --fields=post_date --format=csv")
    check("ламинат запланирован на 03.12.2026 09:00", "2026-12-03 09:00" in sched,
          sched.strip().splitlines()[-1] if sched.strip() else "пусто")

    trashed = ssh(WP + " post list --post_type=post --post_status=trash --format=count").strip()
    check("снятый дубль НДС лежит в корзине", trashed == "1", trashed)

    tg35 = ssh(WP + " post meta get 35 _cd_tg_post").strip()
    vk35 = ssh(WP + " post meta get 35 _cd_vk_post").strip()
    check("у статьи 35 есть пост для ТГ", len(tg35) > 300 and "https://calc-doc.ru/blog/kak-vydelit-nds/" in tg35,
          str(len(tg35)))
    check("у статьи 35 есть пост для VK", len(vk35) > 800 and "https://calc-doc.ru/blog/kak-vydelit-nds/" in vk35,
          str(len(vk35)))

    for pid, slug in (("37", "alimenty-skolko-polozheno"), ("38", "kak-vystavit-schet-na-oplatu"),
                      ("39", "dogovor-arendy-kvartiry"), ("41", "raschet-materialov-dlya-remonta"),
                      ("31", "annuitet-ili-differencirovannyy-platezh")):
        tg = ssh(WP + " post meta get " + pid + " _cd_tg_post").strip()
        vk = ssh(WP + " post meta get " + pid + " _cd_vk_post").strip()
        ok = (300 < len(tg) <= 1000 and 800 < len(vk) <= 2500
              and ("https://calc-doc.ru/blog/" + slug + "/") in tg
              and ("https://calc-doc.ru/blog/" + slug + "/") in vk)

        print(("PASS " if ok else "FAIL ") + "посты статьи " + pid + " " + slug,
              "| ТГ", len(tg), "| VK", len(vk))

        if not ok:
            problems.append("посты " + pid)

    party = ssh("curl -s -b '%s' 'https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-party'" % cookie)
    check("реестр «Партии» видит восемь постов", party.count("Скопировать ТГ") >= 8, str(party.count("Скопировать ТГ")))
    check("в реестре длины постов", "641" in party or "586" in party or "718" in party)
    check("на экране «Партии» блок автопоста", "Автопост в Telegram" in party and "включён" in party)

    check("на экране «Партии» блок автопоста ВК", "Автопост во ВКонтакте" in party)
    check("в блоке ВК указано сообщество club168427343", "club168427343" in party)

    vk_token = ssh(WP + " option get calcdoc_vk_token").strip()
    check("токен сообщества ВК сохранён и на экране только маской",
          len(vk_token) > 60 and vk_token not in party and "vk1.a." in party,
          "длина " + str(len(vk_token)))

    vk_on = ssh(WP + " eval 'echo calcdoc_vk_autopost_on() ? \"on\" : \"off\";'").strip()
    check("автопост ВК включён", vk_on == "on", vk_on)

    vk_group = ssh(WP + " option get calcdoc_vk_group").strip()
    check("id сообщества ВК закэширован", vk_group == "168427343", vk_group)

    check("канал Telegram виден в блоке (@calc_doc)", "@calc_doc" in party)
    check("блока «Картинки в постах» нет — фото в ВК не делаем",
          "cd_vk_user_token" not in party and "Картинки в постах" not in party)
    settings = ssh(WP + " option get calcdoc_settings --format=json")
    check("автопубликация статей включена", '"auto_publish_off":false' in settings.replace(" ", ""),
          "auto_publish_off" + (" = false" if "false" in settings else " ??"))

    cron = ssh(WP + " cron event list --hook=calcdoc_tg_autopost_catchup --format=count").strip()
    check("крон досылки автопоста стоит", cron not in ("", "0"), cron)

    fu = ssh(WP + " cron event list --hook=publish_future_post --format=count").strip()
    check("публикация по расписанию запланирована в cron", fu not in ("", "0"), fu)

    ssh("rm -f /tmp/cd88-*.html")          # временные копии превью больше не нужны

    print("\nPROBLEMS:", ", ".join(problems) if problems else "none")
    return 0 if not problems else 1


if __name__ == "__main__":
    sys.exit(main())
