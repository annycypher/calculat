<?php
/**
 * _migration/_tools/block-b-import.php — импорт состояния Programmatic-центра
 * (БЛОК B) из зеркала прода в локальный WordPress.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-b-import.php
 *
 * Что делает (идемпотентно, повторный запуск ничего не дублирует):
 *   — 20 опубликованных пар Фазы 1 получают мета-поля пары из pgen-items.json;
 *   — 30 «ready»-пар старой панели создаются черновиками unit_pair;
 *   — 3 партии pgen-parties.json пишутся в таблицу wp_cd_pgen_parties;
 *   — кластер units получает последнюю публикацию и проверку индексации.
 */

$src = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup\\prod-2026-10-27'
    . '\\public_html\\content\\';

/**
 * Прочитать JSON из зеркала прода.
 *
 * @return mixed
 */
function cdb_read_json(string $path)
{
    if (!is_file($path)) {
        echo 'нет файла: ' . $path . PHP_EOL;
        exit(1);
    }

    $data = json_decode((string) file_get_contents($path), true);

    if (!is_array($data)) {
        echo 'битый JSON: ' . $path . PHP_EOL;
        exit(1);
    }

    return $data;
}

$payload = array(
    'items'    => cdb_read_json($src . 'pgen-items.json'),
    'parties'  => cdb_read_json($src . 'pgen-parties.json'),
    'clusters' => cdb_read_json($src . 'pgen-clusters.json'),
);

echo 'источник: ' . $src . PHP_EOL;
echo 'в файлах: пар ' . count($payload['items']) . ', партий ' . count($payload['parties'])
    . ', кластеров ' . count($payload['clusters']) . PHP_EOL;

$res = calcdoc_pgen_import($payload);

echo 'импорт: ' . json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;

$counts = calcdoc_pgen_pair_counts();
echo 'unit_pair: опубликовано ' . $counts['published'] . ', черновиков ' . $counts['draft']
    . ', прочих ' . $counts['other'] . PHP_EOL;
echo 'черновиков вне партий: ' . count(calcdoc_pgen_free_draft_ids()) . PHP_EOL;

foreach (calcdoc_pgen_clusters() as $key => $cluster) {
    $status = calcdoc_pgen_status((string) $key);

    echo 'кластер ' . $key . ' «' . $cluster['name'] . '»: последняя публикация '
        . ($cluster['last_published_at'] !== '' ? $cluster['last_published_at'] : '—')
        . ', дней ' . ($status['days_since'] === null ? '—' : $status['days_since'])
        . ', открыта с ' . $status['next_date']
        . ', заморожен: ' . ($status['frozen'] ? 'да' : 'нет') . PHP_EOL;

    foreach ($status['reasons'] as $reason) {
        echo '  блок: ' . $reason . PHP_EOL;
    }
}

foreach (calcdoc_pgen_parties() as $party) {
    $c = calcdoc_pgen_party_counts($party);

    echo 'партия ' . $party['party_key'] . ': ' . $party['status'] . ', страниц ' . $c['total']
        . ' (черновиков ' . $c['draft'] . ', опубликовано ' . $c['published'] . ')' . PHP_EOL;
}
