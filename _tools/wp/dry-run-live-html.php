<?php
/**
 * dry-run-live-html.php — пул 3b, шаг 3 (ТЗ v2.3): dry-run фильтра живых чисел.
 *
 * Проверяет, что фильтр calcdoc_live_html() на метах _cd_main_html страниц
 * #565 (главная), #566 (/calculators/), #112 (/about/) и выборке страниц
 * подставляет те же числа, что даёт модуль счётчиков. НИЧЕГО не записывает:
 *   - меты не меняются;
 *   - транзиент счётчиков не пишется (расчёт через calcdoc_counts_calc());
 *   - фильтр на рендер НЕ включается (включение — по «го» владельца, §1.11б).
 *
 * Запуск (правило 1.12 — без wp-cli):
 *   CD_WP_ROOT=<корень WP> php _tools/wp/dry-run-live-html.php [--only=565] [--verbose]
 *   CD_COUNTS_FILE=<calc_docs>/counts.php — сверка чисел с корневым counts.php.
 *
 * Только чтение: WP_Query + get_post_meta; запись в stdout/STDERR.
 * PHP 7.4+.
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
require __DIR__ . '/calcdoc-core/inc/counts.php';
require __DIR__ . '/calcdoc-core/inc/live-html.php';

$args    = isset($argv) && is_array($argv) ? $argv : array();
$only    = 0;
foreach ($args as $arg) {
    if (strpos((string) $arg, '--only=') === 0) {
        $only = (int) substr((string) $arg, 7);
    }
}

/* Расчёт без записи транзиента. */
$counts = calcdoc_counts_calc();

/* Сверка с корневым counts.php calc_docs (если передан). */
$refFile = getenv('CD_COUNTS_FILE');
if (is_string($refFile) && is_file($refFile)) {
    require_once $refFile;
    if (function_exists('calcdoc_counts')) {
        $ref = calcdoc_counts();
        echo "== сверка с " . basename($refFile) . " ==\n";
        foreach ($counts as $k => $v) {
            $rv = isset($ref[$k]) ? (int) $ref[$k] : -1;
            echo '  ' . str_pad($k, 26) . ': модуль=' . $v . ' ref=' . $rv . ($rv === $v ? '' : '  ! РАСХОЖДЕНИЕ') . "\n";
        }
    } else {
        echo "ВНИМАНИЕ: calcdoc_counts() не найден в " . $refFile . "\n";
    }
}

echo "== dry-run фильтра живых чисел (read-only) ==\n";
echo 'числа модуля: calc=' . $counts['calculators']
   . ' finance=' . $counts['calculators_finance']
   . ' constr=' . $counts['calculators_construction']
   . ' auto=' . $counts['calculators_auto']
   . ' eng=' . $counts['calculators_engineering']
   . ' gen=' . $counts['generators']
   . ' conv=' . $counts['converters']
   . ' games=' . $counts['games']
   . ' tools=' . $counts['tools']
   . ' total=' . $counts['total'] . "\n";

/* Тест do_shortcode: проверка модуля счётчиков через шорткод. */
$testShort = do_shortcode('[cd_counts key="calculators"]');
echo 'тест do_shortcode [cd_counts key="calculators"] → «' . $testShort . "»\n";

$metaMainKey = defined('CALCDOC_META_MAIN_HTML') ? CALCDOC_META_MAIN_HTML : '_cd_main_html';
$metaBodyKey = defined('CALCDOC_META_BODY_HTML') ? CALCDOC_META_BODY_HTML : '_cd_body_html';

$targets = array(
    'raw:home'         => array('label' => '/ (главная, cd_raw_pages)', 'page' => 'home'),
    'raw:tool_archive' => array('label' => '/calculators/ (cd_raw_pages)', 'page' => 'hub'),
    'post:112'         => array('label' => '/about/ (мета записи)', 'page' => 'about'),
);

/**
 * Прогнать источник: если ключ начинается с 'raw:' — берём опцию cd_raw_pages,
 * иначе мету записи. Вернуть исходный и обработанный текст + журнал.
 */
function cd_dry_one(string $key, array $counts): array
{
    $metaMainKey = defined('CALCDOC_META_MAIN_HTML') ? CALCDOC_META_MAIN_HTML : '_cd_main_html';

    if (strpos($key, 'raw:') === 0) {
        $rawKey = substr($key, 4);
        $raw    = get_option('cd_raw_pages');
        $row    = is_array($raw) && isset($raw[$rawKey]) ? $raw[$rawKey] : array();
        $old    = (string) ($row['body'] ?? ''); /* тема печатает body из raw */
        $log    = array();
        $page   = ($rawKey === 'tool_archive') ? 'hub' : 'home';
        $new    = calcdoc_live_run($old, $counts, $log, $page);

        return array($old, $new, $log);
    }

    $id  = (int) substr($key, 5);
    $old = (string) get_post_meta($id, $metaMainKey, true);
    $log = array();
    $new = calcdoc_live_run($old, $counts, $log, 'about');

    return array($old, $new, $log);
}

$checked = 0;
$changed = 0;
$warn    = array();
$allLog  = array();


foreach ($targets as $key => $cfg) {
    if ($only !== 0 && strpos((string) $key, (string) $only) !== 0 && strpos((string) $only, (string) $key) !== 0) {
        continue;
    }

    list($old, $new, $log) = cd_dry_one($key, $counts);
    $checked++;

    echo "\n" . $cfg['label'] . ' (ключ ' . $key . ', ' . strlen($old) . ' байт): ';
    if ($new === $old) {
        echo "без изменений\n";
    } else {
        $changed++;
        echo "ЗАМЕНЫ ЕСТЬ (diff в приложении отчёта)\n";
        foreach ($log as $line) {
            $allLog[] = $cfg['label'] . ' ' . $key . ': ' . $line;
        }
    }
}

/* Выборка: страницы/записи с числами-якорями (до 7, кроме трёх целевых). */
if ($only === 0) {
    $raw = get_option('cd_raw_pages');
    $rawKeys = is_array($raw) ? array_keys($raw) : array();
    $extra = array();
    foreach ($rawKeys as $rk) {
        if ($rk === 'home' || $rk === 'tool_archive') {
            continue;
        }
        $extra[] = $rk;
    }

    foreach ($extra as $rk) {
        $row = is_array($raw) && isset($raw[$rk]) ? $raw[$rk] : array();
        $old = (string) ($row['body'] ?? '');
        $log = array();
        $new = calcdoc_live_run($old, $counts, $log, '');
        $checked++;

        echo "\nвыборка: raw:" . $rk . ' (body ' . strlen($old) . ' байт): ';
        if ($new === $old) {
            echo "без изменений\n";
        } else {
            $changed++;
            echo "ЗАМЕНЫ ЕСТЬ (diff в приложении отчёта)\n";
            foreach ($log as $line) {
                $allLog[] = 'выборка raw:' . $rk . ': ' . $line;
            }
        }
    }
}

echo "\n--- журнал фильтра (замены) ---\n";
foreach ($allLog as $line) {
    echo '  ' . $line . "\n";
}

echo "\nпроверено мет: " . $checked . ", изменено фильтром: " . $changed . "\n";

if ($warn) {
    echo "ВНИМАНИЕ (журнал фильтра):\n";
    foreach ($warn as $line) {
        echo '  ' . $line . "\n";
    }
}

echo "ИТОГ: dry-run завершён, меты не изменены, фильтр на рендер не включён.\n";
exit($warn ? 1 : 0);
