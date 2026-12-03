# ОТЧЁТ-108 — установка навыка design-taste-frontend (Taste Skill) в Cline

**Дата:** 03.12.2026 · **Задача:** ТЗ-М2 · **Классификация:** микрозадача окружения (не пул; мораторий на пулы не задет)
**Затронуто:** только среда Cline. Сайт, WordPress, CSS/JS, прод — не тронуты. Деплоя нет (правило 13).

**Нумерация:** номер ТЗ-М2 (103) устарел, применено правило max+1. На момент проверки max = 106 (`_reports\ОТЧЁТ-106-pool3b.md`), `ОТЧЁТ-103-pool2.md` уже был занят; пока шла работа, параллельная сессия заняла 107 (`_reports\ОТЧЁТ-107-tz-v2.3.md`, коммит `e350ec2`), поэтому итоговый номер этого отчёта — **108**. Расхождения фиксируются здесь, а не молча.

---

## 0. Предохранители (до установки)

| Пункт | Факт |
|---|---|
| 0.1 Корень проекта | `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs` — `.git` есть, `calc_docs` на месте; ветка `main`, remote `origin https://github.com/annycypher/calculat.git`, HEAD `ee83ec8` = `origin/main` |
| 0.2 Baseline `git status --porcelain` | **пусто, 0 строк → CLEAN** (SKIP-0.2 не применялся) |
| 0.3 Версии | Node **v24.20.0**, npm **11.19.0** (`npx` → `C:\Program Files\nodejs\npx.ps1`) |
| 0.4 Источник | `https://github.com/Leonxlnx/taste-skill` доступен: MIT, официальный; в репозитории ровно один навык (`skills/taste-skill/SKILL.md`, frontmatter `name: design-taste-frontend`). Другие источники не использовались |
| CLI | npm-пакет `skills` (vercel-labs) **1.10.0**, `engines.node >= 22.20` — выполнено. Флаги проверены через `npx skills@1.10.0 add --help`: `-s/--skill`, `-a/--agent`, `-y/--yes`, `--copy`, `-g/--global` |

Baseline до установки:

```text
$ git status --porcelain
(пусто — рабочее дерево чистое)
```

---

## 1. Установка

```powershell
cd C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs
npx --yes skills@1.10.0 add https://github.com/Leonxlnx/taste-skill `
  --skill design-taste-frontend -a cline --copy -y --json
```

Почему именно так:

* `--yes` у `npx` — автоподтверждение пакета `skills` (в системе `npm config get yes` = `null`, а терминал неинтерактивный; это и есть «Ok to proceed? y» из п.1.3);
* `--copy` — чтобы в проекте лежали реальные файлы, а не симлинки (на Windows симлинки требуют dev-mode/админа и мусорят в git);
* `-a cline` — агент задан флагом, **уровень установки проектный** (`scope: project`), флаг `-g` не использовался;
* поставлен **только** `design-taste-frontend`; `taste-skill-classics`, `imagegen-skills` и прочие не ставились (в этом репозитории других навыков и нет).

Ответ установщика:

```json
[
  {
    "name": "design-taste-frontend",
    "status": "installed",
    "source": "Leonxlnx/taste-skill",
    "hash": "b10eab0a9684cd09cf34c31ef04a3bf530a5f4404422f9c520d42372d670c7fc",
    "path": "C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\.agents\\skills\\design-taste-frontend",
    "scope": "project",
    "agents": ["Cline"],
    "mode": "copy",
    "security": null
  }
]
```

`skills-lock.json` (в корне проекта) записал: `commit 952435f63acece7d2fcb4b4d3c1786c1c43603e0`, `computedHash b10eab0a…`, `installMode copy`, `skillPath skills/taste-skill/SKILL.md`, `source Leonxlnx/taste-skill`, `version 2`.

---

## 2. Инспекция результата

`git status --porcelain -uall` после установки — **3263 записи**, все в разрешённых путях:

| Путь | Файлов |
|---|---|
| `.agents/skills/design-taste-frontend/**` | 1631 |
| `.cline/skills/design-taste-frontend/**` | 1631 |
| `skills-lock.json` | 1 |
| **вне разрешённых путей** | **0** |

* `.gitignore` установщик **не менял** (в файле нет упоминаний `.cline`, `.agents`, `skills`, `lock`).
* Код сайта, CSS, `wp-*`, `package.json` — не создавались и не менялись. Откат (п.2.3) не потребовался.
* Объём: 35,03 МБ на каталог (итого ~70 МБ новых файлов в git — см. «риски»).

Структура навыка (одинакова в обоих каталогах):

| Элемент | Файлов |
|---|---|
| `assets/` | 1594 |
| `references/` | 22 |
| `scripts/` | 12 |
| `library/` | 2 |
| `SKILL.md` | 1 |

Полный список всех 3263 путей — приложение **`_reports\ОТЧЁТ-108-files.txt`** (вывод `git status --porcelain -uall`, UTF-8 без BOM).

### SKILL.md — frontmatter (только прочитан, навык не выполнялся)

```yaml
name: design-taste-frontend
description: >-
  tasteskill 2.5.1, the anti-slop frontend skill. Builds professional company websites at the level
  of figma.com and x.ai: plain copy in a voice of its own, one system, one section per screen,
  equal edges, real photographs and real product UI …, a hero entrance and one or two dealt
  moments on every page, shader effects and scenes only on tech, gaming and software pages, quiet
  micro-interactions, and a checker and finish gate that enforce it in a real browser. Use this
  whenever you build, design, redesign, restyle, polish or review a landing page, company,
  product, shop, cafe, hotel, studio, SaaS, AI, developer-tool or game site … or when the user says
  a page looks generic, templated or "AI-made".
hooks:
  Stop:
    - hooks:
        - type: command
          command: 'for f in …/scripts/gate.mjs; do … exec node "$f" --hook claude …'   # POSIX shell
          timeout: 600
```

Версия — **2.5.1** (отдельного поля `version:` нет; версия указана в первой строке `description`, совпадает с README/CHANGELOG upstream).

### 3–5 ключевых требований из тела

1. **House rules (9 правил) главнее всего остального в навыке**, в т.ч.: под изображением/рендером/визуалом **никакой подписи** (кредиты лицензий — одной строкой в подвале).
2. **Одна секция — один экран:** герой один на первом экране, каждая секция высотой ровно один-два экрана при 1440×900, заголовок следующей секции не «подглядывает».
3. **Равные левый и правый края контента**; каждый визуал реально отрисовывается (не пустое поле) на 1440/1024/768/390.
4. **Слой hover-микроанимаций:** карточка-ссылка поднимается на 2px, фото зумится 1.02–1.03 в рамке, кнопки «шагают» при hover и «нажимаются» при клике; **никакого tilt, карусельной анимации, таймерных табов**.
5. **Шейдеры/сцены — только для tech/gaming/software**; кафе, пекарня, гостевой дом, магазин получают фотографии и плоский цвет. Раздел «Never»: violet/lavender в дизайне страницы, выдуманные отзывы и цифры, «fade-in на скролл», правка файлов самого набора (`assets/`, `scripts/`) ради прохождения проверок.

### Требования к окружению (пригодятся при редизайне, не сейчас)

* **Node 22+** (CLI установщика — `>= 22.20`; фактически v24.20.0 — ок);
* **Chrome / Edge / Chromium** — проверка страницы (`gate.mjs`, `shoot.mjs`, `perf.mjs`) идёт в реальном браузере;
* `ffmpeg` — **опционально** (WebP-фотографии и мобильный кроп);
* навык ничего не устанавливает, API-ключей не требует; сеть — только для доп. фото/шрифтов/иконок.

> **Навык не активирован и не применялся** — ни инструкции `SKILL.md`, ни `scripts/*.mjs` не исполнялись. Установка ≠ применение.

---

## 3. Проверка обнаружения Cline

**Фактическое расположение (два каталога, оба в git):**

| Каталог | Роль | SKILL.md |
|---|---|---|
| `.agents/skills/design-taste-frontend/` | канонический путь установщика `skills` для агента `cline` (нейтральный `.agents/skills`), рядом с `skills-lock.json` | `…\calc_docs\.agents\skills\design-taste-frontend\SKILL.md` |
| `.cline/skills/design-taste-frontend/` | родной каталог Cline по `docs.cline.bot/features/skills` (`.cline/skills/` в воркспейсе, `~/.cline/skills/` глобально) — **его читает IDE** | `…\calc_docs\.cline\skills\design-taste-frontend\SKILL.md` |

* Установщик положил навык в `.agents/skills/` (не в `.claude/skills/`); по решению ревизора сделан дубль в `.cline/skills/` — без правок содержимого.
* `name:` = имя папки = `design-taste-frontend` (kebab-case) — в обоих каталогах.
* Копии идентичны: `SHA256(SKILL.md)` = `DFD1190ACB78995C35294BC8BDD36AA14CE54AEE9B0707CE9D6D12524209721F` в `.cline` и в `.agents`.
* Оба каталога руками не редактируются (этого же требует сам навык).

**Способы проверки:**

1. **CLI (выполнено):** `npx skills@1.10.0 list --json` → навык виден как `tracked`, `scope: project`, `agents: ["Cline","Codex","Cursor","GitHub Copilot"]`.
2. **UI Cline (проверка владельца, шаги):** панель Cline → иконка «весов» (scale) слева от селектора модели → вкладка **Skills** → в списке должен быть `design-taste-frontend`. **URL для этого не существует** — это интерфейс IDE, поэтому вместо ссылки даю путь к файлу: `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\.cline\skills\design-taste-frontend\SKILL.md`.
3. **Слэш-вызов:** в поле чата набрать `/` → в подсказках появится `/design-taste-frontend`.

**Предупреждение (не блокер):** в frontmatter есть `hooks: Stop:` с POSIX-shell-командой (`for f in …; do … done`). На Windows этот хук, скорее всего, не сработает — проверка страницы при редизайне просто не запустится автоматически (её можно вызвать руками: `node scripts/gate.mjs`). Требуется запись в `FACTS.md` после приёмки.

---

## 4. Фиксация

* `chore: add design-taste-frontend skill for Cline` — `.agents/`, `.cline/`, `skills-lock.json`;
* `reports: ОТЧЁТ-107 установка навыка design-taste-frontend в Cline` — `_reports\ОТЧЁТ-107-taste-skill.md`, `_reports\ОТЧЁТ-107-files.txt` (созданы под номером 107);
* `reports: ОТЧЁТ-108 - перенумерация отчёта (107 занят параллельной сессией)` — `git mv` в `_reports\ОТЧЁТ-108-taste-skill.md` и `_reports\ОТЧЁТ-108-files.txt` (номер 107 заняла параллельная сессия — правило 4, номера не повторяются);
* push в `origin main` — штатный канал репозитория (как отчёты), **деплоем не является**; на прод ничего не заливалось, прод/WP/CSS не тронуты (правило 13 соблюдено).

Итоговый `git status --porcelain` — см. раздел 5а (после коммита рабочее дерево чистое).

### 5а. Git: baseline и итог

```text
ДО установки:
$ git status --porcelain
(пусто — CLEAN)

ПОСЛЕ установки (до коммита), сводка `git status --porcelain -uall`:
?? .agents/skills/design-taste-frontend/…   1631 файл
?? .cline/skills/design-taste-frontend/…    1631 файл
?? skills-lock.json                            1 файл
всего 3263; вне разрешённых путей — 0

КОММИТ ФАЙЛОВ ОКРУЖЕНИЯ:
$ git add .agents .cline skills-lock.json
staged: 3263
$ git commit -m "chore: add design-taste-frontend skill for Cline"
e7f8784 chore: add design-taste-frontend skill for Cline
14942a8 reports: ОТЧЁТ-107 установка навыка design-taste-frontend в Cline
00d3cde reports: ОТЧЁТ-107 — уточнение базы коммитов (e350ec2 из параллельной сессии)
dc55428 reports: ОТЧЁТ-108 - перенумерация отчёта (107 занят параллельной сессией)
```

Примечание git: `skills-lock.json` — LF в репозитории, CRLF в рабочей копии (обычное поведение autocrlf, содержимое не менялось).

**База коммитов:** baseline снят на `ee83ec8`; к моменту коммита в `main` уже был посторонний коммит `e350ec2` («ТЗ v2.3: закрытый список правок…», не мой — появился в параллельной сессии). Мои коммиты легли поверх: `e7f8784` → `14942a8`, push fast-forward `e350ec2..14942a8`, затем `14942a8..00d3cde` и `00d3cde..dc55428` (`main -> main`). Конфликтов нет, мои коммиты затронули только `.agents/`, `.cline/`, `skills-lock.json`, `_reports/ОТЧЁТ-108-*`.

---

## 5. Ответы на 4 обязательных вопроса

1. **Установлен ли навык и его версия?** — Да. `design-taste-frontend`, версия **2.5.1** (из `description` в frontmatter: «tasteskill 2.5.1»), upstream-коммит `952435f63acece7d2fcb4b4d3c1786c1c43603e0`, hash содержимого `b10eab0a9684cd09cf34c31ef04a3bf530a5f4404422f9c520d42372d670c7fc`.
2. **Точный путь SKILL.md?** — канонический для чтения IDE: `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\.cline\skills\design-taste-frontend\SKILL.md`; служебная копия установщика: `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\.agents\skills\design-taste-frontend\SKILL.md`.
3. **Видит ли его Cline?** — Да, по трём признакам: файл лежит по документированному пути Cline (`.cline/skills/…`), `name` совпадает с именем папки, CLI `skills list` отмечает навык как `tracked` для агента Cline. Финальное подтверждение владельцем — меню Skills панели Cline (иконка «весов» → вкладка **Skills**) и слэш-вызов.
4. **Как вызывать для редизайна CalcDoc?** — либо **авто-матч по description** (упоминание редизайна/лендинга/«страница выглядит шаблонной, как из-под ИИ» активирует навык), либо **явно**: набрать `/` в чате → `/design-taste-frontend`. Для CalcDoc предпочтителен явный вызов — редизайн начинается с конкретной страницы.

---

## 6. Риски и что осталось

* **~70 МБ в git** (два каталога по 35 МБ). Если Cline надёжно читает `.agents/skills/`, дубль `.cline/skills/` можно убрать отдельным шагом — решение владельца.
* **hooks: Stop** — POSIX-команда, на Windows вероятно не работает (см. раздел 3); после приёмки — строка в `FACTS.md`.
* Навык **не активировать** до отдельного ТЗ на редизайн; при первом применении понадобятся Chrome/Edge/Chromium и Node 22+ (есть: v24.20.0).
* Репозиторий не затронут: ни одного файла сайта, CSS, JS, `wp-*`, `package.json` в коммите нет.

Токены: чтений файлов — 4 (PROGRESS.md, .clinerules, .gitignore, SKILL.md), правок — 2 (этот отчёт + приложение со списком файлов).
