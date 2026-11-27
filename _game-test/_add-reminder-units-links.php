<?php
/* _game-test/_add-reminder-units-links.php — напоминание в панели: запросить индексирование
   10 страниц кластера units (бывшие сироты) после заливки перелинковки.
   Идемпотентно: если задача с таким заголовком уже есть — не дублируем.
   Запуск: php _game-test\_add-reminder-units-links.php */
declare(strict_types=1);
require_once __DIR__ . '/../admin-panel-x7k2/inc/config.php';
if (is_file(__DIR__ . '/../admin-panel-x7k2/inc/log-lib.php')) {
    require_once __DIR__ . '/../admin-panel-x7k2/inc/log-lib.php';
}
require_once __DIR__ . '/../admin-panel-x7k2/inc/reminders-lib.php';

$title = 'Индексирование: 10 страниц units после заливки перелинковки';
$desc  = 'Адреса (префикс /converters/unit-converter/): grammy-v-funty, grammy-v-milligrammy, '
       . 'grammy-v-tonny, kilogrammy-v-milligrammy, kilogrammy-v-tonny, milligrammy-v-funty, '
       . 'milligrammy-v-uncii, milligrammy-v-grammy, milligrammy-v-kilogrammy, milligrammy-v-tonny.';
$howto = '1) Сначала залить правки перелинковки: upload-file.ps1 -ListFile '
       . '_backup\2026-10-13-units-links\upload-list.txt и upload-panel.ps1 -Path inc/pgen.php inc/ads.php. '
       . '2) GSC: https://search.google.com/search-console → «Проверка URL» → вставить адрес → '
       . '«Запросить индексирование» (полные адреса — кнопка «Копировать все URL партии» '
       . 'в «Продвижение → Programmatic Center»). 3) Вебмастер (когда откроется): '
       . 'https://webmaster.yandex.ru → «Индексирование» → «Переобход страниц».';

$title2 = 'Залить перелинковку units (21 файл сайта + 2 файла панели)';
$desc2  = 'Правки готовы локально 13.10.2026: 20 подстраниц и хаб получили сквозные ссылки, в карту добавлены 10 URL. '
        . 'Пока это не залито, на проде ссылок нет.';
$howto2 = 'из корня проекта: powershell -NoProfile -ExecutionPolicy Bypass -File '
        . 'sweb-migration\upload-file.ps1 -ListFile _backup\2026-10-13-units-links\upload-list.txt, затем '
        . 'sweb-migration\upload-panel.ps1 -Path inc/pgen.php inc/ads.php. '
        . 'Проверка после заливки: https://calc-doc.ru/converters/unit-converter/ (блок «Готовые конвертеры пар единиц»).';

$have = array();
foreach (reminders_items() as $it) { $have[(string)($it['title'] ?? '')] = (string)($it['id'] ?? ''); }

$plan = array(
    array($title, 'once', 'seo', $desc, $howto),
    array($title2, 'once', 'seo', $desc2, $howto2),
);
$added = 0;
foreach ($plan as $p) {
    if (isset($have[$p[0]]) && $have[$p[0]] !== '') {
        echo 'уже есть: ' . $have[$p[0]] . ' — ' . $p[0] . PHP_EOL;
        continue;
    }
    $id = reminders_add($p[0], $p[1], $p[2], $p[3], $p[4]);
    if ($id === '') { fwrite(STDERR, 'FAIL: reminders_add вернул пусто — ' . $p[0] . PHP_EOL); exit(1); }
    $f = reminders_find($id);
    echo 'OK ' . $id . ' | desc=' . mb_strlen((string)($f['desc'] ?? ''))
       . ' howto=' . mb_strlen((string)($f['howto'] ?? '')) . ' | ' . $p[0] . PHP_EOL;
    $added++;
}
echo 'добавлено: ' . $added . ', всего задач: ' . count(reminders_items()) . PHP_EOL;
