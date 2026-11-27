<?php
// Скачивание одного файла с FTPS (для крупных файлов, где общий проход срывается). Только чтение.
// Запуск: php -d extension=ftp _migration\_tools\fetch-one.php public_html/content/wordstat.sqlite
$root = dirname(__DIR__, 2);
$rel  = $argv[1] ?? '';
if ($rel === '') { fwrite(STDERR, "Укажите путь на сервере\n"); exit(2); }

$cfg = [];
foreach (file($root . '\\sweb-migration\\deploy.env', FILE_IGNORE_NEW_LINES) as $l) {
    if (str_contains($l, '=') && !str_starts_with(trim($l), '#')) {
        [$k, $v] = explode('=', $l, 2);
        $cfg[trim($k)] = trim($v);
    }
}
$out = $root . '\\_migration\\backup\\prod-2026-10-27\\' . str_replace('/', '\\', $rel);
if (!is_dir(dirname($out))) { mkdir(dirname($out), 0777, true); }

for ($attempt = 1; $attempt <= 5; $attempt++) {
    echo "Попытка $attempt...\n";
    $c = @ftp_ssl_connect($cfg['HOST'], (int)($cfg['PORT'] ?? 21), 30) ?: @ftp_connect($cfg['HOST'], (int)($cfg['PORT'] ?? 21), 30);
    if (!$c) { echo "  нет соединения\n"; sleep(2); continue; }
    ftp_login($c, $cfg['USER'], $cfg['PASS']);
    ftp_pasv($c, true);
    @ftp_set_option($c, FTP_TIMEOUT_SEC, 900);

    $size = @ftp_size($c, '/' . $rel);
    echo '  размер на сервере: ' . ($size >= 0 ? $size : 'н/д') . "\n";
    $tmp = $out . '.part';
    $ok = @ftp_get($c, $tmp, '/' . $rel, FTP_BINARY);
    @ftp_close($c);
    if ($ok && is_file($tmp)) {
        $got = filesize($tmp);
        if ($size >= 0 && $got !== $size) {
            echo "  неполно: $got из $size, повтор\n";
            @unlink($tmp);
            continue;
        }
        rename($tmp, $out);
        echo '  готово: ' . $got . " байт, sha256=" . hash_file('sha256', $out) . "\n";
        exit(0);
    }
    @unlink($tmp);
    echo "  не удалось\n";
    sleep(2);
}
fwrite(STDERR, "Не скачалось\n");
exit(1);
