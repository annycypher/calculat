<?php
/** p7-ext.php — какие расширения видит PHP (диагностика окружения). */
$list = array('openssl', 'curl', 'mbstring', 'mysqli', 'pdo_mysql', 'json', 'iconv');
foreach ($list as $e) {
    echo $e . '=' . (extension_loaded($e) ? 'yes' : 'no') . "\n";
}
echo 'allow_url_fopen=' . ini_get('allow_url_fopen') . "\n";
echo 'php=' . PHP_VERSION . "\n";
