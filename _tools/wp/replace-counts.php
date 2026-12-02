<?php
/**
 * replace-counts.php — замена жёстких чисел «N калькуляторов/генераторов/…» на шорткод
 * `[cd_counts key=…]` (Пул 3b, шаг 3 ТЗ v2.1, правило 1.12 — без wp-cli).
 *
 * Запуск в корне WP:
 *   /usr/bin/php8.2 _tools/wp/replace-counts.php                  — dry-run (по умолчанию)
 *   /usr/bin/php8.2 _tools/wp/replace-counts.php --apply           — записать (с бэкапом)
 *   /usr/bin/php8.2 _tools/wp/replace-counts.php --field=main_html — другое поле (решение владельца)
 *
 * Поле по умолчанию — `post_content`: шорткоды WP исполняет только там.
 * Метаполя (`_cd_main_html`, `_cd_body_html`) шорткодов не исполняют: `do_shortcode`
 * в плагине и теме не вызывается, поэтому для них нужен отдельный фильтр вывода.
 *
 * Правила перенесены из `_game-test/sync-counts.php` (архивирован): те же якоря,
 * та же русская плюрализация и паттерн `(?<!\d)`. `description`/`og` не затрагиваются.
 */

declare(strict_types=1);

$root = getenv('CD_WP_ROOT');
if (!is_string($root) || $root === '') {
    $root = (string) getcwd();
}
$root = rtrim($root, "/\\");

if (!is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "Нет wp-load.php в {$root}\n");
    exit(2);
}

require $root . '/wp-load.php';

if (!function_exists('calcdoc_counts')) {
    $countsFile = $root . '/counts.php';
    if (is_file($countsFile)) {
        require_once $countsFile;
    }
}
if (!function_exists('calcdoc_counts')) {
    fwrite(STDERR, "Нет counts.php — числа взять неоткуда\n");
    exit(2);
}

/* ── аргументы ── */
$argvList = isset($argv) && is_array($argv) ? $argv : array();
$apply    = in_array('--apply', $argvList, true);
$field    = 'post_content';
foreach ($argvList as $arg) {
    if (strpos((string) $arg, '--field=') === 0) {
        $field = substr((string) $arg, 8);
    }
}
$metaField = '';
if ($field !== 'post_content') {
    $metaField = '_cd_' . $field;      /* main_html|body_html → _cd_main_html|_cd_body_html */
}

$counts = calcdoc_counts();

/* ── формы слов и правила (порт sync-counts.php) ── */
const RC_CALC = array('калькулятор', 'калькулятора', 'калькуляторов');
const RC_GEN  = array('генератор', 'генератора', 'генераторов');
const RC_CONV = array('конвертер', 'конвертера', 'конвертеров');
const RC_TOOL = array('инструмент', 'инструмента', 'инструментов');
const RC_TPL  = array('шаблон', 'шаблона', 'шаблонов');

/** Русская форма по числу. */
function rc_form(int $n, array $forms): string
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

/** Правило «якорь + число + слово»: заменяем на якорь + шорткод + слово. */
function rc_noun(string $prefix, string $word, string $key, array $forms, string $label, bool $required = false): array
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
function rc_raw(string $pattern, string $key, string $label, bool $required = false): array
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

/** Применить правила к тексту; вернуть текст и журнал. */
function rc_run(string $text, array $rules, array &$log, array &$warn, string $where): string
{
    foreach ($rules as $rule) {
        $hits = 0;
        $text = (string) preg_replace_callback(
            $rule['re'],
            function (array $m) use ($rule, &$hits, &$log, $where): string {
                $hits++;
                $old = (string) $m[0];
                $shortcode = '[cd_counts key="' . $rule['key'] . '"]';
                if ($rule['kind'] === 'noun') {
                    $new = (string) $m[1] . $shortcode . (string) $m[2];
                } else {
                    $new = $shortcode . (string) ($m[2] ?? '');
                }
                if ($new !== $old) {
                    $log[] = $where . ': «' . trim($old) . '» → «' . trim($new) . '»';
                }
                return $new;
            },
            $text,
            -1,
            $count
        );
        if ($rule['required'] && $hits === 0) {
            $warn[] = $where . ': не найден якорь — ' . $rule['label'];
        }
    }
    return $text;
}


/* ── цели и правила по страницам ── */

$targets = array(
    'cd-archive-home'         => array(
        'label' => '/',
        'rules' => array(
            rc_noun('<td>Финансы и налоги</td><td>', ' калькулятор\w*', 'calculators_finance', RC_CALC, 'таблица: Финансы и налоги', true),
            rc_noun('<td>Стройка и ремонт</td><td>', ' калькулятор\w*', 'calculators_construction', RC_CALC, 'таблица: Стройка и ремонт', true),
            rc_noun('<td>Документы</td><td>', ' генератор\w*', 'generators', RC_GEN, 'таблица: Документы', true),
            rc_noun('<td>Авто</td><td>', ' калькулятор\w*', 'calculators_auto', RC_CALC, 'таблица: Авто', true),
            rc_noun('<td>Инженерные расчёты</td><td>', ' калькулятор\w*', 'calculators_engineering', RC_CALC, 'таблица: Инженерные расчёты', true),
            rc_noun('<td>Конвертеры</td><td>', ' инструмент\w*', 'converters', RC_TOOL, 'таблица: Конвертеры', true),
            rc_noun('(?<!<td>)', ' калькулятор\w*', 'calculators', RC_CALC, 'общее число калькуляторов'),
            rc_noun('(?<!<td>)', ' генератор\w*', 'generators', RC_GEN, 'общее число генераторов'),
            rc_noun('(?<!<td>)', ' конвертер\w*', 'converters', RC_CONV, 'общее число конвертеров'),
        ),
    ),
    'cd-archive-tool-archive' => array(
        'label' => '/calculators/',
        'rules' => array(
            rc_noun('Доступно ', ' инструмент\w*', 'calculators', RC_TOOL, 'FAQ: «Доступно N инструментов»', true),
            rc_raw('~(\d+)( в разделе «Финансы и налоги»)~u', 'calculators_finance', 'FAQ: в разделе «Финансы и налоги»', true),
            rc_raw('~(\d+)( в разделе «Стройка и ремонт»)~u', 'calculators_construction', 'FAQ: в разделе «Стройка и ремонт»', true),
            rc_raw('~(\d+)( автомобильны\w*)~u', 'calculators_auto', 'FAQ: автомобильных'),
            rc_raw('~(\d+)( инженерны\w*)~u', 'calculators_engineering', 'FAQ: инженерных'),
        ),
    ),
    'about'                   => array(
        'label' => '/about/',
        'rules' => array(
            rc_noun('(?<!<td>)', ' калькулятор\w*', 'calculators', RC_CALC, 'о проекте: калькуляторы', true),
        ),
    ),
);

/* ── прогон ── */

echo "== replace-counts ==\n";
echo 'поле: ' . $field . ($metaField !== '' ? ' (мета ' . $metaField . ')' : '') . "\n";
echo 'режим: ' . ($apply ? 'ЗАПИСЬ' : 'dry-run') . "\n";
echo 'числа counts.php: calc=' . (int) $counts['calculators']
   . ' conv=' . (int) $counts['converters']
   . ' gen=' . (int) $counts['generators']
   . ' tools=' . (int) $counts['tools'] . "\n";

$log     = array();
$warn    = array();
$checked = 0;
$changed = 0;
$backup  = array();

foreach ($targets as $slug => $cfg) {
    $found = get_posts(array(
        'name'           => $slug,
        'post_type'      => 'page',
        'post_status'    => array('draft', 'publish', 'pending', 'private'),
        'posts_per_page' => 1,
    ));
    $page = $found ? $found[0] : null;
    if (!$page instanceof WP_Post) {
        $warn[] = $cfg['label'] . ': страница ' . $slug . ' не найдена';
        continue;
    }

    $old = $metaField === ''
        ? (string) $page->post_content
        : (string) get_post_meta($page->ID, $metaField, true);

    $checked++;
    if ($old === '') {
        echo $cfg['label'] . ' (#' . $page->ID . '): пусто — заменять нечего' . "\n";
        continue;
    }

    $new = rc_run($old, $cfg['rules'], $log, $warn, $cfg['label']);

    if ($new === $old) {
        echo $cfg['label'] . ' (#' . $page->ID . '): без изменений' . "\n";
        continue;
    }

    $changed++;
    echo $cfg['label'] . ' (#' . $page->ID . '): замены есть' . ($apply ? '' : ' (dry-run)') . "\n";

    if (!$apply) {
        continue;
    }

    $backup[$cfg['label']] = array('id' => $page->ID, 'old' => $old);

    if ($metaField === '') {
        $res = wp_update_post(array('ID' => $page->ID, 'post_content' => $new), true);
        if (is_wp_error($res)) {
            $warn[] = $cfg['label'] . ': ошибка записи — ' . $res->get_error_message();
            $changed--;
        }
    } else {
        $ok = update_post_meta($page->ID, $metaField, $new);
        if ($ok === false) {
            $warn[] = $cfg['label'] . ': ошибка записи меты';
            $changed--;
        }
    }
}

if ($apply && $backup !== array()) {
    $dir = $root . '/_backup/wp';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = $dir . '/pool3b-replace-counts-' . date('Ymd-His') . '.json';
    $json = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json !== false) {
        file_put_contents($file, $json . "\n");
        echo 'бэкап: ' . str_replace($root, '', $file) . "\n";
    }
}

foreach ($log as $line) {
    echo '  ' . $line . "\n";
}
echo 'проверено страниц: ' . $checked . ', изменено: ' . $changed . ', замен: ' . count($log) . "\n";

if ($warn) {
    echo "ВНИМАНИЕ:\n";
    foreach ($warn as $w) {
        echo '  ' . $w . "\n";
    }
}

exit($warn ? 1 : 0);
