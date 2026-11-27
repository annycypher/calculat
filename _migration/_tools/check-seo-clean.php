<?php
define('WP_USE_THEMES', false);
require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

$post = get_page_by_path('cline-sitemap-test', OBJECT, 'post');
echo $post ? 'LEFTOVER ' . $post->ID . ' ' . $post->post_status . PHP_EOL : 'no test post' . PHP_EOL;

foreach (array('calcdoc_sitemap_state', 'calcdoc_rss_state', 'calcdoc_seo_files_build') as $option) {
    echo $option . '=' . (get_option($option) === false ? 'absent' : 'present') . PHP_EOL;
}
