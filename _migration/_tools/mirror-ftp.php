<?php
/**
 * mirror-ftp.php — снятие полного зеркала боевого сайта по FTPS.
 *
 * Только ЧТЕНИЕ: ничего не заливает, не удаляет и не переименовывает на сервере.
 * Креды берутся из sweb-migration/deploy.env.
 *
 * Запуск из корня проекта:
 *   php -d extension=ftp _migration\_tools\mirror-ftp.php --dry
 *   php -d extension=ftp _migration\_tools\mirror-ftp.php --only=public_html/content
 *   php -d extension=ftp _migration\_tools\mirror-ftp.php
 *   php -d extension=ftp _migration\_tools\mirror-ftp.php --with-zip
 *
 * Повторный запуск докачивает недостающее: сверка по размеру и mtime из кеша.
 * Каталог FTP — домашняя папка аккаунта, сайт лежит в public_html/.
 * Архивы панели backups/*.zip по умолчанию только фиксируются в манифесте.
 */

$root    = dirname(__DIR__, 2);
$outDir  = $root . '\\_migration\\backup\\prod-2026-10-27';
$withZip = false;
$dry     = false;
$only    = null;

foreach (array_slice($argv, 1) as $a) {
    if ($a === '--with-zip') { $withZip = true; }
    elseif ($a === '--dry')   { $dry = true; }
    elseif (str_starts_with($a, '--only=')) { $only = trim(substr($a, 7), '/\\'); }
    elseif (str_starts_with($a, '--dest=')) { $outDir = rtrim(substr($a, 7), '\\/'); }
    else { fwrite(STDERR, "Неизвестный параметр: $a\n"); exit(2); }
}

$cfg = env_read($root . '\\sweb-migration\\deploy.env');
if (!is_dir($outDir)) { mkdir($outDir, 0777, true); }

$cacheFile = $outDir . '\\.mirror-cache.json';
$cache = is_file($cacheFile) ? (json_decode((string)file_get_contents($cacheFile), true) ?: []) : [];

$conn  = ftp_open($cfg);
$start = $only !== null ? '/' . $only : '/';
$files = 0; $bytes = 0; $skipped = 0; $errors = 0; $zipSkipped = 0;
$rows = []; $failedDirs = [];

/** Служебный мусор, который не нужен в зеркале. */
function skip_hard(string $name): bool
{
    return $name === '.ftpquota' || str_starts_with($name, '.ftpquota.')
        || $name === '.DS_Store' || $name === 'Thumbs.db';
}

$stack = [$start];
while ($stack) {
    $dir = array_pop($stack);
    $list = ftp_list($conn, $dir);
    if ($list === null) {
        try { $conn = ftp_reconnect($conn, $cfg); } catch (Throwable $e) { echo '  реконнект: ' . $e->getMessage() . "\n"; }
        $list = ftp_list($conn, $dir);
    }
    if ($list === null) { $failedDirs[] = $dir; continue; }

    foreach ($list as $name => $info) {
        $path = ($dir === '/' ? '/' : $dir . '/') . $name;
        if ($info['isDir']) { $stack[] = $path; continue; }
        if (skip_hard($name)) { continue; }

        $rel = ltrim(str_replace('\\', '/', $path), '/');
        $local = $outDir . '\\' . str_replace('/', '\\', $rel);
        $isZip = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip';
        $mtIso = gmdate('Y-m-d H:i:s', $info['mtime'] ?: 0);

        if ($isZip && !$withZip) {
            $rows[] = [$rel, (string)($info['size'] ?? ''), $mtIso, '', 'НЕ СКАЧАН (zip)'];
            $zipSkipped++;
            continue;
        }

        $c = $cache[$rel] ?? null;
        if (!$dry && is_file($local) && $c !== null
            && (int)$c['size'] === (int)$info['size']
            && (int)$c['mtime'] === (int)$info['mtime']) {
            $rows[] = [$rel, (string)$info['size'], $mtIso, (string)($c['sha256'] ?? ''), 'актуален'];
            $skipped++; $bytes += (int)$info['size']; $files++;
            continue;
        }

        if ($dry) {
            $rows[] = [$rel, (string)($info['size'] ?? ''), $mtIso, '', 'DRY'];
            $files++; $bytes += (int)($info['size'] ?? 0);
            continue;
        }

        $dirLocal = dirname($local);
        if (!is_dir($dirLocal)) { mkdir($dirLocal, 0777, true); }
        $tmp = $local . '.part';
        if (!ftp_get_retry($conn, $cfg, $path, $tmp)) {
            echo "ОШИБКА скачивания: $rel\n";
            @unlink($tmp);
            $rows[] = [$rel, (string)($info['size'] ?? ''), $mtIso, '', 'ОШИБКА СКАЧИВАНИЯ'];
            $errors++;
            continue;
        }
        $real = filesize($tmp);
        if ($info['size'] !== null && $real !== (int)$info['size']) {
            echo "РАЗМЕР НЕ СОШЁЛСЯ: $rel (ждали {$info['size']}, получили $real)\n";
            @unlink($tmp);
            $rows[] = [$rel, (string)$info['size'], $mtIso, '', 'РАЗМЕР НЕ СОШЁЛСЯ'];
            $errors++;
            continue;
        }
        rename($tmp, $local);
        if ($info['mtime'] > 0) { @touch($local, $info['mtime']); }
        $sha = hash_file('sha256', $local);
        $cache[$rel] = ['size' => $real, 'mtime' => (int)$info['mtime'], 'sha256' => $sha];
        $rows[] = [$rel, (string)$real, $mtIso, $sha, 'скачан'];
        $files++; $bytes += $real;
        if ($files % 50 === 0) { echo "... $files файлов, " . round($bytes / 1048576, 1) . " МБ\n"; }
    }
}
@ftp_close($conn);

if (!$dry) {
    file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

usort($rows, fn($a, $b) => strcmp($a[0], $b[0]));
$tsv = "путь\tбайты\tmtime (UTC)\tsha256\tстатус\n";
$shaLines = '';
foreach ($rows as $r) {
    $tsv .= implode("\t", $r) . "\n";
    if ($r[3] !== '') { $shaLines .= $r[3] . '  ' . $r[0] . "\n"; }
}
$suffix = $dry ? '-dry' : '';
file_put_contents($outDir . "\\manifest$suffix.tsv", $tsv);
file_put_contents($outDir . "\\manifest$suffix.sha256", $shaLines);

if ($failedDirs) {
    echo "Не прочитаны каталоги: " . implode(', ', $failedDirs) . "\n";
    file_put_contents($outDir . '\\failed-dirs.txt', implode("\n", $failedDirs));
}

printf(
    "\nИтог: файлов %d, байт %d (%.1f МБ), актуальных %d, zip не скачано %d, ошибок %d, каталогов не прочитано %d\n",
    $files, $bytes, $bytes / 1048576, $skipped, $zipSkipped, $errors, count($failedDirs)
);
exit(($errors > 0 || $failedDirs) ? 1 : 0);

/** Читает deploy.env в массив ключ=>значение. */
function env_read(string $file): array
{
    if (!is_file($file)) { throw new RuntimeException("Нет файла $file"); }
    $cfg = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) { continue; }
        $p = strpos($line, '=');
        $cfg[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
    }
    return $cfg;
}

/** Подключение: сначала FTPS (explicit), затем обычный FTP. */
function ftp_open(array $cfg)
{
    $host = $cfg['HOST'] ?? '';
    $port = (int)($cfg['PORT'] ?? 21);
    $user = $cfg['USER'] ?? '';
    $pass = $cfg['PASS'] ?? '';
    if ($host === '' || $user === '' || $pass === '') { throw new RuntimeException('В deploy.env нет HOST/USER/PASS'); }

    $conn = @ftp_ssl_connect($host, $port, 20);
    $mode = 'FTPS';
    if (!$conn) { $conn = @ftp_connect($host, $port, 20); $mode = 'FTP'; }
    if (!$conn) { throw new RuntimeException("Не удалось подключиться к $host:$port"); }
    if (!@ftp_login($conn, $user, $pass)) { throw new RuntimeException('Логин/пароль не приняты'); }
    ftp_pasv($conn, true);
    @ftp_set_option($conn, FTP_TIMEOUT_SEC, 120);
    echo "Соединение: $mode $host:$port, каталог " . (ftp_pwd($conn) ?: '?') . "\n";
    return $conn;
}

/**
 * Содержимое каталога: [имя => [isDir, size, mtime(Unix)]] или null, если каталог не прочитался.
 * Через RAW LIST по абсолютному пути: CWD на этом сервере срывается, LIST — нет.
 */
function ftp_reconnect($conn, array $cfg)
{
    @ftp_close($conn);
    usleep(400000);
    return ftp_open($cfg);
}

/** Загрузка файла с переподключением: сервер рвёт сессию после серии команд. */
function ftp_get_retry(&$conn, array $cfg, string $remote, string $local): bool
{
    for ($i = 0; $i < 3; $i++) {
        if (@ftp_get($conn, $local, $remote, FTP_BINARY)) {
            usleep(30000);
            return true;
        }
        @unlink($local);
        try {
            $conn = ftp_reconnect($conn, $cfg);
        } catch (Throwable $e) {
            echo '  переподключение не удалось: ' . $e->getMessage() . "\n";
            usleep(1500000);
        }
    }
    return false;
}

function ftp_list($conn, string $dir): ?array
{
    $out = [];
    $raw = @ftp_rawlist($conn, $dir);
    if (!is_array($raw) || $raw === []) {
        usleep(300000);
        $raw = @ftp_rawlist($conn, $dir); // один повтор: сервер изредка рвёт сессию
    }
    if (!is_array($raw)) { return null; }

    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
               'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    $thisYear = (int)gmdate('Y');

    foreach ($raw as $line) {
        $line = rtrim($line);
        if ($line === '' || str_starts_with($line, 'total ')) { continue; }
        // -rw-r--r-- 1 user group 1234 Oct 27 04:16 имя
        if (!preg_match('~^([dl\-])([rwxst\-]{9})[+@\.]?\s+\d+\s+\S+\s+\S+\s+(\d+)\s+([A-Za-z]{3})\s+(\d{1,2})\s+(\d{2}:\d{2}|\d{4})\s+(.+)$~', $line, $m)) {
            continue;
        }
        $kind = $m[1];
        $name = $m[7];
        if ($name === '.' || $name === '..') { continue; }
        if ($kind === 'l') { continue; } // симлинки не нужны и опасны для обхода

        $mon = $months[strtolower($m[4])] ?? 1;
        $day = (int)$m[5];
        if (str_contains($m[6], ':')) {
            [$hh, $mi] = explode(':', $m[6]);
            $mt = gmmktime((int)$hh, (int)$mi, 0, $mon, $day, $thisYear);
            if ($mt > time() + 86400) { $mt = gmmktime((int)$hh, (int)$mi, 0, $mon, $day, $thisYear - 1); }
        } else {
            $mt = gmmktime(0, 0, 0, $mon, $day, (int)$m[6]);
        }

        $out[$name] = [
            'isDir' => ($kind === 'd'),
            'size'  => ($kind === 'd' ? null : (int)$m[3]),
            'mtime' => $mt,
        ];
    }
    return $out;
}
