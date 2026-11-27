<?php
/**
 * Запись соцпостов в мету статьи (этап 3 конвейера).
 *
 *   php8.2 set-soc.php <ID> <файл ТГ> <файл VK>
 *
 * Пишет `_cd_tg_post` и `_cd_vk_post` — те же ключи, что у партии:
 * именно их показывает реестр `CalcDoc → Партии` и счётчики в метабоксе записи.
 */
declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$id = (int) ($argv[1] ?? 0);
$tg_file = $argv[2] ?? '';
$vk_file = $argv[3] ?? '';

if ($id <= 0 || get_post($id) === null) {
    echo "нет записи с таким ID\n";
    exit(1);
}

$tg = is_file($tg_file) ? trim((string) file_get_contents($tg_file)) : '';
$vk = is_file($vk_file) ? trim((string) file_get_contents($vk_file)) : '';

if ($tg === '' || $vk === '') {
    echo "пустой пост: проверьте файлы\n";
    exit(1);
}

update_post_meta($id, '_cd_tg_post', wp_slash($tg));
update_post_meta($id, '_cd_vk_post', wp_slash($vk));

echo $id, ' ', get_post($id)->post_name, ': ТГ ', mb_strlen($tg), ' симв., VK ', mb_strlen($vk), " симв.\n";
