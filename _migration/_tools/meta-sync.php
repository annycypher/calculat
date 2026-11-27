<?php
/**
 * Синхронизация мета-полей с головой прода (одноразово, фаза 3).
 *
 * Импорт заполнил _cd_seo_title/_cd_seo_description из meta.json панели,
 * а на проде часть значений разошлась с тем, что реально в HTML
 * (пример: /reviews/ — в панели «5 отзывов», на странице «7 отзывов»).
 * Прод — источник правды: приводим мету к голове, чтобы включённый фильтр
 * головы ничего не менял до первой правки владельца.
 *
 * Запуск: php _migration\_tools\meta-sync.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$out   = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\meta-sync.txt';
$lines = array();
$fixed = 0;
$total = 0;

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $id   = (int) $id;
        $head = (string) get_post_meta($id, CALCDOC_META_HEAD_HTML, true);

        if ($head === '') {
            continue;
        }

        $total++;

        $path = (string) get_post_meta($id, CALCDOC_META_LEGACY_PATH, true);

        if (preg_match('#<title>(.*?)</title>#su', $head, $m)) {
            $from_head = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $in_meta   = calcdoc_meta($id, CALCDOC_META_SEO_TITLE);

            if ($from_head !== '' && $from_head !== $in_meta) {
                update_post_meta($id, CALCDOC_META_SEO_TITLE, $from_head);
                $lines[] = $path . ' [title]' . "\n    было:  " . $in_meta . "\n    стало: " . $from_head;
                $fixed++;
            }
        }

        if (preg_match('#<meta\s[^>]*name=["\']description["\'][^>]*content=["\']([^"\']*)["\']#su', $head, $m)) {
            $from_head = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $in_meta   = calcdoc_meta($id, CALCDOC_META_SEO_DESCRIPTION);

            if ($from_head !== '' && $from_head !== $in_meta) {
                update_post_meta($id, CALCDOC_META_SEO_DESCRIPTION, $from_head);
                $lines[] = $path . ' [description]' . "\n    было:  " . $in_meta . "\n    стало: " . $from_head;
                $fixed++;
            }
        }
    }
}

array_unshift($lines, 'страниц: ' . $total . ', исправлено полей: ' . $fixed, '');

file_put_contents($out, implode("\n", $lines) . "\n");

echo 'страниц ' . $total . ', исправлено ' . $fixed . ' -> ' . $out . "\n";
