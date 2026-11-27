<?php
/* _game-test/_diag-yandex.php — быстрый срез по БД трекера/GSC: какие данные есть
   по Яндексу и попадаются ли unit-URL в поисковых запросах. Только чтение.
   Запуск: php -d extension=pdo_sqlite _game-test/_diag-yandex.php <путь-к-gsc.sqlite> */
declare(strict_types=1);
$db = isset($argv[1]) ? (string)$argv[1] : '';
if ($db === '' || !is_file($db)) { fwrite(STDERR, "укажите существующий файл gsc.sqlite\n"); exit(1); }
$pdo = new PDO('sqlite:' . $db);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "seo_queries столбцы:\n";
foreach ($pdo->query('PRAGMA table_info(seo_queries)') as $r) { echo '  ', $r['name'], "\n"; }

echo "\nстрок в seo_queries по движкам:\n";
foreach ($pdo->query('SELECT engine, COUNT(*) c FROM seo_queries GROUP BY engine') as $r) {
    echo '  ', $r['engine'], ' = ', $r['c'], "\n";
}

echo "\nunit-URL в seo_queries (любой движок):\n";
$q = $pdo->query("SELECT engine, page_url, COUNT(*) c FROM seo_queries WHERE page_url LIKE '%unit-converter%' GROUP BY engine, page_url ORDER BY c DESC LIMIT 30");
$n = 0;
foreach ($q as $r) { echo '  ', $r['engine'], ' | ', $r['page_url'], ' | ', $r['c'], "\n"; $n++; }
if ($n === 0) { echo "  (нет ни одной строки)\n"; }

echo "\nindexed_yandex по дням:\n";
foreach ($pdo->query('SELECT date, indexed_yandex FROM seo_daily_stats WHERE indexed_yandex IS NOT NULL ORDER BY date DESC LIMIT 12') as $r) {
    echo '  ', $r['date'], ' = ', $r['indexed_yandex'], "\n";
}
