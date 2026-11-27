<?php
/**
 * Импорт партии из WXR (отчёт 88): создаёт или обновляет черновики статей.
 *
 * Своего импортёра пишем потому, что плагин «WordPress Importer» на сайте не стоит,
 * а результат нужен ровно один: черновик + метаполя, без touching существующих статей.
 *
 *   php8.2 import-party.php /tmp/cd-party-01.wxr
 */
declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$file = $argv[1] ?? '';

if ($file === '' || !is_file($file)) {
    echo "нет файла WXR\n";
    exit(1);
}

$xml = simplexml_load_file($file);

if ($xml === false) {
    echo "WXR не разобрался\n";
    exit(1);
}

$ns       = $xml->getNamespaces(true);
$created  = 0;
$updated  = 0;
$metas    = 0;

foreach ($xml->channel->item as $item) {
    $item_wp = $item->children($ns['wp']);
    $slug    = (string) $item_wp->post_name;
    $title   = trim((string) $item->title);

    if ($slug === '' || $title === '') {
        echo "пропуск: нет slug или заголовка\n";
        continue;
    }

    $existing = get_page_by_path($slug, OBJECT, 'post');

    if ($existing instanceof WP_Post) {
        $id = (int) $existing->ID;
        wp_update_post(array('ID' => $id, 'post_title' => $title));
        $updated++;
        $state = 'обновлена';
    } else {
        $id = wp_insert_post(array(
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_status'  => 'draft',
            'post_type'    => 'post',
            'post_content' => '',
            'post_excerpt' => '',
        ), true);

        if (is_wp_error($id)) {
            echo "ошибка создания {$slug}: ", $id->get_error_message(), "\n";
            continue;
        }

        $created++;
        $state = 'создана';
    }

    foreach ($item_wp->postmeta as $meta) {
        $key   = (string) $meta->meta_key;
        $value = (string) $meta->meta_value;

        if ($key === '' || $value === '') {
            continue;
        }

        update_post_meta((int) $id, $key, wp_slash($value));
        $metas++;
    }

    $main = (string) get_post_meta((int) $id, '_cd_main_html', true);

    echo $id, ' ', $slug, ' — ', $state, ', main ', strlen($main), " байт, h1: ",
        (strpos($main, '<h1>') !== false ? 'да' : 'НЕТ'), "\n";
}

echo "\nитог: создано {$created}, обновлено {$updated}, мет записано {$metas}\n";
