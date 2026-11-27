<?php
/**
 * Донести в WordPress текст одиннадцати статей, которых не было на проде.
 *
 * На проде у этих записей нет HTML-файла (они ещё не публиковались), поэтому
 * импорт зеркала оставил их без тела. Но тексты уже написаны и лежат в
 * content/articles.json — их рендерит тот же шаблон панели, что собирает
 * страницы статического сайта (article_render), поэтому разметка, шапка и
 * подвал получаются ровно такими, как у остальных статей.
 *
 * Что делает: для каждой записи WordPress с пустым _cd_body_html находит
 * статью по slug, собирает HTML шаблоном, режет его тем же разбором, что и
 * импорт зеркала, и записывает _cd_head_html / _cd_body_html / _cd_main_html /
 * атрибуты / SEO-поля. Статус, дату и заголовок записи НЕ трогает: расписание
 * публикаций остаётся прежним.
 *
 * Запуск: php _migration\_tools\import\pending-articles.php
 */

declare(strict_types=1);

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$panel = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\admin-panel-x7k2';

require $panel . '/inc/config.php';
require $panel . '/inc/media.php';
require $panel . '/inc/article-template.php';
require_once $panel . '/inc/articles.php';
require_once __DIR__ . '/lib-split.php';

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\pending-articles.txt';
$lines = array();

/* Очередь статей панели: slug → запись целиком (статус, поля, обложка). */
$json  = (string) file_get_contents(CONTENT_DIR . '/articles.json');
$data  = json_decode($json, true);
$queue = array();

foreach ((array) ($data['articles'] ?? array()) as $a) {
    $slug = (string) ($a['fields']['slug'] ?? '');
    if ($slug !== '') {
        $queue[$slug] = $a;
    }
}

$lines[] = 'статей в очереди панели: ' . count($queue);

/* Записи WordPress без тела. */
$ids = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => array('publish', 'future', 'draft', 'pending', 'private'),
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'orderby'        => 'ID',
    'order'          => 'ASC',
));

$filled = 0;
$missed = array();

/* Эталон оболочки: у перенесённых из зеркала страниц «до <main>» — прод-копия.
   На сайте несколько вариантов шапки, поэтому запоминаем все встреченные:
   для новой страницы берём ту, что совпадает с её шапкой. */
$pre_seen = array();

$legacy_ids = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'meta_query'     => array(array('key' => CALCDOC_META_LEGACY_PATH, 'compare' => 'EXISTS')),
));

foreach ($legacy_ids as $legacy_id) {
    $legacy_body = (string) get_post_meta((int) $legacy_id, CALCDOC_META_BODY_HTML, true);
    $pos         = strpos($legacy_body, '<main');

    if ($pos === false) {
        continue;
    }

    $pre  = substr($legacy_body, 0, $pos);
    $hash = md5($pre);
    $pre_seen[$hash] = array('pre' => $pre, 'n' => (int) ($pre_seen[$hash]['n'] ?? 0) + 1);
}

$force = in_array('force', (array) ($argv ?? array()), true);

foreach ($ids as $id) {
    $id = (int) $id;

    $post = get_post($id);
    $slug = (string) $post->post_name;

    if (!isset($queue[$slug])) {
        if ((string) get_post_meta($id, CALCDOC_META_BODY_HTML, true) === '') {
            $missed[] = "#{$id} {$slug} — нет в articles.json";
        }
        continue;
    }

    /* Повторный прогон (force) трогает только те статьи, которых не было на
       проде: остальные — байт-в-байт копии страниц сайта, их не пересобираем. */
    $queue_status = (string) ($queue[$slug]['status'] ?? '');
    $is_pending   = in_array($queue_status, array('scheduled', 'draft-hold'), true);
    $has_body     = (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true) !== '';

    if ($has_body && ! ($force && $is_pending)) {
        continue;
    }

    $fields = (array) $queue[$slug]['fields'];

    /* Даты — из расписания WordPress: они попадут и в видимую строку
       «Обновлено», и в JSON-LD статьи. */
    $fields['date_published'] = substr((string) $post->post_date, 0, 10);
    $fields['date_modified']  = substr((string) $post->post_modified, 0, 10);

    $rendered = article_render($fields);

    if (empty($rendered['ok'])) {
        $missed[] = "#{$id} {$slug} — шаблон не собрал: " . (string) $rendered['error'];
        continue;
    }

    $tmp = tempnam(sys_get_temp_dir(), 'cdart');
    file_put_contents($tmp, (string) $rendered['html']);
    $parts = cd_split_html($tmp);
    unlink($tmp);

    if ($parts['body'] === '' || $parts['main'] === '' || strpos($parts['body'], '<main') === false) {
        $missed[] = "#{$id} {$slug} — разбор не нашёл тело или <main>";
        continue;
    }

    /* Подгоняем шапку к прод-копии: шаблон панели ставит на один перевод
       строки меньше после </header>, чем страницы сайта. Ищем среди шапок
       перенесённых страниц ту, что совпадает с нашей с точностью до концевых
       пробелов, и добираем недостающие переводы строки точно после </header>. */
    $pos     = strpos($parts['body'], '<main');
    $new_pre = $pos === false ? '' : substr($parts['body'], 0, $pos);
    $ref_pre = '';

    foreach ($pre_seen as $item) {
        if (rtrim($item['pre']) === rtrim($new_pre) && strlen($item['pre']) > strlen($new_pre)) {
            $ref_pre = $item['pre'];
            break;
        }
    }

    if ($ref_pre !== '') {
        $pad = strlen($ref_pre) - strlen($new_pre);

        if ($pad > 0) {
            $parts['body'] = (string) preg_replace(
                '#</header>#i',
                '</header>' . str_repeat("\n", $pad),
                $parts['body'],
                1
            );
        }
    }

    update_post_meta($id, CALCDOC_META_HEAD_HTML, wp_slash($parts['head']));
    update_post_meta($id, CALCDOC_META_BODY_HTML, wp_slash($parts['body']));
    update_post_meta($id, CALCDOC_META_BODY_ATTRS, $parts['body_attrs']);
    update_post_meta($id, CALCDOC_META_HTML_ATTRS, $parts['html_attrs']);
    update_post_meta($id, CALCDOC_META_MAIN_HTML, wp_slash($parts['main']));
    update_post_meta($id, CALCDOC_META_IMPORT_HASH, cd_body_hash($parts['main']));

    if ((string) ($fields['seo_title'] ?? '') !== '') {
        update_post_meta($id, CALCDOC_META_SEO_TITLE, (string) $fields['seo_title']);
    }

    if ((string) ($fields['description'] ?? '') !== '') {
        update_post_meta($id, CALCDOC_META_SEO_DESCRIPTION, (string) $fields['description']);
    }

    if ($parts['og_image'] !== '') {
        update_post_meta($id, CALCDOC_META_OG_IMAGE, $parts['og_image']);
    }

    update_post_meta($id, CALCDOC_META_UPDATED, (string) $fields['date_modified']);

    $filled++;
    $lines[] = sprintf(
        '#%d %s | %s | %s | тело %d, <main> %d, head %d | og %s',
        $id,
        $slug,
        (string) $post->post_status,
        substr((string) $post->post_date, 0, 10),
        strlen($parts['body']),
        strlen($parts['main']),
        strlen($parts['head']),
        $parts['og_image'] !== '' ? 'да' : 'нет'
    );
}

/* Контроль: не осталось ли записей без тела. */
$left = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => array('publish', 'future', 'draft', 'pending', 'private'),
    'posts_per_page' => -1,
    'fields'         => 'ids',
));

$empty = array();

foreach ($left as $id) {
    if ((string) get_post_meta((int) $id, CALCDOC_META_BODY_HTML, true) === '') {
        $empty[] = '#' . (int) $id;
    }
}

$lines[] = 'заполнено тел: ' . $filled;
$lines[] = 'без тела осталось: ' . (count($empty) > 0 ? implode(', ', $empty) : 'нет');

if (count($missed) > 0) {
    $lines[] = 'проблемы:';
    foreach ($missed as $m) {
        $lines[] = '  ! ' . $m;
    }
}

$text = implode("\n", $lines) . "\n";
file_put_contents($out, $text);
echo $text;
