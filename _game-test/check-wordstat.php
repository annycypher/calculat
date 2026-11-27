<?php
/* _game-test/check-wordstat.php — тесты загрузчика Вордстата (П.4).
   Работает на ОТДЕЛЬНОЙ временной БД (WORDSTAT_DB), прод-данные не трогает.
   Запуск: php -d extension=pdo_sqlite _game-test/check-wordstat.php */
declare(strict_types=1);

$root  = dirname(__DIR__);
$tmpDb = rtrim((string)sys_get_temp_dir(), '/\\') . '/calcdoc-wordstat-test-' . getmypid() . '.sqlite';
@unlink($tmpDb);
define('WORDSTAT_DB', $tmpDb);

require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/wordstat.php';

$pass = 0; $fail = 0;
function ck(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "OK   $name" . ($detail !== '' ? "  — $detail" : '') . "\n"; }
    else     { $fail++; echo "FAIL $name" . ($detail !== '' ? "  — $detail" : '') . "\n"; }
}
function ws_make_csv(string $path, string $seed, array $rows): string {
    $s = "\xEF\xBB\xBF" . 'Запросы со словами;Число запросов;Топ частотных запросов «' . $seed . '», 01.09.2026 — 01.10.2026, все регионы, все устройства' . "\r";
    foreach ($rows as $r) { $s .= $r[0] . ';' . $r[1] . ";\r"; }   // CR-only, как Вордстат
    file_put_contents($path, $s);
    return $path;
}
function ws_file(string $name, string $bytes): array {
    $p = rtrim((string)sys_get_temp_dir(), '/\\') . '/ws-f-' . getmypid() . '-' . $name;
    file_put_contents($p, $bytes);
    return array('name' => $name, 'tmp_name' => $p, 'size' => strlen($bytes), 'error' => 0);
}

$tmp = array();

/* 1. Реальные образцы владельца */
$dir = $root . '/shots/wordstat-samples';
$samples = is_dir($dir) ? glob($dir . '/*.csv') : array();
ck('образцы найдены', count($samples) >= 1, 'файлов: ' . count($samples));
foreach ($samples as $f) {
    $p = wordstat_parse_csv((string)file_get_contents($f));
    ck('образец ' . basename($f) . ': разобран', !empty($p['ok']));
    ck('  · есть фразы', count($p['rows']) > 5, 'строк: ' . count($p['rows']));
    ck('  · семя из метаданных', (string)$p['meta']['seed'] !== '', 'seed=«' . $p['meta']['seed'] . '»');
    ck('  · период из метаданных', (string)$p['meta']['period'] !== '', (string)$p['meta']['period']);
    ck('  · показы числа', isset($p['rows'][0]['freq']) && (int)$p['rows'][0]['freq'] > 0, 'freq1=' . (int)$p['rows'][0]['freq']);
}

/* 2. Три CSV с пересечениями → дедуп, freq = максимум */
$pid = getmypid();
$f1 = ws_make_csv(sys_get_temp_dir() . '/ws-t1-' . $pid . '.csv', 'cb', array(array('alfa', 10), array('beta', 20), array('gamma', 30)));
$f2 = ws_make_csv(sys_get_temp_dir() . '/ws-t2-' . $pid . '.csv', 'cb', array(array('alfa', 50), array('beta', 5)));
$f3 = ws_make_csv(sys_get_temp_dir() . '/ws-t3-' . $pid . '.csv', 'cb', array(array('gamma', 100), array('delta', 7)));
$tmp = array_merge($tmp, array($f1, $f2, $f3));
$res = wordstat_ingest(array(ws_file('ws-t1.csv', (string)file_get_contents($f1)),
                             ws_file('ws-t2.csv', (string)file_get_contents($f2)),
                             ws_file('ws-t3.csv', (string)file_get_contents($f3))), 'cb');
ck('пачка 3 файлов принята', !empty($res['ok']) && (int)$res['accepted'] === 3, 'принято: ' . (int)$res['accepted']);
$rows = wordstat_phrases_list('cb');
$m = array(); foreach ($rows as $r) { $m[(string)$r['phrase']] = (int)$r['freq']; }
ck('дедуп: уникальных фраз 4', count($m) === 4, 'их ' . count($m));
ck('freq=максимум: alfa=50', isset($m['alfa']) && $m['alfa'] === 50, 'alfa=' . (int)($m['alfa'] ?? -1));
ck('freq=максимум: gamma=100', isset($m['gamma']) && $m['gamma'] === 100, 'gamma=' . (int)($m['gamma'] ?? -1));
ck('beta осталась 20 (меньшее не переписало)', isset($m['beta']) && $m['beta'] === 20, 'beta=' . (int)($m['beta'] ?? -1));

/* 2b. Кросс-кластерный дубль: та же фраза в другом кластере → одна строка в группировке */
$fx = ws_make_csv(sys_get_temp_dir() . '/ws-tx-' . $pid . '.csv', 'units', array(array('alfa', 999)));
$tmp[] = $fx;
wordstat_ingest(array(ws_file('ws-tx.csv', (string)file_get_contents($fx))), 'units');
$cnt = 0; $cl = '';
foreach (wordstat_phrases_grouped('') as $r) { if ((string)$r['phrase'] === 'alfa') { $cnt++; $cl = (string)$r['clusters']; } }
ck('кросс-кластер: одна строка на фразу', $cnt === 1, 'строк alfa: ' . $cnt);
ck('кросс-кластер: кластеры списком', strpos($cl, 'cb') !== false && strpos($cl, 'units') !== false, 'clusters=' . $cl);

/* 3. 10 000 строк — не падает */
$big = array();
for ($i = 0; $i < 10000; $i++) { $big[] = array('массовая фраза ' . $i, ($i % 999) + 1); }
$fb = ws_make_csv(sys_get_temp_dir() . '/ws-big-' . $pid . '.csv', 'big', $big);
$tmp[] = $fb;
$t0 = microtime(true);
$rb = wordstat_ingest(array(ws_file('ws-big.csv', (string)file_get_contents($fb))), 'big');
$dt = round(microtime(true) - $t0, 2);
$added = isset($rb['files'][0]['added']) ? (int)$rb['files'][0]['added'] : -1;
ck('10 000 строк: принято', !empty($rb['ok']) && $added === 10000, 'added=' . $added . ', ' . $dt . ' с');

/* 4. Битые файлы — внятная ошибка, пачка не рушится */
$rb2 = wordstat_ingest(array(
    ws_file('garbage.xlsx', "PK\x03\x04totally-broken-zip-content"),
    ws_file('empty.csv', ''),
), 'cb');
$byName = array(); foreach ((array)$rb2['files'] as $r) { $byName[(string)$r['name']] = $r; }
ck('битый xlsx: ошибка есть', isset($byName['garbage.xlsx']) && empty($byName['garbage.xlsx']['ok']) && (string)$byName['garbage.xlsx']['error'] !== '', (string)($byName['garbage.xlsx']['error'] ?? ''));
ck('пустой файл: ошибка есть', isset($byName['empty.csv']) && empty($byName['empty.csv']['ok']), (string)($byName['empty.csv']['error'] ?? ''));

/* 5. Покрытие: «пени по ставке цб» → страница пеней */
$fc = ws_make_csv(sys_get_temp_dir() . '/ws-cov-' . $pid . '.csv', 'penalty', array(
    array('пени по ставке цб', 2013),
    array('расчет пени по ключевой ставке цб', 1263),
    array('калькулятор пеней по ставке цб рф', 591),
    array('выдуманная фраза про марсианский песок', 42),
));
$tmp[] = $fc;
wordstat_ingest(array(ws_file('ws-cov.csv', (string)file_get_contents($fc))), 'cb');
$cov = wordstat_coverage('cb');
$found = null; $gap = null;
foreach ($cov['rows'] as $r) {
    if ((string)$r['phrase'] === 'пени по ставке цб') { $found = $r; }
    if ((string)$r['phrase'] === 'выдуманная фраза про марсианский песок') { $gap = $r; }
}
ck('покрытие: «пени по ставке цб» → страница пеней', $found !== null && !empty($found['covered']) && strpos((string)$found['path'], 'penalty') !== false, 'path=' . (string)($found['path'] ?? '—'));
ck('покрытие: нерелевантная фраза — пробел', $gap !== null && empty($gap['covered']), 'covered=' . ((!empty($gap) && !empty($gap['covered'])) ? 'да' : 'нет'));
ck('покрытие: страницы проверены', (int)$cov['pages'] > 10, 'pages=' . (int)$cov['pages']);
ck('покрытие: пробелы впереди', count($cov['rows']) > 0 && empty($cov['rows'][0]['covered']), '');

/* 6. Экспорт CSV */
$csv = wordstat_export_csv('cb', false);
ck('экспорт CSV: шапка и строки', strpos($csv, 'фраза;показы;покрытие;страница') !== false && substr_count($csv, "\n") >= 4, 'строк: ' . substr_count($csv, "\n"));

/* 7. Инструменто-связь pgen безопасна без данных */
$sg = wordstat_pgen_suggest();
ck('pgen-связь: безопасна без данных', isset($sg['ok']) && (empty($sg['ok']) ? ((string)$sg['note'] !== '') : true), 'note=' . (string)($sg['note'] ?? ''));

echo "\nИТОГ: OK=$pass  FAIL=$fail\n";
@unlink($tmpDb);
foreach ($tmp as $t) { @unlink($t); }

