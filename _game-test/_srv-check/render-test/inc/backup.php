<?php
/* Заглушка inc/backup.php для сухого прогона: media.php берёт отсюда только список
   исключений (какие папки не считаются «файлами сайта»). Ничего не копирует. */
function backup_excludes(): array {
    return array('backups', 'content', 'media', '_sysudh2xsye', '_game-test', 'shots', '_archive');
}
