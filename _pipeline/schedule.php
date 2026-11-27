<?php
/**
 * Планирование статей: ставит дату и статус `future`.
 *
 *   php8.2 schedule.php "479=2026-11-26 09:00" "480=2026-12-03 09:00"
 *
 * Даты — местное время сайта (UTC+3). GMT считаем через get_gmt_from_date(),
 * чтобы WordPress не «съел» статус и не опубликовал статью сразу.
 */
declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

foreach (array_slice($argv, 1) as $pair) {
    $parts = explode('=', $pair, 2);

    if (count($parts) !== 2) {
        echo "пропуск (нужно ID=дата): ", $pair, "\n";
        continue;
    }

    $id   = (int) $parts[0];
    $date = trim($parts[1]);
    $post = get_post($id);

    if ($post === null) {
        echo $id, ": нет такой записи\n";
        continue;
    }

    $gmt = get_gmt_from_date($date, 'Y-m-d H:i:s');

    $result = wp_update_post(array(
        'ID'            => $id,
        'post_date'     => $date,
        'post_date_gmt' => $gmt,
        'post_status'   => 'future',
        'edit_date'     => true,
    ), true);

    if (is_wp_error($result)) {
        echo $id, ": ошибка — ", $result->get_error_message(), "\n";
        continue;
    }

    $fresh = get_post($id);

    echo $id, ' ', $fresh->post_name, ': ', $fresh->post_status, ' | местное ', $fresh->post_date,
        ' | GMT ', $fresh->post_date_gmt, "\n";
}
