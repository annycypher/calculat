<?php
/* _game-test/check-wordstat-queue.php — отдельная проверка очереди pgen из Вордстата (П.3).
   Проверяем: файл очереди, добавление/обновление/очистку, отсутствие выдумки там, где фразы
   не про конвертеры (0 распознанных пар → очередь не наполняется).
   Локальные файлы данных сохраняются и восстанавливаются; прод не затрагивается.
   Запуск:  php _game-test/check-wordstat-queue.php
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/wordstat.php';

$pass = 0; $fail = 0;
function t(string $name, bool $ok, string $got = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  OK   " . $name . PHP_EOL; }
    else { $fail++; echo "  ФЕЙЛ " . $name . ($got !== '' ? '  → ' . $got : '') . PHP_EOL; }
}

$file = wordstat_pgen_queue_file();
$was  = is_file($file) ? (string)file_get_contents($file) : null;
register_shutdown_function(function () use ($file, $was) {
    if ($was === null) { if (is_file($file)) { @unlink($file); } }
    else { @file_put_contents($file, $was); }
});

if (is_file($file)) { @unlink($file); }

echo "1. Файл и значения по умолчанию" . PHP_EOL;
t('путь очереди — content/pgen-queue.json', substr($file, -24) === '/content/pgen-queue.json', $file);
$q = wordstat_pgen_queue();
t('по умолчанию очередь пуста', count($q['items']) === 0, (string)count($q['items']));
t('по умолчанию приоритет включён', !empty($q['use_priority']));
t('счётчик пустой очереди = 0', wordstat_pgen_queue_count() === 0);

echo "2. Добавление пар и честность при отсутствии распознавания" . PHP_EOL;
$nothing = wordstat_pgen_queue_add(array());
t('пустой список ничего не добавляет', (int)$nothing['added'] === 0 && (int)$nothing['total'] === 0);
$bad = wordstat_pgen_queue_add(array(array('phrase' => 'ставка рефинансирования в 2026', 'slug' => 'nesushchestvuyushchaya-para', 'freq' => 9000)));
t('слаг вне датасета игнорируется (не выдумываем пары)', (int)$bad['added'] === 0 && (int)$bad['total'] === 0);
$real = wordstat_pgen_queue_add(array(
    array('phrase' => 'кг в фунты', 'slug' => 'kilogrammy-v-funty', 'freq' => 5000),
    array('phrase' => 'фунты в кг', 'slug' => 'funty-v-kilogrammy', 'freq' => 3000),
));
t('две реальные пары добавлены', (int)$real['added'] === 2 && (int)$real['total'] === 2, json_encode($real, JSON_UNESCAPED_UNICODE));
t('ключи записались как from-to', (string)wordstat_pgen_queue()['items'][0]['key'] !== '');
$again = wordstat_pgen_queue_add(array(array('phrase' => 'кг в фунты', 'slug' => 'kilogrammy-v-funty', 'freq' => 7000)));
t('повтор обновляет частоту, а не дублирует', (int)$again['total'] === 2 && (int)$again['updated'] === 1, json_encode($again, JSON_UNESCAPED_UNICODE));
$freqs = array();
foreach (wordstat_pgen_queue()['items'] as $r) { if ((string)$r['slug'] === 'kilogrammy-v-funty') { $freqs[] = (int)$r['freq']; } }
t('частота обновилась до 7000', in_array(7000, $freqs, true), implode(',', $freqs));

echo "3. Приоритет и очистка" . PHP_EOL;
$q = wordstat_pgen_queue();
$q['use_priority'] = false;
wordstat_pgen_queue_save($q);
t('переключатель приоритета сохраняется', empty(wordstat_pgen_queue()['use_priority']));
wordstat_pgen_queue_clear();
t('очередь очищается', wordstat_pgen_queue_count() === 0);

echo PHP_EOL . 'Итог: OK ' . $pass . ', ФЕЙЛ ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);