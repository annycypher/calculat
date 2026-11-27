<?php
/* sitemap-dedupe.php — убрать юнит-страницы из основной карты (каждый адрес — в одной карте).
 *
 * Факт 27.11.2026: 10 старых юнит-страниц исторически присутствуют и в sitemap.xml, и в sitemap-units.xml
 * (это записано в самом плагине: «10 пар исторически продублированы в обеих»). GSC видит их как дубли.
 * Скрипт правит состояние карт (опция CALCDOC_SITEMAP_STATE_OPTION): из группы `main` удаляются
 * пути вида /converters/unit-converter/<slug>/, архив /converters/unit-converter/ остаётся.
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 sitemap-dedupe.php                 — dry-run;
 *   php8.2 sitemap-dedupe.php --apply         — правка состояния + пересборка карт;
 *   php8.2 sitemap-dedupe.php --restore=/home/n/novidesiru/backups/sitemap-state-2026-11-27.json
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$sdApply  = in_array('--apply', $argv ?? array(), true);
$sdRest   = '';
$sdBackup = '/home/n/novidesiru/backups/sitemap-state-2026-11-27.json';
foreach ($argv ?? array() as $sdArg) {
    if (strpos($sdArg, '--restore=') === 0) { $sdRest = substr($sdArg, 10); }
}

if ($sdRest !== '') {
    $sdData = json_decode((string) @file_get_contents($sdRest), true);
    if (!is_array($sdData)) { fwrite(STDERR, "не прочитал бэкап\n"); exit(1); }
    update_option(CALCDOC_SITEMAP_STATE_OPTION, $sdData, false);
    $sdBuild = calcdoc_sitemap_build();
    echo 'состояние восстановлено и карты пересобраны: ' . json_encode($sdBuild, JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

$sdState = calcdoc_sitemap_state();
$sdMain  = (array) ($sdState['main'] ?? array());
$sdUnits = (array) ($sdState['units'] ?? array());

$sdDrop = array();
foreach ($sdMain as $sdPath => $sdRow) {
    if (preg_match('~^/converters/unit-converter/[a-z0-9-]+/$~', (string) $sdPath)) {
        $sdDrop[] = (string) $sdPath;
    }
}

echo 'сейчас: main=' . count($sdMain) . ', units=' . count($sdUnits) . ', юнит-страниц в main=' . count($sdDrop) . "\n";
foreach (array_slice($sdDrop, 0, 12) as $sdP) { echo '  - ' . $sdP . "\n"; }

if (!$sdDrop) { echo "нечего убирать\n"; exit(0); }
if (!$sdApply) { echo "dry-run: изменения не применены ( --apply )\n"; exit(0); }

@file_put_contents($sdBackup, json_encode($sdState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

foreach ($sdDrop as $sdP) { unset($sdState['main'][$sdP]); }
update_option(CALCDOC_SITEMAP_STATE_OPTION, $sdState, false);

$sdBuild = calcdoc_sitemap_build();
echo 'пересборка: ' . json_encode($sdBuild, JSON_UNESCAPED_UNICODE) . "\n";
echo 'бэкап состояния: ' . $sdBackup . "\n";

$sdAfter = calcdoc_sitemap_state();
echo 'после: main=' . count((array) $sdAfter['main']) . ', units=' . count((array) $sdAfter['units']) . "\n";
