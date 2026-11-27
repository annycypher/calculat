<?php
/**
 * Баннеры: показ в местах <!--SLOT:имя--> и данные для админки.
 *
 * Тело каждой страницы хранится готовым HTML, поэтому баннер вставляется
 * в момент вывода: тема отдаёт тело через фильтр calcdoc_body_html, а здесь
 * пустые пары <!--SLOT:имя-->…<!--/SLOT:имя--> заполняются картинкой.
 * Пары с содержимым (ручные вставки вроде QR-баннера) не трогаются никогда.
 *
 * Баннеры разрешены только в четырёх «баннерных» слотах: ads-* и reviews —
 * чужие места, их заполняют рекламные сети и отзывы.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const CALCDOC_BANNER_SLOT_TOP        = 'banner-top';
const CALCDOC_BANNER_SLOT_MID        = 'banner-mid';
const CALCDOC_BANNER_SLOT_AFTER_TOOL = 'banner-after-tool';
const CALCDOC_BANNER_SLOT_FOOTER     = 'banner-footer';

const CALCDOC_BANNER_META_SCOPE = '_cd_scope';
const CALCDOC_BANNER_META_TYPES = '_cd_types';
const CALCDOC_BANNER_META_W     = '_cd_w';
const CALCDOC_BANNER_META_H     = '_cd_h';

/**
 * Четыре места под баннеры — по-русски и без терминов.
 *
 * @return array<string, string>
 */
function calcdoc_banner_slots(): array
{
    return array(
        CALCDOC_BANNER_SLOT_TOP        => 'Сверху страницы',
        CALCDOC_BANNER_SLOT_MID        => 'В середине текста',
        CALCDOC_BANNER_SLOT_AFTER_TOOL => 'Под инструментом',
        CALCDOC_BANNER_SLOT_FOOTER     => 'Перед подвалом',
    );
}

/**
 * Человеческие названия типов страниц для правила «где показывать».
 *
 * @return array<string, string>
 */
function calcdoc_banner_type_labels(): array
{
    return array(
        'tool'             => 'Инструменты (калькуляторы)',
        'unit_pair'        => 'Конвертеры единиц',
        'post'             => 'Статьи блога',
        'page'             => 'Страницы',
        'game'             => 'Игры',
        'glossary'         => 'Глоссарий',
        'tool_cat'         => 'Рубрики инструментов',
        'home'             => 'Главная',
        'blog'             => 'Лента блога',
        'tool_archive'     => 'Каталог калькуляторов',
        'unit_archive'     => 'Каталог конвертеров',
        'game_archive'     => 'Каталог игр',
        'glossary_archive' => 'Каталог глоссария',
    );
}

/**
 * Адрес «сырой» страницы (главная, лента, каталоги).
 */
function calcdoc_banner_raw_path(string $raw): string
{
    $paths = array(
        'home'             => '/',
        'blog'             => '/blog/',
        'tool_archive'     => '/calculators/',
        'unit_archive'     => '/converters/unit-converter/',
        'game_archive'     => '/games/',
        'glossary_archive' => '/glossary/',
    );

    return (string) ($paths[$raw] ?? '');
}


/**
 * Что за страница сейчас выводится: id, тип и адрес.
 *
 * Ключ приходит из темы: post:85, raw:home, term:12.
 *
 * @return array{key: string, id: int, type: string, path: string}
 */
function calcdoc_banner_context(string $key): array
{
    $ctx = array('key' => $key, 'id' => 0, 'type' => '', 'path' => '');

    if (strpos($key, 'post:') === 0) {
        $id   = (int) substr($key, 5);
        $post = $id > 0 ? get_post($id) : null;

        if (!$post instanceof WP_Post) {
            return $ctx;
        }

        $legacy = (string) get_post_meta($id, CALCDOC_META_LEGACY_PATH, true);

        $ctx['id']   = $id;
        $ctx['type'] = (string) $post->post_type;
        $ctx['path'] = $legacy !== '' ? $legacy : (string) wp_make_link_relative((string) get_permalink($id));

        return $ctx;
    }

    if (strpos($key, 'raw:') === 0) {
        $raw         = sanitize_key(substr($key, 4));
        $ctx['type'] = $raw;
        $ctx['path'] = calcdoc_banner_raw_path($raw);

        return $ctx;
    }

    if (strpos($key, 'term:') === 0) {
        $term = get_term((int) substr($key, 5));

        $ctx['type'] = 'tool_cat';

        if ($term instanceof WP_Term) {
            $ctx['id']   = (int) $term->term_id;
            $ctx['path'] = (string) wp_make_link_relative((string) get_term_link($term));
        }

        return $ctx;
    }

    return $ctx;
}

/**
 * Один баннер со всеми полями; старые записи (206, 207) читаются так же.
 *
 * @return array<string, mixed>
 */
function calcdoc_banner_data(int $id): array
{
    $scope = (string) get_post_meta($id, CALCDOC_BANNER_META_SCOPE, true);
    $types = get_post_meta($id, CALCDOC_BANNER_META_TYPES, true);
    $pages = get_post_meta($id, '_cd_pages', true);

    if (!is_array($pages)) {
        $pages = trim((string) $pages) === '' ? array() : array((string) $pages);
    }

    return array(
        'id'        => $id,
        'title'     => (string) get_the_title($id),
        'status'    => (string) get_post_status($id),
        'slot'      => (string) get_post_meta($id, '_cd_slot', true),
        'image'     => (string) get_post_meta($id, '_cd_image', true),
        'url'       => (string) get_post_meta($id, '_cd_url', true),
        'alt'       => (string) get_post_meta($id, '_cd_alt', true),
        'weight'    => max(0, (int) get_post_meta($id, '_cd_weight', true)),
        'active'    => (string) get_post_meta($id, '_cd_active', true) === '1',
        'pages'     => array_values(array_filter(array_map('strval', $pages), 'strlen')),
        'date_from' => (string) get_post_meta($id, '_cd_date_from', true),
        'date_to'   => (string) get_post_meta($id, '_cd_date_to', true),
        'scope'     => in_array($scope, array('all', 'types', 'ids'), true) ? $scope : '',
        'types'     => is_array($types) ? array_values(array_map('strval', $types)) : array(),
        'width'     => max(0, (int) get_post_meta($id, CALCDOC_BANNER_META_W, true)),
        'height'    => max(0, (int) get_post_meta($id, CALCDOC_BANNER_META_H, true)),
    );
}

/**
 * Все баннеры одним запросом на страницу.
 *
 * @return array<int, array<string, mixed>>
 */
function calcdoc_banner_pool(): array
{
    static $pool = null;

    if ($pool !== null) {
        return $pool;
    }

    $pool = array();

    if (!post_type_exists('banner')) {
        return $pool;
    }

    $rows = get_posts(array(
        'post_type'              => 'banner',
        'post_status'            => array('publish'),
        'posts_per_page'         => -1,
        'orderby'                => array('menu_order' => 'ASC', 'ID' => 'ASC'),
        'no_found_rows'          => true,
        'ignore_sticky_posts'    => true,
        'suppress_filters'       => true,
        'update_post_term_cache' => false,
    ));

    foreach ($rows as $row) {
        if ($row instanceof WP_Post) {
            $pool[] = calcdoc_banner_data((int) $row->ID);
        }
    }

    return $pool;
}

/**
 * Подходит ли баннер этой странице по правилу «где показывать».
 *
 * Пустое правило означает «владелец ещё не выбрал страницы» — такой баннер
 * не показывается (решение от 17.11.2026: старые 206 и 207 не всплывают
 * сразу на всём сайте).
 *
 * @param array<string, mixed> $banner
 * @param array{id: int, type: string, path: string} $ctx
 */
function calcdoc_banner_scope_matches(array $banner, array $ctx): bool
{
    $scope = (string) $banner['scope'];

    if ($scope === 'all') {
        return true;
    }

    if ($scope === 'types') {
        if (in_array((string) $ctx['type'], $banner['types'], true)) {
            return true;
        }

        /* Главная и каталоги хранятся в опции, их тип пишется как raw:home. */
        return in_array('raw:' . (string) $ctx['type'], $banner['types'], true);
    }

    if ($scope !== 'ids' && $scope !== '') {
        return false;
    }

    foreach ($banner['pages'] as $page) {
        $page = trim((string) $page);

        if ($page === '') {
            continue;
        }

        if (ctype_digit($page) && (int) $ctx['id'] > 0 && (int) $page === (int) $ctx['id']) {
            return true;
        }

        if ($ctx['path'] !== '' && rtrim($page, '/') === rtrim((string) $ctx['path'], '/')) {
            return true;
        }
    }

    return false;
}

/**
 * Показывать ли баннер сегодня: включён, опубликован, слот баннерный,
 * даты не истекли, страница подходит.
 *
 * @param array<string, mixed> $banner
 * @param array{id: int, type: string, path: string} $ctx
 */
function calcdoc_banner_matches(array $banner, array $ctx, string $today): bool
{
    if (empty($banner['active']) || (string) $banner['status'] !== 'publish') {
        return false;
    }

    if (!array_key_exists((string) $banner['slot'], calcdoc_banner_slots())) {
        return false;
    }

    if ((string) $banner['date_from'] !== '' && (string) $banner['date_from'] > $today) {
        return false;
    }

    if ((string) $banner['date_to'] !== '' && (string) $banner['date_to'] < $today) {
        return false;
    }

    return calcdoc_banner_scope_matches($banner, $ctx);
}

/**
 * Какой баннер ставить в это место этой страницы.
 *
 * Если подходящих несколько — берём по весу, а между равными меняем
 * раз в N дней (опция calcdoc_banner_rotate, по умолчанию 7).
 *
 * @param array{id: int, type: string, path: string} $ctx
 * @return array<string, mixed>|null
 */
function calcdoc_banner_pick(string $slot, array $ctx): ?array
{
    $today = (string) current_time('Y-m-d');
    $found = array();

    foreach (calcdoc_banner_pool() as $banner) {
        if ((string) $banner['slot'] !== $slot) {
            continue;
        }

        if (calcdoc_banner_matches($banner, $ctx, $today)) {
            $found[] = $banner;
        }
    }

    $count = count($found);

    if ($count === 0) {
        return null;
    }

    if ($count === 1) {
        return $found[0];
    }

    usort($found, static function (array $a, array $b): int {
        if ((int) $a['weight'] === (int) $b['weight']) {
            return (int) $a['id'] <=> (int) $b['id'];
        }

        return (int) $a['weight'] <=> (int) $b['weight'];
    });

    $days  = max(1, (int) get_option('calcdoc_banner_rotate', 7));
    $index = (int) (floor(((int) current_time('timestamp')) / 86400 / $days) % $count);

    return $found[$index];
}

/**
 * Адрес картинки: имя файла из media/uploads либо готовый адрес.
 */
function calcdoc_banner_image_url(string $image): string
{
    $image = trim($image);

    if ($image === '') {
        return '';
    }

    if (preg_match('#^(https?:)?//#i', $image) === 1 || strpos($image, '/') === 0) {
        return $image;
    }

    return '/media/uploads/' . str_replace(' ', '%20', ltrim($image, '/'));
}

/**
 * Ширина и высота картинки. Нужны в разметке, иначе страница «прыгает»
 * при загрузке. Если размеры не сохранены — читаем файл один раз.
 *
 * @param array<string, mixed> $banner
 * @return array{0: int, 1: int}
 */
function calcdoc_banner_size(array $banner): array
{
    $width  = (int) $banner['width'];
    $height = (int) $banner['height'];

    if ($width > 0 && $height > 0) {
        return array($width, $height);
    }

    $url = calcdoc_banner_image_url((string) $banner['image']);

    if ($url === '' || preg_match('#^https?://#i', $url) === 1) {
        return array(0, 0);
    }

    $file = wp_normalize_path(ABSPATH . ltrim($url, '/'));
    $file = str_replace(array('..', '%20'), array('', ' '), $file);

    if (!is_readable($file)) {
        return array(0, 0);
    }

    $size = @getimagesize($file);

    return is_array($size) ? array((int) $size[0], (int) $size[1]) : array(0, 0);
}

/**
 * Разметка баннера. Класс container — тот же, что у блоков страницы,
 * поэтому ширина и отступы совпадают с остальным содержимым.
 *
 * @param array<string, mixed> $banner
 */
function calcdoc_banner_html(array $banner): string
{
    $src = calcdoc_banner_image_url((string) $banner['image']);

    if ($src === '') {
        return '';
    }

    $size = calcdoc_banner_size($banner);
    $img  = '<img src="' . esc_url($src) . '" alt="' . esc_attr((string) $banner['alt']) . '" decoding="async"';

    if ($size[0] > 0 && $size[1] > 0) {
        $img .= ' width="' . $size[0] . '" height="' . $size[1] . '"';
    }

    /* Верхний баннер виден сразу — ленивая загрузка испортила бы LCP. */
    if ((string) $banner['slot'] !== CALCDOC_BANNER_SLOT_TOP) {
        $img .= ' loading="lazy"';
    }

    $img .= ' />';

    $url = trim((string) $banner['url']);

    if ($url !== '') {
        $host  = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $other = (string) wp_parse_url($url, PHP_URL_HOST);

        $img = '<a href="' . esc_url($url) . '" rel="nofollow sponsored noopener"'
            . ($other !== '' && $other !== $host ? ' target="_blank"' : '')
            . '>' . $img . '</a>';
    }

    return '<div class="container cd-banner cd-banner--' . esc_attr((string) $banner['slot'])
        . '" data-banner="' . (int) $banner['id'] . '">' . $img . '</div>';
}

/**
 * Стили баннеров. Печатаются один раз за страницу, только если баннер
 * действительно выводится.
 */
function calcdoc_banner_style(): string
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    return '<style id="cd-banner-css">'
        . '.cd-banner{padding:16px 0 0}'
        . '.cd-banner img{display:block;width:100%;height:auto;border-radius:16px;border:1px solid var(--border)}'
        . '.cd-banner--banner-mid{padding:8px 0}'
        . '.cd-banner--banner-after-tool{padding:20px 0 0}'
        . '.cd-banner--banner-footer{padding:24px 0 0}'
        . '.cd-banner+.section,.cd-banner+.wrap{padding-top:28px}'
        . '@media (max-width:600px){.cd-banner{padding-top:10px}.cd-banner img{border-radius:12px}}'
        . '</style>';
}

/**
 * Заполнить пустые места под баннеры в готовом теле страницы.
 *
 * Пары с содержимым не трогаются: ручные вставки (QR-баннер на странице
 * генератора) должны остаться как есть. Одиночный маркер без закрывающего
 * тоже пропускается — иначе можно сломать разметку.
 *
 * @param array{id: int, type: string, path: string} $ctx
 */
function calcdoc_banners_fill(string $html, array $ctx): string
{
    if ($html === '' || strpos($html, '<!--SLOT:') === false) {
        return $html;
    }

    $filled = preg_replace_callback(
        '#<!--SLOT:(banner-[a-z-]+)-->(.*?)<!--/SLOT:\1-->#s',
        static function (array $match) use ($ctx): string {
            if (trim($match[2]) !== '') {
                return $match[0];
            }

            $banner = calcdoc_banner_pick((string) $match[1], $ctx);

            if ($banner === null) {
                return $match[0];
            }

            $markup = calcdoc_banner_html($banner);

            if ($markup === '') {
                return $match[0];
            }

            return '<!--SLOT:' . $match[1] . '-->' . calcdoc_banner_style() . $markup
                . '<!--/SLOT:' . $match[1] . '-->';
        },
        $html
    );

    return is_string($filled) ? $filled : $html;
}

/**
 * Фильтр тела страницы: единственная точка, через которую проходит вывод
 * всех типов страниц (шаблон template-parts/raw.php → calcdoc_raw_body()).
 */
function calcdoc_banners_filter(string $body, string $key = ''): string
{
    if ($body === '' || strpos($body, '<!--SLOT:') === false) {
        return $body;
    }

    return calcdoc_banners_fill($body, calcdoc_banner_context((string) $key));
}
add_filter('calcdoc_body_html', 'calcdoc_banners_filter', 10, 2);

/**
 * Название страницы по её id или старому адресу — для админки.
 */
function calcdoc_banner_page_label(string $page): string
{
    $page = trim($page);

    if ($page === '') {
        return '';
    }

    if (ctype_digit($page)) {
        $title = (string) get_the_title((int) $page);

        return $title !== '' ? $title : '#' . $page;
    }

    $ids = get_posts(array(
        'post_type'           => array('tool', 'post', 'page', 'unit_pair', 'game', 'glossary'),
        'meta_key'            => CALCDOC_META_LEGACY_PATH,
        'meta_value'          => $page,
        'posts_per_page'      => 1,
        'fields'              => 'ids',
        'no_found_rows'       => true,
        'suppress_filters'    => true,
    ));

    if (is_array($ids) && $ids !== array()) {
        return (string) get_the_title((int) $ids[0]);
    }

    return $page;
}

/**
 * «Где показывается» словами — для списка в разделе «Баннеры».
 *
 * @param array<string, mixed> $banner
 */
function calcdoc_banner_scope_text(array $banner): string
{
    $scope = (string) $banner['scope'];
    $types = calcdoc_banner_type_labels();

    if ($scope === 'all') {
        return 'На всех страницах';
    }

    if ($scope === 'types') {
        $names = array();

        foreach ($banner['types'] as $type) {
            $type    = str_replace('raw:', '', (string) $type);
            $names[] = $types[$type] ?? $type;
        }

        return $names === array() ? 'Не выбрано' : 'Только: ' . implode(', ', $names);
    }

    $pages = array();

    foreach ($banner['pages'] as $page) {
        $label = calcdoc_banner_page_label((string) $page);

        if ($label !== '') {
            $pages[] = $label;
        }
    }

    if ($pages === array()) {
        return 'Не выбрано — баннер не показывается';
    }

    return 'Страницы: ' . implode(', ', array_slice($pages, 0, 5))
        . (count($pages) > 5 ? ' и ещё ' . (count($pages) - 5) : '');
}
