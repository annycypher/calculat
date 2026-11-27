<?php
/**
 * Включение автопубликации статей (отчёт 92).
 *
 *   py -3 run-php.py enable-autopublish.php
 *
 * Ставит auto_publish_off = false: WordPress публикует статьи по расписанию сам,
 * очередь на экране «Статьи» остаётся как резервная кнопка.
 */
declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$option = get_option(CALCDOC_SETTINGS_OPTION, array());

if (!is_array($option)) {
    $option = array();
}

$before = $option['auto_publish_off'] ?? null;
$option['auto_publish_off'] = false;
update_option(CALCDOC_SETTINGS_OPTION, $option);

echo 'auto_publish_off: ', var_export($before, true), ' → ', var_export(calcdoc_setting('auto_publish_off'), true), "\n";
echo 'ближайшая публикация: ';

$next = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'future',
    'posts_per_page' => 1,
    'fields'         => 'ids',
    'orderby'        => 'date',
    'order'          => 'ASC',
    'no_found_rows'  => true,
));

if ($next) {
    echo get_the_title((int) $next[0]), ' — ', get_the_date('d.m.Y H:i', (int) $next[0]), "\n";
    echo 'событие wp-cron publish_future_post: ', var_export(wp_next_scheduled('publish_future_post', array((int) $next[0])), true), "\n";
} else {
    echo "нет запланированных\n";
}
