<?php
/* _game-test/_diag-generators.php — срез по страницам-генераторам: балл/слова SEO-сканера
   и что уже есть (H2, таблица, шаги, FAQ, ссылки, маркеры). Только чтение.
   Запуск: php _game-test/_diag-generators.php */
declare(strict_types=1);
require_once __DIR__ . '/../admin-panel-x7k2/inc/config.php';
require_once __DIR__ . '/../admin-panel-x7k2/inc/seo.php';
require_once __DIR__ . '/../admin-panel-x7k2/inc/pages.php';

printf("%-42s %5s %6s %-6s %3s %3s %3s %3s %3s %3s\n", 'URL', 'балл', 'слова', 'тон', 'h2', 'tbl', 'stp', 'faq', 'lnk', 'mk');
foreach (site_pages_list() as $rel) {
    if (strpos((string)$rel, '/generators/') !== 0) { continue; }
    $html = seo_read((string)$rel);
    if ($html === '') { continue; }
    $row = seo_analyze((string)$rel, $html, array());
    $h2  = preg_match_all('#<h2[^>]*>#i', $html);
    $tbl = preg_match_all('#<table#i', $html);
    $stp = preg_match_all('#class="seo-step"#', $html);
    $faq = preg_match_all('#class="seo-faq"#', $html);
    $lnk = preg_match_all('#<a\s+href="/#i', $html);
    $mk  = (strpos($html, '<!--EDIT:seo-->') !== false ? 's' : '-') . (strpos($html, '<!--EDIT:faq-->') !== false ? 'f' : '-');
    printf("%-42s %5d %6d %-6s %3d %3d %3d %3d %3d %3s\n",
        (string)$rel, (int)$row['score'], (int)$row['words'], (string)($row['tone'] ?? '?'),
        $h2, $tbl, $stp, $faq, $lnk, $mk);
    foreach ((array)$row['problems'] as $p) { echo '      · ' . $p . "\n"; }
}
