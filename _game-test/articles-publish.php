<?php
/* articles-publish.php — публикация готовых статей (по явной команде владельца).
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 articles-publish.php --ids=36,40            — dry-run: что изменится;
 *   php8.2 articles-publish.php --ids=36,40 --apply    — публикация (дата = сегодня 09:00, как у остальных статей).
 *
 * После публикации плагин собирает карты и ленту; проверять: URL 200, canonical/JSON-LD, sitemap.xml, /blog/, /rss.xml.
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$apIds = array(); $apApply = false; $apTime = '09:00:00';
foreach ($argv ?? array() as $apArg) {
    if (strpos($apArg, '--ids=') === 0) { $apIds = array_filter(array_map('intval', explode(',', substr($apArg, 6)))); }
    if (strpos($apArg, '--apply') === 0) { $apApply = true; }
    if (strpos($apArg, '--time=') === 0) { $apTime = substr($apArg, 7); }
}
if (!$apIds) { fwrite(STDERR, "нужен --ids=36,40\n"); exit(1); }

$apDate = date('Y-m-d') . ' ' . $apTime;

foreach ($apIds as $apId) {
    $apPost = get_post($apId);
    if (!$apPost) { echo $apId, ": нет записи\n"; continue; }
    $apMain = strlen((string) get_post_meta($apId, '_cd_main_html', true));
    $apHead = strlen((string) get_post_meta($apId, '_cd_head_html', true));
    echo $apId, ' | ' . $apPost->post_name . ' | было: ' . $apPost->post_status . ' / ' . $apPost->post_date
       . ' | main=' . $apMain . ', head=' . $apHead . "\n";

    if ($apMain === 0) { echo "   ПРОПУСК: нет _cd_main_html\n"; continue; }

    if (!$apApply) { echo '   dry: станет publish / ' . $apDate . "\n"; continue; }

    $apRes = wp_update_post(array(
        'ID'            => $apId,
        'post_status'   => 'publish',
        'post_date'     => $apDate,
        'post_date_gmt' => get_gmt_from_date($apDate),
    ), true);

    if (is_wp_error($apRes)) { echo '   ОШИБКА: ' . $apRes->get_error_message() . "\n"; continue; }
    $apNow = get_post($apId);
    echo '   → ' . $apNow->post_status . ' / ' . $apNow->post_date . ' | ' . get_permalink($apNow) . "\n";
}
