<?php
/* _game-test/pgen-fix-units1-case.php — поднять первую букву в заголовках 10 уже
   ОПУБЛИКОВАННЫХ страниц units, не пересобирая их целиком (задача «и в units-1
   выправить»). Меняются только строки-заголовки: <title>, <h1>, meta/og content
   и JSON-LD name/description — в них первая буква становится заглавной.

   Почему не pgen-rebuild-links.php: полная пересборка берёт ассеты (bundle.css?v=)
   из страницы-образца blog/otpusknye/index.html, а он сейчас в рабочей копии
   отстаёт (?v=61 против живого ?v=62) — пересборка утащила бы это в unit-страницы.
   Здесь этого нет: ?v, даты и разметка не трогаются.

   Запуск: php _game-test/pgen-fix-units1-case.php [--dry]
   Ничего не публикует и не заливает — правит только локальные файлы на диске. */

declare(strict_types=1);

require dirname(__DIR__) . '/admin-panel-x7k2/inc/config.php';
require dirname(__DIR__) . '/admin-panel-x7k2/inc/pgen.php';

$dry = in_array('--dry', array_slice($argv, 1), true);

$items = pgen_items();
$changedFiles = 0; $totalRepl = 0;

foreach ($items as $it) {
    if ((string)$it['status'] !== 'published') { continue; }
    $cap = (string)($it['data_json']['title'] ?? '');
    if ($cap === '') { continue; }
    $low = mb_strtolower($cap);
    $slug = (string)$it['slug'];
    $abs = SITE_ROOT . '/' . PGEN_SITE_DIR . '/' . $slug . '/index.html';
    if (!is_file($abs)) { echo "SKIP $slug (нет файла)\n"; continue; }
    $html = (string)file_get_contents($abs);

    $patterns = array(
        array('<' . 'title>' . $low,         '<title>' . $cap),
        array('<' . 'h1>' . $low,            '<h1>' . $cap),
        array('content="' . $low,            'content="' . $cap),
        array('"name":"' . $low,             '"name":"' . $cap),
        array('"description":"' . $low,      '"description":"' . $cap),
    );

    $cnt = 0; $new = $html;
    foreach ($patterns as $p) {
        $n = substr_count($new, $p[0]);
        if ($n > 0) { $new = str_replace($p[0], $p[1], $new); $cnt += $n; }
    }

    echo sprintf('%-24s замен: %d%s', $slug, $cnt, $cnt > 0 ? '' : '  (уже с заглавной)') . "\n";
    if ($cnt === 0) { continue; }

    if ($dry) { $changedFiles++; $totalRepl += $cnt; continue; }

    $backup = dirname(__DIR__) . '/_backup/2026-10-09-units1-titles/' . $slug . '/index.html';
    if (!is_dir(dirname($backup))) { mkdir(dirname($backup), 0775, true); }
    if (!is_file($backup)) { copy($abs, $backup); }
    if (file_put_contents($abs, $new) === false) { fwrite(STDERR, "не записал $abs\n"); exit(1); }
    $changedFiles++; $totalRepl += $cnt;
}

echo ($dry ? '[dry] ' : '') . 'файлов: ' . $changedFiles . ', замен: ' . $totalRepl . "\n";
