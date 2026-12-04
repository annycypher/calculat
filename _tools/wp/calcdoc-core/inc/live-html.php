<?php
/**
 * inc/live-html.php — живые числа каталога на лету (пул 3b, шаг 3, ТЗ v2.3, вариант A).
 *
 * Механизм (v2.3): меты НЕ правятся. Фильтр вывода при рендере main-HTML прогоняет
 * содержимое через do_shortcode() и подставляет живые числа тем же модулем счётчиков,
 * что и шорткод `[cd_counts]` (inc/counts.php).
 *
 * Целевой путь на проде: `wp-content/plugins/calcdoc-core/inc/live-html.php`.
 * Включение фильтра (живой рендер) — ТОЛЬКО по «го» владельца (§1.11б):
 *   в calcdoc-core.php добавить  require_once CALCDOC_CORE_DIR . '/inc/live-html.php';
 *   и раскомментировать add_filter() внизу этого файла.
 * До «го» файл может находиться в репозитории и подключаться скриптами dry-run —
 * на рендер он не влияет, пока add_filter() не раскомментирован.
 *
 * Словарь якорей и русская плюрализация — порт из `_game-test/sync-counts.php`
 * и `_tools/wp/replace-counts.php` (паттерн `(?<!\d)`, правило `about`).
 * `description`/`og` (мета `_cd_head_html`) не затрагиваются.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/* ── формы слов ── */

const CALCDOC_LIVE_CALC = array('калькулятор', 'калькулятора', 'калькуляторов');
const CALCDOC_LIVE_GEN  = array('генератор', 'генератора', 'генераторов');
const CALCDOC_LIVE_CONV = array('конвертер', 'конвертера', 'конвертеров');
const CALCDOC_LIVE_TOOL = array('инструмент', 'инструмента', 'инструментов');

/** Русская форма слова по числу: 1 калькулятор, 34 калькулятора, 21 калькулятор. */
function calcdoc_live_form(int $n, array $forms): string
{
    $n10  = $n % 10;
    $n100 = $n % 100;
    if ($n10 === 1 && $n100 !== 11) {
        return $forms[0];
    }
    if ($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) {
        return $forms[1];
    }
    return $forms[2];
}

/* ── правила (тот же словарь якорей, что в replace-counts.php / sync-counts.php) ── */

/** Правило «якорь + число + слово»: число заменяется на живое, слово пересчитывается. */
function calcdoc_live_noun(string $prefix, string $word, string $key, array $forms, string $label, bool $required = false): array
{
    return array(
        're'       => '~(' . $prefix . '(?<!\d))\d+(' . $word . ')~u',
        'kind'     => 'noun',
        'key'      => $key,
        'forms'    => $forms,
        'label'    => $label,
        'required' => $required,
    );
}

/** Правило «только число перед неизменяемым хвостом». */
function calcdoc_live_raw(string $pattern, string $key, string $label, bool $required = false): array
{
    return array(
        're'       => $pattern,
        'kind'     => 'raw',
        'key'      => $key,
        'forms'    => array(),
        'label'    => $label,
        'required' => $required,
    );
}

/* ── словарь правил по страницам ── */

/**
 * Правила по ключу страницы. Ключи: home (главная), hub (/calculators/), about (/about/).
 * Для страниц инструментов (и прочих) — только «общее число» (fallback).
 */
function calcdoc_live_rules(): array
{
    return array(
        'home'  => array(
            'label' => '/',
            'rules' => array(
                calcdoc_live_noun('<td>Финансы и налоги</td><td>', ' калькулятор\w*', 'calculators_finance', CALCDOC_LIVE_CALC, 'таблица: Финансы и налоги', true),
                calcdoc_live_noun('<td>Стройка и ремонт</td><td>', ' калькулятор\w*', 'calculators_construction', CALCDOC_LIVE_CALC, 'таблица: Стройка и ремонт', true),
                calcdoc_live_noun('<td>Документы</td><td>', ' генератор\w*', 'generators', CALCDOC_LIVE_GEN, 'таблица: Документы', true),
                calcdoc_live_noun('<td>Авто</td><td>', ' калькулятор\w*', 'calculators_auto', CALCDOC_LIVE_CALC, 'таблица: Авто', true),
                calcdoc_live_noun('<td>Инженерные расчёты</td><td>', ' калькулятор\w*', 'calculators_engineering', CALCDOC_LIVE_CALC, 'таблица: Инженерные расчёты', true),
                calcdoc_live_noun('<td>Конвертеры</td><td>', ' инструмент\w*', 'converters', CALCDOC_LIVE_TOOL, 'таблица: Конвертеры', true),
            ),
        ),
        'hub'   => array(
            'label' => '/calculators/',
            'rules' => array(
                calcdoc_live_noun('Доступно ', ' инструмент\w*', 'calculators', CALCDOC_LIVE_TOOL, 'FAQ: «Доступно N инструментов»', true),
                calcdoc_live_raw('~(\d+)( в разделе «Финансы и налоги»)~u', 'calculators_finance', 'FAQ: в разделе «Финансы и налоги»', true),
                calcdoc_live_raw('~(\d+)( в разделе «Стройка и ремонт»)~u', 'calculators_construction', 'FAQ: в разделе «Стройка и ремонт»', true),
                calcdoc_live_raw('~(\d+)( автомобильны\w*)~u', 'calculators_auto', 'FAQ: автомобильных'),
                calcdoc_live_raw('~(\d+)( инженерны\w*)~u', 'calculators_engineering', 'FAQ: инженерных'),
            ),
        ),
        'about' => array(
            'label' => '/about/',
            'rules' => array(
                calcdoc_live_noun('(?<!<td>)', ' калькулятор\w*', 'calculators', CALCDOC_LIVE_CALC, 'о проекте: калькуляторы', true),
            ),
        ),
    );
}

/** Общие правила (главная, «вне <td>»): применяются, если нет специфичного ключа. */
function calcdoc_live_general_rules(): array
{
    return array(
        calcdoc_live_noun('(?<!<td>)', ' калькулятор\w*', 'calculators', CALCDOC_LIVE_CALC, 'общее число калькуляторов'),
        calcdoc_live_noun('(?<!<td>)', ' генератор\w*', 'generators', CALCDOC_LIVE_GEN, 'общее число генераторов'),
        calcdoc_live_noun('(?<!<td>)', ' конвертер\w*', 'converters', CALCDOC_LIVE_CONV, 'общее число конвертеров'),
    );
}

/** Числа модуля счётчиков: calcdoc_counts_data() (кеш/транзиент) либо расчёт. */
function calcdoc_live_counts(): array
{
    if (function_exists('calcdoc_counts_data')) {
        return calcdoc_counts_data();
    }
    if (function_exists('calcdoc_counts_calc')) {
        return calcdoc_counts_calc();
    }
    return array(
        'calculators' => 0, 'calculators_finance' => 0, 'calculators_construction' => 0,
        'calculators_auto' => 0, 'calculators_engineering' => 0, 'generators' => 0,
        'converters' => 0, 'games' => 0, 'tools' => 0, 'total' => 0,
    );
}

/**
 * Прогнать правила по тексту. $page — ключ страницы ('home'|'hub'|'about'|'').
 * $log — журнал «не найден якорь». Числа берутся из переданного массива.
 */
function calcdoc_live_run(string $text, array $counts, array &$log, string $page = ''): string
{
    $all  = calcdoc_live_rules();
    $list = isset($all[$page]) ? $all[$page]['rules'] : array();

    if ($page === '' || $page === 'home') {
        $list = array_merge($list, calcdoc_live_general_rules());
    }

    foreach ($list as $rule) {
        $hits = 0;
        $text = (string) preg_replace_callback(
            $rule['re'],
            function (array $m) use ($rule, $counts, &$hits, &$log): string {
                $hits++;
                $n = (int) ($counts[$rule['key']] ?? 0);
                if ($rule['kind'] === 'noun') {
                    $new = (string) $m[1] . $n . ' ' . calcdoc_live_form($n, $rule['forms']);
                } else {
                    $new = (string) $n . (string) ($m[2] ?? '');
                }
                if ($new !== (string) $m[0]) {
                    $log[] = $rule['label'] . ': «' . trim((string) $m[0]) . '» → «' . trim($new) . '»';
                }
                return $new;
            },
            $text,
            -1,
            $countAll
        );
        if ($rule['required'] && $hits === 0) {
            $log[] = $rule['label'] . ': не найден якорь';
        }
    }

    return $text;
}

/**
 * Фильтр живых чисел для рендера main-HTML: do_shortcode() + замена чисел.
 * $page — ключ страницы (по умолчанию '' — только общие правила).
 */
function calcdoc_live_html(string $html, string $page = '', array $counts = array()): string
{
    if ($counts === array()) {
        $counts = calcdoc_live_counts();
    }

    $html = do_shortcode($html);

    $log = array();
    return calcdoc_live_run($html, $counts, $log, $page);
}

/* Включение фильтра (живой рендер) — ТОЛЬКО по «го» владельца (§1.11б):
   раскомментировать после «го». До «го» на рендер не влияет.
   Ключи страниц (calcdoc_shell_current): raw:home — главная, raw:tool_archive —
   /calculators/, post:112 — /about/, post:566 — страница-дубль хаба. */
// add_filter('calcdoc_body_html', static function (string $body, string $key): string {
//     $page = '';
//     if ($key === 'raw:home') { $page = 'home'; }
//     elseif ($key === 'raw:tool_archive' || $key === 'post:566') { $page = 'hub'; }
//     elseif ($key === 'post:112') { $page = 'about'; }
//     return calcdoc_live_html($body, $page);
// }, 20, 2);

