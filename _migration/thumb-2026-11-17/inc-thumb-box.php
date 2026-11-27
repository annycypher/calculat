<?php
/**
 * Картинка статьи: выбор без боковой панели редактора.
 *
 * Зачем. В блочном редакторе WordPress «Изображение записи» лежит в правой
 * панели, а она по умолчанию свёрнута — владелец её не видит и решает, что
 * выбрать картинку негде. Поэтому тот же выбор продублирован обычным
 * мета-боксом под текстом: он виден всегда, в любом редакторе.
 *
 * Само превращение картинки в обложку делает inc/cover-thumb.php — здесь
 * только выбор: записываем _thumbnail_id через set_post_thumbnail(), и
 * дальше работает уже проверенный хук.
 *
 * @package calcdoc-core
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

add_action('add_meta_boxes', 'calcdoc_thumb_box_add');
add_action('admin_enqueue_scripts', 'calcdoc_thumb_box_media');
add_action('save_post', 'calcdoc_thumb_box_save', 20, 3);

/**
 * Мета-бокс для статей: обычная позиция под текстом, не в боковой панели.
 */
function calcdoc_thumb_box_add(): void
{
    add_meta_box(
        'calcdoc-thumb',
        'CalcDoc: Картинка статьи',
        'calcdoc_thumb_box_render',
        'post',
        'normal',
        'high'
    );
}

/**
 * Медиатека нужна и на экране записи, и на экране «Статья» CalcDoc.
 */
function calcdoc_thumb_box_media(string $hook): void
{
    if (in_array($hook, array('post.php', 'post-new.php'), true)) {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        if ($screen && (string) $screen->post_type === 'post') {
            wp_enqueue_media();
        }

        return;
    }

    if (sanitize_key(wp_unslash((string) ($_GET['page'] ?? ''))) === 'calcdoc-article') {
        wp_enqueue_media();
    }
}

/**
 * Выбиратель картинки. Один и тот же блок на обоих экранах.
 *
 * @param string $field Имя скрытого поля (значение — id вложения).
 * @param int    $thumb_id Текущая картинка записи.
 */
function calcdoc_thumb_picker(string $field, int $thumb_id): void
{
    $url = $thumb_id > 0 ? (string) wp_get_attachment_image_url($thumb_id, 'medium') : '';

    echo '<div class="cd-thumb" data-cd-thumb style="max-width:640px">';
    echo '<img class="cd-thumb-img" src="' . esc_url($url) . '" alt="" width="240"'
        . ' style="max-width:100%;height:auto;border:1px solid #dcdcde;border-radius:6px;'
        . ($url === '' ? 'display:none;' : '') . '" />';
    echo '<p style="margin:10px 0 4px">'
        . '<button type="button" class="button cd-thumb-pick">Выбрать картинку</button> '
        . '<button type="button" class="button-link cd-thumb-clear" style="color:#b32d2e">Убрать</button>'
        . '</p>';
    echo '<p class="description">Картинка одна на статью: она встанет в начало текста '
        . 'и в карточку блога. Та же настройка, что «Изображение записи» в стандартном редакторе.</p>';
    echo '<input type="hidden" id="' . esc_attr($field) . '" name="' . esc_attr($field) . '"'
        . ' value="' . (int) $thumb_id . '" />';
    echo '</div>';

    calcdoc_thumb_picker_script();
}

/**
 * Скрипт выбора: один раз на страницу, через wp.media (без eval и blob).
 */
function calcdoc_thumb_picker_script(): void
{
    static $printed = false;

    if ($printed) {
        return;
    }

    $printed = true;

    echo '<script>
        (function () {
            var pick = function (box) {
                if (!window.wp || !wp.media) { return; }
                var input = box.querySelector("input[type=hidden]");
                var img = box.querySelector(".cd-thumb-img");
                var frame = wp.media({
                    title: "Картинка статьи",
                    library: { type: "image" },
                    button: { text: "Использовать эту картинку" },
                    multiple: false
                });
                frame.on("select", function () {
                    var a = frame.state().get("selection").first().toJSON();
                    input.value = a.id;
                    img.src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
                    img.style.display = "";
                });
                frame.open();
            };
            document.addEventListener("click", function (e) {
                var b = e.target.closest(".cd-thumb-pick");
                if (b) {
                    e.preventDefault();
                    pick(b.closest("[data-cd-thumb]"));
                    return;
                }
                var c = e.target.closest(".cd-thumb-clear");
                if (c) {
                    e.preventDefault();
                    var box = c.closest("[data-cd-thumb]");
                    box.querySelector("input[type=hidden]").value = "0";
                    var im = box.querySelector(".cd-thumb-img");
                    im.removeAttribute("src");
                    im.style.display = "none";
                }
            });
        })();
    </script>';
}

/**
 * Сохранение выбора из мета-бокса (блочный и классический редакторы).
 */
function calcdoc_thumb_box_save(int $post_id, $post, bool $update): void
{
    if (!$post instanceof WP_Post || (string) $post->post_type !== 'post') {
        return;
    }

    if (!isset($_POST['calcdoc_thumb_nonce'])) {
        return;
    }

    if (!wp_verify_nonce((string) wp_unslash($_POST['calcdoc_thumb_nonce']), 'calcdoc_thumb_box')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    calcdoc_thumb_apply(
        $post_id,
        isset($_POST['calcdoc_thumb_id']) ? (int) $_POST['calcdoc_thumb_id'] : 0
    );
}

/**
 * Поставить/снять картинку записи, если выбор изменился.
 *
 * Обложку и файлы создаёт inc/cover-thumb.php по хуку _thumbnail_id.
 */
function calcdoc_thumb_apply(int $post_id, int $thumb_id): void
{
    $old = (int) get_post_meta($post_id, '_thumbnail_id', true);

    if ($thumb_id === $old) {
        return;
    }

    if ($thumb_id <= 0) {
        delete_post_thumbnail($post_id);

        return;
    }

    if (!wp_attachment_is_image($thumb_id)) {
        return;
    }

    set_post_thumbnail($post_id, $thumb_id);
}

/**
 * Разметка мета-бокса.
 */
function calcdoc_thumb_box_render(WP_Post $post): void
{
    $thumb_id = (int) get_post_meta((int) $post->ID, '_thumbnail_id', true);
    $note     = get_user_meta(get_current_user_id(), 'calcdoc_cover_notice', true);

    if (is_array($note) && (string) ($note['message'] ?? '') !== ''
        && (time() - (int) ($note['time'] ?? 0)) <= 300) {
        echo '<div class="notice notice-success inline"><p>' . esc_html((string) $note['message']) . '</p></div>';
        delete_user_meta(get_current_user_id(), 'calcdoc_cover_notice');
    }

    wp_nonce_field('calcdoc_thumb_box', 'calcdoc_thumb_nonce');
    calcdoc_thumb_picker('calcdoc_thumb_id', $thumb_id);

    echo '<p class="description">Выбор сохраняется вместе с записью: нажмите «Сохранить» — '
        . 'после этого картинка встанет в начало текста и в карточку в разделе «Блог».</p>';
}
