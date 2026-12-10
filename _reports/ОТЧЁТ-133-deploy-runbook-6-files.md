# ОТЧЁТ-133 — актуализация ранбука деплоя (6 файлов) + сквозной обход всех 112 адресов

**Дата:** 10.12.2026
**Номер:** 133 (max на момент старта = 132).
**Прод не тронут.** Ни одной команды на сервере.

> **СТАТУС: ГОТОВО.** Это **дополнение** к ОТЧЁТ-128, а не его замена: отчёты задним числом не правятся
> (правило «существующие отчёты не редактировать»). Читать так: §1–§6 отчёта 128 остаются в силе,
> **состав файлов и команды заливки — из §2 ниже**, потому что после G8/G9 их стало шесть, а не пять.
>
> Плюс финальное доказательство покрытия: **112 из 112 адресов сайта** отдают 200 и ровно тот набор
> тегов пилота, который должен быть.

---

## 1. Что изменилось в ранбуке

| Было (ОТЧЁТ-128) | Стало |
|---|---|
| 5 файлов: `functions.php` + 4 CSS | **6 файлов**: `functions.php` + **5 CSS** (добавился `blog.css` в G8) |
| `functions.php` 29 906 Б | **31 443 Б** (ветки G8/G9 в загрузчике) |

Порядок заливки не изменился по правилу: **CSS первыми, `functions.php` последним** — он включает пилот.
Откат тоже не изменился: вернуть `functions.php` из `functions.php.bak-<ts>`; CSS инертны.

## 2. Актуальный состав для заливки (эталоны)

| Файл (в теме) | Размер | SHA256 |
|---|---|---|
| `assets/pilot/home-hero.css` | 4 301 B | `082950E818AC588AA937A4555B07DC9FF5158B3D9304AC7522300502BFDD20AF` |
| `assets/pilot/home-body.css` | 4 530 B | `CB18024CD1D7E581E9E18BD26FE1266A66F12E7C1CE75A892D9CBC0A8C0B0D65` |
| `assets/pilot/home-mobile.css` | 3 470 B | `12EB423075887635BD0E6FDB732607F0613AEE454F85D0907137757DCCE9F174` |
| `assets/pilot/hub-vat.css` | 7 901 B | `208877303ADC06EAB9E91216666630106B968FA23716F69580922FACF7C72E90` |
| `assets/pilot/blog.css` | 2 302 B | `DF4094BA60E59E3DD34759DF8B270C9FE391CC8D2E3293CD25B1B60EF3A74C3E` |
| `functions.php` | 31 443 B | `C154E181EE8A8FA3CF0DD330DD1318502DE69C2515F9F426742314CEF15E03CC` |

Команда заливки (добавлена одна строка к варианту из ОТЧЁТ-128 §4):

```powershell
$th = 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-content\themes\calcdoc'
$r  = '/home/n/novidesiru/public_html/wp-content/themes/calcdoc'
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\assets\pilot\home-hero.css"   "$r/assets/pilot/home-hero.css"
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\assets\pilot\home-body.css"   "$r/assets/pilot/home-body.css"
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\assets\pilot\home-mobile.css" "$r/assets/pilot/home-mobile.css"
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\assets\pilot\hub-vat.css"     "$r/assets/pilot/hub-vat.css"
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\assets\pilot\blog.css"       "$r/assets/pilot/blog.css"
powershell -ExecutionPolicy Bypass -File _game-test\_upload.ps1 "$th\functions.php"                "$r/functions.php"
```

**Проверка после заливки — «набор тегов по типу страницы»** (иначе легко не заметить, что, например, блог
получил только общий слой):

| Тип адреса | Ожидаемые теги |
|---|---|
| `/` | только `taste-pilot-home-hero` (он же тянет body+mobile) |
| `/blog/…` | `taste-pilot-hub-vat` **+** `taste-pilot-blog` |
| `/glossary/…`, `/about/`, `/privacy/`, `/contact/`, `/reviews/`, `/popular/` | `hub-vat` **+** `blog` |
| `/calculators/…`, `/generators/…`, `/converters/…`, `/games/…` | только `taste-pilot-hub-vat` |

## 3. Сквозной обход — 112/112

Прошёл по всем адресам `sitemap.xml`, сверяя статус и набор тегов с ожиданием по типу страницы:

```
всего адресов: 112
соответствуют ожиданию: 112
несоответствий: 0
распределение: home 1 · shared+blog 45 · shared 66
```

Первый прогон дал «несоответствия» — и это была **ошибка ожидания в моём скрипте**, а не сайта: я не учёл,
что глоссарий и служебные получили в G9 два тега. Исправил ожидание по веткам загрузчика, перепрогнал —
0 расхождений. Скрипт: `%TEMP%\sweep.ps1` (временный; логика описана здесь и воспроизводима).

## 4. Правило 5

`.bak` перед правкой журнала: `PROGRESS.md.2026-12-10-102005.bak`, `FACTS.md.2026-12-10-102005.bak`.
sha256 до правки: `PROGRESS` `9B375AE07B5FA824…`, `FACTS` `2780FEFE6ADDFD0B…`.

## 5. Что осталось

- **Деплой** — по §2 этого отчёта; выполняет владелец (правило 13).
- Remote для репозитория темы — отсутствует.

---

Токены: чтений файлов — 0, правок — 6
