# P3 — гигиена репозитория и `robots.txt` (27.11.2026)

Завершает линию «единый источник = WP»: в git больше нет второго экземпляра контента.

## 1. Контентные страницы убраны из git (файлы на диске остались)

Контент рендерит WordPress; локальные `.html` нужны только для предпросмотра
(`php -S 127.0.0.1:8099` на корне) и для сборки `_build/site` (Э5).

- в `.gitignore` добавлены правила: `/index.html`, `/blog/**/index.html`, `/calculators/**/index.html`,
  `/converters/**/index.html`, `/generators/**/index.html`, `/games/**/index.html`, `/glossary/*.html`,
  `/popular/`, `/privacy/`, `/reviews/`, `/about/`, `/contact/` — `index.html`;
- `git rm --cached` для **131** файла: 131 из 131 **остались на диске** (проверено), история сохранена;
- служебные `404.html`, `offline.html`, `search.html` и тестовые страницы `_game-test/**` — в git остались.

Итог: репозиторий = код + данные + отчёты; контент — только в WP и в `_build/site` (генерируется).

## 2. `robots.txt` на проде

| Что | Было | Стало |
|---|---|---|
| `Disallow: /_sysudh2xsye/` | был (панель удалена 27.11) | **удалён** |
| Комментарий о картах | «/sitemap.xml (111 адресов)» | «/sitemap.xml (103 адреса) и /sitemap-units.xml (50)» |

Бэкапы: `robots.txt.bak-2026-11-27` (первая правка комментария), `robots.txt.bak-2026-11-27-sys` (перед удалением
строки панели). Остальные директивы не менялись: `/search.html`, `/offline.html`, `/generators/_*`,
`/_backup/`, `/api/`, оба `Sitemap:`.

## 3. Что осталось за владельцем

- Ротация Telegram-токена (@BotFather → `/revoke`); после неё удалить бэкап
  `_backup/2026-11-27-telegram-token/`.
- Переотправка карт в GSC: `sitemap.xml` **103**, `sitemap-units.xml` **50**.
