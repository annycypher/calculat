<?php
/**
 * «Изображение записи» WordPress → обложка статьи на сайте.
 *
 * На сайте картинка статьи — это файл в media/uploads с именем
 * <slug>-calc-doc-<hash>.jpg (обложка в тексте) и <slug>-card-calc-doc-<hash>.jpg
 * (карточка в /blog/). Тема печатает их из сохранённого HTML.
 *
 * Поэтому стандартное «Установить изображение записи» раньше ничего не меняло.
 * Теперь при выборе картинки запись-статья получает эти файлы: полный jpg,
 * webp 480 и 768 для srcset, карточка, а обложка в тексте заменяется на новую.
 *
 * @package calcdoc-core
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Права и типы, для которых обложка существует на сайте.
 */
function calcdoc_cover_thumb_post(int $post_id): ?WP_Post
{
    $post = get_post($post_id);

    if (!$post instanceof WP_Post) {
        return null;
    }

    if ((string) $post->post_type !== 'post') {
        return null;
    }

    return $post;
}

/**
 * Прежние файлы обложки этой записи (все варианты).
 *
 * У черновика ещё нет адреса, поэтому файлы получают имя post-<id>;
 * после публикации их тоже надо уметь убирать.
 *
 * @return string[]
 */
function calcdoc_cover_thumb_old_files(string $slug, int $post_id = 0): array
{
    $dir   = calcdoc_cover_dir();
    $names = array($slug);

    if ($post_id > 0 && $slug !== 'post-' . $post_id) {
        $names[] = 'post-' . $post_id;
    }

    $masks = array(
        '-calc-doc-*.jpg',
        '-calc-doc-*-480.webp',
        '-calc-doc-*-768.webp',
        '-card-calc-doc-*.jpg',
        '-card-calc-doc-*-480.webp',
    );

    $files = array();

    foreach ($names as $name) {
        foreach ($masks as $mask) {
            foreach ((array) glob($dir . $name . $mask) as $file) {
                $files[] = (string) $file;
            }
        }
    }

    return array_values(array_unique($files));
}

/**
 * Сделать файл нужного размера в нужном формате.
 *
 * @return string имя созданного файла или ''
 */
function calcdoc_cover_thumb_make(string $src, string $dest, int $width, int $height, string $mime, int $quality): string
{
    $editor = wp_get_image_editor($src);

    if (is_wp_error($editor)) {
        return '';
    }

    $size = $editor->get_size();

    if (!is_array($size) || empty($size['width']) || empty($size['height'])) {
        return '';
    }

    /* Сначала обрезаем по нужному соотношению сторон, потом уменьшаем.
       Вверх не растягиваем: маленькая картинка останется мельче, но пропорции
       совпадут с объявленными в разметке width/height. */
    $ratio = $width / $height;
    $src_w = (int) $size['width'];
    $src_h = (int) $size['height'];

    if ($src_w / $src_h > $ratio) {
        $crop_w = max(1, (int) round($src_h * $ratio));
        $crop_h = $src_h;
    } else {
        $crop_w = $src_w;
        $crop_h = max(1, (int) round($src_w / $ratio));
    }

    $editor->crop(
        (int) floor(($src_w - $crop_w) / 2),
        (int) floor(($src_h - $crop_h) / 2),
        $crop_w,
        $crop_h
    );

    if ($crop_w > $width) {
        $editor->resize($width, (int) round($width / $ratio), false);
    }

    $editor->set_quality($quality);

    $saved = $editor->save($dest, $mime);

    if (is_wp_error($saved)) {
        return '';
    }

    return (string) ($saved['path'] ?? '');
}

/**
 * Заменить обложку в сохранённом тексте: убрать старую фигуру и вставить новую.
 *
 * $allow_replace = false — не трогать «чужую» обложку (картинку владельца, лежащую
 * в тексте). Так автообложка никогда не вытесняет то, что уже стоит в статье.
 *
 * @return string inserted|already|has_cover|no_anchor|no_cover
 */
function calcdoc_cover_thumb_sync(int $post_id, bool $allow_replace = true): string
{
    $data = calcdoc_cover_data($post_id);

    if ($data === null) {
        return 'no_cover';
    }

    $state = 'no_anchor';

    foreach (array(CALCDOC_META_BODY_HTML, CALCDOC_META_MAIN_HTML) as $meta) {
        $html = (string) get_post_meta($post_id, $meta, true);

        if ($html === '') {
            continue;
        }

        if (strpos($html, $data['file']) !== false) {
            $state = 'already';
            continue;
        }

        /* В тексте стоит картинка владельца — при $allow_replace = false уступаем ей. */
        if (!$allow_replace
            && preg_match('#<figure class="post-cover".*?</figure>#su', $html, $found)
            && strpos($found[0], '-calc-doc-') === false) {
            return 'has_cover';
        }

        /* Старая фигура обложки: убираем, чтобы не было двух картинок. */
        $clean = (string) preg_replace('#<figure class="post-cover".*?</figure>#su', '', $html, 1);
        $pos   = strpos($clean, '<div class="prose">');

        if ($pos === false) {
            continue;
        }

        $at    = $pos + strlen('<div class="prose">');
        $figure = calcdoc_cover_figure($post_id);

        update_post_meta($post_id, $meta, substr($clean, 0, $at) . $figure . substr($clean, $at));
        $state = 'inserted';
    }

    return $state;
}

/**
 * Сделать из выбранной картинки записи обложку статьи.
 *
 * @return array{ok: bool, state: string, message: string, files: string[]}
 */
function calcdoc_cover_thumb_apply(int $post_id, int $attachment_id): array
{
    static $busy = false;

    $fail = array('ok' => false, 'state' => '', 'message' => '', 'files' => array());

    if ($busy) {
        return $fail;
    }

    $post = calcdoc_cover_thumb_post($post_id);

    if ($post === null) {
        return array(
            'ok'      => false,
            'state'   => 'not_article',
            'message' => 'Обложка есть только у статей блога — у этой записи картинки на сайте нет.',
            'files'   => array(),
        );
    }

    $source = (string) get_attached_file($attachment_id);

    if ($source === '' || !is_readable($source)) {
        return array(
            'ok'      => false,
            'state'   => 'no_file',
            'message' => 'WordPress не нашёл файл картинки на диске.',
            'files'   => array(),
        );
    }

    $busy = true;

    $dir  = calcdoc_cover_dir();
    $slug = (string) $post->post_name;

    if ($slug === '') {
        $slug = 'post-' . $post_id;
    }

    $hash  = substr(md5($attachment_id . '|' . microtime(true)), 0, 4);
    $base  = $slug . '-calc-doc-' . $hash;
    $files = array();

    $main = calcdoc_cover_thumb_make($source, $dir . $base . '.jpg', CALCDOC_COVER_WIDTH, CALCDOC_COVER_HEIGHT, 'image/jpeg', 82);

    if ($main === '') {
        $busy = false;

        return array(
            'ok'      => false,
            'state'   => 'no_image_editor',
            'message' => 'Не удалось обработать картинку (сервер не смог её перекодировать).',
            'files'   => array(),
        );
    }

    $files[] = $main;

    foreach (array(480 => 252, 768 => 403) as $width => $height) {
        $webp = calcdoc_cover_thumb_make($source, $dir . $base . '-' . $width . '.webp', $width, $height, 'image/webp', 78);

        if ($webp !== '') {
            $files[] = $webp;
        }
    }

    $card = calcdoc_cover_thumb_make($source, $dir . $slug . '-card-calc-doc-' . $hash . '.jpg', CALCDOC_COVER_WIDTH, CALCDOC_COVER_HEIGHT, 'image/jpeg', 82);

    if ($card !== '') {
        $files[] = $card;

        /* Карточка в /blog/ тоже отдаёт webp 480 — без него на узком экране будет битая картинка. */
        $card_small = calcdoc_cover_thumb_make($source, $dir . $slug . '-card-calc-doc-' . $hash . '-480.webp', 480, 252, 'image/webp', 78);

        if ($card_small !== '') {
            $files[] = $card_small;
        }
    }

    /* Прежние обложки этой статьи убираем только после удачной записи новых. */
    foreach (calcdoc_cover_thumb_old_files($slug, $post_id) as $old) {
        if (!in_array($old, $files, true)) {
            @unlink($old);
        }
    }

    $state = calcdoc_cover_thumb_sync($post_id);

    $busy = false;

    $message = $state === 'inserted'
        ? 'Картинка записи сохранена: она показана в начале статьи и в карточке блога.'
        : 'Картинка записи сохранена, файлы готовы, но в тексте статьи нет места под обложку — '
            . 'откройте статью в редакторе CalcDoc и проверьте начало текста.';

    return array(
        'ok'      => true,
        'state'   => $state,
        'message' => $message,
        'files'   => array_map('basename', $files),
    );
}

/**
 * Реакция на выбор картинки записи (классический редактор, REST, быстрая правка).
 */
function calcdoc_cover_thumb_saved($meta_id, $object_id, $meta_key, $meta_value): void
{
    if ((string) $meta_key !== '_thumbnail_id') {
        return;
    }

    $post_id = (int) $object_id;
    $image   = (int) $meta_value;

    if ($post_id <= 0 || $image <= 0 || (string) get_post_type($post_id) !== 'post') {
        return;
    }

    $result = calcdoc_cover_thumb_apply($post_id, $image);
    $user   = get_current_user_id();

    if ($user > 0 && (string) $result['message'] !== '') {
        update_user_meta(
            $user,
            'calcdoc_cover_notice',
            array('message' => (string) $result['message'], 'time' => time())
        );
    }
}

add_action('added_post_meta', 'calcdoc_cover_thumb_saved', 20, 4);
add_action('updated_post_meta', 'calcdoc_cover_thumb_saved', 20, 4);

/**
 * Показать владельцу, что произошло с картинкой.
 *
 * Сообщение храним в данных пользователя: transient на этом хостинге
 * до следующего запроса не доживает.
 */
function calcdoc_cover_thumb_notice(): void
{
    $user_id = get_current_user_id();
    $saved   = get_user_meta($user_id, 'calcdoc_cover_notice', true);

    if (!is_array($saved) || empty($saved['message'])) {
        return;
    }

    delete_user_meta($user_id, 'calcdoc_cover_notice');

    if (time() - (int) ($saved['time'] ?? 0) > 300) {
        return;
    }

    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html((string) $saved['message']) . '</p></div>';
}

add_action('admin_notices', 'calcdoc_cover_thumb_notice');
