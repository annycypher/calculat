<?php
define('WP_USE_THEMES', false);
require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

echo 'ads_enabled=' . (calcdoc_setting('ads_enabled') ? '1' : '0') . PHP_EOL;
echo 'ads_per_page=' . (int) calcdoc_setting('ads_per_page') . PHP_EOL;

foreach (array('banner', 'ad_slot') as $type) {
    $posts = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ));
    $active = 0;

    foreach ($posts as $post) {
        if ((bool) get_post_meta($post->ID, $type === 'banner' ? '_cd_active' : '_cd_ad_active', true)) {
            $active++;
        }
    }

    echo $type . '=' . count($posts) . ' active=' . $active . PHP_EOL;
}
