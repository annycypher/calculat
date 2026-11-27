<?php
/* _game-test/verify-render-vs-prod.php — контроль верности ручной публикации.
   Рендерим пары, которые УЖЕ опубликованы на проде, и выкладываем результат в %TEMP%:
   если локальный HTML совпадает с живой страницей, значит ручная генерация идентична той,
   что делает панельная кнопка «Опубликовать (создать файлы)».
   Ничего в проекте и на проде не меняет.
   Запуск:  php _game-test/verify-render-vs-prod.php
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/_archive/panel-x7k2/inc/config.php';
require $root . '/_archive/panel-x7k2/inc/pgen.php';

$outDir = sys_get_temp_dir();
$pairs  = array('kg-lb' => 'kilogrammy-v-funty', 'c-f' => 'celsiy-v-farengeyt', 'km-mi' => 'kilometry-v-mili');

echo 'Куда пишем: ' . $outDir . PHP_EOL;
foreach ($pairs as $key => $slug) {
    $pair = pgen_pair($key);
    if ($pair === null) { echo '  ПАРА НЕ НАЙДЕНА: ' . $key . PHP_EOL; continue; }
    $r = pgen_render($pair);
    if (!$r['ok']) { echo '  ОШИБКА РЕНДЕРА ' . $key . ': ' . $r['error'] . PHP_EOL; continue; }
    $file = $outDir . DIRECTORY_SEPARATOR . 'render-' . $slug . '.html';
    file_put_contents($file, $r['html']);
    echo '  ' . str_pad($key, 7) . ' bytes=' . str_pad((string)strlen($r['html']), 7)
        . ' sha256=' . substr(hash('sha256', $r['html']), 0, 16) . '  → ' . $file . PHP_EOL;
    $f = pgen_build_content($pair);
    echo '      seo_title="' . (string)($f['seo_title'] ?? '') . '"  url=' . pgen_url($pair) . PHP_EOL;
}
