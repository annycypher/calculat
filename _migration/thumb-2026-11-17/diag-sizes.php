<?php
/**
 * Размеры готовых файлов обложки и карточки (для сверки с плагином).
 *
 * @package calcdoc-core
 */

$dir = calcdoc_cover_dir();

foreach (array('*calc-doc-*.jpg', '*calc-doc-*.webp', '*-card-calc-doc-*') as $mask) {
    foreach (array_slice((array) glob($dir . $mask), 0, 6) as $file) {
        $info = @getimagesize((string) $file);
        echo basename((string) $file) . ' — ' . (int) ($info[0] ?? 0) . 'x' . (int) ($info[1] ?? 0) . "\n";
    }
}
