<?php
/** p7-images.php — сравнить og:image во всех raw_pages базлайна и в постах. */
declare(strict_types=1);

$base = json_decode((string) file_get_contents($argv[1]), true);
foreach ($base['raw_pages'] as $k => $p) {
    $img = (string) ($p['og_image'] ?? '');
    $inHead = '';
    if (preg_match('~<meta\s+property="og:image"\s+content="([^"]*)"~i', (string) ($p['head'] ?? ''), $m)) {
        $inHead = $m[1];
    }
    echo sprintf("raw %-18s og_image=%-45s head_og=%-45s\n", $k, $img, $inHead);
}
$cnt = array();
foreach ($base['posts'] as $id => $p) {
    if (preg_match('~<meta\s+property="og:image"\s+content="([^"]*)"~i', (string) ($p['_cd_head_html'] ?? ''), $m)) {
        $cnt[$m[1]] = ($cnt[$m[1]] ?? 0) + 1;
    } else {
        $cnt['(нет)'] = ($cnt['(нет)'] ?? 0) + 1;
    }
}
echo "--- og:image в постах базлайна ---\n";
foreach ($cnt as $k => $v) {
    echo sprintf("  %-50s %d\n", $k, $v);
}
