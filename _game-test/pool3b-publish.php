<?php
/* pool3b-publish.php — Э3: объединённая партия 20 юнитов (партия 2 + «сироты») и публикация WP-pgen.

   Шаги:
     1) снимок таблицы партий в JSON (бэкап) — всегда;
     2) создаёт/обновляет партию p-2026-11-27-1 из id 266..285, status ready;
     3) по --apply: calcdoc_pgen_publish_party() → страницы publish, карта, состояние кластера;
     4) после успешной публикации убирает устаревшую «готовую» партию p-2026-10-19-1 (её элементы вошли в новую),
        сам снимок остаётся в бэкапе.

   Запуск: php8.2 pool3b-publish.php [--apply]
*/

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$ppApply = in_array('--apply', $argv ?? array(), true);
$ppIds   = range(266, 285);
$ppKey   = 'p-2026-11-27-1';

/* 1. Бэкап таблицы партий. */
$ppBackup = '/home/n/novidesiru/backups/pgen-parties-2026-11-27.json';
$ppRows   = calcdoc_pgen_parties();
@file_put_contents($ppBackup, json_encode($ppRows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo 'бэкап партий: ' . $ppBackup . ' (' . count($ppRows) . " записей)\n";

/* 2. Проверка состояния. */
$ppStatus = calcdoc_pgen_status('units');
echo 'кластер: can_publish=' . (!empty($ppStatus['can_publish']) ? 'да' : 'нет')
   . ', days_since=' . ($ppStatus['days_since'] ?? '?')
   . ', frozen=' . (!empty($ppStatus['frozen']) ? 'да' : 'нет') . "\n";

$ppCounts = array('draft' => 0, 'publish' => 0, 'other' => 0);
foreach ($ppIds as $id) {
    $p = get_post($id);
    if (!$p) { echo 'нет записи ' . $id . "\n"; continue; }
    $s = (string)$p->post_status;
    if (isset($ppCounts[$s])) { $ppCounts[$s]++; } else { $ppCounts['other']++; }
}
echo 'состав партии: draft=' . $ppCounts['draft'] . ', publish=' . $ppCounts['publish'] . ', other=' . $ppCounts['other'] . "\n";

if (!$ppApply) {
    echo "dry-run: партия не создавалась, публикации нет\n";
    exit(0);
}

/* 3. Партия и публикация. */
calcdoc_pgen_party_save(array(
    'party_key'    => $ppKey,
    'cluster'      => CALCDOC_PGEN_CLUSTER_UNITS,
    'title'        => 'Партия 2 + сироты (20 страниц)',
    'items'        => $ppIds,
    'status'       => 'ready',
    'created_at'   => current_time('mysql'),
    'published_at' => '',
));
echo 'партия ' . $ppKey . " сохранена (20 items)\n";

$ppRes = calcdoc_pgen_publish_party($ppKey);
echo 'publish: ok=' . (!empty($ppRes['ok']) ? 'да' : 'НЕТ')
   . (!empty($ppRes['error']) ? ' error=' . $ppRes['error'] : '')
   . ' published=' . count((array)($ppRes['published'] ?? array())) . "\n";
foreach ((array)($ppRes['failed'] ?? array()) as $ppF) {
    echo '  FAIL ' . (int)($ppF['id'] ?? 0) . ' ' . ($ppF['title'] ?? '') . ': ' . ($ppF['error'] ?? '') . "\n";
}

/* 4. Убрать устаревшую готовую партию (её элементы вошли в новую и уже опубликованы). */
if (!empty($ppRes['ok'])) {
    global $wpdb;
    $ppTable = calcdoc_core_table('pgen_parties');
    $ppGone  = $wpdb->delete($ppTable, array('party_key' => 'p-2026-10-19-1'), array('%s'));
    echo 'удалена устаревшая партия p-2026-10-19-1: ' . (int)$ppGone . " строк (снимок в бэкапе)\n";
    $ppCl   = calcdoc_pgen_clusters();
    echo 'кластер после: last_published_at='
       . wp_json_encode($ppCl['units']['last_published_at'] ?? '?') . "\n";
}

exit(!empty($ppRes['ok']) ? 0 : 1);
