<?php
/* raw-pages-to-pages.php — Э2 ТЗ «Единый источник = WordPress»: перенос контента архивов
   из опции cd_raw_pages в обычные страницы WP (по одной на архив).

   Что делает:
     • для пяти ключей (home, tool_archive, unit_archive, game_archive, glossary_archive)
       создаёт/обновляет страницу (тип page, статус draft) с метой `_cd_legacy_path` = адрес архива;
     • копирует в меты страницы head/main/body, attrs, hash, SEO-поля, обложку — байт-в-байт из опции;
     • опцию cd_raw_pages НЕ меняет: она остаётся запасным вариантом;
     • включает флаг `calcdoc_raw_from_pages`, после которого плагин читает контент из страниц.

   Запуск на сервере (wp-load доступен):
     php8.2 raw-pages-to-pages.php            — dry-run: что будет создано/обновлено
     php8.2 raw-pages-to-pages.php --apply    — записать страницы
     php8.2 raw-pages-to-pages.php --flag=on|off — включить/выключить чтение из страниц

   Идемпотентно: повторный --apply обновляет те же страницы, дублей не создаёт.
*/

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$rpApply = in_array('--apply', $argv ?? array(), true);
$rpFlag  = '';
foreach ((array)($argv ?? array()) as $rpA) {
    if (strpos($rpA, '--flag=') === 0) { $rpFlag = substr($rpA, 7); }
}

if ($rpFlag === 'on' || $rpFlag === 'off') {
    update_option('calcdoc_raw_from_pages', $rpFlag === 'on' ? 1 : 0);
    echo 'флаг calcdoc_raw_from_pages = ' . (get_option('calcdoc_raw_from_pages') ? 'on' : 'off') . "\n";
    exit(0);
}

$rpOption = get_option('cd_raw_pages');
$rpMap    = array(
    'home'             => '/',
    'tool_archive'     => '/calculators/',
    'unit_archive'     => '/converters/unit-converter/',
    'game_archive'     => '/games/',
    'glossary_archive' => '/glossary/',
);

$rpCreated = 0; $rpUpdated = 0; $rpSkip = 0; $rpErr = 0;

foreach ($rpMap as $rpKey => $rpPath) {
    $rpRow = (array)($rpOption[$rpKey] ?? array());
    if (empty($rpRow['main'])) { echo 'SKIP ' . $rpKey . " (в опции пусто)\n"; $rpSkip++; continue; }

    $rpFound = get_posts(array(
        'post_type'   => 'page', 'post_status' => array('publish', 'draft', 'private'),
        'numberposts' => 1, 'meta_key' => '_cd_legacy_path', 'meta_value' => $rpPath,
    ));

    $rpArgs = array(
        'post_type'    => 'page',
        'post_title'   => 'CalcDoc: контент архива ' . $rpPath,
        'post_name'    => 'cd-archive-' . str_replace('_', '-', $rpKey),
        'post_status'  => 'draft',
        'post_content' => '',
    );
    if ($rpFound) { $rpArgs['ID'] = (int)$rpFound[0]->ID; }

    if (!$rpApply) {
        echo 'DRY  ' . ($rpFound ? 'update' : 'create') . ' ' . $rpPath
           . ' main=' . strlen((string)$rpRow['main']) . "\n";
        continue;
    }

    if ($rpFound) { $rpId = wp_update_post(wp_slash($rpArgs), true); $rpUpdated++; }
    else          { $rpId = wp_insert_post(wp_slash($rpArgs), true); $rpCreated++; }

    if (is_wp_error($rpId)) { echo 'ERR  ' . $rpPath . ': ' . $rpId->get_error_message() . "\n"; $rpErr++; continue; }

    update_post_meta($rpId, '_cd_legacy_path', $rpPath);
    update_post_meta($rpId, '_cd_head_html', wp_slash((string)($rpRow['head'] ?? '')));
    update_post_meta($rpId, '_cd_main_html', wp_slash((string)$rpRow['main']));
    update_post_meta($rpId, '_cd_body_html', wp_slash((string)($rpRow['body'] ?? '')));
    update_post_meta($rpId, '_cd_body_attrs', (string)($rpRow['body_attrs'] ?? ''));
    update_post_meta($rpId, '_cd_html_attrs', (string)($rpRow['html_attrs'] ?? ''));
    update_post_meta($rpId, '_cd_import_hash', (string)($rpRow['hash'] ?? ''));
    update_post_meta($rpId, '_cd_seo_title', (string)($rpRow['title'] ?? ''));
    update_post_meta($rpId, '_cd_seo_description', (string)($rpRow['description'] ?? ''));
    update_post_meta($rpId, '_cd_og_image', (string)($rpRow['og_image'] ?? ''));

    echo ($rpFound ? 'UPDATE' : 'CREATE') . ' ' . $rpPath . ' id=' . $rpId
       . ' main=' . strlen((string)$rpRow['main']) . "\n";
}

echo 'итог: создано=' . $rpCreated . ', обновлено=' . $rpUpdated . ', пропущено=' . $rpSkip . ', ошибок=' . $rpErr . "\n";
echo 'флаг calcdoc_raw_from_pages = ' . (get_option('calcdoc_raw_from_pages') ? 'on' : 'off') . "\n";
exit($rpErr > 0 ? 1 : 0);
