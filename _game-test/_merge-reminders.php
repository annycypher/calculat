<?php
/* _game-test/_merge-reminders.php — слить напоминания: базой берём ПРОД-файл (в нём отметки
   «сделано» владельца), добавляем только свои задачи (id начинается с my-), которых на проде нет.
   Результат пишем в локальный content/reminders.json (он потом заливается на прод).
   Запуск: php _game-test\_merge-reminders.php */
declare(strict_types=1);
$root = dirname(__DIR__);
$prodF = $root . '/_backup/2026-10-13-units-links/reminders.prod.json';
$locF  = $root . '/content/reminders.json';

$prod = json_decode((string)@file_get_contents($prodF), true);
$loc  = json_decode((string)@file_get_contents($locF), true);
if (!is_array($prod) || !isset($prod['items']) || !is_array($prod['items'])) { fwrite(STDERR, "плохой прод-файл\n"); exit(1); }
if (!is_array($loc)  || !isset($loc['items']))  { fwrite(STDERR, "плохой локальный файл\n"); exit(1); }

$prodIds = array();
foreach ($prod['items'] as $it) { $prodIds[(string)($it['id'] ?? '')] = true; }

$added = array();
foreach ($loc['items'] as $it) {
    $id = (string)($it['id'] ?? '');
    if (strpos($id, 'my-') !== 0) { continue; }        // только свои задачи
    if (isset($prodIds[$id])) { continue; }            // уже есть на проде
    $prod['items'][] = $it;
    $added[] = $id;
}

if (count($added) === 0) {
    echo "нечего добавлять — все свои задачи уже есть на проде (задач: " . count($prod['items']) . ")\n";
    exit(0);
}

$json = json_encode($prod, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false || file_put_contents($locF, $json . "\n") === false) { fwrite(STDERR, "не записалось\n"); exit(1); }
echo 'добавлено: ' . implode(', ', $added) . PHP_EOL;
echo 'задач в итоге: ' . count($prod['items']) . PHP_EOL;
