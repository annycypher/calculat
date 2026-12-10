# ОТЧЁТ-126 — М3, этап G4: хаб `/calculators/` и эталонный `vat` — 13/13 PASS

**Дата:** 10.12.2026
**Номер:** 126 (max на момент старта = 125).
**Прод не тронут.** Тема `calcdoc` в Local + документация.

> **СТАТУС: ГОТОВО К ПРИЁМКЕ.** Гейты G4 — **13/13 PASS** (хаб и `vat`, ширины 1440/390/320).
> Регрессии по главной: **14/14** (3c), **14/14** (3b десктоп), **9/9** (3b мобайл). Консоль чиста
> на всех шести прогонах. Новых `!important` — **0**.

---

## 1. Разведка (до правок)

| | хаб `/calculators/` | `vat` |
|---|---|---|
| Основные блоки | `.container.tool-hero`, 2× `.container.section`, `#reviews`, `#reviews-form` | `.container.tool-hero`, `.ad-slot-box.ad-top`, `.container.section.no-print` (форма), `.container.section` (SEO), `#reviews`, `#reviews-form` |
| `h1` | 32px, `#1b1c2e` (холодный) | 32px, `#1b1c2e` |
| Шрифт тела | `system-ui…` | `system-ui…` |
| Карточки | 10 `.card`, border `#e4e6f0`, r16, pad 24, icon `#eeebff` r13 | нет |
| Чипы | **36** `.chip` | **35** `.chip` |
| Форма | — | `.form-card`×2, `.field`×3, `input[number]` 52px, `select` 49px, border `#e4e6f0` |
| Пилот | не подключён (3 тега = false) | не подключён |

## 2. Что сделано

**Новый файл `assets/pilot/hub-vat.css`** (тема, ~190 строк) — вариант B для двух поверхностей:
body `#f7f4f2`, ink `#1d1b19`; `.tool-hero` → белая карточка r22; `h1`/`.section-title` — Manrope 700
ink; `.card` белый / `#ede9e4` / 16 + hover; `.card-icon` `#f3f1ff` / r10; `.chip` `#f3f1ff` /
accent / pill; `.prose` белая карточка r22; `.note`/`.calc-note` `#f7f4f2` + полоса 3px accent;
`.form-card` белая r16, поля `#ede9e4` r10 / ≥44px с accent-фокусом; `.seo-step`/`.seo-formula`/
`.seo-faq` — тёплые карточки; `.btn` pill, `.btn-primary/.btn-vio` accent; `#reviews*` белые r22;
крошки и футер muted, hover accent. Внизу — `@media ≤560` по приёмам этапа 3c.

**Загрузчик (`functions.php:753–771`) — смена механизма.** Было: угадывание по разметке
(`id="home-critical"` / `<main class="wrap">`). Стало: явный список поверхностей по пути запроса:

```php
$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
''  → home-hero.css + home-body.css + home-mobile.css
'calculators' | 'calculators/finance/vat' → hub-vat.css
иначе → return $html;   // без изменений
```

Это устраняет хрупкость F24 (пилот был привязан к HTML-маркерам) и даёт расширяемый список.
Проверено: `/` → `hero=True, hubvat=False`; `/calculators/` и `/vat` → `hubvat=True`; соседняя
категория `/calculators/finance/` → **ни одного тега**, HTTP 200.

## 3. Гейты — `node _design/pilot/check-g4.mjs 9230` → **13/13 PASS**

```
а. пилот на хабе и vat (тег на всех ширинах)          PASS
б. консоль чиста: 2 страницы × 3 ширины               PASS
в. body #f7f4f2 на обеих                              PASS
г. h1 ink #1d1b19 + Manrope                           PASS
д. .section-title Manrope                             PASS
е. хаб: .card белый / #ede9e4 / 16                    PASS
ж. хаб: .card-icon #f3f1ff / 10                        PASS
з. чипы: фон #f3f1ff, текст accent                    PASS
и. .prose белый на обеих                              PASS
к. заметка #f7f4f2 + акцент слева                     PASS
л. vat: поля формы #ede9e4 и ≥44px                    PASS
м. нет гор. скролла (390 и 320)                       PASS
н. h1 на 390 ≥ 26px (обе страницы)                    PASS
```

**Честно про свой же инструмент:** в первой версии гейт «н» был заглушкой (`true`), то есть
фиктивным PASS. Поймал при перечитывании таблицы, заменил на реальный замер `parseFloat(fontSize)`
и перепрогнал — 13/13 уже на настоящих числах. Заглушек в гейтах быть не должно.

**Регрессии:**
```
check-3c.mjs     (главная 390/320) -> 14/14 PASS
check-body.mjs   (главная 1440)    -> 14/14 PASS
check-mobile.mjs (3b инварианты)   ->  9/9  PASS
php -l functions.php               -> No syntax errors
```

## 4. Скриншоты

`_design/screens/`: `hub-g4-first-1440.png`, `hub-g4-after-1440.png` (1440×4967), `hub-g4-after-390.png`
(390×9615), `hub-g4-after-320.png` (320×11565), `vat-g4-first-1440.png`, `vat-g4-after-1440.png`
(1440×5964), `vat-g4-after-390.png` (390×10855), `vat-g4-after-320.png` (320×13689).

## 5. Открытые замечания

- **F-4-01:** список поверхностей задан путями. При появлении новых шаблонов (генераторы, конвертеры)
  список нужно расширять осознанно — иначе пилот туда не попадёт (это лучше, чем протечь случайно).
- **F-4-02:** `.chip` встречается 35–36 раз на страницу — это основная визуальная масса SEO-блоков;
  при дальнейшей работе с контентом смотреть в первую очередь на них.
- **F-4-03:** `.field input` высотой 52px и `select` 49px остались как есть на десктопе (правило
  задаёт только `min-height: 44px`), на мобильных — 44px минимум.

---

Токены: чтений файлов — 2, правок — 10
