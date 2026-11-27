<?php
// Диагностика FTP: почему некоторые каталоги не читаются. Только чтение.
$root = dirname(__DIR__, 2);
$cfg = [];
foreach (file($root . '\\sweb-migration\\deploy.env', FILE_IGNORE_NEW_LINES) as $l) {
    if (str_contains($l, '=') && !str_starts_with(trim($l), '#')) {
        [$k, $v] = explode('=', $l, 2);
        $cfg[trim($k)] = trim($v);
    }
}
$c = ftp_ssl_connect($cfg['HOST'], (int)($cfg['PORT'] ?? 21), 20);
ftp_login($c, $cfg['USER'], $cfg['PASS']);
ftp_pasv($c, true);

$paths = ['/public_html/generators', '/public_html/generators/raspiska', '/public_html/cgi-bin', '/.tmb', '/.quarantine'];
foreach ($paths as $p) {
    $r = @ftp_rawlist($c, $p);
    echo "== $p\n";
    if (is_array($r) && $r) {
        echo '  строк: ' . count($r) . "\n";
        foreach (array_slice($r, 0, 8) as $line) { echo '  ' . $line . "\n"; }
    } else {
        echo "  RAW LIST пуст\n";
        $s = @ftp_size($c, $p);
        $m = @ftp_mdtm($c, $p);
        echo '  SIZE=' . var_export($s, true) . ' MDTM=' . var_export($m, true) . "\n";
        echo '  chdir: ' . (@ftp_chdir($c, $p) ? 'ok, cwd=' . ftp_pwd($c) : 'FAIL') . "\n";
        @ftp_chdir($c, '/');
    }
}
@ftp_close($c);
