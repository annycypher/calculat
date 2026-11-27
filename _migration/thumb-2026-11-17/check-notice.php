<?php
/**
 * Есть ли сообщение для админки (transient) и для какого пользователя.
 *
 * @package calcdoc-core
 */

$users = get_users(
    array(
        'fields'  => 'ID',
        'number'  => 20,
        'orderby' => 'ID',
    )
);

$found = 0;

foreach ($users as $uid) {
    $saved = get_user_meta($uid, 'calcdoc_cover_notice', true);

    if (is_array($saved) && !empty($saved['message'])) {
        $found++;
        echo 'user ' . $uid . ': ' . substr((string) $saved['message'], 0, 90) . "\n";
    }

    $value = get_transient('calcdoc_cover_notice_' . $uid);

    if ($value !== false) {
        $found++;
        echo 'user ' . $uid . ' (transient): ' . substr((string) $value, 0, 90) . "\n";
    }
}

echo 'сообщений найдено: ' . $found . "\n";
