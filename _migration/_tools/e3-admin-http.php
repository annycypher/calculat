<?php
/**
 * e3-admin-http.php — настоящий HTTP-обход экранов Э3 под администратором.
 *
 * Запуск: _migration\_tools\wp.cmd eval-file _migration\_tools\e3-admin-http.php
 */

if (!defined('ABSPATH')) {
    exit;
}

wp_set_current_user(1);

$expire = time() + 3600;
$cookie = implode('; ', array(
    AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'auth'),
    SECURE_AUTH_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'secure_auth'),
    LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie(1, $expire, 'logged_in'),
));

$pages = array(
    'calcdoc-meta-bulk'   => 'Массовая мета',
    'calcdoc-catalog'     => 'Каталог',
    'calcdoc-add-tool'    => 'Новый инструмент',
    'calcdoc-glossary'    => 'Глоссарий',
    'calcdoc-banners'     => 'Баннеры',
    'calcdoc-ads'         => 'Рекламные блоки',
    'calcdoc-reviews'     => 'Отзывы',
    'calcdoc-links'       => 'Перелинковка',
    'calcdoc-wordstat'    => 'Спрос (Вордстат)',
    'calcdoc-settings-e3' => 'Настройки Э3',
);

$fail = 0;

foreach ($pages as $slug => $marker) {
    $response = wp_remote_get(admin_url('admin.php?page=' . $slug), array(
        'headers' => array('Cookie' => $cookie),
        'timeout' => 60,
    ));
    $code = (int) wp_remote_retrieve_response_code($response);
    $html = (string) wp_remote_retrieve_body($response);
    $ok   = $code === 200 && strpos($html, $marker) !== false
        && !preg_match('/<b>(Fatal error|Warning|Notice|Deprecated)<\/b>/i', $html);

    if (!$ok) {
        $fail++;
    }

    echo ($ok ? 'OK   ' : 'FAIL ') . $slug . ' — HTTP ' . $code
        . ', маркер: ' . (strpos($html, $marker) !== false ? 'есть' : 'НЕТ')
        . ', PHP-замечания: ' . (!preg_match('/<b>(Warning|Notice|Deprecated)<\/b>/i', $html) ? 'нет' : 'ЕСТЬ') . PHP_EOL;
}

$response = wp_remote_get(admin_url('admin.php?page=calcdoc'), array(
    'headers' => array('Cookie' => $cookie),
    'timeout' => 60,
));
$html = (string) wp_remote_retrieve_body($response);

foreach (array('Массовая мета', 'Каталог', 'Новый инструмент', 'Глоссарий', 'Баннеры', 'Рекламные блоки', 'Отзывы', 'Перелинковка', 'Спрос', 'Настройки') as $item) {
    $ok = strpos($html, '>' . $item . '<') !== false;
    echo ($ok ? 'OK   ' : 'FAIL ') . 'меню: ' . $item . PHP_EOL;

    if (!$ok) {
        $fail++;
    }
}

echo 'ИТОГО HTTP Э3: FAIL ' . $fail . PHP_EOL;
