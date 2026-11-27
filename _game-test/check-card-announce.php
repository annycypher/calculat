<?php
/* check-card-announce.php — проверка анонса в карточках блога на РЕАЛЬНОМ inc/publish.php
   (шаг «анонс в карточках» 30.09.2026).

   Что проверяем: длинный анонс обрезается по границе слова, а не посреди слова.
   До правки на живой странице было «…уменьшается вместе с уплаче…» — обрыв внутри слова.
   Никакие файлы сайта не меняются: только читаем content/articles.json и печатаем отчёт.

   Запуск: php _game-test\check-card-announce.php                                     */

$root = dirname(__DIR__);
define('SITE_ROOT', $root);
define('MEDIA_DIR', $root . '/media/uploads');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

require $root . '/admin-panel-x7k2/inc/article-template.php';
require $root . '/admin-panel-x7k2/inc/publish.php';

/** Как обрезался анонс ДО правки 30.09.2026 — чтобы посчитать, что именно исправилось. */
function card_cut_old(string $t): string {
    if (mb_strlen($t) <= 130) { return $t; }
    return rtrim(mb_substr($t, 0, 127), ' ,.;') . '…';
}

$all  = json_decode((string)@file_get_contents($root . '/content/articles.json'), true);
$list = isset($all['articles']) ? (array)$all['articles'] : array();

$rows = 0; $changed = 0; $oldMid = 0; $newMid = 0; $bad = 0;
$midExamples = array();

foreach ($list as $rec) {
    $f   = (array)($rec['fields'] ?? array());
    $raw = trim((string)($f['excerpt'] ?? ''));
    if ($raw === '') { $raw = trim((string)($f['description'] ?? '')); }
    if ($raw === '') { continue; }
    $src = (string)article_plain($raw);            /* ровно так же готовит текст сама карточка */

    $card = blog_card_html($f, '<span class="card-icon" aria-hidden="true"></span>');
    if (!preg_match('#<h3>.*?</h3><p>(.*?)</p>#s', $card, $m)) {
        $bad++; echo "!! в карточке нет анонса: " . (string)$f['slug'] . "\n"; continue;
    }
    $rows++;
    $shown = htmlspecialchars_decode($m[1], ENT_QUOTES);

    $old = card_cut_old($src);
    if ($old !== $shown) { $changed++; }

    foreach (array('старый' => $old, 'новый' => $shown) as $tag => $text) {
        if (mb_substr($text, -1) !== '…') { continue; }
        $base = mb_substr($text, 0, -1);
        $next = mb_substr($src, mb_strlen($base), 1);
        /* Обрыв «посреди слова» — это когда дальше идёт буква или цифра.
           Точка, запятая, пробел, тире — нормальный конец слова. */
        if ($next !== '' && preg_match('/[\p{L}\p{N}]/u', $next)) {
            if ($tag === 'старый') { $oldMid++; }
            else {
                $newMid++; $bad++;
                echo "!! обрыв посреди слова после правки: " . (string)$f['slug']
                   . " (длина текста " . mb_strlen($src) . ", следующий символ '" . $next . "')\n";
                echo "     стало: " . $shown . "\n";
            }
        }
    }
    if (mb_strpos($shown, '…') !== false && mb_strpos($src, mb_substr($shown, 0, -1)) !== 0) {
        $bad++; echo "!! анонс не является началом исходного текста: " . (string)$f['slug'] . "\n";
    }
    if (mb_strlen($shown) > 131) {
        $bad++; echo "!! анонс длиннее 131 символа: " . (string)$f['slug'] . "\n";
    }
    if (count($midExamples) < 3 && $old !== $shown) {
        $midExamples[] = (string)$f['slug'] . "\n     было : " . $old . "\n     стало: " . $shown;
    }
}

echo "карточек с анонсом: $rows\n";
echo "анонс изменился после правки: $changed\n";
echo "обрыв посреди слова — было: $oldMid, стало: $newMid\n";
if ($midExamples) { echo "\nкак выглядит правка (примеры):\n  " . implode("\n  ", $midExamples) . "\n"; }
echo $bad === 0 ? "\nИтог: ошибок нет\n" : "\nИтог: ОШИБОК $bad\n";
exit($bad === 0 ? 0 : 1);
