<?php
define('WP_USE_THEMES', false);
require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

delete_option('calcdoc_sitemap_state');
delete_option('calcdoc_rss_state');
delete_option('calcdoc_seo_files_build');

echo 'state reset' . PHP_EOL;
