<?php
/**
 * p7-prod-metas.php — ЧТЕНИЕ мет прода (ПАКЕТ 7, ОТЧЁТ-119).
 * Только выборка: get_post_meta, без записи. Запуск на проде:
 *   php8.2 p7-prod-metas.php <wp-root> <out.json>
 */

declare(strict_types=1);

$root = rtrim((string) ($argv[1] ?? ''), '/');
$out  = (string) ($argv[2] ?? '');

if ($root === '' || !is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "нет wp-load.php в {$root}\n");
    exit(2);
}

require $root . '/wp-load.php';

$keys = array('_cd_main_html', '_cd_body_html', '_cd_head_html', '_cd_og_image', '_cd_seo_title', '_cd_seo_description');

$res = array('posts' => array(), 'raw_pages' => array(), 'counts' => array());

/* Записи типов, у которых есть сохранённая голова. */
foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary') as $t) {
    $q = new WP_Query(array(
        'post_type' => $t, 'post_status' => 'publish', 'posts_per_page' => -1,
        'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
        'update_post_term_cache' => false,
    ));
    foreach ($q->posts as $p) {
        $id = (int) $p->ID;
        $row = array('post_type' => $t, 'slug' => (string) $p->post_name);
        foreach ($keys as $k) {
            $v = get_post_meta($id, $k, true);
            $row[$k] = is_scalar($v) ? (string) $v : '';
        }
        $res['posts'][(string) $id] = $row;
    }
    wp_reset_postdata();
}

/* Сырые страницы (cd_raw_pages) — как их видит тема. */
$raw = get_option('cd_raw_pages', array());
if (is_array($raw)) {
    foreach ($raw as $k => $p) {
        if (!is_array($p)) {
            continue;
        }
        $head = (string) ($p['head'] ?? '');
        $res['raw_pages'][(string) $k] = array(
            'len_head' => strlen($head),
            'sha1_head' => sha1($head),
            'og_image' => (string) ($p['og_image'] ?? ''),
        );
    }
}

/* Только сводка по головам: sha1 и длина (тексты не выгружаем — они уже есть в живом HTML). */
foreach ($res['posts'] as $id => $row) {
    $res['counts'][$id] = array(
        'len_main' => strlen($row['_cd_main_html']),
        'len_head' => strlen($row['_cd_head_html']),
        'sha1_head' => sha1($row['_cd_head_html']),
        'og_image_meta' => $row['_cd_og_image'],
        'seo_title' => $row['_cd_seo_title'] !== '' ? 'set' : '',
        'seo_desc' => $row['_cd_seo_description'] !== '' ? 'set' : '',
    );
}

file_put_contents($out, (string) json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
echo 'OK posts=' . count($res['posts']) . ' raw=' . count($res['raw_pages']) . "\n";