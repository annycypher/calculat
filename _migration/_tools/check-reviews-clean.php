<?php
define('WP_USE_THEMES', false);
require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

$posts = get_posts(array(
    'post_type'      => 'review',
    'post_status'    => 'any',
    'posts_per_page' => -1,
));

$left = 0;

foreach ($posts as $post) {
    if (strpos($post->post_title, 'Cline') !== false) {
        echo 'LEFTOVER ' . $post->ID . ' ' . $post->post_status . ' ' . $post->post_title . PHP_EOL;
        $left++;
    }
}

echo 'total_reviews=' . count($posts) . ' leftover=' . $left . PHP_EOL;
