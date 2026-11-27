<?php
/**
 * Что умеет сервер с картинками и есть ли готовые помощники обложек.
 *
 * @package calcdoc-core
 */

echo 'gd=' . (int) extension_loaded('gd') . ' imagick=' . (int) extension_loaded('imagick') . "\n";
echo 'imagewebp=' . (int) function_exists('imagewebp')
    . ' imagecreatefromwebp=' . (int) function_exists('imagecreatefromwebp')
    . ' imagecreatefromjpeg=' . (int) function_exists('imagecreatefromjpeg') . "\n";
echo 'wp_get_image_editor=' . (int) function_exists('wp_get_image_editor') . "\n";

$dir = calcdoc_cover_dir();
echo 'cover_dir=' . $dir . ' writable=' . (int) is_writable($dir) . "\n";

$files = (array) glob($dir . '*.jpg');
echo 'jpg-файлов=' . count($files) . "\n";

$sample = '';
foreach ($files as $file) {
    if (strpos(basename($file), '-card-') === false && strpos($file, '-480') === false && strpos($file, '-768') === false) {
        $sample = basename($file);
        break;
    }
}

echo 'пример=' . $sample . "\n";

if ($sample !== '') {
    $slug  = (string) preg_replace('/-calc-doc-.*$/', '', $sample);
    $ids   = get_posts(array('post_type' => 'any', 'name' => $slug, 'posts_per_page' => 1, 'fields' => 'ids'));
    $id    = (int) ($ids[0] ?? 0);
    echo 'запись по имени=' . $id . ' (' . get_post_type($id) . ")\n";

    if ($id > 0) {
        $data = calcdoc_cover_data($id);
        echo 'cover_data=' . wp_json_encode($data) . "\n";

        foreach (array('-480.webp', '-768.webp') as $suffix) {
            $path = $dir . substr($sample, 0, -4) . $suffix;
            echo $suffix . ' exists=' . (int) is_file($path) . "\n";
        }
    }
}

echo "хуки сохранения миниатюры:\n";
global $wp_filter;

foreach (array('added_post_meta', 'updated_post_meta', 'save_post') as $hook) {
    echo '  ' . $hook . ': ' . (isset($wp_filter[$hook]) ? count($wp_filter[$hook]->callbacks) : 0) . " групп\n";
}
