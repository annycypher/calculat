<?php
/**
 * p7-db-query.php — опрос Local WP для пула 3b, приёмка 3b (ПАКЕТ 7, ОТЧЁТ-119).
 * Только чтение: перечисляет published-записи, наличие меты _cd_main_html,
 * длину post_content и наличие '[' в post_content.
 *
 * Запуск (правило 1.12):
 *   CD_WP_ROOT=C:\Users\krs3d\Local Sites\calcdocwp\app\public php p7-db-query.php
 * Вывод: TSV в stdout, диагностика — в STDERR.
 */

declare(strict_types=1);

$root = getenv('CD_WP_ROOT');
if (!is_string($root) || $root === '') {
    $root = (string) getcwd();
}
$root = rtrim($root, "/\\");

$stderr = fopen('php://stderr', 'wb');

if (!is_file($root . '/wp-load.php')) {
    fwrite($stderr, "Нет wp-load.php в {$root}\n");
    exit(2);
}

require $root . '/wp-load.php';

function cd_p7_meta(int $postId, string $key): string
{
    $v = get_post_meta($postId, $key, true);
    return is_scalar($v) ? trim((string) $v) : '';
}

$types = array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary');

foreach ($types as $t) {
    $q = new WP_Query(array(
        'post_type'              => $t,
        'post_status'            => 'publish',
        'posts_per_page'         => -1,
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'no_found_rows'          => true,
        'ignore_sticky_posts'    => true,
        'update_post_term_cache' => false,
    ));

    foreach ($q->posts as $post) {
        $id       = (int) $post->ID;
        $mh       = cd_p7_meta($id, '_cd_main_html');
        $pc       = (string) $post->post_content;
        $hasBr    = strpos($pc, '[') !== false;
        $mhBr     = strpos($mh, '[') !== false;
        printf(
            "%s\t%s\t%s\t%d\t%d\t%d\t%d\n",
            $t,
            $id,
            (string) $post->post_name,
            strlen($mh),
            strlen($pc),
            $hasBr ? 1 : 0,
            $mhBr ? 1 : 0
        );
    }

    wp_reset_postdata();
}

fwrite($stderr, "p7-db-query: done\n");
