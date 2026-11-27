@echo off
rem Обёртка wp-cli для локального сайта calcdocwp.
rem Без PHPRC CLI-PHP Local грузится без mysqli/zip/mbstring и wp падает.
set "PHPRC=C:\Users\krs3d\AppData\Roaming\Local\run\U2PivWm-r\conf\php"
set "PATH=C:\Users\krs3d\AppData\Roaming\Local\lightning-services\mysql-8.4.0+2\bin\win64\bin;%PATH%"
"C:\Users\krs3d\AppData\Roaming\Local\lightning-services\php-8.2.29+0\bin\win64\php.exe" -d display_errors=1 -d error_reporting=E_ALL "C:\Users\krs3d\.cline\data\workspaces\chat\_sys\wp-cli.phar" --path="C:\Users\krs3d\Local Sites\calcdocwp\app\public" %*
