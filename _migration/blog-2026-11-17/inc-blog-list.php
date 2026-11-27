<?php
/**
 * Список статей на странице «Блог» (/blog/).
 *
 * В теле страницы «Блог» стоит маркер <!--ARTICLE-LIST-->: при выводе он
 * заменяется карточками статей (фильтр calcdoc_body_html — тот же, на котором
 * работают баннеры). Показываются только опубликованные статьи, поэтому
 * снятая с публикации статья исчезает из списка сама.
 *
 * Порядок: сначала карточки статей, которых нет в карте (свежие сверху), затем
 * карточки из карты — в том порядке, в котором их расставили руками. Карта
 * лежит в опции calcdoc_blog_cards и заполнена при переходе на динамический
 * список (см. ОТЧЁТ-84), поэтому старый порядок не перетасовывается.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const CALCDOC_BLOG_MARKER       = '<!--ARTICLE-LIST-->';
const CALCDOC_BLOG_CARDS_OPTION = 'calcdoc_blog_cards';

/**
 * Карта карточек: порядок slug-ов и готовый HTML каждой карточки.
 *
 * @return array{order: string[], cards: array<string, string>}
 */
function calcdoc_blog_cards_map(): array
{
    $map = get_option(CALCDOC_BLOG_CARDS_OPTION, array());

    if (!is_array($map)) {
        $map = array();
    }

    $order = isset($map['order']) && is_array($map['order']) ? array_map('strval', $map['order']) : array();
    $cards = isset($map['cards']) && is_array($map['cards']) ? $map['cards'] : array();

    return array('order' => array_values($order), 'cards' => $cards);
}

/**
 * Подпись даты как в прежних карточках: «16 сентября 2026».
 */
function calcdoc_blog_card_date(WP_Post $post): string
{
    return date_i18n('j F Y', strtotime($post->post_date));
}

/**
 * Описание карточки: цитата статьи, иначе первый абзац текста.
 */
function calcdoc_blog_card_text(WP_Post $post): string
{
    $text = trim(wp_strip_all_tags((string) $post->post_excerpt));

    if ($text !== '') {
        return $text;
    }

    $html = (string) get_post_meta($post->ID, CALCDOC_META_MAIN_HTML, true);

    if (preg_match('#<p>(.*?)</p>#s', $html, $m)) {
        return wp_trim_words(wp_strip_all_tags($m[1]), 22, '…');
    }

    return '';
}

/**
 * Карточка статьи — та же разметка, что у прежних ручных карточек.
 */
function calcdoc_blog_card_html(WP_Post $post): string
{
    $cover = function_exists('calcdoc_cover_card') ? calcdoc_cover_card($post->ID) : '';
    $text  = calcdoc_blog_card_text($post);

    return '<a class="card" href="' . esc_url('/blog/' . $post->post_name . '/') . '">' . $cover
        . '<h3>' . esc_html(wp_strip_all_tags((string) get_the_title($post))) . '</h3>'
        . '<p>' . esc_html($text) . '</p>'
        . '<span class="card-badge">' . esc_html(calcdoc_blog_card_date($post)) . '</span>'
        . '<span class="card-badge">Читать →</span></a>';
}

/**
 * Весь список карточек: свежие (которых нет в карте) сверху, затем ручной порядок.
 */
function calcdoc_blog_list_html(): string
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $map   = calcdoc_blog_cards_map();
    $known = array_flip($map['order']);
    $posts = get_posts(array(
        'post_type'        => 'post',
        'post_status'      => 'publish',
        'numberposts'      => -1,
        'orderby'          => 'date',
        'order'            => 'DESC',
        'suppress_filters' => false,
    ));

    $rows    = array();
    $by_slug = array();

    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }

        $by_slug[$post->post_name] = $post;

        if (!isset($known[$post->post_name])) {
            $rows[] = calcdoc_blog_card_html($post);
        }
    }

    foreach ($map['order'] as $slug) {
        if (!isset($by_slug[$slug])) {
            continue; /* статья снята с публикации или удалена */
        }

        $card   = isset($map['cards'][$slug]) ? trim((string) $map['cards'][$slug]) : '';
        $rows[] = $card !== '' ? $card : calcdoc_blog_card_html($by_slug[$slug]);
    }

    return $cache = implode("\n        ", $rows);
}

/**
 * Маркер в теле страницы заменяем готовым списком.
 */
function calcdoc_blog_filter(string $html, string $key = ''): string
{
    if ($html === '' || strpos($html, CALCDOC_BLOG_MARKER) === false) {
        return $html;
    }

    return str_replace(CALCDOC_BLOG_MARKER, calcdoc_blog_list_html(), $html);
}

add_filter('calcdoc_body_html', 'calcdoc_blog_filter', 9, 2);
