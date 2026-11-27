<?php
/**
 * Проверка на реальном материале: черновик-копия живой статьи 41.
 * Живые файлы и текст не меняются.
 *
 * @package calcdoc-core
 */

$src_id   = 10;
$old_body = (string) get_post_meta($src_id, CALCDOC_META_BODY_HTML, true);
$old_main = (string) get_post_meta($src_id, CALCDOC_META_MAIN_HTML, true);
$content  = (string) get_post_field('post_content', $src_id);

$src_data = calcdoc_cover_data($src_id);
$source   = $src_data !== null ? calcdoc_cover_dir() . $src_data['file'] : '';
$old_ref  = (string) ($src_data['file'] ?? '');

if ($source === '' || !is_file($source)) {
    echo 'ОШИБКА: не нашёл файл обложки статьи ' . $src_id;
    exit(1);
}

require_once ABSPATH . 'wp-admin/includes/image.php';

$up_dir = wp_upload_dir();
$src_name = 'cd-real-copy-src.jpg';
$src_path = trailingslashit($up_dir['path']) . $src_name;
copy($source, $src_path);

$attach = wp_insert_attachment(
    array(
        'post_mime_type' => 'image/jpeg',
        'post_title'     => 'CD источник копии',
        'post_status'    => 'inherit',
    ),
    $src_path
);
wp_update_attachment_metadata($attach, wp_generate_attachment_metadata($attach, $src_path));

$draft = wp_insert_post(
    array(
        'post_type'    => 'post',
        'post_status'  => 'draft',
        'post_title'   => 'CD копия проверки обложки',
        'post_content' => $content,
    ),
    true
);

if (is_wp_error($draft)) {
    echo 'ОШИБКА черновика: ' . $draft->get_error_message();
    exit(1);
}

update_post_meta($draft, CALCDOC_META_BODY_HTML, $old_body);
update_post_meta($draft, CALCDOC_META_MAIN_HTML, $old_main);

$admin = (int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0);

if ($admin > 0) {
    wp_set_current_user($admin);
    delete_user_meta($admin, 'calcdoc_cover_notice');
}

update_post_meta($draft, '_thumbnail_id', $attach);

$slug = (string) get_post_field('post_name', $draft);

if ($slug === '') {
    $slug = 'post-' . $draft;
}

$jpg  = (array) glob(calcdoc_cover_dir() . $slug . '-calc-doc-*.jpg');
$card = (array) glob(calcdoc_cover_dir() . $slug . '-card-calc-doc-*.jpg');
$cardsmall = (array) glob(calcdoc_cover_dir() . $slug . '-card-calc-doc-*-480.webp');
$w480 = (array) glob(calcdoc_cover_dir() . $slug . '-calc-doc-*-480.webp');
$w768 = (array) glob(calcdoc_cover_dir() . $slug . '-calc-doc-*-768.webp');

$new_body = (string) get_post_meta($draft, CALCDOC_META_BODY_HTML, true);
$new_main = (string) get_post_meta($draft, CALCDOC_META_MAIN_HTML, true);
$name     = basename((string) ($jpg[0] ?? ''));

$strip = static function ($html) {
    $html = (string) preg_replace('#<figure class="post-cover".*?</figure>#s', '', (string) $html);
    return md5((string) preg_replace('/\s+/', ' ', $html));
};

$size = array(0, 0);
if ($jpg) {
    $info = @getimagesize((string) $jpg[0]);
    $size = array((int) ($info[0] ?? 0), (int) ($info[1] ?? 0));
}

$state = array(
    'post_id'   => (int) $draft,
    'attach_id' => (int) $attach,
    'slug'      => $slug,
    'src'       => $src_path,
);
@file_put_contents('/home/n/novidesiru/cd-real-copy-state.json', wp_json_encode($state));

echo 'draft=' . $draft . ' slug=' . $slug . ' attach=' . $attach . "\n";
echo 'файлы: jpg=' . count($jpg) . ' webp480=' . count($w480) . ' webp768=' . count($w768)
    . ' карточка=' . count($card) . ' карточка480=' . count($cardsmall) . "\n";
echo 'имя=' . $name . ' размер=' . $size[0] . 'x' . $size[1] . "\n";
echo 'фигур: всего=' . substr_count($new_body, '<figure class="post-cover"')
    . ' новая=' . (int) ($name !== '' && strpos($new_body, $name) !== false)
    . ' старая=' . (int) ($old_ref !== '' && strpos($new_body, $old_ref) !== false) . "\n";
echo 'в main-html: фигур=' . substr_count($new_main, '<figure class="post-cover"')
    . ' новая=' . (int) (strpos($new_main, $name) !== false) . "\n";
echo 'текст сохранён=' . (int) ($strip($old_body) === $strip($new_body))
    . ' main сохранён=' . (int) ($strip($old_main) === $strip($new_main)) . "\n";
echo 'сообщение владельцу=' . (int) ($admin > 0 && get_user_meta($admin, 'calcdoc_cover_notice', true) !== '') . "\n";
echo 'живая обложка на месте=' . (int) is_file($source) . "\n";
