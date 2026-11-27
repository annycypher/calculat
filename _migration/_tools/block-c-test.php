<?php
/**
 * _migration/_tools/block-c-test.php — проверка блока C (соцсети и каналы).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-c-test.php
 *
 * Работает на временном канале cdtest и временных отметках: реестр прода
 * (8 каналов из channels.json) не меняется. Проверяет бейджи-состояния,
 * снимок в сутки, прирост за 7 дней, протяжку ряда, хранение 365 дней,
 * отметки отправок, импорт и суточный cron.
 */

/** Печать проверки. */
function cdc_check(string $label, bool $ok, string $extra = ''): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

global $wpdb;

$tableSnaps = calcdoc_core_table('social_snapshots');
$tableMarks = calcdoc_core_table('social_marks');

/* Самоочистка: если прошлый прогон оборвался на середине, временные каналы убираем сразу. */
$clean = array();

foreach (calcdoc_social_channels() as $c) {
    $cid = (string) $c['id'];

    if (strpos($cid, 'ch-vk-cd-test-channel') === 0 || $cid === 'ch-cdtest-import') {
        continue;
    }

    $clean[] = $c;
}

calcdoc_social_channels_save($clean);
$wpdb->query("DELETE FROM {$tableSnaps} WHERE channel_id LIKE 'ch-vk-cd-test-channel%'"
    . " OR channel_id = 'ch-cdtest-import'");
$wpdb->query("DELETE FROM {$tableMarks} WHERE channel_id LIKE 'ch-vk-cd-test-channel%'"
    . " OR channel_id = 'ch-cdtest-import'");

$before     = calcdoc_social_channels();
$beforeBot  = get_option(CALCDOC_SOCIAL_BOT_OPTION, null);

echo 'ДО: каналов ' . count($before) . ', снимков '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableSnaps}") . ', отметок '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableMarks}") . PHP_EOL;

/* 1. Реестр после импорта. */
echo PHP_EOL . '1. реестр после импорта' . PHP_EOL;

cdc_check('каналов 8', count($before) === 8, (string) count($before));
cdc_check('включено 8', count(calcdoc_social_channels_enabled()) === 8);

$autoCount = 0;

foreach ($before as $c) {
    if ((string) $c['mode'] === 'auto') {
        $autoCount++;
    }
}

cdc_check('авто-каналов 1 (Telegram)', $autoCount === 1, (string) $autoCount);
cdc_check('id канала сохранён из channels.json',
    calcdoc_social_channel('ch-tele-telegram-kanal-calcdoc') !== null);
cdc_check('платформа Telegram умеет авто', calcdoc_social_platform('telegram')['auto'] === true);
cdc_check('у ВК авто нет', calcdoc_social_platform('vk')['auto'] === false);

/* 2. Временный канал: создание, правка, запрет удаления авто. */
echo PHP_EOL . '2. канал: создание, правка, удаление' . PHP_EOL;

$add = calcdoc_social_channel_save(array(
    'title'    => 'CD test channel',
    'platform' => 'vk',
    'url'      => 'https://vk.com/cdtest',
    'mode'     => 'manual',
    'note'     => 'временный канал для теста',
    'enabled'  => true,
    'create'   => true,
));

cdc_check('канал создан', $add['ok'], $add['error']);

$testId = $add['id'];
$test   = calcdoc_social_channel($testId);

cdc_check('id собран из площадки и названия', $testId === 'ch-vk-cd-test-channel', $testId);
cdc_check('название и ссылка записаны',
    is_array($test) && $test['title'] === 'CD test channel' && $test['url'] === 'https://vk.com/cdtest');
cdc_check('режим auto у ВК не сохраняется',
    calcdoc_social_channel_save(array('id' => $testId, 'title' => 'CD test channel', 'platform' => 'vk',
        'url' => 'https://vk.com/cdtest', 'mode' => 'auto', 'enabled' => true))['ok']
    && (string) calcdoc_social_channel($testId)['mode'] === 'manual');

$empty = calcdoc_social_channel_save(array('title' => '   ', 'platform' => 'vk', 'create' => true));
cdc_check('пустое название не проходит', !$empty['ok'], $empty['error']);

$renamed = calcdoc_social_channel_save(array(
    'id' => $testId, 'title' => 'CD test channel 2', 'platform' => 'vk',
    'url' => 'https://vk.com/cdtest', 'mode' => 'manual', 'enabled' => true,
));
cdc_check('название обновлено', $renamed['ok']
    && (string) calcdoc_social_channel($testId)['title'] === 'CD test channel 2');

$autoDelete = calcdoc_social_channel_delete('ch-tele-telegram-kanal-calcdoc');
cdc_check('авто-канал удалить нельзя', !$autoDelete['ok'], $autoDelete['error']);
cdc_check('авто-канал на месте', calcdoc_social_channel('ch-tele-telegram-kanal-calcdoc') !== null);
cdc_check('бейдж авто-канала без ошибки = АВТО',
    strpos(calcdoc_social_badge(array('enabled' => true, 'mode' => 'auto', 'last_error' => '')), 'АВТО') !== false);
cdc_check('импортированный Telegram-канал показывает ОШИБКУ (handle не задан)',
    strpos(calcdoc_social_badge(calcdoc_social_channel('ch-tele-telegram-kanal-calcdoc')), 'ОШИБКА') !== false);
cdc_check('бейдж ручного канала = РУЧНОЙ',
    strpos(calcdoc_social_badge(calcdoc_social_channel($testId)), 'РУЧНОЙ') !== false);

$err = array_merge(calcdoc_social_channel($testId), array('last_error' => 'нет прав'));
cdc_check('бейдж канала с ошибкой = ОШИБКА', strpos(calcdoc_social_badge($err), 'ОШИБКА') !== false);
$off = array_merge(calcdoc_social_channel($testId), array('enabled' => false));
cdc_check('бейдж выключенного = выключен', strpos(calcdoc_social_badge($off), 'выключен') !== false);

/* 3. История: снимок в сутки, прирост, протяжка ряда, хранение 365 дней. */
echo PHP_EOL . '3. история цифр' . PHP_EOL;

$today  = calcdoc_social_today();
$weekAgo = calcdoc_social_add_days($today, -7);

cdc_check('снимок за сегодня записан', calcdoc_social_snapshot_put($testId, $today, 140, 1500, 'manual'));
cdc_check('второй снимок за ту же дату обновляет, а не дублирует',
    calcdoc_social_snapshot_put($testId, $today, 150, null, 'manual'));

$history = calcdoc_social_history($testId);
cdc_check('за сегодня одна запись (в сутки — один снимок)', count($history) === 1, (string) count($history));
cdc_check('подписчики обновлены до 150', (int) $history[$today]['subscribers'] === 150);
cdc_check('пустое поле просмотров не затёрло прежние', (int) $history[$today]['views'] === 1500);

calcdoc_social_snapshot_put($testId, $weekAgo, 100, 1000, 'manual');
cdc_check('в истории стало 2 записи', count(calcdoc_social_history($testId)) === 2,
    (string) count(calcdoc_social_history($testId)));

cdc_check('значение на сегодня', calcdoc_social_value_at($testId, $today, 'subscribers') === 150);
cdc_check('прирост за 7 дней +50', calcdoc_social_delta($testId, 'subscribers', 7) === 50,
    (string) calcdoc_social_delta($testId, 'subscribers', 7));
cdc_check('прирост просмотров +500', calcdoc_social_delta($testId, 'views', 7) === 500,
    (string) calcdoc_social_delta($testId, 'views', 7));

$series = calcdoc_social_series($testId, 30, 'subscribers');
cdc_check('ряд из 30 дней', count($series) === 30, (string) count($series));
cdc_check('ряд заканчивается сегодняшним значением', (int) end($series) === 150);
cdc_check('день до первого снимка = null (назад не тянем)',
    $series[calcdoc_social_add_days($today, -8)] === null);
cdc_check('пропущенный день тянется вперёд', (int) $series[calcdoc_social_add_days($today, -3)] === 100);
cdc_check('свежий снимок канала найден',
    is_array(calcdoc_social_latest($testId)) && (string) calcdoc_social_latest($testId)['date'] === $today);

calcdoc_social_snapshot_put($testId, calcdoc_social_add_days($today, -400), 1, 1, 'manual');
cdc_check('снимок старше 365 дней не хранится',
    !isset(calcdoc_social_history($testId)[calcdoc_social_add_days($today, -400)]));

$totals = calcdoc_social_totals(7);
cdc_check('сводка считает подписчиков по каналам', $totals['subscribers'] >= 150, (string) $totals['subscribers']);
cdc_check('сводка считает прирост просмотров', $totals['views_delta'] === 500, (string) $totals['views_delta']);

$totalSeries = calcdoc_social_total_series(30);
cdc_check('общий ряд 30 дней', count($totalSeries) === 30);
cdc_check('в общем ряду есть сегодняшняя сумма', (int) $totalSeries[$today] >= 150);

/* 4. Отметки отправок. */
echo PHP_EOL . '4. отметки отправок' . PHP_EOL;

$published = calcdoc_social_published_posts(1);
$postId    = count($published) > 0 ? (int) $published[0]['id'] : 0;

cdc_check('опубликованные статьи найдены', $postId > 0, (string) $postId);

cdc_check('отметка поставлена', $postId > 0 && calcdoc_social_mark_set($postId, $testId, $today, true));
cdc_check('дата отметки читается', calcdoc_social_mark($postId, $testId) === $today);
cdc_check('повторная отметка не дублируется', calcdoc_social_mark_set($postId, $testId, $today, true));

$marksCount = 0;

foreach (calcdoc_social_marks_recent(30) as $m) {
    if ((int) $m['post_id'] === $postId && (string) $m['channel_id'] === $testId) {
        $marksCount++;
    }
}

cdc_check('в списке одна отметка на пару', $marksCount === 1, (string) $marksCount);
cdc_check('отметка снята', calcdoc_social_mark_set($postId, $testId, $today, false));
cdc_check('после снятия дата пустая', calcdoc_social_mark($postId, $testId) === '');

/* 5. Токен бота: маска, формат, пустое поле. */
echo PHP_EOL . '5. токен бота' . PHP_EOL;

$hasToken = calcdoc_social_token() !== '';
$fake     = '1234567890:' . str_repeat('A', 35);

cdc_check('маска пустого токена = «не задан»', calcdoc_social_token_mask('') === 'не задан');
cdc_check('маска не показывает токен целиком',
    calcdoc_social_token_mask($fake) !== $fake && strpos(calcdoc_social_token_mask($fake), '…') !== false,
    calcdoc_social_token_mask($fake));
cdc_check('битый формат токена не сохраняется', !calcdoc_social_bot_save('просто-строка')['ok']);

if (!$hasToken) {
    cdc_check('пустой токен при отсутствии сохранённого — ошибка', !calcdoc_social_bot_save('')['ok']);
}

cdc_check('правильный токен сохраняется', calcdoc_social_bot_save($fake, '@CalcDoc_bot')['ok']);
cdc_check('токен лёг в опцию', calcdoc_social_token() === $fake);
cdc_check('в журнале токена нет', strpos(implode("\n", calcdoc_social_log_lines(40)), $fake) === false);

/* Для проверки сборщика токен временно убираем: сеть в тесте не нужна. */
delete_option(CALCDOC_SOCIAL_BOT_OPTION);

/* 6. Сборщик без токена: честные пропуски, без ошибок. */
echo PHP_EOL . '6. сборщик без токена' . PHP_EOL;

$collect = calcdoc_social_collect_all();

cdc_check('проверено каналов = включённых', $collect['checked'] === count(calcdoc_social_channels_enabled()),
    (string) $collect['checked']);
cdc_check('записей нет', $collect['saved'] === 0);
cdc_check('ошибок нет', count($collect['errors']) === 0);
cdc_check('все пропущены', count($collect['skipped']) === $collect['checked'],
    (string) count($collect['skipped']));
cdc_check('у временного канала записан last_checked',
    (string) calcdoc_social_channel($testId)['last_checked'] !== '');

/* 7. Импорт: идемпотентность каналов, снимков и отметок. */
echo PHP_EOL . '7. импорт' . PHP_EOL;

$payload = array(
    'channels'  => array(array(
        'id' => 'ch-cdtest-import', 'platform' => 'dzen', 'title' => 'CD import channel',
        'url' => 'https://dzen.ru/cdtest', 'handle' => '', 'mode' => 'manual', 'enabled' => true,
        'note' => 'импорт-тест',
    )),
    'snapshots' => array(array(
        'date' => $today, 'channel_id' => 'ch-cdtest-import', 'subscribers' => 7, 'views' => 70, 'source' => 'manual',
    )),
    'marks'     => array(array(
        'post_id' => $postId, 'channel_id' => 'ch-cdtest-import', 'date' => $today,
    )),
);

$first  = calcdoc_social_import($payload);
$second = calcdoc_social_import($payload);

cdc_check('первый прогон создал канал', $first['channels_created'] === 1, (string) $first['channels_created']);
cdc_check('первый прогон записал снимок и отметку',
    $first['snapshots'] === 1 && $first['marks'] === 1);
cdc_check('второй прогон не создал дубль канала',
    $second['channels_created'] === 0 && $second['channels_updated'] === 1);
cdc_check('второй прогон не размножил снимки',
    count(calcdoc_social_history('ch-cdtest-import')) === 1);
cdc_check('импортированный канал в реестре', calcdoc_social_channel('ch-cdtest-import') !== null);

/* 8. Cron. */
echo PHP_EOL . '8. суточный cron' . PHP_EOL;

cdc_check('событие в расписании', wp_next_scheduled(CALCDOC_SOCIAL_CRON_HOOK) !== false);
calcdoc_social_unschedule();
cdc_check('снятие события работает', wp_next_scheduled(CALCDOC_SOCIAL_CRON_HOOK) === false);
calcdoc_social_schedule();
cdc_check('повторная постановка работает', wp_next_scheduled(CALCDOC_SOCIAL_CRON_HOOK) !== false);

/* 9. Уборка: возвращаем реестр и таблицы в исходное состояние. */
echo PHP_EOL . '9. уборка' . PHP_EOL;

$keep = array();

foreach (calcdoc_social_channels() as $c) {
    if ((string) $c['id'] === $testId || (string) $c['id'] === 'ch-cdtest-import') {
        continue;
    }

    $keep[] = $c;
}

calcdoc_social_channels_save($keep);

foreach (array($testId, 'ch-cdtest-import') as $cid) {
    $wpdb->delete($tableSnaps, array('channel_id' => $cid), array('%s'));
    $wpdb->delete($tableMarks, array('channel_id' => $cid), array('%s'));
}

if ($beforeBot === null) {
    delete_option(CALCDOC_SOCIAL_BOT_OPTION);
} else {
    update_option(CALCDOC_SOCIAL_BOT_OPTION, $beforeBot, false);
}

$after = calcdoc_social_channels();

echo 'ПОСЛЕ: каналов ' . count($after) . ', снимков '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableSnaps}") . ', отметок '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableMarks}") . PHP_EOL;

cdc_check('реестр вернулся к 8 каналам', count($after) === count($before), (string) count($after));
cdc_check('временные каналы удалены',
    calcdoc_social_channel($testId) === null && calcdoc_social_channel('ch-cdtest-import') === null);
cdc_check('снимков временных каналов нет',
    (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableSnaps} WHERE channel_id = %s", $testId)) === 0);
cdc_check('отметок временных каналов нет',
    (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMarks} WHERE channel_id = %s", $testId)) === 0);

echo PHP_EOL . 'журнал:' . PHP_EOL;

foreach (calcdoc_social_log_lines(6) as $line) {
    echo '  ' . $line . PHP_EOL;
}
