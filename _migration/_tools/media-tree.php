<?php
/**
 * Где лежат картинки старого сайта: структура media/ в зеркале и в WP.
 */

$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\prod-2026-10-27\public_html';
$live = 'C:\Users\krs3d\Local Sites\calcdocwp\app\public';
$out  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\media-tree.txt';

$lines = array();

foreach (array('mirror' => $root . '\media', 'wp' => $live . '\media') as $label => $dir) {
    $lines[] = '=== ' . $label . ' ' . $dir;

    if (!is_dir($dir)) {
        $lines[] = 'нет каталога';
        continue;
    }

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($it as $file) {
        if ($file->isFile()) {
            $lines[] = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1))
                . '  ' . $file->getSize();
        }
    }
}

/* Где встречается имя картинки баннера во всём зеркале. */
$needle = 'avto2-calc-doc-7106';
$it     = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

$lines[] = '=== файлы с ' . $needle;

foreach ($it as $file) {
    if ($file->isFile() && strpos($file->getFilename(), $needle) !== false) {
        $lines[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
}

file_put_contents($out, implode("\n", $lines) . "\n");
