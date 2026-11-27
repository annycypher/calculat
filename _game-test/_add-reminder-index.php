<?php
/* _game-test/_add-reminder-index.php — добавить в напоминания панели задачу:
   проиндексировать в Google обновлённые страницы-генераторы. Работает с content/reminders.json. */
declare(strict_types=1);
require_once __DIR__ . '/../admin-panel-x7k2/inc/config.php';
if (is_file(__DIR__ . '/../admin-panel-x7k2/inc/log-lib.php')) {
    require_once __DIR__ . '/../admin-panel-x7k2/inc/log-lib.php';
}
require_once __DIR__ . '/../admin-panel-x7k2/inc/reminders-lib.php';

$title = 'Проиндексировать в Google обновлённые страницы-генераторы';
$desc  = 'У 4 страниц-генераторов существенно обновлён текст — просим Google переобойти их через Search Console.';
$howto = 'GSC → «Проверка URL» → вставить адрес → «Запросить индексирование»: '
       . 'https://calc-doc.ru/generators/leave-request/, https://calc-doc.ru/generators/invoice/, '
       . 'https://calc-doc.ru/generators/resume/, https://calc-doc.ru/generators/auto/raspiska/. '
       . 'Через ~2 недели повторить «Проверку URL» — статус должен смениться на «Страница проиндексирована». '
       . 'Параллельно отправить те же адреса в Яндекс.Вебмастер «Переобход».';

$id = reminders_add($title, 'once', 'seo', $desc, $howto);
if ($id === '') { fwrite(STDERR, "FAIL: reminders_add вернул пусто\n"); exit(1); }
echo 'OK id=' . $id . "\n";

$found = reminders_find($id);
echo 'title=' . (string)($found['title'] ?? '') . "\n";
echo 'category=' . (string)($found['category'] ?? '') . ' period=' . (string)($found['period'] ?? '') . ' own=' . (!empty($found['own']) ? '1' : '0') . "\n";
$all = reminders_items();
echo 'всего задач: ' . count($all) . "\n";
