<?php
/**
 * Автотест: «изображение записи» превращается в обложку статьи.
 *
 * Работает на черновике CD-COVER-TEST: живой сайт не меняется, в конце
 * черновик, вложение и файлы удаляются.
 *
 * @package calcdoc-core
 */

$GLOBALS['cd_checks'] = 0;
$GLOBALS['cd_fails']  = 0;

function cd_check(string $name, bool $ok, string $extra = ''): void
{
    $GLOBALS['cd_checks']++;

    if (!$ok) {
        $GLOBALS['cd_fails']++;
    }

    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($extra !== '' ? ' — ' . $extra : '') . "\n";
}

$dir   = calcdoc_cover_dir();
$src   = $dir . 'avto1-calc-doc-a358.jpg';
$clean = array();

cd_check('исходная картинка на месте', is_readable($src));

/* Черновик статьи с местом под обложку. */
$post_id = (int) wp_insert_post(array(
    'post_type'   => 'post',
    'post_status' => 'draft',
    'post_title'  => 'CD-COVER-TEST',
    'post_name'   => 'cd-cover-test',
));

$body = '<main><div class="prose"><p>Проверка обложки.</p></div></main>';
update_post_meta($post_id, CALCDOC_META_BODY_HTML, $body);
update_post_meta($post_id, CALCDOC_META_MAIN_HTML, calcdoc_body_parts($body)['inner']);

cd_check('черновик создан', $post_id > 0, (string) $post_id);

/* Вложение из файла сайта. */
$bits = wp_upload_bits('cd-cover-test.jpg', null, (string) file_get_contents($src));
cd_check('файл вложения записан', empty($bits['error']), (string) ($bits['error'] ?? ''));

$attach_id = (int) wp_insert_attachment(array(
    'post_mime_type' => 'image/jpeg',
    'post_title'     => 'CD-COVER-TEST',
    'post_status'    => 'inherit',
), (string) $bits['file']);

require_once ABSPATH . 'wp-admin/includes/image.php';
wp_generate_attachment_metadata($attach_id, (string) $bits['file']);

cd_check('вложение создано', $attach_id > 0, (string) $attach_id);
$clean[] = (string) $bits['file'];

/* Выбираем картинку записи — как это делает владелец. */
update_post_meta($post_id, '_thumbnail_id', $attach_id);

$files = (array) glob($dir . 'cd-cover-test-calc-doc-*.jpg');
$webps = (array) glob($dir . 'cd-cover-test-calc-doc-*.webp');
$cards = (array) glob($dir . 'cd-cover-test-card-calc-doc-*.jpg');
$card_small = (array) glob($dir . 'cd-cover-test-card-calc-doc-*-480.webp');

cd_check('обложка статьи создана', count($files) === 1, implode(', ', array_map('basename', $files)));
cd_check('webp 480 и 768 созданы', count($webps) === 2, implode(', ', array_map('basename', $webps)));
cd_check('карточка создана', count($cards) === 1, implode(', ', array_map('basename', $cards)));
cd_check('малая карточка webp 480 создана', count($card_small) === 1, implode(', ', array_map('basename', $card_small)));

$new_body = (string) get_post_meta($post_id, CALCDOC_META_BODY_HTML, true);
$new_file = basename((string) ($files[0] ?? ''));

cd_check('обложка вставлена в текст', $new_file !== '' && strpos($new_body, $new_file) !== false);
cd_check('фигура одна', substr_count($new_body, '<figure class="post-cover"') === 1);
cd_check('текст статьи не потерян', strpos($new_body, 'Проверка обложки.') !== false);

/* Размеры и формат файлов. */
$size  = @getimagesize((string) ($files[0] ?? ''));
$ratio = is_array($size) && (int) $size[1] > 0 ? (int) $size[0] / (int) $size[1] : 0;

cd_check('пропорции 1200:630', abs($ratio - 1200 / 630) < 0.02, is_array($size) ? $size[0] . 'x' . $size[1] : '-');
cd_check('не больше 1200 по ширине', is_array($size) && (int) $size[0] <= 1200, is_array($size) ? (string) $size[0] : '-');

$small = @getimagesize((string) ($webps[0] ?? ''));
cd_check('webp читается', is_array($small) && (int) $small[0] > 0, is_array($small) ? $small[0] . 'px' : '-');

/* Замена картинки: старые файлы уходят, фигура остаётся одна. */
$second = wp_upload_bits('cd-cover-test-2.jpg', null, (string) file_get_contents($src));
$attach2 = (int) wp_insert_attachment(array(
    'post_mime_type' => 'image/jpeg',
    'post_title'     => 'CD-COVER-TEST-2',
    'post_status'    => 'inherit',
), (string) $second['file']);

wp_generate_attachment_metadata($attach2, (string) $second['file']);
$clean[] = (string) $second['file'];

update_post_meta($post_id, '_thumbnail_id', $attach2);

$files2 = (array) glob($dir . 'cd-cover-test-calc-doc-*.jpg');
$body2  = (string) get_post_meta($post_id, CALCDOC_META_BODY_HTML, true);

cd_check('после замены один файл обложки', count($files2) === 1, (string) count($files2));
cd_check('после замены одна фигура', substr_count($body2, '<figure class="post-cover"') === 1);
cd_check('в тексте новая картинка', strpos($body2, basename((string) ($files2[0] ?? ''))) !== false);

/* Инструменты: обложки у них нет, файлы не создаются. */
$tool_before = (string) get_post_meta(74, CALCDOC_META_BODY_HTML, true);
$tool_result = calcdoc_cover_thumb_apply(74, $attach2);

cd_check('инструмент не трогаем', !$tool_result['ok'] && $tool_result['state'] === 'not_article', $tool_result['message']);
cd_check('текст инструмента цел', md5((string) get_post_meta(74, CALCDOC_META_BODY_HTML, true)) === md5($tool_before));

/* Уборка. */
foreach ((array) glob($dir . 'cd-cover-test*.jpg') as $f) {
    @unlink((string) $f);
}

foreach ((array) glob($dir . 'cd-cover-test*.webp') as $f) {
    @unlink((string) $f);
}

wp_delete_attachment($attach_id, true);
wp_delete_attachment($attach2, true);
wp_delete_post($post_id, true);
delete_transient('calcdoc_cover_notice_' . get_current_user_id());

cd_check('файлы убраны', glob($dir . 'cd-cover-test*') === array());
cd_check('черновик удалён', get_post($post_id) === null);

echo "\nchecks={$GLOBALS['cd_checks']} fails={$GLOBALS['cd_fails']}\n";
