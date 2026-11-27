<?php
/**
 * Почему итоговый размер не 1200×630: печатаем шаги обработки.
 *
 * @package calcdoc-core
 */

$src  = calcdoc_cover_dir() . 'avto1-calc-doc-a358.jpg';
$size = @getimagesize($src);

echo 'источник: ' . $size[0] . 'x' . $size[1] . ' ' . $size['mime'] . "\n";

$editor = wp_get_image_editor($src);
echo 'редактор: ' . (is_wp_error($editor) ? $editor->get_error_message() : get_class($editor)) . "\n";

$cur = $editor->get_size();
echo 'до: ' . $cur['width'] . 'x' . $cur['height'] . "\n";

$w = 1200;
$h = 630;
$scale = max($w / (int) $cur['width'], $h / (int) $cur['height']);
$sw = max($w, (int) ceil((int) $cur['width'] * $scale));
$sh = max($h, (int) ceil((int) $cur['height'] * $scale));

echo 'scale=' . round($scale, 4) . ' scaled=' . $sw . 'x' . $sh . "\n";

$editor->resize($sw, $sh, false);
$cur = $editor->get_size();
echo 'после resize: ' . $cur['width'] . 'x' . $cur['height'] . "\n";

$res = $editor->crop((int) floor(($cur['width'] - $w) / 2), (int) floor(($cur['height'] - $h) / 2), $w, $h);
$cur = $editor->get_size();
echo 'после crop: ' . $cur['width'] . 'x' . $cur['height'] . ' err=' . (is_wp_error($res) ? 'yes' : 'no') . "\n";

$dest = calcdoc_cover_dir() . 'cd-debug-cover.jpg';
$saved = $editor->save($dest, 'image/jpeg');
echo 'save: ' . (is_wp_error($saved) ? $saved->get_error_message() : $saved['mime_type'] . ' ' . $saved['width'] . 'x' . $saved['height']) . "\n";

$check = @getimagesize($dest);
echo 'файл: ' . $check[0] . 'x' . $check[1] . "\n";

@unlink($dest);
