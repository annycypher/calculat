<?php
/**
 * Раздел «Баннеры»: список, форма, загрузка картинки.
 *
 * Данные — те же мета-поля CPT banner, что были в блоке Э3, поэтому старые
 * записи (206, 207) открываются и правятся здесь же. Показ на сайте —
 * inc/banners.php (фильтр calcdoc_body_html).
 *
 * @package calcdoc-core
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Папка картинок сайта: файлы лежат прямо там, без вложений WordPress.
 */
function calcdoc_banner_media_dir(): string
{
    return rtrim(ABSPATH, '/') . '/media/uploads';
}

/**
 * Файлы, которые можно поставить баннером.
 *
 * @return array<int, array{file: string, url: string, size: int}>
 */
function calcdoc_banner_media_files(): array
{
    static $files = null;

    if ($files !== null) {
        return $files;
    }

    $files = array();
    $dir   = calcdoc_banner_media_dir();

    if (!is_dir($dir)) {
        return $files;
    }

    foreach ((array) scandir($dir) as $name) {
        $name = (string) $name;

        if ($name === '' || $name[0] === '.' || !is_file($dir . '/' . $name)) {
            continue;
        }

        if (preg_match('/\.(jpe?g|png|webp|gif)$/i', $name) !== 1) {
            continue;
        }

        $files[] = array(
            'file' => $name,
            'url'  => '/media/uploads/' . rawurlencode($name),
            'size' => (int) @filesize($dir . '/' . $name),
        );
    }

    usort($files, static function (array $a, array $b): int {
        return strcmp((string) $a['file'], (string) $b['file']);
    });

    return $files;
}

/**
 * Принять загруженный файл в media/uploads.
 *
 * Вложений в библиотеке нет, поэтому кладём файл рядом с остальными
 * картинками сайта и отдаём его имя в _cd_image.
 *
 * @param array<string, mixed> $file строка из $_FILES
 * @return array{ok: bool, file: string, error: string}
 */
function calcdoc_banner_upload(array $file): array
{
    if (empty($file['name']) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return array('ok' => false, 'file' => '', 'error' => '');
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return array('ok' => false, 'file' => '', 'error' => 'Файл не загрузился (код ' . (int) $file['error'] . ').');
    }

    if ((int) $file['size'] > 3 * 1024 * 1024) {
        return array('ok' => false, 'file' => '', 'error' => 'Файл больше 3 МБ — уменьшите картинку.');
    }

    $name = sanitize_file_name((string) $file['name']);
    $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

    if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif'), true)) {
        return array('ok' => false, 'file' => '', 'error' => 'Подойдёт jpg, png, webp или gif.');
    }

    $tmp  = (string) ($file['tmp_name'] ?? '');
    $size = $tmp !== '' && is_readable($tmp) ? @getimagesize($tmp) : null;

    if (!is_array($size) || (int) $size[0] < 10 || (int) $size[1] < 10) {
        return array('ok' => false, 'file' => '', 'error' => 'Это не похоже на картинку.');
    }

    $dir = calcdoc_banner_media_dir();

    if (!is_dir($dir) || !is_writable($dir)) {
        return array('ok' => false, 'file' => '', 'error' => 'Папка media/uploads недоступна для записи.');
    }

    $base = sanitize_title((string) pathinfo($name, PATHINFO_FILENAME));
    $base = 'banner-' . ($base !== '' ? substr($base, 0, 40) : 'img');
    $dest = $dir . '/' . $base . '-' . substr(md5($name . microtime()), 0, 6) . '.' . $ext;

    if (!@move_uploaded_file($tmp, $dest)) {
        return array('ok' => false, 'file' => '', 'error' => 'Не удалось сохранить файл в media/uploads.');
    }

    @chmod($dest, 0644);

    return array('ok' => true, 'file' => basename($dest), 'error' => '');
}

/**
 * Сохранить баннер: слот, картинка, охват, ссылка, подпись, даты, вес.
 *
 * @param array<string, mixed> $data обычно $_POST
 * @return array{ok: bool, id: int, errors: string[]}
 */
function calcdoc_banner_store(int $id, array $data): array
{
    $errors = array();
    $slot   = (string) ($data['slot'] ?? '');

    if (!array_key_exists($slot, calcdoc_banner_slots())) {
        $errors[] = 'Выберите, где показывать баннер.';
    }

    $image = (string) ($data['image'] ?? '');

    if (!empty($data['upload']['name'])) {
        $upload = calcdoc_banner_upload((array) $data['upload']);

        if (!$upload['ok']) {
            $errors[] = $upload['error'];
        } else {
            $image = $upload['file'];
        }
    }

    if (trim($image) === '') {
        $errors[] = 'Выберите картинку или загрузите новую.';
    }

    if ($errors !== array()) {
        return array('ok' => false, 'id' => 0, 'errors' => $errors);
    }

    $title = trim((string) ($data['title'] ?? ''));

    if ($title === '') {
        $title = 'Баннер — ' . (calcdoc_banner_slots()[$slot] ?? $slot);
    }

    $postarr = array(
        'post_type'   => 'banner',
        'post_title'  => $title,
        'post_status' => 'publish',
    );

    if ($id > 0) {
        $postarr['ID'] = $id;
        $id            = (int) wp_update_post($postarr);
    } else {
        $id = (int) wp_insert_post($postarr);
    }

    if ($id <= 0) {
        return array('ok' => false, 'id' => 0, 'errors' => array('Не удалось сохранить запись баннера.'));
    }

    $scope = (string) ($data['scope'] ?? 'ids');
    $scope = in_array($scope, array('all', 'types', 'ids'), true) ? $scope : 'ids';

    $types = array_map('sanitize_key', (array) ($data['types'] ?? array()));
    $pages = array_map('strval', (array) ($data['pages'] ?? array()));
    $pages = array_values(array_filter(array_map('trim', $pages), 'strlen'));

    update_post_meta($id, '_cd_slot', $slot);
    update_post_meta($id, '_cd_image', sanitize_text_field($image));
    update_post_meta($id, '_cd_url', esc_url_raw((string) ($data['url'] ?? '')));
    update_post_meta($id, '_cd_alt', sanitize_text_field((string) ($data['alt'] ?? '')));
    update_post_meta($id, '_cd_weight', max(0, (int) ($data['weight'] ?? 0)));
    update_post_meta($id, '_cd_active', empty($data['active']) ? '0' : '1');
    update_post_meta($id, '_cd_pages', $pages);
    update_post_meta($id, '_cd_date_from', sanitize_text_field((string) ($data['date_from'] ?? '')));
    update_post_meta($id, '_cd_date_to', sanitize_text_field((string) ($data['date_to'] ?? '')));
    update_post_meta($id, CALCDOC_BANNER_META_SCOPE, $scope);
    update_post_meta($id, CALCDOC_BANNER_META_TYPES, $types);
    update_post_meta($id, CALCDOC_META_UPDATED, current_time('Y-m-d'));

    /* Размеры картинки — в мету, чтобы разметка не «прыгала» на сайте. */
    $path = calcdoc_banner_media_dir() . '/' . basename((string) $image);
    $size = is_readable($path) ? @getimagesize($path) : null;

    if (is_array($size)) {
        update_post_meta($id, CALCDOC_BANNER_META_W, (int) $size[0]);
        update_post_meta($id, CALCDOC_BANNER_META_H, (int) $size[1]);
    }

    return array('ok' => true, 'id' => $id, 'errors' => array());
}

/**
 * Страницы, которые можно выбрать вручную: все записи с сохранённым телом.
 *
 * @return array<int, array{id: int, title: string, path: string, type: string}>
 */
function calcdoc_banner_page_choices(): array
{
    static $rows = null;

    if ($rows !== null) {
        return $rows;
    }

    $rows  = array();
    $types = array('tool', 'post', 'page', 'unit_pair', 'game', 'glossary');

    $posts = get_posts(array(
        'post_type'           => $types,
        'post_status'         => array('publish', 'draft', 'pending', 'private', 'future'),
        'posts_per_page'      => -1,
        'orderby'             => 'title',
        'order'               => 'ASC',
        'no_found_rows'       => true,
        'suppress_filters'    => true,
        'update_post_term_cache' => false,
    ));

    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }

        if ((string) get_post_meta((int) $post->ID, CALCDOC_META_BODY_HTML, true) === '') {
            continue;
        }

        $legacy = (string) get_post_meta((int) $post->ID, CALCDOC_META_LEGACY_PATH, true);

        $rows[] = array(
            'id'    => (int) $post->ID,
            'title' => (string) get_the_title((int) $post->ID),
            'path'  => $legacy !== '' ? $legacy : (string) wp_make_link_relative((string) get_permalink((int) $post->ID)),
            'type'  => (string) $post->post_type,
        );
    }

    return $rows;
}

/**
 * Адрес экрана «Баннеры».
 *
 * @param array<string, string> $args
 */
function calcdoc_banner_admin_url(array $args = array()): string
{
    return (string) add_query_arg(array_merge(array('page' => 'calcdoc-banners'), $args), admin_url('admin.php'));
}

/**
 * Вернуться на экран с сообщением.
 */
function calcdoc_banner_back(string $view, string $message, int $id = 0): void
{
    $args = array('view' => $view, 'cd_msg' => $message);

    if ($id > 0) {
        $args['id'] = (string) $id;
    }

    wp_safe_redirect(calcdoc_banner_admin_url($args));
    exit;
}

/* ─────────────────────────── обработчики форм ─────────────────────────── */

add_action('admin_post_calcdoc_banner_save', 'calcdoc_banner_post_save');

/**
 * Сохранить баннер из формы.
 */
function calcdoc_banner_post_save(): void
{
    if (!current_user_can('edit_posts')) {
        wp_die('Нет прав на баннеры.', 'CalcDoc', array('response' => 403));
    }

    check_admin_referer('calcdoc_banner_save');

    $id   = isset($_POST['cd_id']) ? (int) $_POST['cd_id'] : 0;
    $data = wp_unslash($_POST);

    /* Файл приходит не в $_POST, а в $_FILES — переносим, чтобы store его увидел. */
    if (!empty($_FILES['upload']['name'])) {
        $data['upload'] = $_FILES['upload'];
    }

    $result = calcdoc_banner_store($id, $data);

    if (!$result['ok']) {
        wp_die(
            esc_html(implode(' ', $result['errors'])),
            'Баннер не сохранён',
            array('response' => 200, 'back_link' => true)
        );
    }

    calcdoc_banner_back('edit', 'Баннер сохранён. Изменения уже на сайте.', (int) $result['id']);
}

add_action('admin_post_calcdoc_banner_toggle', 'calcdoc_banner_post_toggle');

/**
 * Включить или выключить баннер одним нажатием.
 */
function calcdoc_banner_post_toggle(): void
{
    if (!current_user_can('edit_posts')) {
        wp_die('Нет прав на баннеры.', 'CalcDoc', array('response' => 403));
    }

    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

    check_admin_referer('calcdoc_banner_toggle_' . $id);

    $post = get_post($id);

    if (!$post instanceof WP_Post || (string) $post->post_type !== 'banner') {
        calcdoc_banner_back('list', 'Баннер не найден.');
    }

    $now  = (string) get_post_meta($id, '_cd_active', true) === '1';
    $next = $now ? '0' : '1';

    update_post_meta($id, '_cd_active', $next);

    calcdoc_banner_back('list', $next === '1' ? 'Баннер включён.' : 'Баннер выключен.');
}

add_action('admin_post_calcdoc_banner_delete', 'calcdoc_banner_post_delete');

/**
 * Убрать баннер в корзину (не окончательно — восстановить можно).
 */
function calcdoc_banner_post_delete(): void
{
    if (!current_user_can('edit_posts')) {
        wp_die('Нет прав на баннеры.', 'CalcDoc', array('response' => 403));
    }

    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

    check_admin_referer('calcdoc_banner_delete_' . $id);

    $post = get_post($id);

    if (!$post instanceof WP_Post || (string) $post->post_type !== 'banner') {
        calcdoc_banner_back('list', 'Баннер не найден.');
    }

    wp_trash_post($id);
    calcdoc_banner_back('list', 'Баннер убран в корзину.');
}

add_action('admin_post_calcdoc_banner_copy', 'calcdoc_banner_post_copy');

/**
 * Сделать копию баннера — удобно, когда нужен почти такой же на другую страницу.
 */
function calcdoc_banner_post_copy(): void
{
    if (!current_user_can('edit_posts')) {
        wp_die('Нет прав на баннеры.', 'CalcDoc', array('response' => 403));
    }

    $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

    check_admin_referer('calcdoc_banner_copy_' . $id);

    $data = calcdoc_banner_data($id);

    if ($data['id'] <= 0) {
        calcdoc_banner_back('list', 'Баннер не найден.');
    }

    $result = calcdoc_banner_store(0, array(
        'title'     => $data['title'] . ' (копия)',
        'slot'      => $data['slot'],
        'image'     => $data['image'],
        'url'       => $data['url'],
        'alt'       => $data['alt'],
        'weight'    => $data['weight'],
        'scope'     => $data['scope'] === '' ? 'ids' : $data['scope'],
        'types'     => $data['types'],
        'pages'     => $data['pages'],
        'date_from' => $data['date_from'],
        'date_to'   => $data['date_to'],
        'active'    => false,
    ));

    if (!$result['ok']) {
        calcdoc_banner_back('list', 'Копию сделать не удалось.');
    }

    calcdoc_banner_back('edit', 'Копия создана и пока выключена — проверьте страницы.', (int) $result['id']);
}

/* ─────────────────────────── экран ─────────────────────────── */

/**
 * Все баннеры, кроме корзины.
 *
 * @return array<int, array<string, mixed>>
 */
function calcdoc_banner_all(): array
{
    $posts = get_posts(array(
        'post_type'              => 'banner',
        'post_status'            => array('publish', 'draft', 'pending', 'private', 'future'),
        'posts_per_page'         => -1,
        'orderby'                => array('menu_order' => 'ASC', 'title' => 'ASC'),
        'no_found_rows'          => true,
        'suppress_filters'       => true,
        'update_post_term_cache' => false,
    ));

    $rows = array();

    foreach ($posts as $post) {
        if ($post instanceof WP_Post) {
            $rows[] = calcdoc_banner_data((int) $post->ID);
        }
    }

    return $rows;
}

/**
 * Экран «Баннеры»: список или форма.
 */
function calcdoc_banners_screen(): void
{
    if (!current_user_can('edit_posts')) {
        wp_die('Нет прав на баннеры.', 'CalcDoc', array('response' => 403));
    }

    $view = isset($_GET['view']) ? sanitize_key((string) $_GET['view']) : 'list';
    $id   = isset($_GET['id']) ? (int) $_GET['id'] : 0;

    echo '<div class="wrap">';
    echo '<h1 class="wp-heading-inline">Баннеры</h1>';
    echo ' <a class="page-title-action" href="' . esc_url(calcdoc_banner_admin_url(array('view' => 'edit')))
        . '">Добавить баннер</a>';
    echo '<hr class="wp-header-end" />';

    if (!empty($_GET['cd_msg'])) {
        echo '<div class="notice notice-success is-dismissible"><p>'
            . esc_html((string) wp_unslash($_GET['cd_msg'])) . '</p></div>';
    }

    echo '<p class="description" style="max-width:900px">Баннер показывается в четырёх местах страницы: сверху, '
        . 'в середине текста, под инструментом и перед подвалом. Места уже размечены в тексте каждой страницы, '
        . 'поэтому достаточно выбрать картинку и указать, где её показывать — правка HTML не нужна.</p>';

    if ($view === 'edit') {
        calcdoc_banner_screen_form($id);
    } else {
        calcdoc_banner_screen_list();
    }

    echo '</div>';
}

/**
 * Список баннеров.
 */
function calcdoc_banner_screen_list(): void
{
    $rows  = calcdoc_banner_all();
    $slots = calcdoc_banner_slots();

    echo '<style>'
        . '.cd-bn-thumb{width:120px;height:auto;border-radius:6px;border:1px solid #dcdcde;background:#f6f7f7}'
        . '.cd-bn-actions a{margin-bottom:4px}'
        . '.cd-bn-off,.cd-bn-on{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px}'
        . '.cd-bn-on{background:#edfaef;color:#1e7c2f;border:1px solid #b7e2c0}'
        . '.cd-bn-off{background:#fcf0f1;color:#8a1f1f;border:1px solid #f0c3c6}'
        . '.cd-bn-note{color:#646970;font-size:12px}'
        . '</style>';

    if ($rows === array()) {
        echo '<p>Пока нет ни одного баннера. <a href="'
            . esc_url(calcdoc_banner_admin_url(array('view' => 'edit'))) . '">Добавьте первый</a>.</p>';

        return;
    }

    echo '<table class="wp-list-table widefat fixed striped"><thead><tr>'
        . '<th style="width:140px">Картинка</th><th>Название</th><th style="width:160px">Где</th>'
        . '<th>На каких страницах</th><th style="width:150px">Период</th>'
        . '<th style="width:110px">Состояние</th><th style="width:250px">Действия</th>'
        . '</tr></thead><tbody>';

    foreach ($rows as $banner) {
        $id  = (int) $banner['id'];
        $img = calcdoc_banner_image_url((string) $banner['image']);
        $on  = !empty($banner['active']);

        echo '<tr>';
        echo '<td>' . ($img !== ''
            ? '<img class="cd-bn-thumb" src="' . esc_url($img) . '" alt="" loading="lazy" />'
            : '<span class="cd-bn-note">нет картинки</span>') . '</td>';

        echo '<td><strong>' . esc_html((string) $banner['title']) . '</strong>'
            . '<div class="cd-bn-note">#' . $id . ' · ' . esc_html((string) $banner['status']) . '</div></td>';

        echo '<td>' . esc_html((string) ($slots[(string) $banner['slot']] ?? 'место не выбрано')) . '</td>';
        echo '<td>' . esc_html(calcdoc_banner_scope_text($banner)) . '</td>';

        $period = 'всегда';

        if ((string) $banner['date_from'] !== '' || (string) $banner['date_to'] !== '') {
            $period = ((string) $banner['date_from'] !== '' ? esc_html((string) $banner['date_from']) : '…')
                . ' — ' . ((string) $banner['date_to'] !== '' ? esc_html((string) $banner['date_to']) : '…');
        }

        echo '<td>' . $period . '</td>';
        echo '<td><span class="' . ($on ? 'cd-bn-on">включён' : 'cd-bn-off">выключен') . '</span></td>';

        $toggle = wp_nonce_url(admin_url('admin-post.php?action=calcdoc_banner_toggle&id=' . $id), 'calcdoc_banner_toggle_' . $id);
        $copy   = wp_nonce_url(admin_url('admin-post.php?action=calcdoc_banner_copy&id=' . $id), 'calcdoc_banner_copy_' . $id);
        $remove = wp_nonce_url(admin_url('admin-post.php?action=calcdoc_banner_delete&id=' . $id), 'calcdoc_banner_delete_' . $id);

        echo '<td class="cd-bn-actions">'
            . '<a class="button button-small" href="'
            . esc_url(calcdoc_banner_admin_url(array('view' => 'edit', 'id' => (string) $id))) . '">Изменить</a> '
            . '<a class="button button-small" href="' . esc_url($toggle) . '">' . ($on ? 'Выключить' : 'Включить') . '</a> '
            . '<a class="button button-small" href="' . esc_url($copy) . '">Копия</a> '
            . '<a class="button button-small" href="' . esc_url($remove)
            . '" onclick="return confirm(\'Убрать баннер в корзину?\')">Удалить</a>'
            . '</td>';

        echo '</tr>';
    }

    echo '</tbody></table>';
    echo '<p class="cd-bn-note">Баннер без выбранных страниц не показывается — это нормально для только что '
        . 'созданного. Включение и выключение действуют сразу.</p>';
}

/**
 * Форма баннера: добавление и правка одной и той же формой.
 */
function calcdoc_banner_screen_form(int $id): void
{
    $empty = array(
        'id' => 0, 'title' => '', 'status' => 'publish', 'slot' => '', 'image' => '',
        'url' => '', 'alt' => '', 'weight' => 0, 'active' => false, 'pages' => array(),
        'date_from' => '', 'date_to' => '', 'scope' => '', 'types' => array(), 'width' => 0, 'height' => 0,
    );

    $data = $id > 0 ? calcdoc_banner_data($id) : $empty;

    if ($id > 0 && ($data['id'] <= 0 || (string) get_post_type($id) !== 'banner')) {
        echo '<div class="notice notice-error"><p>Баннер не найден. <a href="'
            . esc_url(calcdoc_banner_admin_url()) . '">ко всем баннерам</a></p></div>';

        return;
    }

    $slots = calcdoc_banner_slots();
    $types = calcdoc_banner_type_labels();
    $files = calcdoc_banner_media_files();
    $scope = (string) $data['scope'];
    $scope = $scope === '' ? 'ids' : $scope;

    echo '<h2>' . ($id > 0 ? 'Баннер #' . $id : 'Новый баннер') . '</h2>';

    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
    echo '<input type="hidden" name="action" value="calcdoc_banner_save" />';
    echo '<input type="hidden" name="cd_id" value="' . (int) $data['id'] . '" />';
    wp_nonce_field('calcdoc_banner_save');

    echo '<table class="form-table" role="presentation"><tbody>';

    /* 1. Название. */
    echo '<tr><th scope="row"><label for="cd-bn-title">Название</label></th><td>'
        . '<input class="regular-text" type="text" id="cd-bn-title" name="title" value="'
        . esc_attr((string) $data['title']) . '" />'
        . '<p class="description">Для себя — в списке баннеров. На сайте не видно.</p></td></tr>';

    /* 2. Картинка. */
    $current = calcdoc_banner_image_url((string) $data['image']);
    $current = $current !== '' ? $current : '';

    echo '<tr><th scope="row">Картинка</th><td>'
        . '<p><img id="cd-bn-preview" src="' . esc_url($current) . '" alt="" '
        . 'style="max-width:320px;height:auto;border-radius:8px;border:1px solid #dcdcde;'
        . ($current === '' ? 'display:none;' : '') . '" /></p>'
        . '<p><input type="search" id="cd-bn-search" placeholder="Поиск файла по имени" '
        . 'style="width:320px" autocomplete="off" /></p>'
        . '<div id="cd-bn-files" style="display:flex;flex-wrap:wrap;gap:8px;max-height:300px;overflow:auto;'
        . 'border:1px solid #dcdcde;border-radius:6px;padding:8px;background:#fff">';

    foreach ($files as $file) {
        $checked = (string) $data['image'] === (string) $file['file'];

        echo '<label class="cd-bn-file" data-name="' . esc_attr(strtolower((string) $file['file'])) . '" '
            . 'style="width:104px;text-align:center;font-size:11px;line-height:1.3;cursor:pointer;'
            . 'padding:4px;border-radius:6px;' . ($checked ? 'background:#f0f6fc;outline:2px solid #2271b1;' : '') . '">'
            . '<input type="radio" name="image" value="' . esc_attr((string) $file['file']) . '" '
            . ($checked ? 'checked ' : '') . 'data-src="' . esc_url((string) $file['url']) . '" style="margin:0 0 3px" />'
            . '<img src="' . esc_url((string) $file['url']) . '" alt="" loading="lazy" '
            . 'style="width:100%;height:56px;object-fit:cover;border-radius:4px;border:1px solid #f0f0f1" />'
            . '<span style="display:block;word-break:break-all">' . esc_html((string) $file['file']) . '</span>'
            . '</label>';
    }

    echo '</div>'
        . '<p class="description">Нажмите на картинку, чтобы выбрать её. Или загрузите новую: '
        . '<input type="file" name="upload" accept="image/jpeg,image/png,image/webp,image/gif" /> '
        . '(jpg, png, webp, gif до 3 МБ; файл сохранится в media/uploads)</p>'
        . '</td></tr>';

    /* 3. Место на странице. */
    echo '<tr><th scope="row"><label for="cd-bn-slot">Где показывать</label></th><td>'
        . '<select id="cd-bn-slot" name="slot">';

    foreach ($slots as $value => $label) {
        echo '<option value="' . esc_attr($value) . '"' . selected((string) $data['slot'], $value, false)
            . '>' . esc_html($label) . '</option>';
    }

    echo '</select>'
        . '<p class="description">Места уже есть в тексте страниц. Если на какой-то странице место пустое — '
        . 'это видно в редакторе страницы, вкладка «Баннеры».</p></td></tr>';

    /* 4. Охват: где именно показывать. */
    echo '<tr><th scope="row">На каких страницах</th><td>'
        . '<p><label><input type="radio" name="scope" value="all" class="cd-bn-scope"'
        . ($scope === 'all' ? ' checked' : '') . ' /> На всех страницах сайта</label></p>'
        . '<p><label><input type="radio" name="scope" value="types" class="cd-bn-scope"'
        . ($scope === 'types' ? ' checked' : '') . ' /> Только на выбранных типах страниц</label></p>'
        . '<div id="cd-bn-types" style="margin:0 0 12px 24px;' . ($scope === 'types' ? '' : 'display:none') . '">';

    foreach ($types as $value => $label) {
        echo '<label style="display:inline-block;min-width:220px;margin:0 12px 4px 0">'
            . '<input type="checkbox" name="types[]" value="' . esc_attr($value) . '"'
            . (in_array($value, $data['types'], true) ? ' checked' : '') . ' /> ' . esc_html($label)
            . '</label>';
    }

    echo '</div>'
        . '<p><label><input type="radio" name="scope" value="ids" class="cd-bn-scope"'
        . ($scope === 'ids' ? ' checked' : '') . ' /> Только на выбранных страницах</label></p>'
        . '<div id="cd-bn-pages" style="margin:0 0 8px 24px;' . ($scope === 'ids' ? '' : 'display:none') . '">'
        . '<select name="pages[]" multiple size="12" style="min-width:520px">';

    $groups = array();

    foreach (calcdoc_banner_page_choices() as $choice) {
        $groups[(string) $choice['type']][] = $choice;
    }

    foreach ($groups as $type => $items) {
        echo '<optgroup label="' . esc_attr((string) ($types[$type] ?? $type)) . '">';

        foreach ($items as $item) {
            $value   = (string) $item['id'];
            $checked = in_array($value, $data['pages'], true) ? ' selected' : '';

            echo '<option value="' . esc_attr($value) . '"' . $checked . '>' . esc_html((string) $item['title'])
                . ' — ' . esc_html((string) $item['path']) . '</option>';
        }

        echo '</optgroup>';
    }

    echo '</select><p class="description">Удерживайте Ctrl (⌘ на Mac), чтобы выбрать несколько страниц.</p></div>'
        . '</td></tr>';

    /* 5. Ссылка и подпись. */
    echo '<tr><th scope="row">Куда ведёт</th><td>'
        . '<p><input class="regular-text" type="url" name="url" value="' . esc_attr((string) $data['url'])
        . '" placeholder="https://calc-doc.ru/..." />'
        . '<br /><span class="description">Необязательно. Пусто — картинка без ссылки.</span></p>'
        . '<p><label>Подпись для незрячих<br />'
        . '<input class="regular-text" type="text" name="alt" value="' . esc_attr((string) $data['alt']) . '" />'
        . '</label><br /><span class="description">Коротко, что на картинке: её прочтут поисковики и скринридеры.</span></p>'
        . '</td></tr>';

    /* 6. Период, вес, включение. */
    echo '<tr><th scope="row">Когда показывать</th><td>'
        . '<p><label>с <input type="date" name="date_from" value="' . esc_attr((string) $data['date_from']) . '" /></label> '
        . '<label>по <input type="date" name="date_to" value="' . esc_attr((string) $data['date_to']) . '" /></label>'
        . '<br /><span class="description">Пусто — без ограничений по датам.</span></p>'
        . '<p><label>Очередность <input type="number" min="0" style="width:80px" name="weight" value="'
        . (int) $data['weight'] . '" /></label><br />'
        . '<span class="description">Если в одно место назначено несколько баннеров, первым идёт меньший номер. '
        . 'Равные номера чередуются по неделям.</span></p>'
        . '<p><label><input type="checkbox" name="active" value="1"'
        . (!empty($data['active']) ? ' checked' : '') . ' /> Показывать на сайте</label>'
        . '<br /><span class="description">Снимите галочку, чтобы баннер остался в списке, но исчез с сайта.</span></p>'
        . '</td></tr>';

    echo '</tbody></table>';

    echo '<p class="submit">'
        . '<button class="button button-primary" type="submit">Сохранить баннер</button> '
        . '<a class="button" href="' . esc_url(calcdoc_banner_admin_url()) . '">Отмена</a>';

    if ($id > 0) {
        $remove = wp_nonce_url(admin_url('admin-post.php?action=calcdoc_banner_delete&id=' . $id), 'calcdoc_banner_delete_' . $id);

        echo ' <a class="button" href="' . esc_url($remove)
            . '" onclick="return confirm(\'Убрать баннер в корзину?\')" style="float:right;color:#b32d2e">Убрать в корзину</a>';

        echo '<span class="description" style="margin-left:12px">'
            . esc_html(calcdoc_banner_scope_text($data)) . '</span>';
    }

    echo '</p>';
    echo '</form>';

    /* Подсказки: поиск по файлам, переключение охвата, живое превью. */
    echo '<script>'
        . 'document.addEventListener("DOMContentLoaded",function(){'
        . 'var s=document.getElementById("cd-bn-search"),box=document.getElementById("cd-bn-files");'
        . 'if(s&&box){s.addEventListener("input",function(){var q=s.value.toLowerCase();'
        . 'Array.prototype.forEach.call(box.querySelectorAll(".cd-bn-file"),function(el){'
        . 'el.style.display=(q===""||el.getAttribute("data-name").indexOf(q)>=0)?"":"none";});});}'

        . 'var prev=document.getElementById("cd-bn-preview");'
        . 'if(box&&prev){box.addEventListener("change",function(e){'
        . 'if(e.target&&e.target.name==="image"){prev.src=e.target.getAttribute("data-src");'
        . 'prev.style.display="";}});}'

        . 'Array.prototype.forEach.call(document.querySelectorAll(".cd-bn-scope"),function(r){'
        . 'r.addEventListener("change",function(){'
        . 'document.getElementById("cd-bn-types").style.display='
        . 'document.querySelector(".cd-bn-scope[value=types]").checked?"":"none";'
        . 'document.getElementById("cd-bn-pages").style.display='
        . 'document.querySelector(".cd-bn-scope[value=ids]").checked?"":"none";});});'
        . '});'
        . '</script>';
}

/* ─────────────────── блок «Баннеры» на странице и в статье ─────────────────── */

/**
 * Контекст страницы из цели редактора (post:85 / raw:home).
 *
 * @param array<string, mixed> $target
 * @return array{key: string, id: int, type: string, path: string}
 */
function calcdoc_banner_ctx_from_target(array $target): array
{
    $key = (string) ($target['kind'] ?? 'post') === 'raw'
        ? 'raw:' . (string) ($target['key'] ?? '')
        : 'post:' . (int) ($target['id'] ?? 0);

    return calcdoc_banner_context($key);
}

/**
 * Тело страницы, к которой относится контекст.
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 */
function calcdoc_banner_page_body(array $ctx): string
{
    if (strpos((string) $ctx['key'], 'raw:') === 0) {
        $all = get_option(CALCDOC_RAW_PAGES_OPTION);
        $row = is_array($all) && is_array($all[$ctx['type']] ?? null) ? $all[$ctx['type']] : array();

        return (string) ($row['body'] ?? '');
    }

    return (int) $ctx['id'] > 0 ? (string) get_post_meta((int) $ctx['id'], CALCDOC_META_BODY_HTML, true) : '';
}

/**
 * Есть ли место под этот баннер в тексте страницы.
 */
function calcdoc_banner_page_has_slot(string $body, string $slot): bool
{
    return strpos($body, '<!--SLOT:' . $slot . '-->') !== false;
}

/**
 * Куда вставить недостающее место: перед ближайшим известным маркером.
 *
 * @return array{0: string, 1: int} якорь и его позиция
 */
function calcdoc_banner_slot_anchor(string $body, string $slot): array
{
    $chains = array(
        CALCDOC_BANNER_SLOT_TOP        => array('<!--SLOT:ads-top-->', '<!--SLOT:banner-mid-->', '<!--SLOT:banner-footer-->'),
        CALCDOC_BANNER_SLOT_MID        => array('<!--SLOT:ads-mid-->', '<!--SLOT:banner-footer-->', '<!--SLOT:reviews-->'),
        CALCDOC_BANNER_SLOT_AFTER_TOOL => array('<!--SLOT:ads-after-tool-->', '<!--SLOT:banner-mid-->', '<!--SLOT:banner-footer-->'),
        CALCDOC_BANNER_SLOT_FOOTER     => array('<!--SLOT:reviews-->', '<!--SLOT:ads-before-footer-->', '</main>'),
    );

    foreach ($chains[$slot] ?? array('</main>') as $anchor) {
        $pos = strpos($body, $anchor);

        if ($pos !== false) {
            return array((string) $anchor, (int) $pos);
        }
    }

    return array('', -1);
}

/**
 * Дописать недостающее место в текст страницы (с копией в историю).
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 * @return array{ok: bool, error: string}
 */
function calcdoc_banner_insert_slot(array $ctx, string $slot): array
{
    if (!array_key_exists($slot, calcdoc_banner_slots())) {
        return array('ok' => false, 'error' => 'Неизвестное место.');
    }

    $body = calcdoc_banner_page_body($ctx);

    if ($body === '') {
        return array('ok' => false, 'error' => 'У страницы нет сохранённого текста.');
    }

    if (calcdoc_banner_page_has_slot($body, $slot)) {
        return array('ok' => false, 'error' => 'Место уже есть в тексте.');
    }

    list($anchor, $pos) = calcdoc_banner_slot_anchor($body, $slot);

    if ($pos < 0) {
        return array('ok' => false, 'error' => 'Не нашёл, куда вставить место.');
    }

    $pair = '<!--SLOT:' . $slot . "-->\n<!--/SLOT:" . $slot . "-->\n";
    $new  = substr($body, 0, $pos) . $pair . substr($body, $pos);

    $target = strpos((string) $ctx['key'], 'raw:') === 0
        ? array('kind' => 'raw', 'key' => (string) $ctx['type'], 'id' => 0)
        : array('kind' => 'post', 'key' => '', 'id' => (int) $ctx['id']);

    if (!function_exists('calcdoc_editor_save')) {
        return array('ok' => false, 'error' => 'Редактор страниц недоступен.');
    }

    $result = calcdoc_editor_save($target, $new, true);

    if (empty($result[0])) {
        $message = is_array($result[1] ?? null) ? implode(' ', $result[1]) : 'Не удалось сохранить текст.';

        return array('ok' => false, 'error' => (string) $message);
    }

    return array('ok' => true, 'error' => '');
}



/**
 * Привязать баннер к этой странице (добавить страницу в его охват).
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 * @return array{ok: bool, error: string}
 */
function calcdoc_banner_attach(int $id, array $ctx): array
{
    $banner = calcdoc_banner_data($id);

    if ($banner['id'] <= 0 || (string) get_post_type($id) !== 'banner') {
        return array('ok' => false, 'error' => 'Баннер не найден.');
    }

    if (!array_key_exists((string) $banner['slot'], calcdoc_banner_slots())) {
        return array('ok' => false, 'error' => 'У баннера не выбрано место — откройте его в разделе «Баннеры».');
    }

    $is_raw = strpos((string) $ctx['key'], 'raw:') === 0;

    if ((string) $banner['scope'] === 'all') {
        return array('ok' => false, 'error' => 'Этот баннер показывается на всех страницах — убрать его с одной нельзя.');
    }

    if ((string) $banner['scope'] === 'types') {
        if (!$is_raw) {
            return array('ok' => false, 'error' => 'Баннер показывается на целых типах страниц — правьте его в разделе «Баннеры».');
        }

        $types = $banner['types'];
        $need  = 'raw:' . (string) $ctx['type'];

        if (!in_array($need, $types, true)) {
            $types[] = $need;
        }

        update_post_meta($id, CALCDOC_BANNER_META_TYPES, $types);
        update_post_meta($id, CALCDOC_BANNER_META_SCOPE, 'types');
        update_post_meta($id, '_cd_active', '1');

        return array('ok' => true, 'error' => '');
    }

    if ($is_raw) {
        return array(
            'ok'    => false,
            'error' => 'Для главной и каталогов баннер задаётся по типу страницы — сделайте это в разделе «Баннеры».',
        );
    }

    if ((int) $ctx['id'] <= 0) {
        return array('ok' => false, 'error' => 'Страница не найдена.');
    }

    $pages = $banner['pages'];
    $need  = (string) (int) $ctx['id'];

    if (!in_array($need, $pages, true)) {
        $pages[] = $need;
    }

    update_post_meta($id, '_cd_pages', $pages);
    update_post_meta($id, CALCDOC_BANNER_META_SCOPE, 'ids');
    update_post_meta($id, '_cd_active', '1');

    return array('ok' => true, 'error' => '');
}

/**
 * Убрать баннер с этой страницы.
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 * @return array{ok: bool, error: string}
 */
function calcdoc_banner_detach(int $id, array $ctx): array
{
    $banner = calcdoc_banner_data($id);

    if ($banner['id'] <= 0) {
        return array('ok' => false, 'error' => 'Баннер не найден.');
    }

    $is_raw = strpos((string) $ctx['key'], 'raw:') === 0;

    if ((string) $banner['scope'] === 'all') {
        return array(
            'ok'    => false,
            'error' => 'Баннер показывается на всех страницах — менять это можно в разделе «Баннеры».',
        );
    }

    if ($is_raw) {
        if ((string) $banner['scope'] !== 'types') {
            return array('ok' => false, 'error' => 'Этот баннер к этой странице не привязан.');
        }

        $types = array_values(array_filter($banner['types'], static function ($type) use ($ctx): bool {
            return (string) $type !== 'raw:' . (string) $ctx['type'];
        }));

        update_post_meta($id, CALCDOC_BANNER_META_TYPES, $types);

        return array('ok' => true, 'error' => '');
    }

    $pages = array_values(array_filter($banner['pages'], static function ($page) use ($ctx): bool {
        return trim((string) $page) !== (string) (int) $ctx['id'];
    }));

    update_post_meta($id, '_cd_pages', $pages);

    return array('ok' => true, 'error' => '');
}

/**
 * Контекст из POST: только post:NNN и raw:key.
 *
 * @return array{key: string, id: int, type: string, path: string}|null
 */
function calcdoc_banner_ctx_from_request(): ?array
{
    $key = isset($_REQUEST['ctx']) ? (string) wp_unslash($_REQUEST['ctx']) : '';

    if (preg_match('/^(post:\d+|raw:[a-z_]+)$/', $key) !== 1) {
        return null;
    }

    return calcdoc_banner_context($key);
}

/**
 * Вернуться на исходный экран (редактор страницы или статьи) с сообщением.
 */
function calcdoc_banner_return(string $message): void
{
    $back = isset($_REQUEST['cd_back']) ? (string) wp_unslash($_REQUEST['cd_back']) : '';
    $back = $back !== '' ? wp_validate_redirect($back, calcdoc_banner_admin_url()) : calcdoc_banner_admin_url();

    wp_safe_redirect(add_query_arg(array('bn_msg' => $message), $back));
    exit;
}


/* ─────────────── обработчики блока на странице и в статье ─────────────── */

/**
 * Права на правку этой страницы.
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 */
function calcdoc_banner_can_edit_page(array $ctx): bool
{
    if (strpos((string) $ctx['key'], 'raw:') === 0) {
        return current_user_can('edit_pages');
    }

    return (int) $ctx['id'] > 0 && current_user_can('edit_post', (int) $ctx['id']);
}

add_action('admin_post_calcdoc_banner_attach', 'calcdoc_banner_post_attach');

/**
 * Поставить выбранный баннер на эту страницу.
 */
function calcdoc_banner_post_attach(): void
{
    check_admin_referer('calcdoc_banner_page');

    $ctx = calcdoc_banner_ctx_from_request();

    if ($ctx === null || !calcdoc_banner_can_edit_page($ctx)) {
        wp_die('Нет прав на эту страницу.', 'CalcDoc', array('response' => 403));
    }

    $id     = isset($_POST['banner']) ? (int) $_POST['banner'] : 0;
    $result = calcdoc_banner_attach($id, $ctx);

    calcdoc_banner_return($result['ok'] ? 'Баннер поставлен на страницу.' : $result['error']);
}

add_action('admin_post_calcdoc_banner_detach', 'calcdoc_banner_post_detach');

/**
 * Убрать баннер с этой страницы.
 */
function calcdoc_banner_post_detach(): void
{
    check_admin_referer('calcdoc_banner_page');

    $ctx = calcdoc_banner_ctx_from_request();

    if ($ctx === null || !calcdoc_banner_can_edit_page($ctx)) {
        wp_die('Нет прав на эту страницу.', 'CalcDoc', array('response' => 403));
    }

    $id     = isset($_POST['banner']) ? (int) $_POST['banner'] : 0;
    $result = calcdoc_banner_detach($id, $ctx);

    calcdoc_banner_return($result['ok'] ? 'Баннер убран с этой страницы.' : $result['error']);
}

add_action('admin_post_calcdoc_banner_here', 'calcdoc_banner_post_here');

/**
 * Создать баннер прямо на этой странице: картинка, ссылка, подпись.
 */
function calcdoc_banner_post_here(): void
{
    check_admin_referer('calcdoc_banner_page');

    $ctx = calcdoc_banner_ctx_from_request();

    if ($ctx === null || !calcdoc_banner_can_edit_page($ctx)) {
        wp_die('Нет прав на эту страницу.', 'CalcDoc', array('response' => 403));
    }

    $is_raw = strpos((string) $ctx['key'], 'raw:') === 0;

    $data = array(
        'title'  => (string) ($_POST['title'] ?? ''),
        'slot'   => (string) ($_POST['slot'] ?? ''),
        'image'  => (string) ($_POST['image'] ?? ''),
        'url'    => (string) ($_POST['url'] ?? ''),
        'alt'    => (string) ($_POST['alt'] ?? ''),
        'active' => true,
        'weight' => 0,
        'scope'  => $is_raw ? 'types' : 'ids',
        'types'  => $is_raw ? array('raw:' . (string) $ctx['type']) : array(),
        'pages'  => $is_raw ? array() : array((string) (int) $ctx['id']),
    );

    $result = calcdoc_banner_store(0, $data);

    if (!$result['ok']) {
        calcdoc_banner_return(implode(' ', $result['errors']));
    }

    calcdoc_banner_return('Баннер создан и включён на этой странице.');
}

add_action('admin_post_calcdoc_banner_slot', 'calcdoc_banner_post_slot');

/**
 * Вставить недостающее место под баннер в текст страницы.
 */
function calcdoc_banner_post_slot(): void
{
    check_admin_referer('calcdoc_banner_page');

    $ctx = calcdoc_banner_ctx_from_request();

    if ($ctx === null || !calcdoc_banner_can_edit_page($ctx)) {
        wp_die('Нет прав на эту страницу.', 'CalcDoc', array('response' => 403));
    }

    $slot   = isset($_POST['slot']) ? sanitize_key((string) wp_unslash($_POST['slot'])) : '';
    $result = calcdoc_banner_insert_slot($ctx, $slot);

    calcdoc_banner_return($result['ok']
        ? 'Место добавлено в текст страницы. Копия текста сохранена в «Историю».'
        : $result['error']);
}


/**
 * Блок «Баннеры на этой странице»: что стоит, что можно поставить, где нет места.
 *
 * Одинаково работает в редакторе страницы и в редакторе статьи.
 *
 * @param array{key: string, id: int, type: string, path: string} $ctx
 */
function calcdoc_banner_box(array $ctx, string $back): void
{
    $slots  = calcdoc_banner_slots();
    $body   = calcdoc_banner_page_body($ctx);
    $action = esc_url(admin_url('admin-post.php'));

    echo '<h2 style="margin-top:28px">Баннеры на этой странице</h2>';

    if (!empty($_GET['bn_msg'])) {
        echo '<div class="notice notice-info inline"><p>'
            . esc_html((string) wp_unslash($_GET['bn_msg'])) . '</p></div>';
    }

    echo '<p class="description" style="max-width:1000px">Четыре места уже размечены в тексте: сверху, '
        . 'в середине, под инструментом и перед подвалом. Поставьте баннер — текст менять не нужно. '
        . 'Если места в тексте нет, его можно добавить одной кнопкой.</p>';

    echo '<table class="widefat striped" style="max-width:1100px"><thead><tr>'
        . '<th style="width:150px">Место</th><th style="width:120px">В тексте</th>'
        . '<th>Сейчас показывается</th><th style="width:250px">Действия</th>'
        . '</tr></thead><tbody>';

    foreach ($slots as $slot => $label) {
        $has = calcdoc_banner_page_has_slot($body, (string) $slot);
        $cur = calcdoc_banner_pick((string) $slot, $ctx);

        echo '<tr>';

        echo '<td><strong>' . esc_html($label) . '</strong><div class="description">'
            . esc_html((string) $slot) . '</div></td>';

        echo '<td>' . ($has
            ? '<span style="color:#1e7c2f">есть</span>'
            : '<span style="color:#b32d2e">нет в тексте</span>') . '</td>';

        if ($cur !== null) {
            $img = calcdoc_banner_image_url((string) $cur['image']);

            echo '<td>' . ($img !== ''
                ? '<img src="' . esc_url($img) . '" alt="" style="width:180px;height:auto;border-radius:6px;'
                    . 'border:1px solid #dcdcde;vertical-align:middle;margin-right:10px" />'
                : '') . '<span style="vertical-align:middle"><strong>' . esc_html((string) $cur['title'])
                . '</strong><br /><span class="description">' . esc_html(calcdoc_banner_scope_text($cur))
                . '</span></span></td>';
        } else {
            echo '<td><span class="description">пусто</span></td>';
        }

        echo '<td>';

        if ($cur !== null) {
            if ((string) $cur['scope'] !== 'all') {
                echo '<form method="post" action="' . $action . '" style="display:inline">'
                    . wp_nonce_field('calcdoc_banner_page', '_wpnonce', true, false)
                    . '<input type="hidden" name="action" value="calcdoc_banner_detach" />'
                    . '<input type="hidden" name="ctx" value="' . esc_attr((string) $ctx['key']) . '" />'
                    . '<input type="hidden" name="cd_back" value="' . esc_attr($back) . '" />'
                    . '<input type="hidden" name="banner" value="' . (int) $cur['id'] . '" />'
                    . '<button class="button button-small" type="submit">Убрать отсюда</button></form> ';
            }

            echo '<a class="button button-small" href="'
                . esc_url(calcdoc_banner_admin_url(array('view' => 'edit', 'id' => (string) (int) $cur['id'])))
                . '">Настроить</a> ';
        }

        if (!$has) {
            echo '<form method="post" action="' . $action . '" style="display:inline">'
                . wp_nonce_field('calcdoc_banner_page', '_wpnonce', true, false)
                . '<input type="hidden" name="action" value="calcdoc_banner_slot" />'
                . '<input type="hidden" name="ctx" value="' . esc_attr((string) $ctx['key']) . '" />'
                . '<input type="hidden" name="cd_back" value="' . esc_attr($back) . '" />'
                . '<input type="hidden" name="slot" value="' . esc_attr((string) $slot) . '" />'
                . '<button class="button button-small" type="submit">Добавить место</button></form>';
        }

        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    /* Поставить уже готовый баннер. */
    $rows = calcdoc_banner_all();

    if ($rows !== array()) {
        echo '<h3>Поставить готовый баннер</h3>'
            . '<form method="post" action="' . $action . '" style="margin-bottom:26px">'
            . wp_nonce_field('calcdoc_banner_page', '_wpnonce', true, false)
            . '<input type="hidden" name="action" value="calcdoc_banner_attach" />'
            . '<input type="hidden" name="ctx" value="' . esc_attr((string) $ctx['key']) . '" />'
            . '<input type="hidden" name="cd_back" value="' . esc_attr($back) . '" />'
            . '<select name="banner" style="min-width:520px">';

        foreach ($rows as $banner) {
            echo '<option value="' . (int) $banner['id'] . '">'
                . esc_html((string) $banner['title']) . ' — '
                . esc_html((string) ($slots[(string) $banner['slot']] ?? 'место не выбрано')) . ' ('
                . esc_html(calcdoc_banner_scope_text($banner)) . ')</option>';
        }

        echo '</select> <button class="button" type="submit">Поставить на эту страницу</button>'
            . '<p class="description">Если баннер уже показывается на всех страницах, поставить его точечно нельзя — '
            . 'сначала поменяйте охват в разделе «Баннеры».</p></form>';
    }

    /* Создать новый баннер сразу для этой страницы. */
    $files = calcdoc_banner_media_files();

    echo '<h3>Создать баннер для этой страницы</h3>'
        . '<form method="post" action="' . $action . '" enctype="multipart/form-data" style="margin-bottom:12px">'
        . wp_nonce_field('calcdoc_banner_page', '_wpnonce', true, false)
        . '<input type="hidden" name="action" value="calcdoc_banner_here" />'
        . '<input type="hidden" name="ctx" value="' . esc_attr((string) $ctx['key']) . '" />'
        . '<input type="hidden" name="cd_back" value="' . esc_attr($back) . '" />'
        . '<table class="form-table" role="presentation"><tbody>'
        . '<tr><th scope="row">Место</th><td><select name="slot">';

    foreach ($slots as $slot => $label) {
        echo '<option value="' . esc_attr((string) $slot) . '">' . esc_html($label) . '</option>';
    }

    echo '</select></td></tr>'
        . '<tr><th scope="row">Картинка</th><td><select name="image" style="min-width:420px">';

    foreach ($files as $file) {
        echo '<option value="' . esc_attr((string) $file['file']) . '">' . esc_html((string) $file['file'])
            . '</option>';
    }

    echo '</select><p class="description">Файлы из media/uploads. Загрузить новый файл можно в разделе '
        . '«Баннеры».</p></td></tr>'
        . '<tr><th scope="row">Надпись</th><td><input class="regular-text" type="text" name="title" '
        . 'placeholder="например: Авто-калькуляторы" /></td></tr>'
        . '<tr><th scope="row">Ссылка</th><td><input class="regular-text" type="url" name="url" '
        . 'placeholder="https://calc-doc.ru/..." /></td></tr>'
        . '<tr><th scope="row">Подпись для незрячих</th><td>'
        . '<input class="regular-text" type="text" name="alt" value="" /></td></tr>'
        . '</tbody></table>'
        . '<p><button class="button button-primary" type="submit">Создать и включить</button> '
        . '<span class="description">Баннер появится только на этой странице и сразу на сайте.</span></p>'
        . '</form>';

    echo '<p class="description">Все баннеры сайта — в разделе <a href="'
        . esc_url(calcdoc_banner_admin_url()) . '">Баннеры</a>.</p>';
}
