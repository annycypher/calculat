<?php
/**
 * Два черновика-копии статьи 10 и две картинки для проверки выбора в браузере.
 *
 * Живую статью и её файлы не трогаем. _thumbnail_id у копий НЕ ставим —
 * его должен поставить выбиратель, который мы проверяем.
 *
 * @package calcdoc-core
 */

$src_id = 10;
$body   = (string) get_post_meta($src_id, CALCDOC_META_BODY_HTML, true);
$main   = (string) get_post_meta($src_id, CALCDOC_META_MAIN_HTML, true);
$data   = calcdoc_cover_data($src_id);
$source = $data !== null ? calcdoc_cover_dir() . $data['file'] : '';

if ($source === '' || !is_file($source)) {
    echo 'ОШИБКА: нет файла обложки статьи ' . $src_id;
    exit(1);
}

require_once ABSPATH . 'wp-admin/includes/image.php';

$up    = wp_upload_dir();
$att   = array();
$paths = array();

foreach (array(1, 2) as $n) {
    $path = trailingslashit($up['path']) . 'cd-picker-a' . $n . '.jpg';
    copy($source, $path);

    $att[$n] = (int) wp_insert_attachment(
        array(
            'post_mime_type' => 'image/jpeg',
            'post_title'     => 'CD выбор ' . $n,
            'post_status'    => 'inherit',
        ),
        $path
    );

    wp_update_attachment_metadata($att[$n], wp_generate_attachment_metadata($att[$n], $path));
    $paths[$n] = $path;
}

$drafts = array();

foreach (array(1 => 'CD выбор из мета-бокса', 2 => 'CD выбор из карточки статьи') as $n => $title) {
    $id = wp_insert_post(
        array(
            'post_type'    => 'post',
            'post_status'  => 'draft',
            'post_title'   => $title,
            'post_content' => (string) get_post_field('post_content', $src_id),
        ),
        true
    );

    if (is_wp_error($id)) {
        echo 'ОШИБКА черновика: ' . $id->get_error_message();
        exit(1);
    }

    update_post_meta($id, CALCDOC_META_BODY_HTML, $body);
    update_post_meta($id, CALCDOC_META_MAIN_HTML, $main);
    delete_post_meta($id, '_thumbnail_id');
    $drafts[$n] = (int) $id;
}

$admin = (int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0);

if ($admin > 0) {
    wp_set_current_user($admin);
    delete_user_meta($admin, 'calcdoc_cover_notice');
}

$strip = static function ($html) {
    $html = (string) preg_replace('#<figure class="post-cover".*?</figure>#s', '', (string) $html);

    return md5((string) preg_replace('/\s+/', ' ', $html));
};

$state = array(
    'draft1'   => $drafts[1],
    'draft2'   => $drafts[2],
    'a1'       => $att[1],
    'a2'       => $att[2],
    'path1'    => $paths[1],
    'path2'    => $paths[2],
    'src_id'   => $src_id,
    'body_md5' => $strip($body),
    'main_md5' => $strip($main),
);

file_put_contents('/home/n/novidesiru/cd-picker-state.json', (string) wp_json_encode($state));

echo 'draft1=' . $drafts[1] . ' draft2=' . $drafts[2] . ' a1=' . $att[1] . ' a2=' . $att[2]
    . ' admin=' . $admin . "\n";
