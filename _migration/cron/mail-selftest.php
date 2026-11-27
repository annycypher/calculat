<?php
/**
 * mail-selftest.php — разовая проверка исходящей почты с прода (04.11.2026).
 * Запуск: php8.2 ~/wp-cli.phar --path=~/public_html eval-file ~/mail-selftest.php
 * После проверки файл удаляется.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "run via wp eval-file\n");
    exit(1);
}

$cd_to = (string) get_option('cd_alert_email', '');

if ($cd_to === '') {
    $cd_to = (string) get_option('admin_email', '');
}

$cd_ok = wp_mail(
    $cd_to,
    'calc-doc.ru: проверка почтового канала алертов (гигиена 04.11.2026)',
    "Это тестовое письмо сторожа WP-Cron на calc-doc.ru.\n\n"
    . "Если вы его видите — алерты о молчании cron придут на этот адрес.\n"
    . "Проверка: https://calc-doc.ru/api/health.php\n"
);

echo 'MAIL_SELFTEST to=' . $cd_to . ' ok=' . ($cd_ok ? '1' : '0') . "\n";
echo 'admin_email=' . (string) get_option('admin_email', '') . "\n";
