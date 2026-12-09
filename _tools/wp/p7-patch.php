<?php
/** p7-patch.php — точечная замена строки в файле (разовая правка, ПАКЕТ 7). */
declare(strict_types=1);

$file = $argv[1];
$src  = (string) file_get_contents($file);

$old = "            \$c = preg_match('~content\\s*=\\s*\"([^\"]*)\"~isu', \$tag, \$cc)\n"
     . "                ? \$cc[1]\n"
     . "                : preg_match(\"~content\\\\s*=\\\\s*'([^']*)'~isu\", \$tag, \$cc)\n"
     . "                    ? \$cc[1] : '';\n"
     . "            \$out['og'][\$prop] = \$c;";

$new = "            \$oval = preg_match('~content\\s*=\\s*\"([^\"]*)\"~isu', \$tag, \$cc) ? \$cc[1] : '';\n"
     . "            if (\$oval === '' && preg_match(\"~content\\\\s*=\\\\s*'([^']*)'~isu\", \$tag, \$cc)) {\n"
     . "                \$oval = \$cc[1];\n"
     . "            }\n"
     . "            \$out['og'][\$prop] = \$oval;";

if (strpos($src, $old) === false) {
    echo "НЕ НАЙДЕНО\n";
    // показать, что реально в этом месте
    $pos = strpos($src, "\$out['og'][\$prop]");
    echo var_export(substr($src, max(0, $pos - 260), 300), true) . "\n";
    exit(1);
}

file_put_contents($file, str_replace($old, $new, $src));
echo "ЗАМЕНЕНО\n";
