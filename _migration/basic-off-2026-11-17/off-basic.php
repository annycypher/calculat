<?php
/* off-basic.php - disable HTTP Basic-auth for wp-login.php by commenting the marked block.
   Replacement text is read from /tmp/wplogin-block-off.txt (UTF-8). Safe write + verify + auto-rollback. */
$p = '/home/n/novidesiru/public_html/.htaccess';
$begin = '# --- wp-login basic-auth 2026-11-16 ---';
$end   = '# --- /wp-login basic-auth 2026-11-16 ---';
$s = file_get_contents($p);
if ($s === false) { fwrite(STDERR, "FAIL: cannot read htaccess\n"); exit(1); }
$i = strpos($s, $begin); $j = strpos($s, $end);
if ($i === false || $j === false || $j < $i) { fwrite(STDERR, "FAIL: markers not found\n"); exit(1); }
$len = $j - $i + strlen($end);
$block = substr($s, $i, $len);
if (strpos($block, 'AuthType Basic') === false) { echo "ALREADY OFF\n"; exit(0); }
$new = rtrim(file_get_contents('/tmp/wplogin-block-off.txt'), "\r\n");
if ($new === '' || strpos($new, 'AuthType Basic') === false) { fwrite(STDERR, "FAIL: replacement empty\n"); exit(1); }
$backup = '/home/n/novidesiru/backups/wplogin-off-2026-11-17';
if (!is_dir($backup)) { mkdir($backup, 0700, true); }
file_put_contents($backup . '/htaccess-before-20261117.bak', $s);
chmod($backup . '/htaccess-before-20261117.bak', 0600);
$s2 = substr_replace($s, $new, $i, $len);
file_put_contents($p, $s2);
$back = file_get_contents($p);
if ($back !== $s2) { file_put_contents($p, $s); fwrite(STDERR, "FAIL: write verify, restored\n"); exit(1); }
$active = 0;
foreach (preg_split("/\r\n|\n/", $back) as $line) {
    $t = ltrim($line);
    if ($t === '' || $t[0] === '#') { continue; }
    if (stripos($t, 'AuthType Basic') === 0 || stripos($t, 'Require valid-user') === 0) { $active++; }
}
if ($active > 0) { file_put_contents($p, $s); fwrite(STDERR, "FAIL: directive still active, restored\n"); exit(1); }
echo 'old bytes=' . strlen($s) . ' sha=' . substr(hash('sha256', $s), 0, 12) . "\n";
echo 'new bytes=' . strlen($s2) . ' sha=' . substr(hash('sha256', $s2), 0, 12) . "\n";
echo 'backup=' . $backup . '/htaccess-before-20261117.bak' . "\n";
echo "OK\n";