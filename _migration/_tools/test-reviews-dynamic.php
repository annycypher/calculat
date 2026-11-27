<?php
/**
 * Проверка, что новый отзыв появляется на /reviews/ без правки страницы.
 *
 * Запуск: php _migration\_tools\run-test-reviews-dynamic.php
 */

if (!defined('ABSPATH')) {
    exit;
}

function reviews_test_fetch(string $url): string
{
    $context = stream_context_create(array(
        'http' => array('ignore_errors' => true, 'timeout' => 30),
    ));

    $html = @file_get_contents($url, false, $context);

    return is_string($html) ? $html : '';
}

$url = home_url('/reviews/');
$before = reviews_test_fetch($url);
$before_count = substr_count($before, '<article class="review"');

echo 'before: articles=' . $before_count
    . ' reviewBody=' . substr_count($before, '"reviewBody"')
    . ' hero=' . (preg_match('#Средняя оценка <strong>([^<]+)</strong>#u', $before, $m) ? $m[1] : '?')
    . PHP_EOL;

$post_id = wp_insert_post(array(
    'post_type'    => 'review',
    'post_status'  => 'draft',
    'post_title'   => 'Тестовый отзыв Cline',
    'post_content' => '',
    'post_date'    => current_time('mysql'),
), true);

if (is_wp_error($post_id)) {
    echo 'insert failed: ' . $post_id->get_error_message() . PHP_EOL;
    exit(1);
}

try {
    update_post_meta($post_id, '_cd_rating', 4);
    update_post_meta($post_id, '_cd_page', '/test/');
    update_post_meta($post_id, '_cd_main_html', '<p>Проверка динамического вывода.</p>');

    $draft = reviews_test_fetch($url);
    $draft_count = substr_count($draft, '<article class="review"');

    echo 'draft: articles=' . $draft_count
        . ' reviewBody=' . substr_count($draft, '"reviewBody"')
        . PHP_EOL;

    $checks = array(
        'draft hidden' => $draft_count === $before_count
            && substr_count($draft, '"reviewBody"') === $before_count
            && strpos($draft, 'Тестовый отзыв Cline') === false,
    );

    wp_update_post(array('ID' => (int) $post_id, 'post_status' => 'publish'));

    $after = reviews_test_fetch($url);
    $after_count = substr_count($after, '<article class="review"');

    echo 'after: articles=' . $after_count
        . ' reviewBody=' . substr_count($after, '"reviewBody"')
        . ' hero=' . (preg_match('#Средняя оценка <strong>([^<]+)</strong>#u', $after, $m) ? $m[1] : '?')
        . PHP_EOL;

    $checks += array(
        'article added'    => $after_count === $before_count + 1,
        'reviewBody added' => substr_count($after, '"reviewBody"') === $before_count + 1,
        'author rendered'  => strpos($after, 'Тестовый отзыв Cline') !== false,
        'text rendered'    => strpos($after, 'Проверка динамического вывода.') !== false,
        'rating rendered'  => strpos($after, 'data-rating="4"') !== false
            && strpos($after, '★★★★☆') !== false,
        'source rendered'  => strpos($after, '<a href="/test/">/test/</a>') !== false,
        'hero recalculated' => strpos($after, '4,7 из 5') !== false
            && strpos($after, 'по 7 отзывам') !== false,
    );

    foreach ($checks as $name => $ok) {
        echo $name . ': ' . ($ok ? 'OK' : 'FAIL') . PHP_EOL;
    }
} finally {
    wp_delete_post((int) $post_id, true);
}

$restored = reviews_test_fetch($url);
$restored_count = substr_count($restored, '<article class="review"');

echo 'restored: articles=' . $restored_count
    . ' reviewBody=' . substr_count($restored, '"reviewBody"')
    . ' hero=' . (preg_match('#Средняя оценка <strong>([^<]+)</strong>#u', $restored, $m) ? $m[1] : '?')
    . PHP_EOL;

echo 'restored to baseline: '
    . ($restored_count === $before_count && strpos($restored, '4,8 из 5') !== false ? 'OK' : 'FAIL')
    . PHP_EOL;
