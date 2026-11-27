<?php
/**
 * Импорт записей: идемпотентный upsert по адресу старого сайта.
 *
 * Каждая страница опознаётся по мете _cd_legacy_path — повторный прогон
 * обновляет ту же запись и не увеличивает количество записей.
 */

declare(strict_types=1);

/**
 * Найти запись по старому адресу.
 */
function cd_find_by_path(string $path): int
{
    $ids = get_posts(array(
        'post_type'      => array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary', 'review', 'banner'),
        'post_status'    => array('publish', 'future', 'draft', 'pending', 'private'),
        'meta_key'       => CALCDOC_META_LEGACY_PATH,
        'meta_value'     => $path,
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ));

    return $ids === array() ? 0 : (int) $ids[0];
}

/**
 * Заголовок из <h1> перенесённой разметки: на сайте виден он, а не post_title.
 */
function cd_h1_from_html(string $html): string
{
    if (preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $html, $m)) {
        $text = wp_strip_all_tags($m[1]);

        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    return '';
}

/**
 * Создать или обновить запись.
 *
 * @param array{
 *     type: string,
 *     path: string,
 *     title: string,
 *     status?: string,
 *     date?: string,
 *     modified?: string,
 *     main?: string,
 *     seo_title?: string,
 *     seo_description?: string,
 *     og_image?: string,
 *     updated?: string,
 *     excerpt?: string,
 *     parent?: int
 * } $spec
 *
 * @return array{id: int, action: string}
 */
function cd_upsert(array $spec): array
{
    $path   = $spec['path'];
    $slug   = $spec['type'] === 'glossary'
        ? preg_replace('#\.html$#', '', basename($path))
        : trim((string) basename(rtrim($path, '/')), '/');

    if ($path === '/') {
        $slug = 'home-raw';
    }

    $existing = cd_find_by_path($path);
    $status   = $spec['status'] ?? 'publish';
    $date     = $spec['date'] ?? current_time('mysql');
    $modified = $spec['modified'] ?? $date;

    $args = array(
        'post_type'    => $spec['type'],
        'post_title'   => $spec['title'],
        'post_name'    => $slug,
        'post_status'  => $status,
        'post_date'    => $date,
        'post_modified' => $modified,
        'post_content' => '',
        'post_excerpt' => $spec['excerpt'] ?? '',
    );

    if (!empty($spec['parent'])) {
        $args['post_parent'] = (int) $spec['parent'];
    }

    /* Черновику и будущей записи дату публикации WP ставит сам по статусу,
       но исходную дату плана сохраняем отдельно. */
    if ($status === 'future') {
        $args['post_date']     = $date;
        $args['post_date_gmt'] = get_gmt_from_date($date);
    }

    if ($existing > 0) {
        $args['ID'] = $existing;
        $id         = wp_update_post(wp_slash($args), true);
        $action     = 'update';
    } else {
        $id     = wp_insert_post(wp_slash($args), true);
        $action = 'create';
    }

    if (is_wp_error($id)) {
        return array('id' => 0, 'action' => 'error: ' . $id->get_error_message());
    }

    $id = (int) $id;

    /* Head и тело берём из зеркала сами: у всех перенесённых страниц есть
       HTML-файл, а на главной подвал лежит внутри <main>, поэтому оболочку
       нельзя держать в теме одной копией. */
    if (!isset($spec['head']) || $spec['head'] === '') {
        $file = cd_mirror_file(CD_MIRROR, $path);

        if (is_file($file)) {
            $parsed = cd_split_html($file);

            $spec['head']       = $parsed['head'];
            $spec['body']       = $parsed['body'];
            $spec['body_attrs'] = $parsed['body_attrs'];
            $spec['html_attrs'] = $parsed['html_attrs'];
        }
    }

    update_post_meta($id, CALCDOC_META_LEGACY_PATH, $path);

    if (isset($spec['head'])) {
        update_post_meta($id, CALCDOC_META_HEAD_HTML, wp_slash($spec['head']));
    }

    if (isset($spec['body'])) {
        update_post_meta($id, CALCDOC_META_BODY_HTML, wp_slash($spec['body']));
    }

    if (isset($spec['body_attrs'])) {
        update_post_meta($id, CALCDOC_META_BODY_ATTRS, $spec['body_attrs']);
    }

    if (isset($spec['html_attrs'])) {
        update_post_meta($id, CALCDOC_META_HTML_ATTRS, $spec['html_attrs']);
    }

    if (isset($spec['main'])) {
        update_post_meta($id, CALCDOC_META_MAIN_HTML, wp_slash($spec['main']));
        update_post_meta($id, CALCDOC_META_IMPORT_HASH, cd_body_hash($spec['main']));
    }

    if (isset($spec['seo_title'])) {
        update_post_meta($id, CALCDOC_META_SEO_TITLE, $spec['seo_title']);
    }

    if (isset($spec['seo_description'])) {
        update_post_meta($id, CALCDOC_META_SEO_DESCRIPTION, $spec['seo_description']);
    }

    if (isset($spec['og_image'])) {
        update_post_meta($id, CALCDOC_META_OG_IMAGE, $spec['og_image']);
    }

    if (isset($spec['updated'])) {
        update_post_meta($id, CALCDOC_META_UPDATED, $spec['updated']);
    }

    return array('id' => $id, 'action' => $action);
}

/**
 * Записать SEO-поля и hash в мету термина (архивы категорий).
 *
 * @param array{main?: string, seo_title?: string, seo_description?: string, og_image?: string} $spec
 */
function cd_upsert_term_meta(int $term_id, array $spec): void
{
    if (isset($spec['main'])) {
        update_term_meta($term_id, CALCDOC_META_MAIN_HTML, wp_slash($spec['main']));
        update_term_meta($term_id, CALCDOC_META_IMPORT_HASH, cd_body_hash($spec['main']));
    }

    if (isset($spec['head'])) {
        update_term_meta($term_id, CALCDOC_META_HEAD_HTML, wp_slash($spec['head']));
    }

    if (isset($spec['body'])) {
        update_term_meta($term_id, CALCDOC_META_BODY_HTML, wp_slash($spec['body']));
    }

    if (isset($spec['body_attrs'])) {
        update_term_meta($term_id, CALCDOC_META_BODY_ATTRS, $spec['body_attrs']);
    }

    if (isset($spec['html_attrs'])) {
        update_term_meta($term_id, CALCDOC_META_HTML_ATTRS, $spec['html_attrs']);
    }

    if (isset($spec['seo_title'])) {
        update_term_meta($term_id, CALCDOC_META_SEO_TITLE, $spec['seo_title']);
    }

    if (isset($spec['seo_description'])) {
        update_term_meta($term_id, CALCDOC_META_SEO_DESCRIPTION, $spec['seo_description']);
    }
}

/**
 * Сохранить «сырую» страницу (главная, архивы) из разобранного HTML.
 *
 * @param array{title: string, description: string, canonical: string, og_image: string, main: string} $parsed
 */
function cd_store_raw_page(string $key, array $parsed): void
{
    calcdoc_set_raw_page($key, array(
        'title'       => $parsed['title'],
        'description' => $parsed['description'],
        'main'        => $parsed['main'],
        'hash'        => cd_body_hash($parsed['main']),
        'canonical'   => $parsed['canonical'],
        'og_image'    => $parsed['og_image'],
        'head'        => $parsed['head'] ?? '',
        'body'        => $parsed['body'] ?? '',
        'body_attrs'  => $parsed['body_attrs'] ?? '',
        'html_attrs'  => $parsed['html_attrs'] ?? '',
    ));
}
