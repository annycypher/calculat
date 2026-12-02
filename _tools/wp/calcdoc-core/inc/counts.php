<?php
/**
 * inc/counts.php — живые числа каталога через шорткод `[cd_counts key=…]`.
 * Пул 3b ТЗ v2.1 (замена `_game-test/sync-counts.php`).
 *
 * Целевой путь на проде: `wp-content/plugins/calcdoc-core/inc/counts.php`
 * (в бутстрап плагина добавляется строка:
 *  require_once CALCDOC_CORE_DIR . '/inc/counts.php';)
 *
 * Источник чисел — `counts.php` в корне сайта (sitemap → WP → папки): шорткод
 * отдаёт ровно те же значения, что раньше считал sync-counts.php. Если корневой
 * файл недоступен — собственный расчёт по CPT `tool` и таксономии `tool_cat`.
 *
 * Шорткод работает только в `post_content` (в мета-полях WP шорткоды не исполняются).
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** Ключ транзиента и TTL: один пересчёт на 6 часов. */
const CALCDOC_COUNTS_TRANSIENT = 'calcdoc_counts_v1';
const CALCDOC_COUNTS_TTL       = 21600; /* 6 * HOUR_IN_SECONDS */

/** Пустой набор ключей — чтобы шорткод никогда не отдавал пустоту. */
function calcdoc_counts_blank(): array
{
    return array(
        'calculators'              => 0,
        'calculators_finance'      => 0,
        'calculators_construction' => 0,
        'calculators_auto'         => 0,
        'calculators_engineering'  => 0,
        'generators'               => 0,
        'converters'               => 0,
        'games'                    => 0,
        'tools'                    => 0,
        'total'                    => 0,
    );
}

/**
 * Числа каталога: memo на цикл + транзиент на 6 часов.
 */
function calcdoc_counts_data(): array
{
    static $memo = null;
    if (is_array($memo)) {
        return $memo;
    }

    $cached = get_transient(CALCDOC_COUNTS_TRANSIENT);
    if (is_array($cached) && $cached !== array()) {
        $memo = $cached;
        return $memo;
    }

    $data = calcdoc_counts_calc();
    set_transient(CALCDOC_COUNTS_TRANSIENT, $data, CALCDOC_COUNTS_TTL);
    $memo = $data;

    return $memo;
}

/**
 * Расчёт: сначала корневой counts.php (единый источник), иначе CPT + таксономия.
 */
function calcdoc_counts_calc(): array
{
    $blank = calcdoc_counts_blank();

    if (!function_exists('calcdoc_counts')) {
        $rootFile = ABSPATH . 'counts.php';
        if (is_file($rootFile)) {
            require_once $rootFile;
        }
    }

    if (function_exists('calcdoc_counts')) {
        $source = calcdoc_counts();
        if (is_array($source)) {
            foreach ($blank as $key => $unused) {
                if (isset($source[$key])) {
                    $blank[$key] = (int) $source[$key];
                }
            }
            return $blank;
        }
    }

    return calcdoc_counts_calc_wp($blank);
}

/**
 * Фолбэк без корневого файла: publish-записи `tool` по терминам `tool_cat` + CPT `game`.
 */
function calcdoc_counts_calc_wp(array $counts): array
{
    $groups = array('finance', 'construction', 'auto', 'engineering');

    $games = wp_count_posts('game');
    if (is_object($games) && isset($games->publish)) {
        $counts['games'] = (int) $games->publish;
    }

    if (taxonomy_exists('tool_cat')) {
        $terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                $n    = (int) $term->count;
                $slug = (string) $term->slug;

                if ($slug === 'converters') {
                    $counts['converters'] += $n;
                } elseif ($slug === 'generators') {
                    $counts['generators'] += $n;
                } elseif (in_array($slug, $groups, true)) {
                    $counts['calculators'] += $n;
                    $counts['calculators_' . $slug] += $n;
                }
            }
        }
    }

    $counts['tools'] = $counts['calculators'] + $counts['converters'] + $counts['generators'];
    $counts['total'] = $counts['tools'] + $counts['games'];

    return $counts;
}

/**
 * `[cd_counts key="calculators"]` → «29».
 */
function calcdoc_counts_shortcode($atts): string
{
    $atts = shortcode_atts(array('key' => 'total'), $atts, 'cd_counts');
    $key  = (string) $atts['key'];
    $data = calcdoc_counts_data();

    if (!isset($data[$key])) {
        return '';
    }

    return esc_html(number_format_i18n((int) $data[$key]));
}
add_shortcode('cd_counts', 'calcdoc_counts_shortcode');

/** Сброс кеша: публикация/снятие инструмента, юнита, изменение терминов. */
function calcdoc_counts_flush(): void
{
    delete_transient(CALCDOC_COUNTS_TRANSIENT);
}

add_action('save_post_tool', 'calcdoc_counts_flush', 20);
add_action('save_post_unit_pair', 'calcdoc_counts_flush', 20);
add_action('deleted_post', 'calcdoc_counts_flush', 20);
add_action('trashed_post', 'calcdoc_counts_flush', 20);
add_action('untrashed_post', 'calcdoc_counts_flush', 20);
add_action('set_object_terms', 'calcdoc_counts_flush', 20);
add_action('created_term', 'calcdoc_counts_flush', 20);
add_action('edited_term', 'calcdoc_counts_flush', 20);
add_action('deleted_term', 'calcdoc_counts_flush', 20);
