<?php
/**
 * tg-selftest.php — разовая проверка канала алертов (Telegram), 04.11.2026.
 * Запуск: php8.2 ~/wp-cli.phar --path=~/public_html eval-file ~/tg-selftest.php
 * После проверки файл можно удалить.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "run via wp eval-file\n");
    exit(1);
}

$cd_text = '<b>calc-doc.ru</b>: тест канала алертов сторожа WP-Cron (гигиена 04.11.2026) — реакции не требуется.';
$cd_res  = calcdoc_tg_send(1046781335, $cd_text);

echo 'TG_SELFTEST ok=' . (empty($cd_res['ok']) ? '0' : '1')
    . ' sent=' . (int) ($cd_res['sent'] ?? 0)
    . ' error=' . (string) ($cd_res['error'] ?? '') . "\n";
