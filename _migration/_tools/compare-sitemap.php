<?php
function parse_sitemap(string $file): array
{
    $xml = (string) file_get_contents($file);
    $out = array();

    if (preg_match_all(
        '#<url>\s*<loc>(.*?)</loc>\s*<lastmod>(.*?)</lastmod>(?:\s*<changefreq>(.*?)</changefreq>)?(?:\s*<priority>(.*?)</priority>)?\s*</url>#s',
        $xml,
        $m,
        PREG_SET_ORDER
    )) {
        foreach ($m as $row) {
            $out[] = array(
                'loc' => trim($row[1]),
                'lastmod' => trim($row[2]),
                'changefreq' => isset($row[3]) ? trim($row[3]) : '',
                'priority' => isset($row[4]) ? trim($row[4]) : '',
            );
        }
    }

    return $out;
}

$a = parse_sitemap('C:/Users/krs3d/.cline/data/workspaces/chat/calc_docs/_migration/backup/sitemap.xml.before-20261029');
$b = parse_sitemap('C:/Users/krs3d/Local Sites/calcdocwp/app/public/sitemap.xml');

echo 'counts=' . count($a) . '/' . count($b) . PHP_EOL;
$bad = 0;

for ($i = 0; $i < max(count($a), count($b)); $i++) {
    $x = $a[$i] ?? array();
    $y = $b[$i] ?? array();

    if ($x !== $y) {
        $bad++;
        if ($bad <= 5) {
            echo 'DIFF ' . $i . ': ' . json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ' vs '
                . json_encode($y, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        }
    }
}

echo 'semantic_diffs=' . $bad . PHP_EOL;
