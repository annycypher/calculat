# FACTS — закреплённые факты проекта (ведёт ревизор)

Статус: факты проверены отчётами и приняты ревизором. Не перепроверять при старте окна, опираться как на данность. Дополнение — только через приёмку отчёта.

## Среда

F1. Репозиторий: calc_docs → origin https://github.com/annycypher/calculat.git, ветка main.
F2. Node v24.20.0, npm 11.19.0; неинтерактивный шелл: npx запускать только с --yes.
F3. Прод-PHP 5.2.17; рабочий CLI — /usr/bin/php8.2 (всегда полный путь).
F4. do_shortcode в плагине/теме не вызывается: шорткод внутри _cd_main_html рендерится текстом.
F5. post_content пуст у всех записей; числа — в мете _cd_main_html (записи 565, 566, 112).
F6. tools-map.json = 97 записей, закоммичено (ОТЧЁТ-106).
F7. Slug «пени» = penalty (не peni).
F8. ТЗ_рефакторинг_CalcDoc.md как правила не загружать (разобран ревизией v2.2).

F16. WP-корень сайта Local: C:\Users\krs3d\Local Sites\calcdocwp\app\public.
F17. Стили страниц — /bundle.css из WP-корня, байт-в-байт копия calc_docs/bundle.css (sha256 C20906A9E601862E930577AB958820B70770A3A6B5BF1C3D3967BB85085C1A79): правка calc_docs/bundle.css не меняет предпросмотр без синхронизации в WP-корень.
F18. Тема calcdoc — отдельный git-репозиторий (master, без remote); ветки calc_docs на тему не распространяются.
F19. Доступ к проду: SSH/SFTP работают (77.222.61.245:22, ключ `sweb-migration/id_sweb` + пароль владельца); FTP-канал ограничен (только БД). Бэкапы на сервере перед заливкой — обязательны.
F20. Python 3.14.7 доступен локально (запуск `py -3.14`) — эталоны пула 3c считаются на Python.

## Навык design-taste-frontend (М2 закрыт: ОТЧЁТ-108, коммит e7f8784)

F9. Версия 2.5.1 (upstream 952435f6, hash b10eab0a), scope: project, mode: copy.
F10. Пути SKILL.md (копии побайтово идентичны, SHA256 DFD1190A…):
- calc_docs/.cline/skills/design-taste-frontend/ — канонический, его читает IDE Cline;
- calc_docs/.agents/skills/design-taste-frontend/ — служебный, рядом skills-lock.json.
Оба каталога руками не редактировать; обновление навыка — оба пути в одном коммите.
F11. Обнаружение: npx skills@1.10.0 list --json → tracked, scope project, agents: Cline.
F12. hooks: Stop (POSIX) на Windows скорее всего не работает; ручная проверка — node scripts/gate.mjs (не блокер).
F13. Окружение навыка: Node 22+ (есть 24.20.0), Chrome/Edge/Chromium, ffmpeg опционально.
F14. Навык в рабочих задачах ещё не использовался; вызов — авто-матч по description или /design-taste-frontend в чате.
F15. Цена дубля ~70 МБ в git (3263 файла) — осознанное решение, риски в ОТЧЁТ-108.
