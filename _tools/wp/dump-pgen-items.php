<?php
/**
 * dump-pgen-items.php — экспорт опубликованных `unit_pair` из WordPress в JSON
 * схемы `content/pgen-items.json` (пул 3b, шаг 0, ТЗ v2.1).
 *
 * Запуск (правило 1.12 — без wp-cli):
 *   В корне WP:  php _tools/wp/dump-pgen-items.php > pgen-items.json
 *   Через stdin: cd <WP_ROOT> && cd . && php < dump-pgen-items.php
 *   Корень можно задать: CD_WP_ROOT=/path/to/wp php dump-pgen-items.php
 *
 * Только чтение: WP_Query + чтение меты, запись — лишь в stdout.
 * Диагностика — в STDERR, чтобы не портить JSON. Код совместим с PHP 7.4+.
 */

declare(strict_types=1);

$root = getenv('CD_WP_ROOT');
if (!is_string($root) || $root === '') {
    $root = (string) getcwd();
}
$root = rtrim($root, "/\\");

/* Диагностика в STDERR. При запуске из stdin константа STDERR не определена. */
$stderr = fopen('php://stderr', 'wb');
if ($stderr === false) {
    $stderr = fopen('php://stdout', 'wb');
}

if (!is_file($root . '/wp-load.php')) {
    fwrite($stderr, "Нет wp-load.php в {$root}\n");
    exit(2);
}

require $root . '/wp-load.php';

/** Строковое значение меты без пробелов по краям. */
function cd_dump_meta(int $postId, string $key): string
{
    $value = get_post_meta($postId, $key, true);
    return is_scalar($value) ? trim((string) $value) : '';
}

$query = new WP_Query(array(
    'post_type'              => 'unit_pair',
    'post_status'            => 'publish',
    'posts_per_page'         => -1,
    'orderby'                => 'ID',
    'order'                  => 'ASC',
    'no_found_rows'          => true,
    'ignore_sticky_posts'    => true,
    'update_post_term_cache' => false,
));

$items = array();

foreach ($query->posts as $post) {
    $postId = (int) $post->ID;
    $slug   = (string) $post->post_name;

    $key = cd_dump_meta($postId, '_cd_pair_key');
    if ($key === '') {
        $key = $slug;
    }

    $url = cd_dump_meta($postId, '_cd_legacy_path');
    if ($url === '') {
        $url = '/converters/unit-converter/' . $slug . '/';
    }

    $dataRaw = cd_dump_meta($postId, '_cd_unit_data');
    $data    = $dataRaw === '' ? null : json_decode($dataRaw, true);
    if (!is_array($data)) {
        $data = array();
    }

    $date = (string) $post->post_date;

    $items[] = array(
        'id'           => 'units-' . $key,
        'cluster'      => 'units',
        'key'          => $key,
        'slug'         => $slug,
        'title'        => (string) $post->post_title,
        'url'          => $url,
        'data_json'    => $data,
        'status'       => 'published',
        'qa_score'     => (int) cd_dump_meta($postId, '_cd_pair_qa_score'),
        'qa_words'     => (int) cd_dump_meta($postId, '_cd_pair_qa_words'),
        'qa_problems'  => array(),
        'created_at'   => substr($date, 0, 10),
        'party_id'     => cd_dump_meta($postId, '_cd_pair_party'),
        'published_at' => substr($date, 0, 16),
    );
}

wp_reset_postdata();

$json = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

if ($json === false) {
    fwrite($stderr, 'json_encode: ' . json_last_error_msg() . "\n");
    exit(3);
}

echo $json . "\n";

fwrite($stderr, 'unit_pair publish: ' . count($items) . "\n");
