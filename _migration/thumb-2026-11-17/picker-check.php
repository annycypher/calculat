<?php
/**
 * Что получилось после выбора картинки в браузере: два черновика-копии.
 *
 * @package calcdoc-core
 */

$state = json_decode((string) @file_get_contents('/home/n/novidesiru/cd-picker-state.json'), true);

if (!is_array($state)) {
    echo 'ОШИБКА: нет файла состояния';
    exit(1);
}

$fail = 0;

function cd_chk(string $name, bool $ok, string $extra = ''): void
{
    global $fail;

    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($extra !== '' ? ' — ' . $extra : '') . "\n";

    if (!$ok) {
        $fail++;
    }
}

$dir = calcdoc_cover_dir();
$src = (int) $state['src_id'];
$src_data = calcdoc_cover_data($src);
$src_file = $src_data !== null ? $dir . $src_data['file'] : '';

foreach (array(array('draft1', 'a1'), array('draft2', 'a2')) as $pair) {
    list($draft_key, $att_key) = $pair;

    $id  = (int) $state[$draft_key];
    $att = (int) $state[$att_key];
    $thumb = (int) get_post_meta($id, '_thumbnail_id', true);

    cd_chk($draft_key . ': картинка привязана', $thumb === $att, 'thumb=' . $thumb . ' ждали ' . $att);

    $slug = (string) get_post_field('post_name', $id);

    if ($slug === '') {
        $slug = 'post-' . $id;
    }

    $jpg   = (array) glob($dir . $slug . '-calc-doc-*.jpg');
    $w480  = (array) glob($dir . $slug . '-calc-doc-*-480.webp');
    $w768  = (array) glob($dir . $slug . '-calc-doc-*-768.webp');
    $card  = (array) glob($dir . $slug . '-card-calc-doc-*.jpg');
    $csml  = (array) glob($dir . $slug . '-card-calc-doc-*-480.webp');

    cd_chk(
        $draft_key . ': файлы jpg + webp480/768 + карточка + карточка480',
        count($jpg) === 1 && count($w480) === 1 && count($w768) === 1
            && count($card) === 1 && count($csml) === 1,
        'jpg=' . count($jpg) . ' w480=' . count($w480) . ' w768=' . count($w768)
            . ' card=' . count($card) . ' card480=' . count($csml)
    );

    $size = array(0, 0);

    if ($jpg) {
        $info = @getimagesize((string) $jpg[0]);
        $size = array((int) ($info[0] ?? 0), (int) ($info[1] ?? 0));
    }

    cd_chk($draft_key . ': пропорция 1200x630', $size === array(1200, 630), $size[0] . 'x' . $size[1]);

    $name = basename((string) ($jpg[0] ?? ''));
    $body = (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true);
    $main = (string) get_post_meta($id, CALCDOC_META_MAIN_HTML, true);

    cd_chk(
        $draft_key . ': в тексте ровно одна фигура с новой картинкой',
        substr_count($body, '<figure class="post-cover"') === 1
            && $name !== '' && strpos($body, $name) !== false,
        'фигур=' . substr_count($body, '<figure class="post-cover"') . ' файл=' . $name
    );

    cd_chk($draft_key . ': main-html тоже с новой картинкой',
        substr_count($main, '<figure class="post-cover"') === 1
            && $name !== '' && strpos($main, $name) !== false);

    $clean = md5((string) preg_replace(
        '/\s+/',
        ' ',
        (string) preg_replace('#<figure class="post-cover".*?</figure>#s', '', $body)
    ));

    cd_chk($draft_key . ': остальной текст байт-в-байт', $clean === (string) $state['body_md5']);
}

cd_chk('живая статья: файл обложки на месте', $src_file !== '' && is_file($src_file));
cd_chk('живая статья: одна фигура в теле',
    substr_count((string) get_post_meta($src, CALCDOC_META_BODY_HTML, true), '<figure class="post-cover"') === 1);
cd_chk('живая статья: _thumbnail_id не появился',
    (int) get_post_meta($src, '_thumbnail_id', true) === 0);

echo "\nПРОВАЛОВ: " . $fail . "\n";
exit($fail > 0 ? 1 : 0);
