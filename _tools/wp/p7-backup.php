<?php
/**
 * p7-backup.php — бэкап файла перед правкой (правило 5) + sha256.
 *
 * Запуск: php p7-backup.php <файл> [<суффикс>]
 * Копия кладётся в _backups/<имя>.<YYYY-MM-DD-HHMMSS>.bak, печатается sha256 обоих.
 */

declare(strict_types=1);

$file = (string) ($argv[1] ?? '');
$sfx  = (string) ($argv[2] ?? '');

if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "нет файла: {$file}\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
$bakDir = $root . '/_backups';
if (!is_dir($bakDir)) {
    mkdir($bakDir, 0775, true);
}

$name = basename($file) . ($sfx !== '' ? '.' . $sfx : '') . '.' . date('Y-m-d-His') . '.bak';
$dest = $bakDir . '/' . $name;

if (!copy($file, $dest)) {
    fwrite(STDERR, "копирование не удалось\n");
    exit(3);
}

printf("%s\nsha256 original=%s\nsha256 backup  =%s\n", $dest, hash_file('sha256', $file), hash_file('sha256', $dest));
