<?php
if (!defined('ABSPATH')) { exit; }

wp_set_current_user(1);
require_once CALCDOC_CORE_DIR . '/inc/admin-seo.php';

foreach (array(
    'seo'   => 'calcdoc_screen_seo_center',
    'gsc'   => 'calcdoc_screen_gsc',
    'speed' => 'calcdoc_screen_speed',
    'setup' => 'calcdoc_screen_gsc_setup',
) as $name => $fn) {
    try {
        ob_start();
        $fn();
        $html = (string) ob_get_clean();
        echo $name, ': ', strlen($html), ' bytes, wrap=', (strpos($html, 'class="wrap"') !== false ? 'yes' : 'NO'),
            ', markers=', (strpos($html, 'SEO-центр') !== false || strpos($html, 'Search Console') !== false
                || strpos($html, 'Скорость') !== false || strpos($html, 'Настройка Google') !== false ? 'yes' : 'NO'), PHP_EOL;
    } catch (Throwable $e) {
        ob_end_clean();
        echo $name, ' ERROR: ', $e->getMessage(), ' @ ', $e->getFile(), ':', $e->getLine(), PHP_EOL;
    }
}
