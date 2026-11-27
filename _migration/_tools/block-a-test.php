<?php
/**
 * _migration/_tools/block-a-test.php — проверка очереди статей (БЛОК А) на локальном сайте.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-a-test.php
 *
 * Что проверяет:
 *   1) автомат (cron) не публикует запланированную статью, пока он выключен;
 *   2) «Опубликовать созревшие» без force упирается в правило «одна статья в неделю»;
 *   3) с force публикует, дата остаётся плановой;
 *   4) суточный автомат при включённом флаге соблюдает лимит «одна в сутки»;
 *   5) временные статьи удаляются, счётчики возвращаются к исходным.
 */

$before = calcdoc_queue_counts();
echo 'ДО: ' . json_encode($before, JSON_UNESCAPED_UNICODE) . PHP_EOL;

/**
 * Создать «созревшую» статью: статус future, дата в прошлом.
 * wp_insert_post сам переводит future с прошедшей датой в publish,
 * поэтому дату ставим в будущее, а потом правим её в базе (только локальный тест).
 */
function cd_test_make_ready(string $title): int
{
    global $wpdb;

    $id = wp_insert_post(array(
        'post_type'   => 'post',
        'post_status' => 'future',
        'post_title'  => $title,
        'post_date'   => date('Y-m-d H:i:s', (int) current_time('timestamp') + 2 * HOUR_IN_SECONDS),
    ), true);

    if (is_wp_error($id)) {
        echo 'ОШИБКА вставки: ' . $id->get_error_message() . PHP_EOL;
        exit(1);
    }

    $past    = date('Y-m-d H:i:s', (int) current_time('timestamp') - HOUR_IN_SECONDS);
    $pastGmt = gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS);

    $wpdb->update(
        $wpdb->posts,
        array('post_date' => $past, 'post_date_gmt' => $pastGmt),
        array('ID' => (int) $id)
    );

    clean_post_cache((int) $id);

    return (int) $id;
}

$id1      = cd_test_make_ready('CD test queue 1');
$planned1 = (string) get_post($id1)->post_date;

echo '1. создана id=' . $id1 . ', план=' . $planned1
    . ', статус=' . get_post($id1)->post_status . PHP_EOL;
echo '   созревших: ' . count(calcdoc_queue_ready_list()) . PHP_EOL;

/* 1. Расписание WP в cron при выключенном автомате не публикует. */
if (!defined('DOING_CRON')) {
    define('DOING_CRON', true);
}

wp_update_post(array('ID' => $id1, 'post_status' => 'publish'));

echo '2. после попытки cron: статус=' . get_post($id1)->post_status
    . ' (ожидается future)' . PHP_EOL;

/* 2. Кнопка без force: правило «одна статья в неделю». */
$res1 = calcdoc_queue_publish_ready(false);
echo '3. без force: опубликовано=' . count($res1['published'])
    . ', предупреждение=' . ($res1['warning'] !== '' ? 'есть' : 'нет') . PHP_EOL;

/* 3. Кнопка с force: публикует, дата плановая. */
$res2   = calcdoc_queue_publish_ready(true);
$after1 = get_post($id1);

echo '4. с force: опубликовано=' . count($res2['published'])
    . ', статус=' . $after1->post_status
    . ', дата=' . $after1->post_date
    . ' (план ' . $planned1 . ')' . PHP_EOL;

/* 4. Суточный автомат: включён, но сегодня публикация уже была. */
$id2 = cd_test_make_ready('CD test queue 2');

$settings = calcdoc_settings();
$settings['auto_publish_off'] = false;
update_option(CALCDOC_SETTINGS_OPTION, calcdoc_sanitize_settings($settings));

calcdoc_queue_cron_run();
echo '5. автомат включён: статус второй=' . get_post($id2)->post_status
    . ' (ожидается future — сработал лимит суток)' . PHP_EOL;

$settings['auto_publish_off'] = true;
update_option(CALCDOC_SETTINGS_OPTION, calcdoc_sanitize_settings($settings));

calcdoc_queue_cron_run();
echo '6. автомат выключен: статус второй=' . get_post($id2)->post_status . PHP_EOL;

/* 5. Уборка. */
wp_delete_post($id1, true);
wp_delete_post($id2, true);

$after = calcdoc_queue_counts();
echo 'ПОСЛЕ: ' . json_encode($after, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo 'совпадает: ' . ($before === $after ? 'да' : 'НЕТ') . PHP_EOL;

echo 'журнал:' . PHP_EOL;

foreach (calcdoc_queue_log_lines(8) as $line) {
    echo '  ' . $line . PHP_EOL;
}
