<?php
/**
 * Прямой запуск импорта через php.exe (без wp-cli): нужен, чтобы видеть
 * настоящий текст ошибки, а не «критическая ошибка».
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require __DIR__ . '\run.php';
