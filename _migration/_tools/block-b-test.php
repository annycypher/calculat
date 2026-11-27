<?php
/**
 * _migration/_tools/block-b-test.php — проверка ограничений генератора (БЛОК B).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-b-test.php
 *
 * Проверяет на ВРЕМЕННОМ кластере cdtest и временной партии (данные прода не
 * меняются): таймер 14 дней, заморозка по дате и «до кнопки», авторазморозка
 * суточным cron, публикация партии, повторная публикация, счётчики до/после.
 */

/** Печать проверки. */
function cdb_check(string $label, bool $ok, string $extra = ''): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

$beforePairs    = calcdoc_pgen_pair_counts();
$beforeClusters = calcdoc_pgen_clusters();
$beforeUnits    = $beforeClusters['units'] ?? array();
$beforeParties  = count(calcdoc_pgen_parties());

echo 'ДО: пар ' . json_encode($beforePairs, JSON_UNESCAPED_UNICODE)
    . ', партий ' . $beforeParties . PHP_EOL;

/* 1. Состояние после импорта. */
echo PHP_EOL . '1. состояние после импорта' . PHP_EOL;
cdb_check('опубликовано 20 пар', $beforePairs['published'] === 20, (string) $beforePairs['published']);
cdb_check('черновиков 30', $beforePairs['draft'] === 30, (string) $beforePairs['draft']);
cdb_check('черновиков вне партий 20', count(calcdoc_pgen_free_draft_ids()) === 20);
cdb_check('партий 3', $beforeParties === 3, (string) $beforeParties);
cdb_check('кластер units загружен', isset($beforeClusters['units']));

$unitsStatus = calcdoc_pgen_status('units');
$unitsDays   = calcdoc_pgen_days_between((string) $beforeUnits['last_published_at'], calcdoc_pgen_today());

cdb_check('таймер units: дней с последней публикации = ' . $unitsDays,
    $unitsStatus['days_since'] === $unitsDays);
cdb_check('таймер units прошёл (' . $unitsDays . ' дней >= 14)',
    $unitsStatus['can_publish'] && $unitsDays >= CALCDOC_PGEN_COOLDOWN_DAYS);
cdb_check('дата следующей публикации units',
    $unitsStatus['next_date'] === calcdoc_pgen_add_days((string) $beforeUnits['last_published_at'], 14),
    $unitsStatus['next_date']);
cdb_check('units не заморожен', !$unitsStatus['frozen']);

/* 2. Временный кластер: таймер блокирует сразу после публикации. */
echo PHP_EOL . '2. таймер 14 дней на временном кластере' . PHP_EOL;

calcdoc_pgen_cluster_save(array(
    'key'               => 'cdtest',
    'name'              => 'CD test cluster',
    'last_published_at' => calcdoc_pgen_today(),
));

$status = calcdoc_pgen_status('cdtest');
cdb_check('сразу после публикации закрыто', !$status['can_publish']);
cdb_check('причина — таймер', strpos(implode('; ', $status['reasons']), 'таймер') !== false);
cdb_check('следующая дата = сегодня + 14',
    $status['next_date'] === calcdoc_pgen_add_days(calcdoc_pgen_today(), CALCDOC_PGEN_COOLDOWN_DAYS),
    $status['next_date']);

calcdoc_pgen_cluster_save(array(
    'key'               => 'cdtest',
    'last_published_at' => calcdoc_pgen_add_days(calcdoc_pgen_today(), -CALCDOC_PGEN_COOLDOWN_DAYS),
));
cdb_check('ровно 14 дней — уже можно', calcdoc_pgen_status('cdtest')['can_publish']);

/* 3. Заморозка. */
echo PHP_EOL . '3. заморозка и разморозка' . PHP_EOL;

$future = calcdoc_pgen_add_days(calcdoc_pgen_today(), 10);
$freeze = calcdoc_pgen_freeze('cdtest', $future, 'CD test: индексация ниже порога');

cdb_check('заморозка до ' . $future . ' выполнена', $freeze['ok'], $freeze['error']);
cdb_check('кластер заморожен', calcdoc_pgen_is_frozen('cdtest'));
cdb_check('публикация закрыта заморозкой',
    !calcdoc_pgen_status('cdtest')['can_publish']
    && strpos(implode('; ', calcdoc_pgen_status('cdtest')['reasons']), 'заморожен') !== false);

$past = calcdoc_pgen_add_days(calcdoc_pgen_today(), -1);
$bad  = calcdoc_pgen_freeze('cdtest', $past, 'вчера');
cdb_check('дата в прошлом отклонена', !$bad['ok'], $bad['error']);

$manual = calcdoc_pgen_freeze('cdtest', CALCDOC_PGEN_FREEZE_MANUAL, 'CD test: до кнопки');
cdb_check('заморозка «до кнопки»', $manual['ok'] && calcdoc_pgen_is_frozen('cdtest'));

$unfreeze = calcdoc_pgen_unfreeze('cdtest');
cdb_check('разморозка вручную', $unfreeze['ok'] && !calcdoc_pgen_is_frozen('cdtest'));

$again = calcdoc_pgen_unfreeze('cdtest');
cdb_check('повторная разморозка — понятная ошибка', !$again['ok'], $again['error']);

/* 4. Авторазморозка суточным cron: дата наступила. */
echo PHP_EOL . '4. cron снимает заморозку по дате' . PHP_EOL;

calcdoc_pgen_cluster_save(array(
    'key'           => 'cdtest',
    'frozen_until'  => $past,
    'frozen_at'     => calcdoc_pgen_add_days(calcdoc_pgen_today(), -5),
    'freeze_reason' => 'CD test: срок вышел',
));

calcdoc_pgen_cron_run();

$tcluster = calcdoc_pgen_cluster('cdtest');
cdb_check('просроченная заморозка снята cron', (string) $tcluster['frozen_until'] === '');
cdb_check('в журнале есть строка авторазморозки',
    strpos(implode("\n", calcdoc_pgen_log_lines(10)), 'cron: дата разморозки наступила') !== false);

/* 5. Партия: публикация под ограничениями. */
echo PHP_EOL . '5. публикация партии' . PHP_EOL;

$ids = array();

foreach (array('CD test pair 1', 'CD test pair 2') as $n => $title) {
    $id = wp_insert_post(array(
        'post_type'   => 'unit_pair',
        'post_status' => 'draft',
        'post_title'  => $title,
        'post_name'   => 'cd-test-pair-' . ($n + 1),
    ), true);

    if (!is_wp_error($id)) {
        $ids[] = (int) $id;
        update_post_meta((int) $id, CALCDOC_META_PAIR_PARTY, 'cdtest-party');
    }
}

calcdoc_pgen_party_save(array(
    'party_key'  => 'cdtest-party',
    'cluster'    => 'cdtest',
    'title'      => 'CD test party',
    'items'      => $ids,
    'status'     => 'ready',
    'created_at' => current_time('mysql'),
));

cdb_check('временная партия создана, страниц ' . count($ids), count($ids) === 2);

/* таймер ещё закрыт — публикация должна отказать */
calcdoc_pgen_cluster_save(array('key' => 'cdtest', 'last_published_at' => calcdoc_pgen_today()));

$blocked = calcdoc_pgen_publish_party('cdtest-party');
cdb_check('при таймере публикация запрещена',
    !$blocked['ok'] && strpos($blocked['error'], 'заблокирована') !== false, $blocked['error']);
cdb_check('страницы остались черновиками',
    get_post($ids[0])->post_status === 'draft' && get_post($ids[1])->post_status === 'draft');

/* таймер свободен — публикуем */
calcdoc_pgen_cluster_save(array('key' => 'cdtest', 'last_published_at' => ''));

$published = calcdoc_pgen_publish_party('cdtest-party');
cdb_check('публикация партии прошла', $published['ok'], $published['error']);
cdb_check('опубликовано 2 страницы', count($published['published']) === 2, (string) count($published['published']));
cdb_check('статус страниц publish',
    get_post($ids[0])->post_status === 'publish' && get_post($ids[1])->post_status === 'publish');

$partyAfter = calcdoc_pgen_party('cdtest-party');
cdb_check('партия помечена published', (string) $partyAfter['status'] === 'published');

$clusterAfter = calcdoc_pgen_cluster('cdtest');
cdb_check('таймер кластера сброшен на сегодня',
    (string) $clusterAfter['last_published_at'] === calcdoc_pgen_today());

$twice = calcdoc_pgen_publish_party('cdtest-party');
cdb_check('повторная публикация запрещена', !$twice['ok'], $twice['error']);

/* 6. Уборка и сверка счётчиков. */
echo PHP_EOL . '6. уборка' . PHP_EOL;

global $wpdb;

foreach ($ids as $id) {
    wp_delete_post($id, true);
}

$wpdb->delete(calcdoc_core_table('pgen_parties'), array('party_key' => 'cdtest-party'), array('%s'));

$all = calcdoc_pgen_clusters();
unset($all['cdtest']);
update_option(CALCDOC_PGEN_CLUSTERS_OPTION, $all, false);

$afterPairs   = calcdoc_pgen_pair_counts();
$afterUnits   = calcdoc_pgen_cluster('units');
$afterParties = count(calcdoc_pgen_parties());

echo 'ПОСЛЕ: пар ' . json_encode($afterPairs, JSON_UNESCAPED_UNICODE)
    . ', партий ' . $afterParties . PHP_EOL;

cdb_check('счётчики пар вернулись', $beforePairs === $afterPairs);
cdb_check('партий снова 3', $afterParties === $beforeParties);
cdb_check('кластер units не изменился',
    (string) $afterUnits['last_published_at'] === (string) $beforeUnits['last_published_at']
    && (string) $afterUnits['frozen_until'] === (string) $beforeUnits['frozen_until']);
cdb_check('временный кластер удалён', calcdoc_pgen_cluster('cdtest') === null);

echo PHP_EOL . 'журнал:' . PHP_EOL;

foreach (calcdoc_pgen_log_lines(8) as $line) {
    echo '  ' . $line . PHP_EOL;
}
