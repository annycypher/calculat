<?php
/* _game-test/_diag-wordstat-db.php — быстрый срез по БД Вордстата (только чтение).
   Запуск: php -d extension=pdo_sqlite _game-test/_diag-wordstat-db.php <путь-к-wordstat.sqlite> */
declare(strict_types=1);
$db = isset($argv[1]) ? (string)$argv[1] : '';
if ($db === '' || !is_file($db)) { fwrite(STDERR, "укажите файл wordstat.sqlite\n"); exit(1); }
define('WORDSTAT_DB', $db);
require __DIR__ . '/../admin-panel-x7k2/inc/config.php';
require __DIR__ . '/../admin-panel-x7k2/inc/wordstat.php';

echo "== Выгрузки ==\n";
foreach (wordstat_loads() as $l) {
    printf("#%d %s | %s | seed=«%s» | %s | %s | строк %d (нов %d, обн %d, проп %d)\n",
        (int)$l['id'], (string)$l['loaded_at'], (string)$l['filename'], (string)$l['seed'],
        (string)$l['period'], (string)$l['format'], (int)$l['rows_total'],
        (int)$l['added'], (int)$l['updated'], (int)$l['skipped']);
}
echo "\n== Кластеры ==\n";
foreach (wordstat_clusters() as $c) {
    printf("%-40s фраз %d, показов %d\n", (string)$c['cluster'], (int)$c['phrases'], (int)$c['total']);
}
$all = wordstat_pdo()->query('SELECT COUNT(*) AS c FROM wordstat_phrases')->fetch();
echo "\nвсего фраз: " . (int)$all['c'] . "\n";
echo "топ-5 по показам:\n";
foreach (wordstat_phrases_list('', '', 5) as $r) {
    printf("  %s — %d (%s)\n", (string)$r['phrase'], (int)$r['freq'], (string)$r['cluster']);
}
