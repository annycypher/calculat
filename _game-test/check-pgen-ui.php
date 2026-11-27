<?php
/* _game-test/check-pgen-ui.php — проверки П.2/П.3 (Programmatic Center + очередь Вордстата).
   Что проверяем:
     1) арифметика счётчиков и превью пар (только чтение);
     2) поведение новых операций на синтетических данных: «Освободить черновики», «Собрать партию
        из готовых»;
     3) очередь приоритета из Вордстата и порядок генерации;
     4) наличие новых кнопок/подписей в pgen.php, inc/pgen.php, seo/wordstat.php.
   Данные панели берём из ЛОКАЛЬНОЙ папки content/: перед прогоном файлы сохраняются, после —
   восстанавливаются. Прод не затрагивается (никаких сетевых вызовов).
   Запуск:  php _game-test/check-pgen-ui.php
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/pgen.php';
require $root . '/admin-panel-x7k2/inc/wordstat.php';

$pass = 0; $fail = 0;
function t(string $name, bool $ok, string $got = ''): void {
    global $pass, $fail;
    if ($ok) { $pass++; echo "  OK   " . $name . PHP_EOL; }
    else { $fail++; echo "  ФЕЙЛ " . $name . ($got !== '' ? '  → ' . $got : '') . PHP_EOL; }
}

/* ── 0. Сохраняем локальные файлы данных, чтобы вернуть их после проверок ── */
$files = array(pgen_items_file(), pgen_parties_file(), pgen_queue_file(), pgen_clusters_file());
$saved = array();
foreach ($files as $f) { $saved[$f] = is_file($f) ? (string)file_get_contents($f) : null; }
$restore = function () use ($files, $saved) {
    foreach ($files as $f) {
        if ($saved[$f] === null) { if (is_file($f)) { @unlink($f); } }
        else { @file_put_contents($f, $saved[$f]); }
    }
};
register_shutdown_function($restore);

echo "1. Датасет и базовые счётчики" . PHP_EOL;
$total = pgen_pairs_total();
t('датасет = 174 пары', $total === 174, (string)$total);
foreach ($files as $f) { if (is_file($f)) { @unlink($f); } }
t('на пустых данных свободно 174', pgen_free_keys() === 174, (string)pgen_free_keys());
$preview = pgen_next_preview(3);
t('превью отдаёт 3 пары', count($preview) === 3, (string)count($preview));
$pvUrl = (count($preview) > 0) ? pgen_url($preview[0]) : '';
t('в превью есть заголовок и URL страницы', isset($preview[0]['title']) && strpos($pvUrl, '/converters/unit-converter/') === 0, $pvUrl);
t('превью ничего не создаёт', count(pgen_items()) === 0, (string)count(pgen_items()));

echo "2. Освобождение черновиков и сбор партии из готовых" . PHP_EOL;
$pub = array(
    'id' => 'units-kg-lb', 'cluster' => 'units', 'key' => 'kg-lb', 'slug' => 'kilogrammy-v-funty',
    'title' => 'test', 'url' => '/converters/unit-converter/kilogrammy-v-funty/',
    'data_json' => pgen_pair('kg-lb'), 'status' => 'published', 'qa_score' => 100, 'qa_words' => 500,
    'qa_problems' => array(), 'created_at' => '2026-09-28', 'party_id' => 'p-2026-09-28-1', 'published_at' => '2026-09-28 08:37',
);
$rdy = array(
    'id' => 'units-mg-g', 'cluster' => 'units', 'key' => 'mg-g', 'slug' => 'milligrammy-v-grammy',
    'title' => 'test2', 'url' => '/converters/unit-converter/milligrammy-v-grammy/',
    'data_json' => pgen_pair('mg-g'), 'status' => 'ready', 'qa_score' => 95, 'qa_words' => 500,
    'qa_problems' => array(), 'created_at' => '2026-09-28', 'party_id' => '', 'published_at' => '',
);
$drf = array(
    'id' => 'units-g-kg', 'cluster' => 'units', 'key' => 'g-kg', 'slug' => 'grammy-v-kilogrammy',
    'title' => 'test3', 'url' => '/converters/unit-converter/grammy-v-kilogrammy/',
    'data_json' => pgen_pair('g-kg'), 'status' => 'draft', 'qa_score' => 0, 'qa_words' => 0,
    'qa_problems' => array(), 'created_at' => '2026-09-28', 'party_id' => '', 'published_at' => '',
);
pgen_items_save(array($pub, $rdy, $drf));
pgen_parties_save(array(array(
    'id' => 'p-2026-09-28-1', 'cluster' => 'units', 'created_at' => '2026-09-28',
    'scheduled_at' => '2026-09-28', 'published_at' => '2026-09-28 08:37', 'status' => 'published',
    'items' => array('units-kg-lb'),
)));
t('свободно 171 (174 − 3 занятых)', pgen_free_keys() === 171, (string)pgen_free_keys());

$drop = pgen_drop_unused_drafts();
t('удалён 1 незанятый черновик', $drop['ok'] && $drop['dropped'] === 1, (string)$drop['dropped']);
t('копия pgen-items.json сделана', (string)$drop['backup'] !== '' && is_file((string)$drop['backup']), (string)$drop['backup']);
$left = pgen_items();
t('осталось 2 записи', count($left) === 2, (string)count($left));
$ids = array();
foreach ($left as $it) { $ids[] = (string)$it['id']; }
t('опубликованная не тронута', in_array('units-kg-lb', $ids, true));
t('после удаления свободно 172', pgen_free_keys() === 172, (string)pgen_free_keys());

$pf = pgen_party_from_ready();
t('партия собрана из 1 готовой', $pf['ok'] && $pf['count'] === 1, (string)($pf['error'] ?? $pf['count']));
t('id партии в формате p-ГГГГ-ММ-ДД-N', (bool)preg_match('/^p-\d{4}-\d{2}-\d{2}-\d+$/', (string)($pf['party']['id'] ?? '')), (string)($pf['party']['id'] ?? ''));
t('в партии именно готовый без партии', (array)($pf['party']['items'] ?? array()) === array('units-mg-g'));
$again = pgen_party_from_ready();
t('повторный сбор ничего не находит', empty($again['ok']) && (string)$again['error'] !== '', (string)($again['error'] ?? ''));

echo "3. Очередь приоритета из Вордстата" . PHP_EOL;
$usedKeys = pgen_used_keys();
$freeAll = array();
foreach (pgen_pairs() as $key => $p) {
    if (!isset($usedKeys[$key])) { $freeAll[(string)$key] = (string)$p['slug']; }
}
$firstFreeKey = (string)key($freeAll);                 // первый свободный по порядку датасета
$freeKey = ''; $freeSlug = '';
foreach ($freeAll as $k => $s) { $freeKey = (string)$k; $freeSlug = (string)$s; }   // последний свободный — он не первый
t('для теста берём пару НЕ первую в датасете', $freeKey !== '' && $freeKey !== $firstFreeKey, $freeKey . ' vs ' . $firstFreeKey);
t('есть свободная пара для теста', $freeSlug !== '' && $freeKey !== '', $freeSlug);
t('слаг → ключ работает', wordstat_pgen_slug_key($freeSlug) === $freeKey, wordstat_pgen_slug_key($freeSlug));
$add = wordstat_pgen_queue_add(array(array('phrase' => 'тестовая фраза', 'slug' => $freeSlug, 'freq' => 12345)));
t('в очередь добавлена 1 пара', $add['ok'] && $add['added'] === 1 && $add['total'] === 1, json_encode($add, JSON_UNESCAPED_UNICODE));
$add2 = wordstat_pgen_queue_add(array(array('phrase' => 'тестовая фраза', 'slug' => $freeSlug, 'freq' => 100)));
t('повтор с меньшей частотой не плодит записей', $add2['total'] === 1, json_encode($add2, JSON_UNESCAPED_UNICODE));
$first = pgen_next_keys(1);
t('при включённом приоритете пара идёт первой', (count($first) === 1 && $first[0] === $freeKey), implode(',', $first));
pgen_queue_set_priority(false);
$first2 = pgen_next_keys(1);
t('при выключенном приоритете первым идёт порядок датасета',
    (count($first2) === 1 && $first2[0] === $firstFreeKey), implode(',', $first2) . ' (ждали ' . $firstFreeKey . ')');
pgen_queue_set_priority(true);
t('очередь очищается', wordstat_pgen_queue_clear() && wordstat_pgen_queue_count() === 0, (string)wordstat_pgen_queue_count());

echo "4. Проверка индексации: без GSC-модуля не падает и не врёт" . PHP_EOL;
$ic = pgen_cron_index_check();
t('без GSC-модуля ok=false с понятной причиной', empty($ic['ok']) && (string)$ic['error'] === 'GSC-модуль не подключён', (string)($ic['error'] ?? ''));
t('метод в ответе — url-inspection', (string)($ic['method'] ?? '') === 'url-inspection', (string)($ic['method'] ?? ''));

echo "6. Публикация не теряет историю проверок (merge кластера)" . PHP_EOL;
pgen_clusters_save(array('units' => array(
    'name' => 'Конверсии единиц', 'last_published_at' => '2026-09-28',
    'index_check' => array('checked_at' => '2026-10-12 05:26:51', 'ok' => true, 'checked' => 10,
                           'indexed' => 5, 'percent' => 50, 'verdict' => 'wait'),
    'index_history' => array(array('at' => '2026-10-12 05:26', 'checked' => 10, 'indexed' => 5,
                                   'percent' => 50, 'verdict' => 'wait')),
)));
pgen_cluster_mark_published();
$after = pgen_clusters();
t('index_check сохранён при публикации', isset($after['units']['index_check']['percent'])
    && (int)$after['units']['index_check']['percent'] === 50, json_encode($after['units']['index_check'] ?? null, JSON_UNESCAPED_UNICODE));
t('index_history сохранён при публикации', isset($after['units']['index_history'])
    && count($after['units']['index_history']) === 1, (string)count((array)($after['units']['index_history'] ?? array())));
t('last_published_at обновился на сегодня', (string)$after['units']['last_published_at'] === date('Y-m-d'), (string)$after['units']['last_published_at']);
pgen_index_check_save(array('ok' => true, 'checked' => 10, 'indexed' => 6, 'percent' => 60, 'verdict' => 'wait',
    'details' => array(), 'freeze_allowed' => false, 'cluster_age_days' => 14, 'api_errors' => 0, 'error' => ''));
$after = pgen_clusters();
t('удачная проверка дописана в историю (стало 2)', count($after['units']['index_history']) === 2, (string)count($after['units']['index_history']));
pgen_index_check_save(array('ok' => false, 'error' => 'нет ключа'));
$after = pgen_clusters();
t('неудачная проверка в историю не пишется', count($after['units']['index_history']) === 2, (string)count($after['units']['index_history']));

echo "7. Кнопки и подписи в файлах" . PHP_EOL;
$pgenPage = (string)file_get_contents($root . '/admin-panel-x7k2/pgen.php');
$pgenLib  = (string)file_get_contents($root . '/admin-panel-x7k2/inc/pgen.php');
$wsPage   = (string)file_get_contents($root . '/admin-panel-x7k2/seo/wordstat.php');
$needPage = array(
    'карточка «Как это работает»'              => 'Как это работает — порядок действий',
    'заголовок «Шаг 1. Сгенерировать партию из датасета»' => 'Шаг 1. Сгенерировать партию из датасета',
    'кнопка «2. Пересчитать QA»'               => '2. Пересчитать QA',
    'кнопка «3. Опубликовать (создать файлы)»' => '3. Опубликовать (создать файлы)',
    'ссылка «4. Залить на хостинг»'            => '4. Залить на хостинг',
    'ссылка «5. Проверить индексацию»'         => '5. Проверить индексацию',
    'анкор pgen-index'                         => 'id="pgen-index"',
    'карточка превью пар'                      => 'Превью: что попадёт в следующую партию',
    'карточка приоритета'                      => 'Приоритет из Вордстата (ключевые слова)',
    'кнопка «Освободить незанятые черновики»'  => 'Освободить незанятые черновики',
    'кнопка «Собрать партию из готовых»'       => 'Собрать партию из готовых',
    'кнопка «Проверить индексацию сейчас»'     => 'Проверить индексацию сейчас',
    'op drop_drafts'                           => 'value="drop_drafts"',
    'op party_from_ready'                      => 'value="party_from_ready"',
    'op index_now'                             => 'value="index_now"',
    'op priority'                              => 'value="priority"',
    'продлённый вердикт'                       => 'Продлённый вердикт',
    'копирование URL: блок списка'             => 'Список URL для копирования',
    'копирование URL: поле «все опубликованные»' => 'id="pgi-all"',
    'копирование URL: поле «не проиндексированные»' => 'id="pgi-miss"',
    'копирование URL: кнопка партии трекера'   => 'Копировать все URL партии',
    'копирование URL: кнопка у каждого URL'    => 'copy-btn',
    'копирование URL: JS-обработчик'           => 'navigator.clipboard.writeText(field.value)',
    'динамика проверок в карточке'             => 'Динамика проверок',
);
foreach ($needPage as $label => $needle) {
    t($label, strpos($pgenPage, $needle) !== false);
}
$needLib = array(
    'PGEN_FREEZE_MIN_DAYS'       => 'PGEN_FREEZE_MIN_DAYS',
    'URL Inspection в проверке'  => 'seo_gsc_inspect_url($key, $site',
    'учёт возраста кластера'     => 'cluster_age_days',
    'freeze_allowed в ответе'    => 'freeze_allowed',
    'приоритет в pgen_next_keys' => 'pgen_priority_keys()',
    'details сохраняются в состоянии кластера' => "=> array_slice((array)(\$res['details']",
    'история проверок пишется'                 => "['index_history'] = \$hist",
    'merge кластера при публикации'            => 'function pgen_cluster_mark_published',
);
foreach ($needLib as $label => $needle) {
    t('inc/pgen.php: ' . $label, strpos($pgenLib, $needle) !== false);
}
$needWs = array(
    'карточка очереди'            => 'Очередь генерации pgen (кластер units)',
    'op pgen_queue'               => 'value="pgen_queue"',
    'op pgen_queue_clear'         => 'value="pgen_queue_clear"',
    'честное сообщение про 0 пар' => 'Ноль распознанных пар',
);
foreach ($needWs as $label => $needle) {
    t('seo/wordstat.php: ' . $label, strpos($wsPage, $needle) !== false);
}

echo PHP_EOL . 'Итог: OK ' . $pass . ', ФЕЙЛ ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
