<?php
/**
 * Гасит тестовую сессию администратора и убирает файл с cookie (отчёт 97).
 *
 * Канал Одноклассников не удаляется: он остаётся в реестре навсегда.
 *
 * wp eval-file cleanup-97.php
 *
 * @package calcdoc-core
 */

$lines = @file('/home/n/novidesiru/cd-check-97.txt');
$token = isset($lines[1]) ? trim((string) $lines[1]) : '';

if ($token !== '') {
    WP_Session_Tokens::get_instance(1)->destroy($token);
}

@unlink('/home/n/novidesiru/cd-check-97.txt');

echo "session destroyed\n";
