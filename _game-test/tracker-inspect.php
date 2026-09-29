<?php
/* _game-test/tracker-inspect.php — read-only разбор SQLite-базы трекера pSEO (Фаза 2).

   Показывает партии (seo_batches), их URL (seo_batch_units) и — главное — есть ли
   в seo_queries строки по подозрительным путям (например milligrammy-*). Ничего не пишет.

   Запуск:  php _game-test/tracker-inspect.php [путь-к-gsc.sqlite] [подстрока-поиска]
   Пример:  php _game-test/tracker-inspect.php content/seo/gsc.sqlite milligrammy
   PHP 7.1-совместимо (нужен pdo_sqlite).
*/
declare(strict_types=1);

$db = isset($argv[1]) ? (string)$argv[1] : (__DIR__ . '/../content/seo/gsc.sqlite');
$needle = isset($argv[2]) ? (string)$argv[2] : 'milligrammy';

if (!is_file($db)) {
    fwrite(STDERR, "нет файла БД: " . $db . "\n");
    exit(1);
}
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "расширение pdo_sqlite не загружено — проверьте php.ini\n");
    exit(2);
}

$pdo = new PDO('sqlite:' . $db, null, null, array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
));

echo "=== БД: " . $db . " (" . filesize($db) . " байт, изменена " . date('d.m.Y H:i', (int)filemtime($db)) . ") ===\n";

function t_has(PDO $pdo, string $table): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :n");
    $st->execute(array(':n' => $table));
    return ((int)$st->fetchColumn()) > 0;
}

/* ── Таблицы ── */
$tables = array();
foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll() as $r) {
    $tables[] = $r['name'];
}
echo "Таблицы: " . implode(', ', $tables) . "\n";

/* ── Партии ── */
if (t_has($pdo, 'seo_batches')) {
    $batches = $pdo->query('SELECT * FROM seo_batches ORDER BY id ASC')->fetchAll();
    echo "\n--- seo_batches: " . count($batches) . " шт. ---\n";
    foreach ($batches as $b) {
        echo sprintf(
            "#%d cluster=%s name=%s created=%s status=%s indexed=%d total=%d checked_at=%s\n",
            (int)$b['id'], (string)$b['cluster'], (string)$b['name'], (string)$b['created_at'],
            (string)$b['status'], (int)$b['indexed'], (int)$b['total'],
            ($b['checked_at'] === null ? '—' : (string)$b['checked_at'])
        );
        $st = $pdo->prepare('SELECT url, slug, status, checked_at FROM seo_batch_units WHERE batch_id = :b ORDER BY id ASC');
        $st->execute(array(':b' => (int)$b['id']));
        foreach ($st->fetchAll() as $u) {
            echo sprintf("    [%s] %s  (slug=%s, checked=%s)\n",
                (string)$u['status'], (string)$u['url'], (string)$u['slug'],
                ($u['checked_at'] === null ? '—' : (string)$u['checked_at']));
        }
    }
} else {
    echo "\n--- таблицы seo_batches нет ---\n";
}

/* ── Данные GSC: есть ли подозрительные пути ── */
if (t_has($pdo, 'seo_queries')) {
    echo "\n--- seo_queries ---\n";
    $tot = (int)$pdo->query('SELECT COUNT(*) FROM seo_queries')->fetchColumn();
    $rng = $pdo->query('SELECT MIN(snapshot_date) a, MAX(snapshot_date) b FROM seo_queries')->fetch();
    echo "строк: " . $tot . ", период: " . (string)$rng['a'] . " … " . (string)$rng['b'] . "\n";
    $st = $pdo->prepare('SELECT COUNT(*) FROM seo_queries WHERE page_url LIKE :n');
    $st->execute(array(':n' => '%' . $needle . '%'));
    echo "строк с \"" . $needle . "\" в page_url: " . (int)$st->fetchColumn() . "\n";
    $st2 = $pdo->prepare('SELECT snapshot_date, engine, query, page_url, impressions, clicks FROM seo_queries WHERE page_url LIKE :n LIMIT 15');
    $st2->execute(array(':n' => '%' . $needle . '%'));
    foreach ($st2->fetchAll() as $r) {
        echo sprintf("    %s %s q=%s page=%s imp=%s clk=%s\n",
            (string)$r['snapshot_date'], (string)$r['engine'], (string)$r['query'],
            (string)$r['page_url'], (string)$r['impressions'], (string)$r['clicks']);
    }
    echo "различных page_url всего: " . (int)$pdo->query('SELECT COUNT(DISTINCT page_url) FROM seo_queries')->fetchColumn() . "\n";
    foreach ($pdo->query('SELECT page_url, engine, COUNT(*) n, MAX(snapshot_date) last_day FROM seo_queries GROUP BY page_url, engine ORDER BY n DESC LIMIT 30')->fetchAll() as $r) {
        echo sprintf("    page_url=[%s] engine=%s строк=%s последний день=%s\n",
            (string)$r['page_url'], (string)$r['engine'], (string)$r['n'], (string)$r['last_day']);
    }
}

/* ── Настройки модуля (секреты маскируются) ── */
if (t_has($pdo, 'seo_settings')) {
    echo "\n--- seo_settings ---\n";
    foreach ($pdo->query('SELECT param_name, param_value FROM seo_settings ORDER BY param_name')->fetchAll() as $r) {
        $name = (string)$r['param_name'];
        $val  = (string)$r['param_value'];
        if ((bool)preg_match('/token|key|secret|pass/i', $name)) { $val = '***(' . strlen($val) . ' симв.)***'; }
        elseif (strlen($val) > 120) { $val = substr($val, 0, 120) . '…'; }
        echo "    " . $name . " = " . $val . "\n";
    }
}

/* ── Дневные итоги ── */
if (t_has($pdo, 'seo_daily_stats')) {
    echo "\n--- seo_daily_stats ---\n";
    foreach ($pdo->query('SELECT date, gsc_clicks, gsc_impressions, indexed_google FROM seo_daily_stats ORDER BY date DESC LIMIT 6')->fetchAll() as $r) {
        echo sprintf("    %s clicks=%s impressions=%s indexed_google=%s\n",
            (string)$r['date'], (string)$r['gsc_clicks'], (string)$r['gsc_impressions'],
            ($r['indexed_google'] === null ? '—' : (string)$r['indexed_google']));
    }
}
echo "\n=== конец ===\n";
