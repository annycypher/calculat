<?php
/* sync-counts.php — числа инструментов в текстах = данным counts.php (Пул 1 ТЗ внедрения v2, v1.1).

   Зачем: числа «29 калькуляторов / 7 генераторов / 8 конвертеров» вшиты в HTML и в content/meta.json.
   После каждого пула с новыми страницами их пересчитывает этот скрипт — один запуск, без шаблонизатора.

   Как:
     • числа берутся только из counts.php (единый источник), формы слов — русская плюрализация;
     • замены идут по якорям (<td>Финансы и налоги</td><td>…, <title>Калькуляторы онлайн — …),
       поэтому строки таблицы «16/6/4/3 калькуляторов» не схлопываются в общее число;
     • общие правила (калькулятор/генератор/конвертер/инструмент/шаблон) пропускают ячейки <td>,
       которые уже обработаны якорями;
     • content/meta.json правится только в четырёх известных записях (/, /calculators/, /generators/);
     • если файл не изменился — он не перезаписывается (приёмка: «пустой diff»).

   Запуск из корня проекта:  php _game-test\sync-counts.php
   Флаг --dry-run — показать замены, ничего не писать.
   PHP 8.2.
*/

declare(strict_types=1);

$scRoot = dirname(__DIR__);
require_once $scRoot . '/counts.php';
require_once $scRoot . '/admin-panel-x7k2/inc/config.php';

ini_set('display_errors', '1');
error_reporting(E_ALL);

$scCounts = calcdoc_counts();
$scDry    = in_array('--dry-run', (isset($argv) && is_array($argv) ? $argv : array()), true);

const SC_CALC    = array('калькулятор', 'калькулятора', 'калькуляторов');
const SC_GEN     = array('генератор', 'генератора', 'генераторов');
const SC_CONV    = array('конвертер', 'конвертера', 'конвертеров');
const SC_TOOL    = array('инструмент', 'инструмента', 'инструментов');
const SC_TPL     = array('шаблон', 'шаблона', 'шаблонов');

/** Русская форма слова по числу: 1 калькулятор, 34 калькулятора, 21 калькулятор. */
function sc_form(int $n, array $forms): string
{
    $n10  = $n % 10;
    $n100 = $n % 100;
    if ($n10 === 1 && $n100 !== 11) { return $forms[0]; }
    if ($n10 >= 2 && $n10 <= 4 && ($n100 < 12 || $n100 > 14)) { return $forms[1]; }
    return $forms[2];
}

/** Правило «число + существительное»: группа 1 — префикс, группа 2 — слово с пробелом. */
function sc_noun(string $prefix, string $word, int $value, array $forms, string $label, bool $required = false): array
{
    return array(
        're'       => '~(' . $prefix . '(?<!\d))\d+(' . $word . ')~u',
        'kind'     => 'noun',
        'value'    => $value,
        'forms'    => $forms,
        'label'    => $label,
        'required' => $required,
    );
}

/** Правило «только число»: группа 1 — цифры, группа 2 — неизменяемый хвост. */
function sc_raw(string $pattern, int $value, string $label, bool $required = false): array
{
    return array(
        're'       => $pattern,
        'kind'     => 'raw',
        'value'    => $value,
        'forms'    => array(),
        'label'    => $label,
        'required' => $required,
    );
}

/** Применить список правил к тексту; вернуть текст и журнал замен. */
function sc_run(string $text, array $rules, array &$log, array &$warn, string $where): string
{
    foreach ($rules as $rule) {
        $hits = 0;
        $text = (string)preg_replace_callback($rule['re'], function (array $m) use ($rule, &$hits, &$log, $where) {
            $hits++;
            $n   = (int)$rule['value'];
            $old = (string)$m[0];
            if ($rule['kind'] === 'noun') {
                $new = (string)$m[1] . $n . ' ' . sc_form($n, (array)$rule['forms']);
            } else {
                $new = $n . (string)($m[2] ?? '');
            }
            if ($new !== $old) { $log[] = $where . ': «' . $old . '» → «' . $new . '»'; }
            return $new;
        }, $text, -1, $count);
        if ($rule['required'] && $hits === 0) {
            $warn[] = $where . ': не найден якорь — ' . $rule['label'];
        }
    }
    return $text;
}

/* Библиотечный режим: подключаем только функции (для контрольных примеров, см. отчёт). */
if (defined('SC_LIB_ONLY')) { return; }

/* ─────────────────────────── правила по файлам ─────────────────────────── */

$scFiles = array();

/* Главная: строки таблицы «Что в каком разделе» — первыми, по якорю <td>. */
$scFiles[$scRoot . '/index.html'] = array(
    sc_noun('<td>Финансы и налоги</td><td>', ' калькулятор\w*', (int)$scCounts['calculators_finance'], SC_CALC, 'таблица: Финансы и налоги', true),
    sc_noun('<td>Стройка и ремонт</td><td>', ' калькулятор\w*', (int)$scCounts['calculators_construction'], SC_CALC, 'таблица: Стройка и ремонт', true),
    sc_noun('<td>Документы</td><td>', ' генератор\w*', (int)$scCounts['generators'], SC_GEN, 'таблица: Документы', true),
    sc_noun('<td>Авто</td><td>', ' калькулятор\w*', (int)$scCounts['calculators_auto'], SC_CALC, 'таблица: Авто', true),
    sc_noun('<td>Инженерные расчёты</td><td>', ' калькулятор\w*', (int)$scCounts['calculators_engineering'], SC_CALC, 'таблица: Инженерные расчёты', true),
    sc_noun('<td>Конвертеры</td><td>', ' инструмент\w*', (int)$scCounts['converters'], SC_TOOL, 'таблица: Конвертеры', true),
    /* Общие числа: ячейки <td> уже обработаны якорями выше — их пропускаем. */
    sc_noun('(?<!<td>)', ' калькулятор\w*', (int)$scCounts['calculators'], SC_CALC, 'общее число калькуляторов'),
    sc_noun('(?<!<td>)', ' генератор\w*', (int)$scCounts['generators'], SC_GEN, 'общее число генераторов'),
    sc_noun('(?<!<td>)', ' конвертер\w*', (int)$scCounts['converters'], SC_CONV, 'общее число конвертеров'),
);

/* О проекте. */
$scFiles[$scRoot . '/about/index.html'] = array(
    sc_noun('(?<!<td>)', ' калькулятор\w*', (int)$scCounts['calculators'], SC_CALC, 'о проекте: калькуляторы', true),
);

/* Хаб калькуляторов: title/og:title («N инструментов»), description, FAQ в двух местах. */
$scFiles[$scRoot . '/calculators/index.html'] = array(
    sc_noun('Калькуляторы онлайн — ', ' инструмент\w*', (int)$scCounts['calculators'], SC_TOOL, 'title и og:title: N инструментов', true),
    sc_noun('name="description" content="', ' калькулятор\w*', (int)$scCounts['calculators'], SC_CALC, 'description: N калькуляторов', true),
    sc_noun('Доступно ', ' инструмент\w*', (int)$scCounts['calculators'], SC_TOOL, 'FAQ: «Доступно N инструментов»', true),
    sc_raw('~(\d+)( в разделе «Финансы и налоги»)~u', (int)$scCounts['calculators_finance'], 'FAQ: в разделе «Финансы и налоги»', true),
    sc_raw('~(\d+)( в разделе «Стройка и ремонт»)~u', (int)$scCounts['calculators_construction'], 'FAQ: в разделе «Стройка и ремонт»', true),
    sc_raw('~(\d+)( автомобильных)~u', (int)$scCounts['calculators_auto'], 'FAQ: автомобильных'),
    sc_raw('~(\d+)( инженерных)~u', (int)$scCounts['calculators_engineering'], 'FAQ: инженерных'),
);

/* Хаб генераторов: title/og:title («N шаблонов»). */
$scFiles[$scRoot . '/generators/index.html'] = array(
    sc_noun('Генераторы документов — ', ' шаблон\w*', (int)$scCounts['generators'], SC_TPL, 'title и og:title: N шаблонов', true),
);

/* ─────────────────────────── обход файлов ─────────────────────────── */

$scLog     = array();
$scWarn    = array();
$scChanged = 0;
$scChecked = 0;
$scWritten = array();

require_once $scRoot . '/admin-panel-x7k2/inc/log-lib.php';
require_once $scRoot . '/admin-panel-x7k2/inc/publish.php';   /* file_write_safe() — копия перед записью */

echo "== sync-counts ==\n";
echo 'числа counts.php: calc=' . $scCounts['calculators'] . ' conv=' . $scCounts['converters']
   . ' gen=' . $scCounts['generators'] . ' games=' . $scCounts['games']
   . ' tools=' . $scCounts['tools'] . ' total=' . $scCounts['total'] . "\n";
echo 'по категориям: finance=' . $scCounts['calculators_finance']
   . ' construction=' . $scCounts['calculators_construction']
   . ' auto=' . $scCounts['calculators_auto']
   . ' engineering=' . $scCounts['calculators_engineering'] . "\n";

foreach ($scFiles as $scPath => $scRules) {
    $scRel = str_replace('\\', '/', substr($scPath, strlen($scRoot) + 1));
    if (!is_file($scPath)) {
        $scWarn[] = $scRel . ': файла нет';
        continue;
    }
    $scChecked++;
    $scOld = (string)file_get_contents($scPath);
    $scNew = sc_run($scOld, $scRules, $scLog, $scWarn, $scRel);
    if ($scNew === $scOld) {
        echo $scRel . ": без изменений\n";
        continue;
    }
    $scChanged++;
    if ($scDry) {
        echo $scRel . ": замены есть (dry-run, не записан)\n";
        continue;
    }
    $scRes = file_write_safe($scPath, $scNew);
    echo $scRel . ': ' . ($scRes['ok'] ? 'обновлён' : 'ОШИБКА: ' . $scRes['error']) . "\n";
    if (!$scRes['ok']) { $scWarn[] = $scRel . ': запись не удалась'; }
    else { $scWritten[] = $scRel . ' → backups/files/' . $scRes['backup']; }
}

/* ─────────────────── content/meta.json: четыре известные записи ─────────────────── */

$scMetaFile  = CONTENT_DIR . '/meta.json';
$scMeta      = json_read($scMetaFile, array());
$scMetaRules = array(
    '/'             => array('description' => array(
        sc_noun('', ' калькулятор\w*', (int)$scCounts['calculators'], SC_CALC, 'meta /: калькуляторы'),
        sc_noun('', ' генератор\w*', (int)$scCounts['generators'], SC_GEN, 'meta /: генераторы'),
        sc_noun('', ' конвертер\w*', (int)$scCounts['converters'], SC_CONV, 'meta /: конвертеры'),
    )),
    '/calculators/' => array(
        'title'       => array(sc_noun('', ' инструмент\w*', (int)$scCounts['calculators'], SC_TOOL, 'meta /calculators/: title')),
        'description' => array(sc_noun('', ' калькулятор\w*', (int)$scCounts['calculators'], SC_CALC, 'meta /calculators/: description')),
    ),
    '/generators/'  => array(
        'title'       => array(sc_noun('', ' шаблон\w*', (int)$scCounts['generators'], SC_TPL, 'meta /generators/: title')),
    ),
);

if (is_array($scMeta)) {
    $scMetaChanged = false;
    foreach ($scMetaRules as $scKey => $scFields) {
        if (!isset($scMeta[$scKey]) || !is_array($scMeta[$scKey])) { continue; }
        foreach ($scFields as $scField => $scRules) {
            if (!isset($scMeta[$scKey][$scField])) { continue; }
            $scVal    = (string)$scMeta[$scKey][$scField];
            $scNewVal = sc_run($scVal, $scRules, $scLog, $scWarn, 'meta.json ' . $scKey . ' [' . $scField . ']');
            if ($scNewVal !== $scVal) { $scMeta[$scKey][$scField] = $scNewVal; $scMetaChanged = true; }
        }
    }
    if (!$scMetaChanged) {
        echo "content/meta.json: без изменений\n";
    } elseif ($scDry) {
        echo "content/meta.json: замены есть (dry-run, не записан)\n";
    } else {
        $scMetaJson = (string)json_encode($scMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        $scRes = file_write_safe($scMetaFile, $scMetaJson);
        echo 'content/meta.json: ' . ($scRes['ok'] ? 'обновлён' : 'ОШИБКА: ' . $scRes['error']) . "\n";
        if (!$scRes['ok']) { $scWarn[] = 'meta.json: запись не удалась'; }
        else {
            $scWritten[] = 'content/meta.json → backups/files/' . $scRes['backup'];
            $scChanged++;
        }
    }
} else {
    $scWarn[] = 'meta.json: не прочитан';
}

/* ─────────────────────────── итог ─────────────────────────── */

foreach ($scLog as $scLine) { echo '  ' . $scLine . "\n"; }
foreach ($scWritten as $scLine) { echo '  копия перед записью: ' . $scLine . "\n"; }
echo 'проверено файлов: ' . $scChecked . ', изменено: ' . $scChanged . ', замен: ' . count($scLog) . "\n";
if ($scWarn) {
    echo "ВНИМАНИЕ:\n";
    foreach ($scWarn as $scW) { echo '  ' . $scW . "\n"; }
    exit(1);
}
echo "OK: числа в текстах соответствуют counts.php\n";
exit(0);


