<?php
/**
 * Bootstrap WordPress и запуск test-reviews-render.php без WP-CLI.
 *
 * Запуск: php _migration\_tools\run-test-reviews.php
 */

define('WP_USE_THEMES', false);

require 'C:/Users/krs3d/Local Sites/calcdocwp/app/public/wp-load.php';

require __DIR__ . '/test-reviews-render.php';
