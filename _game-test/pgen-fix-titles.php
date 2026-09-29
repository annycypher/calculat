<?php
/* _game-test/pgen-fix-titles.php — выровнять заголовки страниц pSEO под формат
   «[X] в [Y] — конвертер» с заглавной первой буквы (задача недели 1, п.2).

   Что делает: в content/pgen-items.json у каждого элемента поднимает первую букву
   в title и data_json.title. Больше ничего не трогает. Перед правкой кладёт копию
   в _backup/2026-09-29-units2-titles/pgen-items.json.before.

   Страницы на сайте НЕ пересобирает и НЕ заливает: опубликованные HTML получат
   новый заголовок только при следующей пересборке/заливке (по команде владельца).

   Запуск: php _game-test/pgen-fix-titles.php [--dry]
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/pgen.php';

$dry   = in_array('--dry', array_slice($argv, 1), true);
$file  = CONTENT_DIR . '/pgen-items.json';
$items = json_decode((string)@file_get_contents($file), true);
if (!is_array($items)) { fwrite(STDERR, 'не читается ' . $file . "\n"); exit(1); }

$changed = 0;
$lines   = array();
foreach ($items as $i => $it) {
    $oldTitle = (string)($it['title'] ?? '');
    $oldJson  = (string)($it['data_json']['title'] ?? '');
    $newTitle = pgen_ucfirst($oldTitle);
    $newJson  = pgen_ucfirst($oldJson);
    if ($newTitle === $oldTitle && $newJson === $oldJson) { continue; }

    $changed++;
    $lines[] = sprintf('%-16s %s → %s', (string)($it['id'] ?? ''), $oldTitle, $newTitle);
    $items[$i]['title'] = $newTitle;
    if ($newJson !== '') { $items[$i]['data_json']['title'] = $newJson; }
}

echo 'элементов в pgen-items.json: ' . count($items) . ', поправлено: ' . $changed . "\n";
foreach ($lines as $l) { echo '  ' . $l . "\n"; }

if ($changed === 0) { echo "все заголовки уже с заглавной — правка не нужна\n"; exit(0); }
if ($dry)           { echo "режим --dry: файл не менялся\n"; exit(0); }

$dir = $root . '/_backup/2026-09-29-units2-titles';
if (!is_dir($dir)) { mkdir($dir, 0775, true); }
copy($file, $dir . '/pgen-items.json.before');

$json = json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false || file_put_contents($file, $json . "\n") === false) {
    fwrite(STDERR, "не удалось записать " . $file . " (бэкап: " . $dir . ")\n");
    exit(1);
}
echo 'бэкап: ' . $dir . '/pgen-items.json.before' . "\n";
echo "готово\n";
