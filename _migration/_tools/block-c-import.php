<?php
/**
 * _migration/_tools/block-c-import.php — импорт реестра каналов (БЛОК C)
 * из зеркала прода в локальный WordPress.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-c-import.php
 *
 * Что делает (идемпотентно, повторный запуск ничего не дублирует):
 *   — 8 каналов channels.json пишутся в опцию calcdoc_social_channels;
 *   — история снимков и отметки отправок НЕ переносятся: на проде файлов
 *     stats-history.json и posts-log.json нет вовсе, а перенос данных —
 *     это блок E (calcdoc_social_import() принимает и их, тест это проверяет);
 *   — токен бота НЕ переносится: секрет в коде и скриптах не держим,
 *     владелец вставляет его один раз в карточке бота.
 */

$dir = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup\\prod-2026-10-27'
    . '\\public_html\\content\\social\\';

/**
 * Прочитать JSON из зеркала прода.
 *
 * @return mixed
 */
function cdc_read_json(string $path)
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

$channels = cdc_read_json($dir . 'channels.json');

echo 'источник: ' . $dir . PHP_EOL;
echo 'в файле channels.json: ' . count((array) ($channels['channels'] ?? array())) . ' каналов' . PHP_EOL;

foreach (array('stats-history.json', 'posts-log.json') as $name) {
    echo 'файл ' . $name . ': ' . (is_file($dir . $name) ? 'есть' : 'на проде нет — перенос в блоке E') . PHP_EOL;
}

$res = calcdoc_social_import(array('channels' => (array) ($channels['channels'] ?? array())));

echo 'импорт: ' . json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;

$all = calcdoc_social_channels();
echo 'в реестре теперь: ' . count($all) . ' каналов, включённых '
    . count(calcdoc_social_channels_enabled()) . PHP_EOL;

foreach ($all as $c) {
    echo '  ' . $c['id'] . ' · ' . $c['platform'] . ' · «' . $c['title'] . '» · '
        . $c['mode'] . ($c['enabled'] ? '' : ' · выключен')
        . ($c['handle'] !== '' ? ' · ' . $c['handle'] : '') . PHP_EOL;
}

$totals = calcdoc_social_totals(CALCDOC_SOCIAL_DELTA_DAYS);
echo 'сводка: подписчиков ' . $totals['subscribers'] . ', просмотров ' . $totals['views_now']
    . ', прирост просмотров за ' . CALCDOC_SOCIAL_DELTA_DAYS . ' дней: '
    . ($totals['views_delta'] === null ? '—' : $totals['views_delta']) . PHP_EOL;
