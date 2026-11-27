<?php
define('WP_USE_THEMES', false);
require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

$sitemap = calcdoc_sitemap_build();
$rss     = calcdoc_rss_build();

echo 'sitemap: ' . json_encode($sitemap, JSON_UNESCAPED_UNICODE) . PHP_EOL;
echo 'rss: ' . json_encode($rss, JSON_UNESCAPED_UNICODE) . PHP_EOL;
