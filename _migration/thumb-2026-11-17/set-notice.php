<?php
/**
 * Поставить сообщение владельцу вручную (проверка показа в админке).
 *
 * @package calcdoc-core
 */

$admin = (int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0);

if ($admin <= 0) {
    echo 'нет администратора';
    exit(1);
}

update_user_meta(
    $admin,
    'calcdoc_cover_notice',
    array(
        'message' => 'Картинка записи сохранена: она показана в начале статьи и в карточке блога.',
        'time'    => time(),
    )
);

echo 'сообщение поставлено для ' . $admin;
