<?php
/* meta-pool1-reviews.php — патч генератора /reviews/ по ТЗ 5.1: Title и Description.
   {{N}} и {{X}} подставляются из базы отзывов. Запуск:
   php _game-test/meta-pool1-reviews.php <файл> [--dry] */

declare(strict_types=1);

$file = (string)($argv[1] ?? '');
$dry  = in_array('--dry', (array)$argv, true);
if ($file === '' || !is_file($file)) { fwrite(STDERR, "нужен путь к файлу\n"); exit(1); }

$php = (string)file_get_contents($file);
$eol = (strpos($php, "\r\n") !== false) ? "\r\n" : "\n";

if (strpos($php, 'function reviews_page_description') === false) {
    $f1 = strpos($php, 'function reviews_rating_text(float $avg): string {');
    $f2 = ($f1 === false) ? false : strpos($php, "\n}", $f1);
    if ($f1 === false || $f2 === false) { fwrite(STDERR, "нет reviews_rating_text\n"); exit(1); }
    $ins = $eol . $eol
         . '/** Description страницы /reviews/ — шаблон ТЗ 5.1; {{N}} и {{X}} из базы отзывов. */' . $eol
         . 'function reviews_page_description(array $list, array $stats): string {' . $eol
         . '    $n = count($list);' . $eol
         . '    if ($n === 0) {' . $eol
         . "        return 'Отзывы о калькуляторах и генераторах CalcDoc: как оставить отзыв, когда он появляется на сайте и что мы показываем.';" . $eol
         . '    }' . $eol
         . "    return 'Отзывы о калькуляторах и генераторах CalcDoc: ' . \$n . ' '" . $eol
         . "        . (\$n % 10 === 1 && \$n % 100 !== 11 ? 'отзыв' : 'отзывов')" . $eol
         . "        . ((int)\$stats['rating_cnt'] > 0 ? ', средняя оценка ' . reviews_rating_text((float)\$stats['average']) . ' из 5' : '')" . $eol
         . "        . '. Расскажите, какой инструмент вам помог, — отзыв публикуется после проверки.';" . $eol
         . '}';
    $php = substr_replace($php, $ins, $f2 + 2, 0);
    echo "функция описания: добавлена\n";
} else { echo "функция описания: уже есть\n"; }
/* Title */
$c1 = 0;
$php = str_replace("\$title = 'Отзывы';", "\$title = 'Отзывы о CalcDoc — оценки и мнения пользователей';", $php, $c1);
$php = str_replace('«Отзывы о CalcDoc», а в <title> не дублируем название сайта */', 'новый Title по ТЗ 5.1; суффикс бренда не добавляем */', $php);
$c2 = 0;
$php = str_replace('h($title) . " — CalcDoc</title>', 'h($title) . "</title>', $php, $c2);
$okT = ($c1 === 1) || ($c1 === 0 && strpos($php, 'Отзывы о CalcDoc — оценки и мнения пользователей') !== false);
$okG = ($c2 === 1) || ($c2 === 0 && strpos($php, 'h($title) . "</title>') !== false);
echo "title-строка: $c1, тег title: $c2\n";
if (!$okT || !$okG) { fwrite(STDERR, "СТОП: не по одному вхождению — файл не записан\n"); exit(1); }

/* Description */
$s1 = strpos($php, '$desc = count($list) > 0');
if ($s1 !== false) {
    $endMk = "показываем.';" . $eol;
    $s2 = strpos($php, $endMk, $s1);
    if ($s2 === false) { fwrite(STDERR, "СТОП: не найден конец блока description\n"); exit(1); }
    $lineStart = strrpos(substr($php, 0, $s1), "\n") + 1;
    $php = substr_replace($php, '    $desc = reviews_page_description($list, $stats);' . $eol, $lineStart, $s2 + strlen($endMk) - $lineStart);
    echo "description-блок: заменён\n";
} else { echo "description-блок: уже заменён\n"; }

if ($dry) { echo "DRY: файл не изменён\n"; exit(0); }
if (file_put_contents($file, $php) === false) { fwrite(STDERR, "СТОП: не записал\n"); exit(1); }
echo 'записано: ' . $file . "\n";
exit(0);