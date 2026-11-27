<?php
/* pool3-wp-import.php — разовый импорт опубликованной pgen-партии в WordPress (unit_pair).

   Берёт payload от _game-test/pool3-wp-payload.php и создаёт/обновляет записи типа unit_pair:
   пост (title/slug/date/status) + меты _cd_head_html/_cd_main_html/_cd_body_html, attrs,
   _cd_legacy_path, _cd_import_hash, SEO-поля, _cd_unit_data и _cd_pair_*.
   Схема — та же, что у миграции (_migration/_tools/import/lib-posts.php, cd_upsert).

   Запуск (на сервере, вне веб-корня): php8.2 pool3-wp-import.php <payload.json> [--apply]
   Без --apply — только показывает, что будет сделано.
*/

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$iwFile = $argv[1] ?? '';
$iwApply = in_array('--apply', $argv ?? array(), true);
/* --meta-only: заполнить мету, статус и даты записи не менять (публикация — отдельным шагом). */
$iwMetaOnly = in_array('--meta-only', $argv ?? array(), true);
if ($iwFile === '' || !is_file($iwFile)) {
    echo "нет payload-файла\n";
    exit(1);
}
$iwRows = json_decode((string)file_get_contents($iwFile), true);
if (!is_array($iwRows)) {
    echo "payload не разобрался\n";
    exit(1);
}

$iwCreated = 0; $iwUpdated = 0; $iwDry = 0; $iwErr = 0;

foreach ($iwRows as $iw) {
    $slug = (string)($iw['slug'] ?? '');
    if ($slug === '') { $iwErr++; continue; }

    $existing = get_page_by_path($slug, OBJECT, 'unit_pair');

    /* payload может нести wp_id из базы — тогда ищем напрямую, чтобы не зависеть от слага. */
    $byId = (int)($iw['wp_id'] ?? 0);
    if ($byId > 0) {
        $cand = get_post($byId);
        if ($cand instanceof WP_Post && $cand->post_type === 'unit_pair') { $existing = $cand; }
    }

    $args = array(
        'post_type'    => 'unit_pair',
        'post_title'   => (string)$iw['title'],
        'post_name'    => $slug,
        'post_content' => '',
        'post_excerpt' => '',
    );
    if (!$iwMetaOnly) {
        $args['post_status'] = $iwApply ? 'publish' : 'draft';
        if ($iwApply) {
            $args['post_date']     = (string)$iw['date'];
            $args['post_modified'] = (string)$iw['date'];
        }
    } elseif ($existing instanceof WP_Post) {
        /* мета-режим: заголовок обновляем, статус/даты не трогаем */
        $args['post_status'] = $existing->post_status;
    } else {
        $args['post_status'] = 'draft';
    }

    if (!$iwApply) {
        $iwDry++;
        $state = $existing instanceof WP_Post ? ('есть id=' . $existing->ID . ' status=' . $existing->post_status) : 'НЕТ записи';
        echo 'DRY  ' . str_pad($slug, 36) . $state . ' · main=' . strlen((string)$iw['main']) . "\n";
        continue;
    }

    if ($existing instanceof WP_Post) {
        $args['ID'] = (int)$existing->ID;
        $id = wp_update_post(wp_slash($args), true);
        $iwUpdated++;
        $act = 'update';
    } else {
        $id = wp_insert_post(wp_slash($args), true);
        $iwCreated++;
        $act = 'create';
    }
    if (is_wp_error($id)) {
        $iwErr++;
        echo 'ERR  ' . $slug . ': ' . $id->get_error_message() . "\n";
        continue;
    }
    $id = (int)$id;

    update_post_meta($id, '_cd_legacy_path', (string)$iw['path']);
    update_post_meta($id, '_cd_head_html', wp_slash((string)$iw['head']));
    update_post_meta($id, '_cd_body_html', wp_slash((string)$iw['body']));
    update_post_meta($id, '_cd_body_attrs', (string)$iw['body_attrs']);
    update_post_meta($id, '_cd_html_attrs', (string)$iw['html_attrs']);
    update_post_meta($id, '_cd_main_html', wp_slash((string)$iw['main']));
    update_post_meta($id, '_cd_import_hash', (string)$iw['hash']);
    update_post_meta($id, '_cd_seo_title', (string)$iw['seo_title']);
    update_post_meta($id, '_cd_seo_description', (string)$iw['seo_description']);
    update_post_meta($id, '_cd_og_image', (string)$iw['og_image']);
    update_post_meta($id, '_cd_unit_data', wp_slash((string)$iw['unit_data']));
    foreach ((array)$iw['pair'] as $k => $v) {
        update_post_meta($id, '_cd_pair_' . $k, (string)$v);
    }

    echo ($act === 'create' ? 'CREATE' : 'UPDATE') . ' ' . str_pad($slug, 36) . ' id=' . $id . "\n";
}

echo 'итог: создано=' . $iwCreated . ', обновлено=' . $iwUpdated . ', dry=' . $iwDry . ', ошибок=' . $iwErr . "\n";
exit($iwErr > 0 ? 1 : 0);
